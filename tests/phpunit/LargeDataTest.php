<?php
/**
 * Large data: a delete move over 10,000 orders and the orders list with 100 statuses (SPEC §10, §12).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Bulk\Actions;
use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Display\ListColours;
use Performant\OrderStatuses\Status\Registrar;
use Performant\OrderStatuses\Status\Repository;

/**
 * Seeds rows with multi-row SQL, so 10,000 orders cost a few queries, not 10,000 order objects.
 */
class LargeDataTest extends StatusTestCase {

	private const CHUNK = 1000;

	public function set_up(): void {
		parent::set_up();
		if ( ! has_action( Mover::HOOK, array( Mover::class, 'run_batch' ) ) ) {
			Mover::register();
		}
		as_unschedule_all_actions( Mover::HOOK );
	}

	public function tear_down(): void {
		as_unschedule_all_actions( Mover::HOOK );
		$this->clear_orders();
		parent::tear_down();
	}

	/**
	 * Remove every order row, in the storage in use.
	 */
	private function clear_orders(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wc_orders" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'shop_order'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Insert orders with multi-row SQL, each order's status taken in turn from $statuses.
	 *
	 * @param int      $count    How many.
	 * @param string[] $statuses The statuses, spread evenly over the orders.
	 * @param bool     $hpos     Storage.
	 * @return int[] The ids, lowest first.
	 */
	private function seed( int $count, array $statuses, bool $hpos ): array {
		global $wpdb;
		$this->clear_orders();
		$now   = '2026-01-01 00:00:00';
		$first = (int) $wpdb->get_var( "SELECT GREATEST(IFNULL((SELECT MAX(id) FROM {$wpdb->prefix}wc_orders),0), IFNULL((SELECT MAX(ID) FROM {$wpdb->posts}),0)) + 1" ); // phpcs:ignore WordPress.DB
		$ids   = range( $first, $first + $count - 1 );

		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			$rows = array();
			foreach ( $chunk as $id ) {
				$status = $statuses[ ( $id - $first ) % count( $statuses ) ];
				$rows[] = $hpos
					? $wpdb->prepare( '(%d,%s,%s,%s,%s,%s)', $id, $status, 'shop_order', 'USD', $now, $now )
					: $wpdb->prepare( '(%d,%s,%s,%s,%s,%s,%s,%s,%s)', $id, 1, $now, $now, 'shop_order', $status, 'order-' . $id, '', '' );
			}
			$sql = $hpos
				? "INSERT INTO {$wpdb->prefix}wc_orders (id,status,type,currency,date_created_gmt,date_updated_gmt) VALUES "
				: "INSERT INTO {$wpdb->posts} (ID,post_author,post_date,post_date_gmt,post_type,post_status,post_name,post_title,post_content) VALUES ";
			$wpdb->query( $sql . implode( ',', $rows ) ); // phpcs:ignore WordPress.DB
		}

		return $ids;
	}

	/**
	 * Queries run by one batch, from cold caches.
	 *
	 * @return array{0: int, 1: int, 2: float} Orders moved, queries, seconds.
	 */
	private function measured_batch(): array {
		global $wpdb;
		wp_cache_flush();
		Repository::flush_cache();
		$before = $wpdb->num_queries;
		$time   = microtime( true );
		$moved  = Mover::batch( 'wc-in-production', 'wc-completed' );

		return array( $moved, $wpdb->num_queries - $before, microtime( true ) - $time );
	}

