<?php
/**
 * The test database has WooCommerce's HPOS tables as real tables, before any test runs (#149).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use WP_UnitTestCase;

/**
 * Tables first created inside a test are TEMPORARY (the WordPress test suite rewrites CREATE TABLE),
 * and MySQL cannot open a temporary table twice in one query: WooCommerce's order read joins
 * wc_order_addresses twice, so every HPOS test fails on MySQL with "Can't reopen table". MariaDB allows it.
 */
class OrderTablesTest extends WP_UnitTestCase {

	public function test_hpos_tables_exist_before_the_first_test(): void {
		global $wpdb;
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}

		$tables = wc_get_container()->get( OrdersTableDataStore::class )->get_all_table_names();
		// information_schema lists permanent tables only, on MySQL and MariaDB alike.
		$placeholders = implode( ', ', array_fill( 0, count( $tables ), '%s' ) );
		$permanent    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a schema check in a test.
			$wpdb->prepare(
				"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ( $placeholders )", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one %s per table.
				$tables
			)
		);

		sort( $tables );
		sort( $permanent );
		$this->assertSame( $tables, $permanent );
	}
}
