<?php
/**
 * Deleting a status moves its orders first, in batches (SPEC §8 F8, §6 Must never 5).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Status\Repository;

/**
 * Delete\Mover on HPOS and classic storage.
 */
class DeleteMoverTest extends StatusTestCase {

	/**
	 * Hook the batch callback and start with an empty queue.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! has_action( Mover::HOOK, array( Mover::class, 'run_batch' ) ) ) {
			Mover::register();
		}
		as_unschedule_all_actions( Mover::HOOK );
	}

	/**
	 * Clear the queue for the next test.
	 */
	public function tear_down(): void {
		as_unschedule_all_actions( Mover::HOOK );
		parent::tear_down();
	}

	/**
	 * Create orders in a status, lowest id first.
	 *
	 * @param int    $count  How many.
	 * @param string $status The status.
	 * @return int[]
	 */
	private function create_orders( int $count, string $status ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$order = wc_create_order();
			$order->set_status( $status );
			$order->save();
			$ids[] = $order->get_id();
		}

		return $ids;
	}

	/**
	 * The ids of the pending move actions.
	 *
	 * @return int[]
	 */
	private function pending(): array {
		return array_map(
			'intval',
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
	}

	/**
	 * Run the one pending action as Action Scheduler's runner would.
	 */
	private function run_one(): void {
		$pending = $this->pending();
		$this->assertCount( 1, $pending );
		\ActionScheduler::runner()->process_action( $pending[0] );
		Repository::flush_cache();
	}

	/**
	 * The status of each order.
	 *
	 * @param int[] $ids The order ids.
	 * @return string[]
	 */
	private function statuses( array $ids ): array {
		return array_map( static fn( $id ) => wc_get_order( $id )->get_status(), $ids );
	}

	/**
	 * Count an order's notes.
	 *
	 * @param int $id The order id.
	 */
	private function note_count( int $id ): int {
		return count( wc_get_order_notes( array( 'order_id' => $id ) ) );
	}

	/**
	 * A status with no orders is deleted at once; a bad target changes nothing.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_start_without_orders_deletes_and_rejects_bad_targets( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-on-the-van'    => 'On the van',
			)
		);
		update_option( 'woocommerce_perfstatus_customer_status_on-the-van_settings', array( 'enabled' => 'yes' ) );

		$this->assertSame( 'invalid', Mover::start( 'wc-on-the-van', 'wc-on-the-van' ) );
		$this->assertSame( 'invalid', Mover::start( 'wc-on-the-van', 'wc-not-a-status' ) );
		$this->assertSame( 'invalid', Mover::start( 'wc-processing', 'wc-completed' ) );
		$this->assertSame( array( 'wc-in-production', 'wc-on-the-van' ), ( new Repository() )->keys() );
		$this->assertSame( array(), $this->pending() );

		$this->assertSame( 'deleted', Mover::start( 'wc-on-the-van', 'wc-completed' ) );
		$this->assertSame( array( 'wc-in-production' ), ( new Repository() )->keys() );
		$this->assertFalse( get_option( 'woocommerce_perfstatus_customer_status_on-the-van_settings' ) );
		$this->assertSame( array(), $this->pending() );
	}

	/**
	 * 120 orders move in batches of 50, lowest ids first, one note each; the status goes last.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_moves_in_batches_then_deletes( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids   = $this->create_orders( 120, 'wc-in-production' );
		$notes = array_map( array( $this, 'note_count' ), $ids );
		$this->assertSame( 120, Mover::count( 'wc-in-production' ) );

		$this->assertSame( 'moving', Mover::start( 'wc-in-production', 'wc-completed' ) );
		$this->assertSame(
			array(
				'state' => 'moving',
				'to'    => 'wc-completed',
			),
			Mover::state( 'wc-in-production' )
		);

		$this->run_one();
		$statuses = $this->statuses( $ids );
		$this->assertSame( array_fill( 0, 50, 'completed' ), array_slice( $statuses, 0, 50 ) );
		$this->assertSame( array_fill( 0, 70, 'in-production' ), array_slice( $statuses, 50 ) );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );

		$this->run_one();
		$this->assertSame( 20, Mover::count( 'wc-in-production' ) );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );

		$this->run_one();
		$this->assertSame( array(), $this->pending() );
		$this->assertSame( array_fill( 0, 120, 'completed' ), $this->statuses( $ids ) );
		$this->assertArrayNotHasKey( 'wc-in-production', ( new Repository() )->all() );
		$this->assertNull( Mover::state( 'wc-in-production' ) );

		foreach ( $ids as $i => $id ) {
			$this->assertSame( $notes[ $i ] + 1, $this->note_count( $id ) );
		}
		$ours = array_values(
			array_filter(
				wc_get_order_notes( array( 'order_id' => $ids[0] ) ),
				static fn( $note ) => str_starts_with( $note->content, 'Status "In production" was deleted.' )
			)
		);
		$this->assertCount( 1, $ours );
		$this->assertFalse( $ours[0]->customer_note );
	}

	/**
	 * An interrupted move leaves the status and its orders; starting again finishes it.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_interrupted_move_continues_when_started_again( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids = $this->create_orders( 120, 'wc-in-production' );

		Mover::start( 'wc-in-production', 'wc-completed' );
		$this->run_one();
		as_unschedule_all_actions( Mover::HOOK ); // The next batch is lost.

		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );
		$this->assertSame( 70, Mover::count( 'wc-in-production' ) );

		$this->assertSame( 'moving', Mover::start( 'wc-in-production', 'wc-completed' ) );
		$this->run_one();
		$this->run_one();

		$this->assertSame( array(), $this->pending() );
		$this->assertSame( array_fill( 0, 120, 'completed' ), $this->statuses( $ids ) );
		$this->assertNull( ( new Repository() )->get( 'wc-in-production' ) );
	}

	/**
	 * A failed batch shows as failed, and the status stays.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_failed_batch_is_reported_and_keeps_the_status( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( 2, 'wc-in-production' );
		$fail = static function () {
			throw new \RuntimeException( 'Simulated failure' );
		};
		add_action( Mover::HOOK, $fail, 1 );

		Mover::start( 'wc-in-production', 'wc-completed' );
		$this->run_one();
		remove_action( Mover::HOOK, $fail, 1 );

		$this->assertSame(
			array(
				'state' => 'failed',
				'to'    => 'wc-completed',
			),
			Mover::state( 'wc-in-production' )
		);
		$this->assertSame( 2, Mover::count( 'wc-in-production' ) );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );
	}

	/**
	 * Starting twice with the same pair queues one action.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_start_twice_queues_one_action( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( 3, 'wc-in-production' );

		$this->assertSame( 'moving', Mover::start( 'wc-in-production', 'wc-completed' ) );
		$this->assertSame( 'moving', Mover::start( 'wc-in-production', 'wc-completed' ) );

		$this->assertCount( 1, $this->pending() );
	}

	/**
	 * The move makes no outside request.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_no_outbound_http_request( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$this->create_orders( 3, 'wc-in-production' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);

		Mover::start( 'wc-in-production', 'wc-completed' );
		$this->run_one();

		$this->assertSame( 0, $requests );
		$this->assertNull( ( new Repository() )->get( 'wc-in-production' ) );
	}

	/**
	 * With the plugin inactive its batch callback is not registered. Action Scheduler marks the queued
	 * action failed: no order moves, the status stays, no next batch is queued, and the move shows as failed.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_batch_while_deactivated_fails_without_moving( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids = $this->create_orders( 120, 'wc-in-production' );
		Mover::start( 'wc-in-production', 'wc-completed' );

		remove_action( Mover::HOOK, array( Mover::class, 'run_batch' ), 10 );
		try {
			$this->run_one();
		} finally {
			Mover::register();
		}

		$this->assertSame( array(), $this->pending() );
		$this->assertCount(
			1,
			as_get_scheduled_actions(
				array(
					'hook'     => Mover::HOOK,
					'group'    => Mover::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_FAILED,
					'per_page' => -1,
				),
				'ids'
			)
		);
		$this->assertSame( array_fill( 0, 120, 'in-production' ), $this->statuses( $ids ) );
		$this->assertSame( 120, Mover::count( 'wc-in-production' ) );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );
		$this->assertSame(
			array(
				'state' => 'failed',
				'to'    => 'wc-completed',
			),
			Mover::state( 'wc-in-production' )
		);
	}
}
