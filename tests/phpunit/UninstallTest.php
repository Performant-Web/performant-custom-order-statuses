<?php
/**
 * Uninstall removes our options and actions unless "keep" is ticked, and never touches orders (SPEC §14, §9 data, §11).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Lifecycle\Uninstall;

/**
 * Lifecycle\Uninstall on one site and on a network.
 */
class UninstallTest extends StatusTestCase {

	private const EMAIL_OPTION = 'woocommerce_perfstatus_customer_status_in-production_settings';
	private const CORE_EMAIL   = 'woocommerce_processing_order_settings';

	public function tear_down(): void {
		as_unschedule_all_actions( '', array(), Mover::GROUP );
		delete_option( 'perfstatus_keep_data' );
		delete_option( 'perfstatus_db_version' );
		delete_option( self::EMAIL_OPTION );
		delete_option( self::CORE_EMAIL );
		parent::tear_down();
	}

	/**
	 * Store what the plugin stores on the current site.
	 *
	 * @param bool $keep Whether "keep" is ticked.
	 */
	private function seed( bool $keep ): void {
		$this->store(
			array(
				'wc-in-production'  => 'In production',
				'wc-awaiting-parts' => 'Awaiting parts',
			)
		);
		update_option( 'perfstatus_db_version', PERFSTATUS_VERSION );
		update_option( self::EMAIL_OPTION, array( 'enabled' => 'yes' ) );
		if ( $keep ) {
			update_option( 'perfstatus_keep_data', '1' );
		}
	}

	/**
	 * Our option names left on the current site.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		wp_cache_flush();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The test must see every row, not a cached value.
		return $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'perfstatus_' ) . '%',
				$wpdb->esc_like( 'woocommerce_perfstatus_' ) . '%'
			)
		);
	}

	/**
	 * The ids of our pending actions.
	 *
	 * @return int[]
	 */
	private function pending(): array {
		return as_get_scheduled_actions(
			array(
				'group'    => Mover::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
			),
			'ids'
		);
	}

	/**
	 * Without "keep": every option goes, the action is cancelled, the order keeps its status and note.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_removes_everything_but_orders( bool $hpos ): void {
		$this->use_storage( $hpos );
		$this->seed( false );
		update_option( self::CORE_EMAIL, array( 'enabled' => 'no' ) );
		as_enqueue_async_action( Mover::HOOK, array( 'wc-in-production', 'wc-processing' ), Mover::GROUP );
		$order = wc_create_order();
		$order->set_status( 'wc-in-production' );
		$order->save();
		$note = $order->add_order_note( 'Kept after uninstall.' );

		Uninstall::run();

		$this->assertSame( array(), $this->our_options() );
		$this->assertSame( array(), $this->pending() );
		$this->assertSame( 'in-production', wc_get_order( $order->get_id() )->get_status() );
		$this->assertNotNull( wc_get_order_note( $note ) );
		$this->assertSame( array( 'enabled' => 'no' ), get_option( self::CORE_EMAIL ) );
	}

	/**
	 * Nothing of ours is left in Action Scheduler's tables, finished or pending, keep or not (QUALITY §3.1).
	 */
	public function test_removes_our_actions_logs_and_group_from_action_scheduler(): void {
		global $wpdb;
		$this->seed( true );
		$pending  = as_enqueue_async_action( Mover::HOOK, array( 'wc-in-production', 'wc-processing' ), Mover::GROUP );
		$finished = as_enqueue_async_action( Mover::HOOK, array( 'wc-awaiting-parts', 'wc-processing' ), Mover::GROUP );
		\ActionScheduler::store()->mark_complete( (string) $finished );
		$other = as_enqueue_async_action( 'other_plugin_hook', array(), 'other-plugin' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The test must see every row.
		$other_logs = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_logs WHERE action_id = %d", $other ) );
		$this->assertGreaterThan( 0, $other_logs, 'The other plugin\'s action should have a log row to keep.' );

		Uninstall::run();

		$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT slug FROM {$wpdb->prefix}actionscheduler_groups WHERE slug = %s", Mover::GROUP ) ) );
		$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = %s", Mover::HOOK ) ) );
		$this->assertSame( array(), $wpdb->get_col( $wpdb->prepare( "SELECT log_id FROM {$wpdb->prefix}actionscheduler_logs WHERE action_id IN ( %d, %d )", $pending, $finished ) ) );
		$this->assertSame( $other_logs, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_logs WHERE action_id = %d", $other ) ) );
		$this->assertSame( array( 'other-plugin' ), $wpdb->get_col( $wpdb->prepare( "SELECT slug FROM {$wpdb->prefix}actionscheduler_groups WHERE slug = %s", 'other-plugin' ) ) );
		// phpcs:enable
		$this->assertSame( 'pending', \ActionScheduler::store()->get_status( (string) $other ) );
		as_unschedule_all_actions( '', array(), 'other-plugin' );
	}

	/**
	 * With "keep": the list and the email settings stay; "keep" and the version go.
	 */
	public function test_keep_data_leaves_statuses_and_email_settings(): void {
		$this->seed( true );

		Uninstall::run();

		wp_cache_flush();
		$this->assertCount( 2, get_option( 'perfstatus_statuses' ) );
		$this->assertSame( array( 'enabled' => 'yes' ), get_option( self::EMAIL_OPTION ) );
		$this->assertFalse( get_option( 'perfstatus_keep_data' ) );
		$this->assertFalse( get_option( 'perfstatus_db_version' ) );
	}

	/**
	 * On a network each site is cleaned by its own "keep".
	 */
	public function test_each_site_follows_its_own_keep(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$second = self::factory()->blog->create();
		$third  = self::factory()->blog->create();
		$sites  = array(
			get_current_blog_id() => false,
			$second               => true,
			$third                => false,
		);
		foreach ( $sites as $id => $keep ) {
			switch_to_blog( $id );
			$this->seed( $keep );
			restore_current_blog();
		}

		Uninstall::run();

		foreach ( $sites as $id => $keep ) {
			switch_to_blog( $id );
			$expected = $keep ? array( 'perfstatus_statuses', self::EMAIL_OPTION ) : array();
			$left     = $this->our_options();
			sort( $left );
			$this->assertSame( $expected, $left, "Site $id" );
			restore_current_blog();
		}
	}
}
