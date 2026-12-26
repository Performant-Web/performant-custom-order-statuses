<?php
/**
 * The core-email guard (SPEC §8 F7, §9 component 9).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Email\Guard;
use Performant\OrderStatuses\Email\StatusEmail;

/**
 * The Guard reports, and never changes, WooCommerce's email list.
 */
class GuardTest extends StatusTestCase {

	public function set_up(): void {
		parent::set_up();
		StatusEmail::register();
		Guard::register();
		$this->store( array( 'wc-in-production' => 'In production' ) );
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'   => 'wc-in-production',
					'label' => 'In production',
					'email' => true,
				),
			),
			true
		);
		\Performant\OrderStatuses\Status\Repository::flush_cache();
	}

	/**
	 * WooCommerce's own email objects, without ours.
	 *
	 * @return array<string, \WC_Email>
	 */
	private function core(): array {
		return array_filter( WC()->mailer()->get_emails(), static fn( $e ) => ! $e instanceof StatusEmail );
	}

	/**
	 * With our email on, the list is intact and returned as received.
	 */
	public function test_intact_with_our_email_on() {
		$core = $this->core();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$out = apply_filters( 'woocommerce_email_classes', $core );

		$this->assertTrue( Guard::intact() );
		$this->assertSame( array(), Guard::problems() );
		$this->assertSame( array_keys( $core ), array_slice( array_keys( $out ), 0, count( $core ) ) );
		$this->assertContains( 'PerfStatus_Customer_Status_in-production', array_keys( $out ) );
	}

	/**
	 * Another plugin removing a core email is named; the array is not repaired.
	 */
	public function test_names_a_removed_core_email() {
		$remove = static function ( $emails ) {
			unset( $emails['WC_Email_Customer_Completed_Order'] );
			return $emails;
		};
		add_filter( 'woocommerce_email_classes', $remove );
		$core = $this->core();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$out = apply_filters( 'woocommerce_email_classes', $core );
		remove_filter( 'woocommerce_email_classes', $remove );

		$this->assertFalse( Guard::intact() );
		$this->assertSame( array( 'WC_Email_Customer_Completed_Order' ), Guard::problems() );
		$this->assertArrayNotHasKey( 'WC_Email_Customer_Completed_Order', $out );
	}

	/**
	 * A replaced class and a moved entry are reported too.
	 */
	public function test_names_a_replaced_core_email() {
		$replace = static function ( $emails ) {
			$emails['WC_Email_Customer_Completed_Order'] = new \WC_Email_Customer_Processing_Order();
			return $emails;
		};
		add_filter( 'woocommerce_email_classes', $replace );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		apply_filters( 'woocommerce_email_classes', $this->core() );
		remove_filter( 'woocommerce_email_classes', $replace );

		$this->assertSame( array( 'WC_Email_Customer_Completed_Order' ), Guard::problems() );
	}

	/**
	 * The check runs no write query and no outbound request.
	 */
	public function test_runs_no_write_and_no_request() {
		global $wpdb;
		$core     = $this->core();
		$requests = 0;
		$count    = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $count );
		$start = count( $wpdb->queries ?? array() );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		apply_filters( 'woocommerce_email_classes', $core );
		remove_filter( 'pre_http_request', $count );

		$this->assertSame( 0, $requests );
		$writes = array_filter(
			array_slice( $wpdb->queries ?? array(), $start ),
			static fn( $q ) => preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)/i', $q[0] )
		);
		$this->assertSame( array(), array_values( $writes ) );
	}
}
