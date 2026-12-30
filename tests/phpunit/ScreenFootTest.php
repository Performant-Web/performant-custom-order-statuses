<?php
/**
 * Admin\ScreenFoot: the Keep data box, the diagnostics and the Site Health section (SPEC §9, §14; CORE C8).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Admin\ScreenFoot;
use Performant\OrderStatuses\Admin\StatusScreen;
use Performant\OrderStatuses\Status\Repository;
use WPDieException;

/**
 * Stores statuses, gives one three orders, and reads what the foot reports and does.
 */
class ScreenFootTest extends StatusTestCase {

	public function set_up() {
		parent::set_up();
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$this->as_role( 'shop_manager' );
	}

	public function tear_down() {
		delete_option( ScreenFoot::OPTION );
		remove_filter( 'woocommerce_email_classes', array( $this, 'drop_completed' ) );
		$_POST    = array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test cleanup.
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	public function catch_redirect( $location ) {
		throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	public function die_handler() {
		return static function ( $message, $title = '', $args = array() ) {
			throw new WPDieException( (string) ( $args['response'] ?? 500 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
	}

	/**
	 * Remove a core email, as a careless plugin would.
	 *
	 * @param mixed $emails The email objects by key.
	 * @return mixed
	 */
	public function drop_completed( $emails ) {
		unset( $emails['WC_Email_Customer_Completed_Order'] );
		return $emails;
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function orders( int $count ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			$order = wc_create_order();
			$order->set_billing_email( 'buyer@example.com' );
			$order->set_status( 'in-production' );
			$order->save();
		}
	}

	/**
	 * Post the keep form; returns the redirect location, or the die code.
	 *
	 * @param array<string, string> $fields Form fields.
	 * @param string|null           $nonce  Nonce action, or null for none.
	 */
	private function post( array $fields, ?string $nonce = ScreenFoot::ACTION ): string {
		$_REQUEST = $fields;
		if ( null !== $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
		}
		$_POST = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification -- A test double of the browser's post.
		try {
			( new ScreenFoot() )->handle_keep();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} catch ( WPDieException $e ) {
			return 'die ' . $e->getMessage();
		}
		$this->fail( 'No redirect.' );
	}

	public function test_diagnostics_hold_every_field_and_nothing_personal() {
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-at-the-dock'   => 'At the dock',
			)
		);
		$this->orders( 3 );

		$foot   = new ScreenFoot();
		$fields = $foot->diagnostics();
		foreach ( array( 'Plugin version', 'WooCommerce version', 'WordPress version', 'PHP version', 'Database version', 'Web server', 'Order storage', 'Order sync', 'Custom statuses', 'Keep data', 'DB version', 'Moves pending', 'Moves failed', 'Core emails', 'Key problems', 'Home URL', 'Active theme', 'Active plugins' ) as $label ) {
			$this->assertArrayHasKey( $label, $fields );
		}
		$this->assertSame( '2', $fields['Custom statuses'] );
		$this->assertSame( 'email off, 3 orders', $fields['Status wc-in-production'] );
		$this->assertSame( 'email off, 0 orders', $fields['Status wc-at-the-dock'] );
		$this->assertSame( 'off', $fields['Keep data'] );
		$this->assertSame( 'intact', $fields['Core emails'] );

		$text = $foot->diagnostics_text();
		$this->assertStringContainsString( "Custom statuses: 2\n", $text );
		$this->assertStringNotContainsString( 'buyer@example.com', $text );
		$this->assertStringNotContainsString( 'In production', $text );
		$this->assertStringNotContainsString( 'At the dock', $text );
		foreach ( wc_get_orders( array( 'return' => 'ids' ) ) as $id ) {
			$this->assertStringNotContainsString( '#' . $id, $text );
		}
	}

	public function test_a_removed_core_email_and_a_key_clash_are_named() {
		\Performant\OrderStatuses\Email\Guard::register();
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$rival = static function ( $statuses ) {
			$statuses['wc-in-production'] = 'Making';
			return $statuses;
		};
		add_filter( 'wc_order_statuses', $rival, 5 );
		add_filter( 'woocommerce_email_classes', array( $this, 'drop_completed' ) );
		$core = array_filter( WC()->mailer()->get_emails(), static fn( $e ) => ! $e instanceof \Performant\OrderStatuses\Email\StatusEmail );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		apply_filters( 'woocommerce_email_classes', $core );

		$fields = ( new ScreenFoot() )->diagnostics();
		remove_filter( 'wc_order_statuses', $rival, 5 );

		$this->assertStringContainsString( 'WC_Email_Customer_Completed_Order', $fields['Core emails'] );
		$this->assertStringContainsString( 'wc-in-production', $fields['Key problems'] );
	}

	public function test_site_health_gets_the_same_values() {
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$foot    = new ScreenFoot();
		$info    = $foot->site_health( array() );
		$section = $info[ ScreenFoot::SECTION ];

		$this->assertSame( 'Performant Custom Order Statuses', $section['label'] );
		foreach ( $foot->diagnostics() as $label => $value ) {
			$this->assertSame( $value, $section['fields'][ sanitize_key( $label ) ]['value'] );
		}
	}

	public function test_keep_is_set_and_unset_by_a_shop_manager_with_a_nonce() {
		$this->assertStringContainsString( 'perfstatus_kept', $this->post( array( 'keep' => '1' ) ) );
		$this->assertSame( '1', get_option( ScreenFoot::OPTION ) );

		$this->post( array() );
		$this->assertFalse( get_option( ScreenFoot::OPTION ) );
	}

	public function test_a_subscriber_or_a_missing_nonce_changes_nothing() {
		$this->as_role( 'subscriber' );
		$this->assertSame( 'die 403', $this->post( array( 'keep' => '1' ) ) );
		$this->assertFalse( get_option( ScreenFoot::OPTION ) );

		$this->as_role( 'shop_manager' );
		$this->assertStringStartsWith( 'die', $this->post( array( 'keep' => '1' ), null ) );
		$this->assertFalse( get_option( ScreenFoot::OPTION ) );
	}

	public function test_the_list_with_the_foot_stays_within_the_query_budget() {
		global $wpdb;
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-s2'            => 'S2',
				'wc-s3'            => 'S3',
				'wc-s4'            => 'S4',
				'wc-s5'            => 'S5',
			)
		);
		$_GET = array();
		// Any admin request has read the theme and the network's plugin list before the screen runs.
		wp_get_theme();
		get_site_option( 'active_sitewide_plugins' );
		$before = $wpdb->num_queries;
		ob_start();
		( new StatusScreen() )->render_page();
		$html = (string) ob_get_clean();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'Copy diagnostics', $html );
		$this->assertStringContainsString( 'name="keep"', $html );
	}

	public function test_db_version_is_the_plugin_version_after_activation_in_both_places() {
		delete_option( 'perfstatus_db_version' );
		Repository::create(); // What activation runs: it adds the version option.

		$foot = new ScreenFoot();
		$this->assertSame( PERFSTATUS_VERSION, $foot->diagnostics()['DB version'] );
		$this->assertStringContainsString( 'DB version: ' . PERFSTATUS_VERSION . "\n", $foot->diagnostics_text() . "\n" );

		$section = $foot->site_health( array() )[ ScreenFoot::SECTION ];
		$this->assertSame( PERFSTATUS_VERSION, $section['fields'][ sanitize_key( 'DB version' ) ]['value'] );
	}

	public function test_a_missing_db_version_is_empty_and_raises_no_notice() {
		delete_option( 'perfstatus_db_version' );

		$foot = new ScreenFoot();
		$this->assertSame( '', $foot->diagnostics()['DB version'] );
		$this->assertMatchesRegularExpression( '/^DB version: $/m', $foot->diagnostics_text() );

		$section = $foot->site_health( array() )[ ScreenFoot::SECTION ];
		$this->assertSame( '', $section['fields'][ sanitize_key( 'DB version' ) ]['value'] );
	}
}
