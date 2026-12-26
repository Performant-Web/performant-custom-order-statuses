<?php
/**
 * Status\Registrar: statuses reach WooCommerce on both storage engines (SPEC §9, F2).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

/**
 * Covers the status list, order updates, queries and REST.
 */
class RegistrarTest extends StatusTestCase {

	/**
	 * Status list, order update and query on each storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_status_is_listed_after_core_and_orders_can_use_it( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );

		$statuses = wc_get_order_statuses();
		$this->assertSame( 'wc-in-production', array_key_last( $statuses ) );
		$this->assertSame( 'In production', $statuses['wc-in-production'] );

		$order = wc_create_order();
		$order->update_status( 'in-production' );

		$this->assertSame( 'in-production', wc_get_order( $order->get_id() )->get_status() );
		$found = wc_get_orders(
			array(
				'status' => 'wc-in-production',
				'return' => 'ids',
			)
		);
		$this->assertSame( array( $order->get_id() ), $found );

		if ( ! $hpos ) {
			$object = get_post_status_object( 'wc-in-production' );
			$this->assertNotNull( $object );
			$this->assertTrue( $object->show_in_admin_status_list );
		}
	}

	/**
	 * Status list, order update and query on each storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_rest_can_create_an_order_with_the_status( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user    = get_user_by( 'id', $user_id );
		foreach ( array( 'manage_woocommerce', 'edit_shop_orders', 'edit_others_shop_orders', 'publish_shop_orders', 'read_shop_orders', 'read_private_shop_orders', 'delete_shop_orders' ) as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $user_id );

		$request = new \WP_REST_Request( 'POST', '/wc/v3/orders' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'status' => 'in-production' ) ) );
		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$id = $response->get_data()['id'];
		$this->assertSame( 'in-production', wc_get_order( $id )->get_status() );
	}
}
