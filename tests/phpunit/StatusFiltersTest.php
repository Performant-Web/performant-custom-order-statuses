<?php
/**
 * Filter links and counts for custom statuses on both orders lists (SPEC §8 F2, §10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;
use Performant\OrderStatuses\Status\Registrar;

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
	 * The ids the orders list shows when filtered by a status, from the list table's own query as the screen runs it.
	 *
	 * @param bool   $hpos   True for the HPOS list table.
	 * @param string $status The status key the list is filtered by.
	 * @return int[] Sorted ascending.
	 */
	private function listed_ids( bool $hpos, string $status ): array {
		$request = $hpos ? array( 'status' => $status ) : array(
			'post_type'   => 'shop_order',
			'post_status' => $status,
		);

		// The list reads the request as the screen does: the same parameters the orders list URL carries.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$get_before     = $_GET;
		$request_before = $_REQUEST;
		$_GET           = array_merge( $_GET, $request );
		$_REQUEST       = array_merge( $_REQUEST, $request );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		try {
			if ( $hpos ) {
				$table    = new ListTable();
				$property = new \ReflectionProperty( $table, 'order_type' );
				$property->setValue( $table, 'shop_order' );
				$table->prepare_items();
				$ids = array_map(
					static fn( $order ) => $order->get_id(),
					$table->items
				);
			} else {
				require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
				set_current_screen( 'edit-shop_order' );
				$table = new \WP_Posts_List_Table( array( 'screen' => 'edit-shop_order' ) );
				$table->prepare_items();
				// The classic rows come from the main query, which prepare_items() runs; $table->items stays empty.
				$ids = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
			}
		} finally {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$_GET     = $get_before;
			$_REQUEST = $request_before;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		$ids = array_map( 'intval', $ids );
		sort( $ids );

		return $ids;
	}

	/**
	 * Take this plugin's status filters off WooCommerce's hooks, and the status out of the post status list, as if
	 * the plugin were not loaded.
	 *
	 * @param string $status The custom status key.
	 */
	private function unhook_our_filters( string $status ): void {
		foreach ( array( 'wc_order_statuses', 'woocommerce_register_shop_order_post_statuses' ) as $hook ) {
			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && ( $callback['function'][0] ?? null ) instanceof Registrar ) {
						remove_filter( $hook, $callback['function'], $priority );
					}
				}
			}
		}

		unset( $GLOBALS['wp_post_statuses'][ $status ] );
		\WC_Post_Types::register_post_status();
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
	 * Filtering the list by the custom status shows exactly its orders.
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
		// The classic list shows only what the user may read, so the screen's user is an administrator.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		sort( $in_production );
		$this->assertSame( $in_production, $this->listed_ids( $hpos, 'wc-in-production' ) );
	}

	/**
	 * Without this plugin's hooks the custom status has no link, so the link test above fails for the reason it names.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_without_our_hooks_the_custom_status_has_no_link( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( array( 'wc-in-production', 'wc-processing' ) );

		$this->unhook_our_filters( 'wc-in-production' );

		$this->assertArrayNotHasKey( 'wc-in-production', $this->views( $hpos ) );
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
	 * The baseline is the same list with no custom statuses stored, the stricter of the two comparisons. Only
	 * get_views() is measured, not rendering the list.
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
