<?php
/**
 * SPEC §12 no-side-effects (F9): a custom status changes no stock, payment or report.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

/**
 * Moves an order to a custom status and checks nothing else moved.
 */
class NoSideEffectsTest extends StatusTestCase {

	/**
	 * The lists WooCommerce uses to decide paid, pending and reports.
	 *
	 * @return array<string, mixed>
	 */
	private function lists(): array {
		return array(
			'paid'    => wc_get_is_paid_statuses(),
			'pending' => wc_get_is_pending_statuses(),
			'reports' => apply_filters( 'woocommerce_reports_order_statuses', array( 'completed', 'processing', 'on-hold' ) ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
		);
	}

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_stock_paid_state_and_lists_are_unchanged( bool $hpos ) {
		$this->use_storage( $hpos );
		$without = $this->lists();
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->assertSame( $without, $this->lists() );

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

		$order->update_status( 'in-production' );

		$order = wc_get_order( $order->get_id() );
		$this->assertSame( 'in-production', $order->get_status() );
		$this->assertSame( 10, wc_get_product( $product->get_id() )->get_stock_quantity() );
		$this->assertFalse( $order->is_paid() );
		$this->assertNull( $order->get_date_paid() );
	}
}
