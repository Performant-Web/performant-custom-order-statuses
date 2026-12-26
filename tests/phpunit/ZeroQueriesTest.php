<?php
/**
 * SPEC §12 zero-queries (Must never 10): stored statuses add no query to a front-end page.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\Registrar;
use Performant\OrderStatuses\Status\Repository;

/**
 * Counts queries on a plain page request with and without the plugin's hooks.
 */
class ZeroQueriesTest extends StatusTestCase {

	/**
	 * Queries run by a fresh init and the home page.
	 */
	private function queries_for_home(): int {
		global $wpdb;
		Repository::flush_cache();
		wp_cache_flush();

		$before = $wpdb->num_queries;
		\WC_Post_Types::register_post_status();
		$this->go_to( home_url() );

		return $wpdb->num_queries - $before;
	}

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * The warm-up call absorbs one-off work an earlier test left cold (rewrite rules, page lookups), which a real request has already done.
	 * queries_for_home() flushes the object and Repository caches, so both measured runs start cold for anything cached.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_a_front_end_request_runs_no_extra_query( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-packed'        => 'Packed',
				'wc-shipped'       => 'Shipped',
			)
		);
		remove_all_filters( 'wc_order_statuses' );
		remove_all_filters( 'woocommerce_register_shop_order_post_statuses' );
		// Warm one-off work (rewrite rules, page lookups) that an earlier test may have left cold, so both counts compare like with like.
		$this->queries_for_home();
		$with_hooks_removed = $this->queries_for_home();

		( new Registrar() )->register();
		$with_plugin = $this->queries_for_home();

		$this->assertSame( $with_hooks_removed, $with_plugin );
	}

	/**
	 * Runs once on HPOS and once on classic storage.
	 *
	 * The option that activation creates (an empty list) must be autoloaded too, or every front-end request pays a query for it.
	 * The warm-up call absorbs one-off work an earlier test left cold, as in the test above; queries_for_home() flushes the caches before each measured run.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_an_activation_created_option_adds_no_query( bool $hpos ) {
		$this->use_storage( $hpos );
		delete_option( 'perfstatus_statuses' );
		Repository::create();

		remove_all_filters( 'wc_order_statuses' );
		remove_all_filters( 'woocommerce_register_shop_order_post_statuses' );
		$this->queries_for_home();
		$with_hooks_removed = $this->queries_for_home();

		( new Registrar() )->register();
		$with_plugin = $this->queries_for_home();

		$this->assertSame( $with_hooks_removed, $with_plugin );
	}

	/**
	 * Self-check: with the warm-up in place, the comparison above sees one extra query.
	 *
	 * A cold get_option() of a missing option runs one query after the cache flush, so the measured count must exceed the baseline.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_the_comparison_catches_one_extra_query( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-packed'        => 'Packed',
				'wc-shipped'       => 'Shipped',
			)
		);
		remove_all_filters( 'wc_order_statuses' );
		remove_all_filters( 'woocommerce_register_shop_order_post_statuses' );
		$this->queries_for_home();
		$baseline = $this->queries_for_home();

		// register_post_status() applies this hook; wc_order_statuses is not run by the measured call.
		add_filter(
			'woocommerce_register_shop_order_post_statuses',
			function ( $statuses ) {
				get_option( 'perfstatus_probe_missing' );
				return $statuses;
			}
		);
		$with_probe = $this->queries_for_home();
		remove_all_filters( 'woocommerce_register_shop_order_post_statuses' );

		$this->assertGreaterThan( $baseline, $with_probe );
	}
}
