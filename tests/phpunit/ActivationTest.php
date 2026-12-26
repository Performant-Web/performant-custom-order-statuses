<?php
/**
 * Activation and new-site set-up: the plugin's options exist on every site of a network (SPEC §10, §11, §14).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Plugin;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Covers activation on one site and on a whole network, and sites created afterwards.
 */
class ActivationTest extends WP_UnitTestCase {

	private const OPTION  = 'perfstatus_statuses';
	private const VERSION = 'perfstatus_db_version';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		delete_option( self::VERSION );
		Repository::flush_cache();
	}

	public function tear_down() {
		remove_action( 'wp_initialize_site', array( Repository::class, 'create_for_new_site' ), 20 );
		if ( is_multisite() ) {
			delete_site_option( 'active_sitewide_plugins' );
		}
		delete_option( self::OPTION );
		delete_option( self::VERSION );
		Repository::flush_cache();
		parent::tear_down();
	}

	/**
	 * The stored autoload flag of an option on the current site.
	 *
	 * @param string $name The option name.
	 */
	private function autoload_flag( string $name ): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No API exposes the autoload flag; this is the only way to read it.
		return $wpdb->get_var(
			$wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name )
		);
	}

	public function test_activate_on_one_site_creates_both_options() {
		Repository::activate( false );

		$this->assertSame( array(), get_option( self::OPTION ) );
		$this->assertSame( PERFSTATUS_VERSION, get_option( self::VERSION ) );
		$this->assertContains( $this->autoload_flag( self::OPTION ), array( 'on', 'yes' ) );
		$this->assertContains( $this->autoload_flag( self::VERSION ), array( 'off', 'no' ) );
	}

	public function test_activate_again_changes_nothing() {
		Repository::activate( false );
		( new Repository() )->add(
			array(
				'key'   => 'wc-packed',
				'label' => 'Packed',
			)
		);
		$before = get_option( self::OPTION );

		Repository::activate( false );

		$this->assertSame( $before, get_option( self::OPTION ) );
		$this->assertSame( PERFSTATUS_VERSION, get_option( self::VERSION ) );
	}

	public function test_network_activation_creates_both_options_on_every_site_and_keeps_stored_statuses() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$second = self::factory()->blog->create();
		$third  = self::factory()->blog->create();
		// A site that already has a status keeps it.
		switch_to_blog( $second );
		update_option(
			self::OPTION,
			array(
				array(
					'key'   => 'wc-packed',
					'label' => 'Packed',
				),
			)
		);
		restore_current_blog();

		Repository::activate( true );

		foreach ( array( get_main_site_id(), $second, $third ) as $blog_id ) {
			switch_to_blog( $blog_id );
			$statuses = get_option( self::OPTION );
			$version  = get_option( self::VERSION );
			restore_current_blog();
			$this->assertSame( PERFSTATUS_VERSION, $version, "Site {$blog_id} has no version option." );
			$this->assertIsArray( $statuses, "Site {$blog_id} has no statuses option." );
		}

		switch_to_blog( $second );
		$this->assertSame(
			array(
				array(
					'key'   => 'wc-packed',
					'label' => 'Packed',
				),
			),
			get_option( self::OPTION )
		);
		restore_current_blog();
	}

	public function test_site_created_on_a_network_active_plugin_gets_both_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFSTATUS_FILE ) => time() ) );
		Plugin::hook_new_sites();

		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$statuses = get_option( self::OPTION );
		$version  = get_option( self::VERSION );
		restore_current_blog();
		$this->assertSame( array(), $statuses );
		$this->assertSame( PERFSTATUS_VERSION, $version );
	}

	public function test_site_created_when_plugin_is_not_network_active_gets_no_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		delete_site_option( 'active_sitewide_plugins' );
		Plugin::hook_new_sites();

		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertFalse( get_option( self::OPTION ) );
		$this->assertFalse( get_option( self::VERSION ) );
		restore_current_blog();
	}

	public function test_new_site_reads_its_statuses_option_without_a_query() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFSTATUS_FILE ) => time() ) );
		Plugin::hook_new_sites();
		$site_id = self::factory()->blog->create();

		global $wpdb;
		switch_to_blog( $site_id );
		wp_load_alloptions( true );
		$before = $wpdb->num_queries;
		$value  = get_option( self::OPTION );
		restore_current_blog();

		$this->assertSame( array(), $value );
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
