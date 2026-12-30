<?php
/**
 * The optional customer email per status (SPEC §8 F5, F6; §6 Must never 2, 3; §10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Email\StatusEmail;

/**
 * Sends through WooCommerce's mailer, caught by WordPress's MockPHPMailer.
 */
class StatusEmailTest extends StatusTestCase {

	private const CLASS_KEY = 'PerfStatus_Customer_Status_in-production';

	/**
	 * The request body as it was before the test, restored in tear_down.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_post = array();

	/**
	 * Hooks registered, a clean mailbox, and WooCommerce's email list as it is with nothing of ours.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->saved_post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- copying the superglobal to restore it, not reading form data.
		StatusEmail::register();
		update_option( 'blogname', 'Test Blog' );
		$this->reset_mail();
		$this->reload_email_list();
	}

	/**
	 * Leave WooCommerce's email list without our classes for later tests.
	 */
	public function tear_down(): void {
		$_POST = $this->saved_post;
		delete_option( 'woocommerce_perfstatus_customer_status_in-production_settings' );
		delete_option( 'woocommerce_feature_email_improvements_enabled' );
		delete_option( 'woocommerce_feature_block_email_editor_enabled' );
		parent::tear_down();
		$this->reload_email_list();
	}

	/**
	 * Store the In production status, with or without the email.
	 *
	 * @param bool   $email Whether the email is on.
	 * @param string $label The label.
	 */
	private function store_status( bool $email, string $label = 'In production' ): void {
		$this->store( array( 'wc-in-production' => $label ) );
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'   => 'wc-in-production',
					'label' => $label,
					'email' => $email,
				),
			),
			true
		);
		\Performant\OrderStatuses\Status\Repository::flush_cache();
		$this->reload_email_list();
	}

	/**
	 * Build WooCommerce's email list again, as the next request's mailer would. WooCommerce's own
	 * instances are kept (re-creating them would hook their triggers twice); ours are dropped and
	 * the woocommerce_email_classes filter decides again.
	 */
	private function reload_email_list(): void {
		$mailer = WC()->mailer();
		$core   = array_filter(
			$mailer->emails,
			static fn( $email ) => ! $email instanceof StatusEmail
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$mailer->emails = apply_filters( 'woocommerce_email_classes', $core );
	}

	/**
	 * Empty the mock mailer.
	 */
	private function reset_mail(): void {
		reset_phpmailer_instance();
	}

	/**
	 * The emails sent since the last reset.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sent(): array {
		return tests_retrieve_phpmailer_instance()->mock_sent;
	}

	/**
	 * The emails sent to one address.
	 *
	 * @param string $address The address.
	 * @return array<int, array<string, mixed>>
	 */
	private function sent_to( string $address ): array {
		return array_values(
			array_filter(
				$this->sent(),
				static fn( $mail ) => ( $mail['to'][0][0] ?? '' ) === $address
			)
		);
	}

	/**
	 * The emails of ours sent, found by subject.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function ours(): array {
		return array_values(
			array_filter(
				$this->sent(),
				static fn( $mail ) => str_contains( (string) $mail['subject'], 'is now In' )
			)
		);
	}

	/**
	 * A processing order.
	 *
	 * @param string $billing The billing email.
	 */
	private function order( string $billing = 'buyer@example.com' ): \WC_Order {
		$order = wc_create_order();
		$order->set_billing_email( $billing );
		$order->set_billing_first_name( 'Ada' );
		$order->set_status( 'processing' );
		$order->save();
		$this->reset_mail();

		return wc_get_order( $order->get_id() );
	}

	/**
	 * Email off: nothing sent, and no class of ours in WooCommerce's list.
	 */
	public function test_email_off_sends_nothing_and_adds_no_class() {
		$this->store_status( false );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$this->assertSame( 'in-production', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( array(), $this->ours() );
		foreach ( WC()->mailer()->get_emails() as $email ) {
			$this->assertNotInstanceOf( StatusEmail::class, $email );
		}
	}

	/**
	 * Email on: one email to the billing address only, with the default subject; the class after all core entries.
	 */
	public function test_email_on_sends_one_email_to_the_customer_only() {
		$this->store_status( true );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$sent = $this->sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( array( array( 'buyer@example.com', '' ) ), $sent[0]['to'] );
		$this->assertSame( array(), $sent[0]['cc'] );
		$this->assertSame( array(), $sent[0]['bcc'] );
		$this->assertStringNotContainsStringIgnoringCase( 'cc:', $sent[0]['header'] );
		$this->assertSame( 'Your Test Blog order #' . $order->get_order_number() . ' is now In production', $sent[0]['subject'] );

		$keys = array_keys( WC()->mailer()->get_emails() );
		$this->assertSame( self::CLASS_KEY, end( $keys ) );
		$this->assertSame( 1, count( array_filter( $keys, static fn( $key ) => str_starts_with( $key, 'PerfStatus_' ) ) ) );
		$this->assertContains( 'WC_Email_Customer_Processing_Order', $keys );
	}

	/**
	 * A Cc or Bcc stored in WooCommerce's settings for our email is not used: the customer only.
	 */
	public function test_stored_cc_and_bcc_are_not_used() {
		// WooCommerce reads Cc and Bcc only with its email improvements on (the default on new stores).
		update_option( 'woocommerce_feature_email_improvements_enabled', 'yes' );
		$this->assertTrue( \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'email_improvements' ) );
		update_option(
			'woocommerce_perfstatus_customer_status_in-production_settings',
			array(
				'enabled' => 'yes',
				'cc'      => 'owner@example.com',
				'bcc'     => 'third@example.com',
			)
		);
		$this->store_status( true );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$this->assertSame( array(), $sent[0]['cc'] );
		$this->assertSame( array(), $sent[0]['bcc'] );
		$this->assertStringNotContainsString( 'example.com', str_replace( 'buyer@example.com', '', $sent[0]['header'] ) );
	}

	/**
	 * WooCommerce's own Enabled switch for our email turns it off.
	 */
	public function test_woocommerce_switch_off_sends_nothing() {
		update_option( 'woocommerce_perfstatus_customer_status_in-production_settings', array( 'enabled' => 'no' ) );
		$this->store_status( true );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$this->assertSame( array(), $this->ours() );
	}

	/**
	 * The owner's saved "off" is honoured even when WooCommerce stored it without autoload, so the mailer
	 * does not fall back to the default (on) and send anyway.
	 */
	public function test_saved_disabled_setting_is_honoured_when_not_autoloaded() {
		$key = 'woocommerce_perfstatus_customer_status_in-production_settings';
		$this->store_status( true );
		update_option( $key, array( 'enabled' => 'no' ), false );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$this->reload_email_list();
		$order = $this->order();

		$order->update_status( 'in-production' );

		$this->assertSame( array(), $this->ours() );
	}

	/**
	 * The owner unticks Enabled on our email's settings form and saves. WooCommerce's form posts no field for
	 * an unticked checkbox; the autoloaded option is then read back on the next request, and nothing is sent.
	 */
	public function test_saved_disabled_setting_is_honoured_when_saved_from_the_settings_form() {
		$key = 'woocommerce_perfstatus_customer_status_in-production_settings';
		$this->store_status( true );
		$_POST = array(); // WooCommerce reads a present checkbox field as "yes", so an unticked one is left out.

		WC()->mailer()->get_emails()[ self::CLASS_KEY ]->process_admin_options();

		$this->assertSame( 'no', get_option( $key )['enabled'] );
		$this->assertArrayHasKey( $key, wp_load_alloptions() );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$this->reload_email_list();
		$order = $this->order();

		$order->update_status( 'in-production' );

		$this->assertSame( array(), $this->ours() );
	}

	/**
	 * No billing email: nothing sent, one note saying why.
	 */
	public function test_no_billing_email_sends_nothing_and_notes_it() {
		$this->store_status( true );
		$order = $this->order( '' );

		$order->update_status( 'in-production' );

		$this->assertSame( array(), $this->ours() );
		$notes = wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
		$this->assertContains( 'No email sent for the status In production: the order has no billing email.', $notes );
	}

	/**
	 * F6: twice in one request sends one; away and back sends a second.
	 */
	public function test_one_email_per_actual_change() {
		$this->store_status( true );
		$order = $this->order();

		$order->update_status( 'in-production' );
		$order->update_status( 'in-production' );
		wc_get_order( $order->get_id() )->update_status( 'in-production' );
		$this->assertCount( 1, $this->sent_to( 'buyer@example.com' ) );

		$order->update_status( 'processing' );
		$order->update_status( 'in-production' );
		$this->assertCount( 2, $this->ours() );
	}

	/**
	 * SPEC §15 item 5: with WooCommerce's block-based email editor on, one move sends exactly one email,
	 * to the billing address only, and our email is still in the mailer's list.
	 */
	public function test_block_email_editor_one_email_to_the_customer() {
		update_option( 'woocommerce_feature_block_email_editor_enabled', 'yes' );
		$this->assertTrue( \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'block_email_editor' ) );
		$this->store_status( true );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$this->assertCount( 1, $this->sent() );
		$this->assertSame( array( array( 'buyer@example.com', '' ) ), $sent[0]['to'] );
		$this->assertArrayHasKey( self::CLASS_KEY, WC()->mailer()->get_emails() );
	}

	/**
	 * SPEC §10: the move with the email on costs at most 6 queries more than with it off. Both runs come
	 * after a first move with the email on, which loads WooCommerce's mailer and reads the options any
	 * WooCommerce email reads once per request (colours, reply-to, theme roots): those are
	 * WooCommerce's own cost, the same for its emails, not ours per move. WooCommerce's email log also
	 * adds an "email sent" order note to every email it sends (8 queries here); that is WooCommerce's
	 * own per-email work, so it is left out with WooCommerce's filter for it.
	 */
	public function test_query_budget() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		add_filter( 'woocommerce_email_log_add_order_note', '__return_false' );
		$this->store_status( true );
		$this->order()->update_status( 'in-production' );

		$off = $this->queries_for_move( false );
		$on  = $this->queries_for_move( true );

		$this->assertLessThanOrEqual( 6, $on - $off, "Email off: $off queries, on: $on." );
	}

	/**
	 * The queries one order's move to In production runs, and check what it sent.
	 *
	 * @param bool $email Whether the status's email is on.
	 */
	private function queries_for_move( bool $email ): int {
		global $wpdb;

		$this->store_status( $email );
		$order = $this->order();
		$start = $wpdb->num_queries;
		$order->update_status( 'in-production' );
		$count = $wpdb->num_queries - $start;
		$this->assertCount( $email ? 1 : 0, $this->ours() );

		return $count;
	}

	/**
	 * SPEC §10, Must never 10: building our email when WooCommerce loads its mailer (which some front-end
	 * requests do) costs no query while it has no saved settings, and enabled is WooCommerce's default.
	 */
	public function test_building_the_email_costs_no_query() {
		global $wpdb;
		$this->store_status( true );
		wp_load_alloptions();
		wp_cache_delete( 'notoptions', 'options' ); // As at the start of a request.

		$start = $wpdb->num_queries;
		$email = new StatusEmail(
			array(
				'key'   => 'wc-in-production',
				'label' => 'In production',
				'email' => true,
			)
		);

		$this->assertSame( 0, $wpdb->num_queries - $start );
		$this->assertTrue( $email->is_enabled() );
	}

	/**
	 * The email's settings for this status, with the email type set to plain text or the default (HTML).
	 *
	 * @param string $email_type The WooCommerce email type.
	 */
	private function use_email_type( string $email_type ): void {
		update_option(
			'woocommerce_perfstatus_customer_status_in-production_settings',
			array(
				'enabled'    => 'yes',
				'email_type' => $email_type,
			)
		);
	}

	/**
	 * Attach WooCommerce's order details hook to its mailer. WP_UnitTestCase restores the hooks after each
	 * test, so the mailer instance kept for the rest of the run has lost the hook it added when it was built.
	 */
	private function hook_order_details(): void {
		$mailer = WC()->mailer();
		if ( false === has_action( 'woocommerce_email_order_details', array( $mailer, 'order_details' ) ) ) {
			add_action( 'woocommerce_email_order_details', array( $mailer, 'order_details' ), 10, 4 );
		}
	}

	/**
	 * Give the order a product line, so WooCommerce's order details table prints.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function add_item( \WC_Order $order ): void {
		$item = new \WC_Order_Item_Product();
		$item->set_name( 'Test product' );
		$item->set_quantity( 1 );
		$item->set_subtotal( 10 );
		$item->set_total( 10 );
		$order->add_item( $item );
		$order->save();
	}

	/**
	 * The HTML body: the greeting, the order number sentence with the label, and the order details.
	 */
	public function test_html_body_has_greeting_status_sentence_and_order_details() {
		$this->use_email_type( 'html' );
		$this->store_status( true );
		$order = $this->order();
		$this->add_item( $order );
		$this->hook_order_details();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$body = $sent[0]['body'];
				$this->assertStringContainsString( 'Hi Ada,', $body );
		$this->assertStringContainsString( 'Your order #' . $order->get_order_number() . ' is now In production.', $body );
		$this->assertStringContainsString( 'Order #' . $order->get_order_number(), $body );
	}

	/**
	 * The plain-text body: the same two sentences and the order details, with no HTML tags.
	 */
	public function test_plain_text_body_has_the_same_sentences_and_no_tags() {
		$this->use_email_type( 'plain' );
		$this->store_status( true );
		$order = $this->order();
		$this->add_item( $order );
		$this->hook_order_details();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$body = $sent[0]['body'];
		$this->assertStringContainsString( 'Hi Ada,', $body );
		$this->assertStringContainsString( 'Your order #' . $order->get_order_number() . ' is now In production.', $body );
		// The plain-text heading is upper-cased by WooCommerce: "[ORDER #n] (DATE)".
		$this->assertStringContainsString( '[ORDER #' . $order->get_order_number() . ']', $body );
		$this->assertDoesNotMatchRegularExpression( '/<[^>]+>/', $body );
	}

	/**
	 * An empty billing first name still sends one email to the billing address, and the greeting reads "Hi ,"
	 * as the template prints it today.
	 */
	public function test_empty_first_name_still_sends_one_email() {
		$this->use_email_type( 'html' );
		$this->store_status( true );
		$order = $this->order();
		$order->set_billing_first_name( '' );
		$order->save();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$this->assertSame( array( array( 'buyer@example.com', '' ) ), $sent[0]['to'] );
		$this->assertStringContainsString( 'Hi ,', $sent[0]['body'] );
	}

	/**
	 * A label with markup is escaped in the HTML.
	 */
	public function test_label_is_escaped_in_the_html() {
		$this->store_status( true, 'In <production>' );
		$order = $this->order();

		$order->update_status( 'in-production' );

		$sent = $this->ours();
		$this->assertCount( 1, $sent );
		$this->assertStringNotContainsString( '<production>', $sent[0]['body'] );
		$this->assertStringContainsString( 'In &lt;production&gt;', $sent[0]['body'] );
	}
}
