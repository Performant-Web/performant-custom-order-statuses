<?php
/**
 * SPEC §7 stock switch: reduce on entering a status, restore on leaving it, off by default.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\Repository;

/**
 * Moves an order of one product in and out of custom statuses.
 */
class StockSwitchTest extends StatusTestCase {

	/**
	 * Store custom statuses with the given stock switches.
	 *
	 * @param array<string, bool> $switches Key => stock switch.
	 */
	private function with_switches( array $switches ): void {
		$this->store( array_map( 'strval', array_combine( array_keys( $switches ), array_keys( $switches ) ) ) );
		$list = array();
		foreach ( $switches as $key => $on ) {
			$list[] = array(
				'key'   => $key,
				'label' => $key,
				'stock' => $on,
			);
		}
		update_option( 'perfstatus_statuses', $list, true );
		Repository::flush_cache();
	}

	/**
	 * A managed product of 10 and a pending order of 1.
	 *
	 * @return array{\WC_Order, int}
	 */
	private function order(): array {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 10 );
		$product->save();
		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_status( 'pending' );
		$order->save();

		return array( $order, $product->get_id() );
	}

	/**
	 * The product's stock.
	 *
	 * @param int $id Product id.
	 */
	private function stock( int $id ): int {
		return (int) wc_get_product( $id )->get_stock_quantity();
	}

	/**
	 * How many notes on the order contain a text.
	 *
	 * @param int    $order_id The order.
	 * @param string $text     The text.
	 */
	private function notes( int $order_id, string $text ): int {
		$count = 0;
		foreach ( wc_get_order_notes( array( 'order_id' => $order_id ) ) as $note ) {
			if ( false !== strpos( $note->content, $text ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Entering reduces once.
	 *
	 * Fails when `Effects\Stock::register()` is not called.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_entering_reduces_once( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->with_switches( array( 'wc-on' => true ) );
		list( $order, $pid ) = $this->order();
		$id                  = $order->get_id();

		$order->update_status( 'on' );
		$this->assertSame( 9, $this->stock( $pid ) );
		$this->assertSame( 1, $this->notes( $id, 'Stock levels reduced' ) );

		$order = wc_get_order( $id );
		$order->update_status( 'on' );
		do_action( 'woocommerce_order_status_changed', $id, 'pending', 'on', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertSame( 9, $this->stock( $pid ) );
		$this->assertSame( 1, $this->notes( $id, 'Stock levels reduced' ) );
	}

	/**
	 * Coming from processing, WooCommerce already reduced stock.
	 *
	 * No mutation run for #140 fails this test, so it has no "Fails when" line yet. Replacing
	 * `wc_maybe_reduce_stock_levels` with `wc_reduce_stock_levels` leaves it passing.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_from_processing_is_not_reduced_again( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->with_switches( array( 'wc-on' => true ) );
		list( $order, $pid ) = $this->order();
		$id                  = $order->get_id();
		$order->update_status( 'processing' );
		$this->assertSame( 9, $this->stock( $pid ) );

		wc_get_order( $id )->update_status( 'on' );
		$this->assertSame( 9, $this->stock( $pid ) );
		$this->assertSame( 1, $this->notes( $id, 'Stock levels reduced' ) );
	}

	/**
	 * Leaving rules.
	 *
	 * Fails when the leave branch that calls `wc_maybe_increase_stock_levels` is removed from
	 * `Effects\Stock::on_change`. The cancelled case passes through WooCommerce's own restore, not ours (#124).
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_leaving( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->with_switches(
			array(
				'wc-on'   => true,
				'wc-on-b' => true,
				'wc-off'  => false,
			)
		);

		list( $order, $pid ) = $this->order();
		$id                  = $order->get_id();
		$order->update_status( 'on' );
		wc_get_order( $id )->update_status( 'off' );
		$this->assertSame( 10, $this->stock( $pid ) );
		$this->assertSame( 1, $this->notes( $id, 'Stock levels increased' ) );

		list( $order, $pid ) = $this->order();
		$order->update_status( 'on' );
		wc_get_order( $order->get_id() )->update_status( 'on-b' );
		$this->assertSame( 9, $this->stock( $pid ) );

		list( $order, $pid ) = $this->order();
		$id                  = $order->get_id();
		$order->update_status( 'on' );
		wc_get_order( $id )->update_status( 'cancelled' );
		$this->assertSame( 10, $this->stock( $pid ) );
		$this->assertSame( 1, $this->notes( $id, 'Stock levels increased' ) );
	}

	/**
	 * Off changes nothing.
	 *
	 * Fails when the `! empty( $entering['stock'] )` guard is removed, so a status with its switch off reduces
	 * on entry. It asserts on the off status alone: a move back to pending would let WooCommerce restore the
	 * stock and hide the reduction.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_switch_off_changes_nothing( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->with_switches( array( 'wc-off' => false ) );
		list( $order, $pid ) = $this->order();
		$order->update_status( 'off' );
		$this->assertSame( 10, $this->stock( $pid ) );
	}

	/**
	 * Turning the switch on later leaves orders already there alone.
	 *
	 * Fails when the guard above is removed (an off status then reduces on entry), or when `register()` is
	 * not called.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_turning_on_keeps_existing_orders( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->with_switches( array( 'wc-late' => false ) );
		list( $order, $pid ) = $this->order();
		$id                  = $order->get_id();
		$order->update_status( 'late' );
		$this->with_switches( array( 'wc-late' => true ) );
		$this->assertSame( 10, $this->stock( $pid ) );

		wc_get_order( $id )->update_status( 'pending' );
		wc_get_order( $id )->update_status( 'late' );
		$this->assertSame( 9, $this->stock( $pid ) );
	}
}
