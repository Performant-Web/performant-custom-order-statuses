<?php
/**
 * Status\Repository: the list of custom statuses in one autoloaded option (SPEC §9, §6).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Covers reads, writes, key protection and the stored option's autoload flag.
 */
class RepositoryTest extends WP_UnitTestCase {

	private const OPTION = 'perfstatus_statuses';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		Repository::flush_cache();
	}

	public function tear_down() {
		delete_option( self::OPTION );
		Repository::flush_cache();
		remove_all_filters( 'perfstatus_statuses' );
		parent::tear_down();
	}

	private function status( string $key, string $label = 'Label' ): array {
		return array(
			'key'     => $key,
			'label'   => $label,
			'colour'  => '#ff8800',
			'email'   => false,
			'subject' => '',
			'heading' => '',
		);
	}

	public function test_add_then_all_returns_both_in_creation_order_keyed_by_key() {
		$repo = new Repository();
		$this->assertTrue( $repo->add( $this->status( 'wc-in-production', 'In production' ) ) );
		$this->assertTrue( $repo->add( $this->status( 'wc-packed', 'Packed' ) ) );

		$all = $repo->all();
		$this->assertSame( array( 'wc-in-production', 'wc-packed' ), array_keys( $all ) );
		$this->assertSame( 'In production', $all['wc-in-production']['label'] );
		$this->assertSame( 'Packed', $all['wc-packed']['label'] );
	}

	public function test_add_refuses_a_key_already_stored_and_changes_nothing() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed', 'Packed' ) );
		$before = get_option( self::OPTION );

		$this->assertFalse( $repo->add( $this->status( 'wc-packed', 'Other' ) ) );
		$this->assertSame( $before, get_option( self::OPTION ) );
		$this->assertSame( 'Packed', $repo->get( 'wc-packed' )['label'] );
	}

	public function test_update_changes_the_label_and_never_the_key() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-in-production', 'In production' ) );

		$this->assertTrue(
			$repo->update(
				'wc-in-production',
				array(
					'label' => 'Being made',
					'key'   => 'wc-other',
				)
			)
		);

		$this->assertSame( 'Being made', $repo->get( 'wc-in-production' )['label'] );
		$this->assertSame( 'wc-in-production', $repo->get( 'wc-in-production' )['key'] );
		$this->assertNull( $repo->get( 'wc-other' ) );
	}

	public function test_an_entry_stored_before_the_switches_reads_them_off() {
		$stored = array(
			array(
				'key'    => 'wc-old',
				'label'  => 'Old',
				'colour' => '#ff8800',
			),
		);
		update_option( self::OPTION, $stored, true );
		Repository::flush_cache();
		$entry = ( new Repository() )->get( 'wc-old' );

		$this->assertFalse( $entry['paid'] );
		$this->assertFalse( $entry['stock'] );
		$this->assertSame( '', $entry['reports'] );
	}

	public function test_update_stores_the_switches_and_keeps_the_key() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed' ) );
		$fields = array(
			'paid'    => true,
			'stock'   => true,
			'reports' => 'excluded',
		);
		$repo->update( 'wc-packed', $fields );
		$entry = $repo->get( 'wc-packed' );

		$this->assertTrue( $entry['paid'] );
		$this->assertTrue( $entry['stock'] );
		$this->assertSame( 'excluded', $entry['reports'] );
		$this->assertSame( 'wc-packed', $entry['key'] );
	}

	public function test_delete_removes_only_that_entry() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed' ) );
		$repo->add( $this->status( 'wc-shipped' ) );

		$this->assertTrue( $repo->delete( 'wc-packed' ) );
		$this->assertSame( array( 'wc-shipped' ), $repo->keys() );
	}

	public function test_option_is_autoloaded() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed' ) );

		$this->assertContains( $this->autoload_flag(), array( 'on', 'yes' ) );
	}

	public function test_create_adds_an_empty_autoloaded_list_once() {
		Repository::create();

		$this->assertSame( array(), get_option( self::OPTION ) );
		$this->assertContains( $this->autoload_flag(), array( 'on', 'yes' ) );

		( new Repository() )->add( $this->status( 'wc-packed' ) );
		Repository::create();

		$this->assertSame( array( 'wc-packed' ), ( new Repository() )->keys() );
	}

	/**
	 * The stored autoload flag of the option.
	 */
	private function autoload_flag(): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No API exposes the autoload flag; this is the only way to read it.
		return $wpdb->get_var(
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION )
		);
	}

	public function test_missing_or_garbage_option_reads_as_empty_and_is_not_rewritten() {
		$repo = new Repository();

		$this->assertSame( array(), $repo->all() );

		update_option( self::OPTION, 'garbage', false );
		Repository::flush_cache();
		$this->assertSame( array(), $repo->all() );
		$this->assertSame( 'garbage', get_option( self::OPTION ) );
	}

	public function test_malformed_entries_are_dropped_on_read_and_the_option_is_unchanged() {
		$good      = $this->status( 'wc-packed' );
		$no_key    = array( 'label' => 'No key' );
		$no_prefix = $this->status( 'packed' );
		$too_long  = $this->status( 'wc-' . str_repeat( 'a', 22 ) ); // 25 characters.

		$stored = array( $no_key, $good, $no_prefix, $too_long );
		update_option( self::OPTION, $stored, false );
		Repository::flush_cache();

		$repo = new Repository();
		$this->assertSame( array( 'wc-packed' ), array_keys( $repo->all() ) );
		$this->assertSame( $stored, get_option( self::OPTION ) );
	}

	public function test_two_reads_in_one_request_run_at_most_one_query() {
		update_option( self::OPTION, array( $this->status( 'wc-packed' ) ), false );
		Repository::flush_cache();

		global $wpdb;
		$repo   = new Repository();
		$before = $wpdb->num_queries;
		$repo->all();
		$repo->all();

		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_a_write_makes_the_next_read_see_the_new_value() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed', 'Packed' ) );
		$this->assertSame( 'Packed', $repo->get( 'wc-packed' )['label'] );

		$repo->update( 'wc-packed', array( 'label' => 'Boxed' ) );
		$this->assertSame( 'Boxed', $repo->get( 'wc-packed' )['label'] );
	}

	public function test_the_statuses_filter_sees_and_can_change_the_list() {
		$repo = new Repository();
		$repo->add( $this->status( 'wc-packed', 'Packed' ) );

		add_filter(
			'perfstatus_statuses',
			static function ( $statuses ) {
				$statuses['wc-packed']['label'] = 'Filtered';
				return $statuses;
			}
		);

		$this->assertSame( 'Filtered', $repo->all()['wc-packed']['label'] );
	}
}