	/**
	 * Number of orders holding a status, by SQL.
	 *
	 * @param string $status The status.
	 * @param bool   $hpos   Storage.
	 */
	private function holding( string $status, bool $hpos ): int {
		global $wpdb;
		$sql = $hpos
			? "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE status = %s"
			: "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status = %s";

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $status ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * One batch over 10,000 orders moves the 50 lowest ids (Mover orders by ID ascending) and costs what it costs over 100.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_a_batch_over_10000_orders_moves_50_and_runs_the_same_queries_as_over_100( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );

		// A first batch absorbs one-off work (class loading, option reads) so the two counts compare like with like.
		$this->seed( 100, array( 'wc-in-production' ), $hpos );
		$this->measured_batch();
		as_unschedule_all_actions( Mover::HOOK );

		$this->seed( 100, array( 'wc-in-production' ), $hpos );
		$small = $this->measured_batch();
		as_unschedule_all_actions( Mover::HOOK );

		$ids = $this->seed( 10000, array( 'wc-in-production' ), $hpos );
		$big = $this->measured_batch();

		$this->expectOutputRegex( '/LargeDataTest batch/' );
		printf( "\nLargeDataTest batch over 10,000 orders (%s): %.3fs, %d queries (100 orders: %d)\n", $hpos ? 'HPOS' : 'classic', $big[2], $big[1], $small[1] ); // phpcs:ignore WordPress.Security.EscapeOutput

		$this->assertSame( 50, $big[0] );
		$this->assertSame( 9950, $this->holding( 'wc-in-production', $hpos ) );
		$this->assertSame( 50, $this->holding( 'wc-completed', $hpos ) );
		$this->assertSame( 'completed', wc_get_order( $ids[49] )->get_status() );
		$this->assertSame( 'in-production', wc_get_order( $ids[50] )->get_status() );
		$this->assertCount(
			1,
			as_get_scheduled_actions(
				array(
					'hook'     => Mover::HOOK,
					'group'    => Mover::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				),
				'ids'
			)
		);
		// HPOS counts match exactly. Classic varies between runs by up to ~150 queries (lazy post-meta loading, #64), so it gets
		// a one-sided margin of 200: 10,000 orders may not cost more than 100 plus that, while loading more orders would add thousands.
		if ( $hpos ) {
			$this->assertSame( $small[1], $big[1] );
		} else {
			$this->assertLessThanOrEqual( $small[1] + 200, $big[1] );
		}
	}

	/**
	 * Queries run by rendering the list's views, bulk menu and colour rules.
	 *
	 * @param bool $hpos Storage.
	 * @return array{0: int, 1: array, 2: string} Queries, bulk menu, colour CSS.
	 */
	private function render_list( bool $hpos ): array {
		global $wpdb;
		$handle = 'perfstatus-order-list';
		wp_dequeue_style( $handle );
		wp_deregister_style( $handle );
		set_current_screen( $hpos ? 'woocommerce_page_wc-orders' : 'edit-shop_order' );
		wp_cache_flush();
		Repository::flush_cache();

		$before = $wpdb->num_queries;
		\WC_Post_Types::register_post_status();
		$views = wc_get_order_statuses();
		$menu  = ( new Actions() )->add( array( 'trash' => 'Move to Trash' ) );
		( new ListColours() )->enqueue();
		$count = $wpdb->num_queries - $before;

		$this->assertArrayHasKey( 'wc-processing', $views );

		return array( $count, $menu, implode( "\n", (array) wp_styles()->get_data( $handle, 'after' ) ) );
	}

	/**
	 * 100 stored statuses add at most 2 queries to the orders list, with 100 menu entries and 100 colour rules.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Storage.
	 */
	public function test_100_statuses_add_at_most_2_queries_to_the_orders_list( bool $hpos ) {
		$this->use_storage( $hpos );
		remove_all_filters( 'wc_order_statuses' );
		remove_all_filters( 'woocommerce_register_shop_order_post_statuses' );
		( new Registrar() )->register();

		$many = array();
		$list = array();
		for ( $i = 1; $i <= 100; $i++ ) {
			$many[ 'wc-big-' . $i ] = 'Big ' . $i;
			$list[]                 = array(
				'key'    => 'wc-big-' . $i,
				'label'  => 'Big ' . $i,
				'colour' => sprintf( '#%06x', $i * 1234 ),
			);
		}

		$this->render_list( $hpos ); // Warm one-off work.
		$none = $this->render_list( $hpos );

		$this->store( $many );
		update_option( 'perfstatus_statuses', $list, true );
		Repository::flush_cache();
		\WC_Post_Types::register_post_status();

		$ids = $this->seed( 50, array( 'wc-big-1', 'wc-big-2', 'wc-big-3', 'wc-big-4', 'wc-big-5' ), $hpos );
		$this->assertCount( 50, $ids );
		$full = $this->render_list( $hpos );

		$this->assertLessThanOrEqual( $none[0] + 2, $full[0] );
		$this->assertCount( count( $none[1] ) + 100, $full[1] );
		$this->assertSame( 'Change status to Big 100', $full[1]['mark_big-100'] );
		$this->assertSame( 100, substr_count( $full[2], '--perfstatus-bg:#' ) );
	}
}
