<?php
/**
 * Status\KeyMaker: a unique key of at most 20 characters (SPEC §8 F1, P4).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Performant\OrderStatuses\Status\KeyMaker;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Covers the slug rule, the length limit, uniqueness, the fallback and no writes.
 */
class KeysTest extends WP_UnitTestCase {

	private const OPTION = 'perfstatus_statuses';

	/**
	 * Tables this test created, dropped again in tear_down().
	 *
	 * @var array<string>
	 */
	private array $created_tables = array();

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		Repository::flush_cache();
		$this->created_tables = array();
	}

	public function tear_down() {
		global $wpdb;
		foreach ( $this->created_tables as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `$table`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- names come from WooCommerce's schema; identifiers cannot be prepared.
		}
		delete_option( self::OPTION );
		Repository::flush_cache();
		parent::tear_down();
	}

	private function make( string $label ): string {
		$key = ( new KeyMaker() )->make( $label );
		$this->assertLessThanOrEqual( 20, strlen( $key ) );
		return $key;
	}

	private function store( string $key ): void {
		( new Repository() )->add(
			array(
				'key'   => $key,
				'label' => 'x',
			)
		);
	}

	public function test_simple_and_accented_labels(): void {
		$this->assertSame( 'wc-in-production', $this->make( 'In production' ) );
		$this->assertSame( 'wc-ready-to-ship-caf', $this->make( 'Ready to ship – Café' ) );
	}

	public function test_long_labels_are_cut_without_trailing_dash(): void {
		$this->assertSame( 'wc-waiting-for-the-s', $this->make( 'Waiting for the supplier to confirm' ) );
		$this->assertSame( 'wc-ready-to-ship-now', $this->make( 'Ready to ship now' ) );
		$this->assertSame( 'wc-ready-to-ship-it', $this->make( 'Ready to ship it now' ) );
	}

	public function test_our_own_key_gets_a_number(): void {
		$this->store( 'wc-in-production' );
		$this->assertSame( 'wc-in-production-2', $this->make( 'In production' ) );
	}

	public function test_a_full_length_slug_is_cut_to_fit_the_suffix(): void {
		$this->store( 'wc-ready-to-ship-now' );
		$this->assertSame( 'wc-ready-to-ship-n-2', $this->make( 'Ready to ship now' ) );
	}

	public function test_woocommerce_and_other_plugin_statuses_are_taken(): void {
		register_post_status( 'wc-processing', array( 'label' => 'Processing' ) );
		$this->assertSame( 'wc-processing-2', $this->make( 'Processing' ) );

		register_post_status( 'wc-at-the-dock', array( 'label' => 'Dock' ) );
		$this->assertSame( 'wc-at-the-dock-2', $this->make( 'At the dock' ) );
	}

	public function test_labels_with_no_latin_characters_use_the_fallback(): void {
		$this->assertSame( 'wc-status', $this->make( '   ' ) );
		$this->assertSame( 'wc-status', $this->make( '!!!' ) );
		$this->assertSame( 'wc-status', $this->make( 'Привет' ) );

		$this->store( 'wc-status' );
		$this->assertSame( 'wc-status-2', $this->make( '生产中' ) );
	}

	public function test_database_columns_hold_20_characters(): void {
		global $wpdb;
		$this->assertGreaterThanOrEqual( 20, $this->column_length( $wpdb->posts, 'post_status' ) );

		$this->ensure_order_tables();
		$orders = $wpdb->prefix . 'wc_orders';
		$this->assertTrue( $this->table_exists( $orders ), "$orders must exist for this check" );
		$this->assertGreaterThanOrEqual( 20, $this->column_length( $orders, 'status' ) );
	}

	/**
	 * Creates WooCommerce's order tables through WooCommerce's own schema when the test database lacks them.
	 * The tables are recorded so tear_down() drops only what this test created.
	 */
	private function ensure_order_tables(): void {
		$this->assertTrue( class_exists( OrdersTableDataStore::class ), 'WooCommerce must be loaded for this test' );
		$schema = wc_get_container()->get( OrdersTableDataStore::class )->get_database_schema();

		preg_match_all( '/CREATE TABLE (\S+) \(/', $schema, $found );
		$missing = array_values( array_filter( $found[1], fn( $table ) => ! $this->table_exists( $table ) ) );
		if ( array() === $missing ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $schema );
		$this->created_tables = $missing;
	}

	/**
	 * Probes the table rather than listing it: the test suite makes the tables it creates TEMPORARY,
	 * and SHOW TABLES does not list those.
	 *
	 * @param string $table The table name, prefix included.
	 * @return bool
	 */
	private function table_exists( string $table ): bool {
		global $wpdb;
		$quiet  = $wpdb->suppress_errors( true );
		$exists = false !== $wpdb->query( "SELECT 1 FROM `$table` LIMIT 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the name comes from WooCommerce's schema; identifiers cannot be prepared.
		$wpdb->suppress_errors( $quiet );
		return $exists;
	}

	private function column_length( string $table, string $column ): int {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `$table` LIKE %s", $column ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return (int) preg_replace( '/\D/', '', (string) $row['Type'] );
	}

	public function test_make_runs_no_write_query(): void {
		$writes = 0;
		$count  = function ( $sql ) use ( &$writes ) {
			if ( preg_match( '/^\s*(INSERT|UPDATE)\b/i', $sql ) ) {
				++$writes;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$this->make( 'In production' );
		remove_filter( 'query', $count );

		$this->assertSame( 0, $writes );
	}
}
