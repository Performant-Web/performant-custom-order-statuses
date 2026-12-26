<?php
/**
 * SPEC §12 virtual-order (P3): a virtual-only order can take a custom status.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

/**
 * A virtual product order moves from processing to a custom status.
 */
class VirtualOrderTest extends StatusTestCase {

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_virtual_only_order_moves_to_the_custom_status( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );

		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();
		$product->set_virtual( true );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_status( 'processing' );
		$order->save();

		$order->update_status( 'in-production' );

		$this->assertSame( 'in-production', wc_get_order( $order->get_id() )->get_status() );
	}
}
