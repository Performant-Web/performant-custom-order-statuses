<?php
/**
 * Filter links and counts for custom statuses on both orders lists (SPEC §8 F2, §10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;

/**
 * Covers the status links above the orders list, HPOS and classic, and filtering by them.
 */
class StatusFiltersTest extends StatusTestCase {

	/**
	 * The filter links the orders list shows for the current storage, key => link HTML.
	 *
	 * @param bool $hpos True for the HPOS list table.
	 * @return array<string, string>
	 */
	private function views( bool $hpos ): array {
		if ( $hpos ) {
			$table    = new ListTable();
			$property = new \ReflectionProperty( $table, 'order_type' );
			$property->setValue( $table, 'shop_order' );

			return $table->get_views();
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		set_current_screen( 'edit-shop_order' );

		// prepare_items() sets this global from the user's statuses; get_views() reads it.
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Set as prepare_items() would.
		global $avail_post_stati;
		$avail_post_stati = array_keys( get_post_stati( array( 'show_in_admin_status_list' => true ) ) );
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		return ( new \WP_Posts_List_Table( array( 'screen' => 'edit-shop_order' ) ) )->get_views();
	}

	/**
	 * Create orders, one per status key, and return their ids.
	 *
	 * @param string[] $statuses The status keys, one order each.
	 * @return int[]
	 */
	private function create_orders( array $statuses ): array {
		$ids = array();
		foreach ( $statuses as $status ) {
			$order = wc_create_order();
			$order->set_status( $status );
			$order->save();
			$ids[] = $order->get_id();
		}

		return $ids;
	}

	/**
	 * The custom status gets a link with its count, after WooCommerce's own links.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_custom_status_has_a_link_with_its_count_after_woocommerce_links( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( array( 'wc-in-production', 'wc-in-production', 'wc-in-production', 'wc-processing' ) );

		$views = $this->views( $hpos );

		$this->assertArrayHasKey( 'wc-in-production', $views );
		$this->assertSame( 'In production (3)', trim( wp_strip_all_tags( $views['wc-in-production'] ) ) );
		$this->assertGreaterThan(
			array_search( 'wc-processing', array_keys( $views ), true ),
			array_search( 'wc-in-production', array_keys( $views ), true ),
			'The custom link comes after WooCommerce\'s own.'
		);
	}

	/**
	 * Filtering by the custom status lists exactly its orders.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_filtering_by_the_custom_status_lists_its_orders( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$in_production = $this->create_orders( array( 'wc-in-production', 'wc-in-production', 'wc-in-production' ) );
		$this->create_orders( array( 'wc-processing' ) );

		$listed = wc_get_orders(
			array(
				'status' => 'wc-in-production',
				'limit'  => -1,
				'return' => 'ids',
			)
		);

		sort( $listed );
		sort( $in_production );
		$this->assertSame( $in_production, $listed );
	}

	/**
	 * A stored status with no orders has no link.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_status_with_no_orders_has_no_link( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( array( 'wc-processing' ) );

		$this->assertArrayNotHasKey( 'wc-in-production', $this->views( $hpos ) );
	}

	/**
	 * Fifty orders, ten of them in five custom statuses, add at most two queries to the list's links (SPEC §10).
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_fifty_orders_with_five_custom_statuses_add_at_most_two_queries( bool $hpos ) {
		global $wpdb;
		$this->use_storage( $hpos );
		$this->create_orders( array_fill( 0, 40, 'wc-processing' ) );

		$measure = function () use ( $wpdb, $hpos ) {
			wp_cache_flush();
			$before = $wpdb->num_queries;
			$this->views( $hpos );

			return $wpdb->num_queries - $before;
		};

		$baseline = $measure();

		$keys = array( 'wc-in-production', 'wc-packed', 'wc-shipped', 'wc-returned', 'wc-awaiting' );
		$this->store( array_combine( $keys, array( 'In production', 'Packed', 'Shipped', 'Returned', 'Awaiting' ) ) );
		$this->create_orders( array_merge( $keys, $keys ) );

		$this->assertLessThanOrEqual( 2, $measure() - $baseline );
	}
}
