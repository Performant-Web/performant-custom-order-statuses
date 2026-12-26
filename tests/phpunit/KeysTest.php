<?php
/**
 * Status\KeyMaker: a unique key of at most 20 characters (SPEC §8 F1, P4).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\KeyMaker;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Covers the slug rule, the length limit, uniqueness, the fallback and no writes.
 */
class KeysTest extends WP_UnitTestCase {

	private const OPTION = 'perfstatus_statuses';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		Repository::flush_cache();
	}

	public function tear_down() {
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

		$orders = $wpdb->prefix . 'wc_orders';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertGreaterThanOrEqual( 20, $this->column_length( $orders, 'status' ) );
		}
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
