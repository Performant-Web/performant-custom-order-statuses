<?php
/**
 * WooCommerce's own emails are untouched by the plugin (SPEC §3 P1, §8 F7, §6 Must never 1).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Email\Guard;
use Performant\OrderStatuses\Email\StatusEmail;

/**
 * Compares core emails with our status hooks on and off.
 */
class CoreEmailsTest extends StatusTestCase {

	public function set_up(): void {
		parent::set_up();
		StatusEmail::register();
		Guard::register();
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'   => 'wc-in-production',
					'label' => 'In production',
					'email' => true,
				),
				array(
					'key'   => 'wc-packed',
					'label' => 'Packed',
				),
			),
			true
		);
		\Performant\OrderStatuses\Status\Repository::flush_cache();
		\WC_Post_Types::register_post_status();
		// The test framework drops hooks added since it took its snapshot, and WooCommerce hooks each
		// core email's trigger in its constructor: build the instances again so the triggers exist.
		WC()->mailer()->init();
	}

	public function tear_down(): void {
		delete_option( 'woocommerce_feature_block_email_editor_enabled' );
		parent::tear_down();
		$this->rebuild_emails();
	}

	/**
	 * Build the email list again, as the next request would, keeping WooCommerce's own instances.
	 *
	 * @return array<string, \WC_Email>
	 */
	private function rebuild_emails(): array {
		$mailer = WC()->mailer();
		$core   = array_filter( $mailer->emails, static fn( $e ) => ! $e instanceof StatusEmail );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$mailer->emails = apply_filters( 'woocommerce_email_classes', $core );

		return $mailer->emails;
	}

	/**
	 * Remove only our callbacks.
	 */
	private function remove_ours(): void {
		remove_filter( 'woocommerce_email_classes', array( StatusEmail::class, 'add_classes' ) );
		remove_action( 'woocommerce_order_status_changed', array( StatusEmail::class, 'on_status_changed' ), 10 );
		remove_filter( 'woocommerce_email_classes', array( Guard::class, 'record' ), PHP_INT_MIN );
		remove_filter( 'woocommerce_email_classes', array( Guard::class, 'compare' ), PHP_INT_MAX );
	}

	/**
	 * Put our callbacks back.
	 */
	private function restore_ours(): void {
		StatusEmail::register();
		Guard::register();
	}

	/**
	 * Run pending → each status and collect what was sent.
	 *
	 * @return array<string, array<int, array{0: string, 1: string}>>
	 */
	private function run_flow(): array {
		$result = array();
		foreach ( array( 'processing', 'completed', 'on-hold' ) as $status ) {
			$order = wc_create_order();
			$order->set_billing_email( 'buyer@example.com' );
			$order->set_status( 'pending' );
			$order->save();
			reset_phpmailer_instance();
			$order = wc_get_order( $order->get_id() );
			$order->update_status( $status );
			// WooCommerce may queue its emails until shutdown; send them now.
			$queue = '\\Automattic\\WooCommerce\\Internal\\Email\\DeferredEmailQueue';
			if ( class_exists( $queue ) ) { // WooCommerce 11.2 added it; the oldest-supported leg runs 10.7.1.
				wc_get_container()->get( $queue )->dispatch();
			}
			$sent = array_map(
				static fn( $m ) => array( implode( ',', array_column( $m['to'], 0 ) ), preg_replace( '/#\d+/', '#N', (string) $m['subject'] ) ),
				tests_retrieve_phpmailer_instance()->mock_sent
			);
			sort( $sent );
			$result[ $status ] = $sent;
		}

		return $result;
	}

	/**
	 * The emails sent are identical with our hooks on and off.
	 *
	 * @dataProvider storages
	 * @param bool $hpos True for HPOS.
	 */
	public function test_core_emails_send_as_without_the_plugin( bool $hpos ) {
		$this->use_storage( $hpos );
		update_option( 'blogname', 'Test Blog' );
		$this->rebuild_emails();
		$with = $this->run_flow();

		$this->remove_ours();
		$this->rebuild_emails();
		$without = $this->run_flow();
		$this->restore_ours();

		$this->assertSame( $without, $with );
		$this->assertNotEmpty( $with['processing'] );
		$this->assertNotEmpty( $with['completed'] );
		$this->assertNotEmpty( $with['on-hold'] );
		$this->assertContains( 'buyer@example.com', array_column( $with['processing'], 0 ) );
		$this->assertContains( 'buyer@example.com', array_column( $with['completed'], 0 ) );
		$this->assertContains( 'buyer@example.com', array_column( $with['on-hold'], 0 ) );
		$this->assertContains( get_option( 'admin_email' ), array_column( $with['processing'], 0 ) );
	}

	/**
	 * SPEC §15 item 5 and §8 F7: with the block-based email editor on, the core emails still send as
	 * they do without the plugin.
	 */
	public function test_core_emails_send_as_without_the_plugin_with_block_email_editor() {
		update_option( 'woocommerce_feature_block_email_editor_enabled', 'yes' );
		update_option( 'blogname', 'Test Blog' );
		$this->rebuild_emails();
		$with = $this->run_flow();

		$this->remove_ours();
		$this->rebuild_emails();
		$without = $this->run_flow();
		$this->restore_ours();

		$this->assertSame( $without, $with );
		$this->assertNotEmpty( $with['processing'] );
		$this->assertNotEmpty( $with['completed'] );
		$this->assertNotEmpty( $with['on-hold'] );
	}

	/**
	 * The core list and each core email's settings are identical.
	 *
	 * @dataProvider storages
	 * @param bool $hpos True for HPOS.
	 */
	public function test_core_email_list_and_settings_are_identical( bool $hpos ) {
		$this->use_storage( $hpos );
		$describe = static function ( array $emails ): array {
			$out = array();
			foreach ( $emails as $key => $email ) {
				if ( $email instanceof StatusEmail ) {
					continue;
				}
				$out[ $key ] = array(
					get_class( $email ),
					$email->is_enabled(),
					$email->get_option( 'enabled' ),
					$email->get_option( 'subject' ),
					$email->get_option( 'heading' ),
					$email->get_option( 'recipient' ),
				);
			}
			return $out;
		};

		$with = $describe( $this->rebuild_emails() );
		$this->assertTrue( Guard::intact() );
		$this->remove_ours();
		$without = $describe( $this->rebuild_emails() );
		$this->restore_ours();

		$this->assertSame( $without, $with );
		$this->assertSame( array_keys( $without ), array_keys( $with ) );
	}
}
