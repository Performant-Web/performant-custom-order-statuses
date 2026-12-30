<?php
/**
 * Effects\Paid: a status counts as paid when its paid switch is on (SPEC §7, v0.3, #123).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Effects\Paid;
use Performant\OrderStatuses\Status\Repository;

/**
 * Covers the filter on WooCommerce's paid list, the date paid it sets, and statuses saved before the switch.
 */
class PaidSwitchTest extends StatusTestCase {

	private const KEY = 'wc-in-production';

	/**
	 * Store the status with its paid switch set as the admin screen saves it.
	 *
	 * @param bool $paid The switch.
	 */
	private function store_with_paid( bool $paid ): void {
		$this->store( array( self::KEY => 'In production' ) );
		( new Repository() )->update( self::KEY, array( 'paid' => $paid ) );
		Paid::register();
	}

	/**
	 * Create an order in pending and move it to the custom status.
	 *
	 * @return \WC_Order
	 */
	private function move_pending_order_to_status(): \WC_Order {
		$order = wc_create_order();
		$order->set_status( 'pending' );
		$order->save();
		$order->update_status( 'in-production' );

		return wc_get_order( $order->get_id() );
	}

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * WooCommerce sets the date paid only when an order reaches its payment-complete status (processing or
	 * completed), not on every paid status, so a custom paid status leaves it unset. We do not write it.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_order_moved_into_a_paid_status_is_paid_and_gets_no_date_paid_from_us( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store_with_paid( true );

		$order = $this->move_pending_order_to_status();

		$this->assertTrue( $order->is_paid() );
		$this->assertNull( $order->get_date_paid() );
	}

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_order_moved_into_an_unpaid_status_is_not_paid_and_has_no_date_paid( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store_with_paid( false );

		$order = $this->move_pending_order_to_status();

		$this->assertFalse( $order->is_paid() );
		$this->assertNull( $order->get_date_paid() );
	}

	/**
	 * With the switch on the list is WooCommerce's own, then our slug; with it off, WooCommerce's alone.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_paid_list_appends_our_slug_after_woocommerce_entries( bool $hpos ) {
		$this->use_storage( $hpos );
		$core = wc_get_is_paid_statuses();

		$this->store_with_paid( false );
		$this->assertSame( $core, wc_get_is_paid_statuses() );

		( new Repository() )->update( self::KEY, array( 'paid' => true ) );
		$this->assertSame( array_merge( $core, array( 'in-production' ) ), wc_get_is_paid_statuses() );
	}

	/**
	 * An order already in the status before the switch is turned on reads as paid, and stores no date paid.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_order_already_in_status_keeps_no_stored_date_paid_when_switch_is_turned_on( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store_with_paid( false );
		$order = $this->move_pending_order_to_status();
		$this->assertNull( $order->get_date_paid() );

		( new Repository() )->update( self::KEY, array( 'paid' => true ) );

		$order = wc_get_order( $order->get_id() );
		$this->assertTrue( $order->is_paid() );
		$this->assertNull( $order->get_date_paid() );
	}

	/**
	 * Registering twice must not add our slug twice.
	 */
	public function test_registering_twice_adds_the_slug_once() {
		$this->store_with_paid( true );
		Paid::register();

		$this->assertSame( 1, count( array_keys( wc_get_is_paid_statuses(), 'in-production', true ) ) );
	}
}
