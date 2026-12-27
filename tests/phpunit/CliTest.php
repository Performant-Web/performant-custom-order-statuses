<?php
/**
 * The wp performant-statuses list and move commands, tested without WP-CLI (SPEC §14).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Cli\Command;
use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Status\Repository;

/**
 * The commands' logic is in static methods the WP-CLI entry points call; WP_CLI itself is not loaded here.
 */
class CliTest extends StatusTestCase {

	/**
	 * Create orders in a status, lowest id first.
	 *
	 * @param int    $count  How many.
	 * @param string $status The status key, with its wc- prefix.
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
	 * How many of an order's notes were written by a move.
	 *
	 * @param int $order_id The order.
	 */
	private function move_notes( int $order_id ): int {
		$notes = wc_get_order_notes( array( 'order_id' => $order_id ) );

		return count( array_filter( $notes, static fn( $note ) => str_contains( $note->content, 'with WP-CLI' ) ) );
	}

	public function test_rows_list_stored_statuses_in_stored_order_with_their_order_counts(): void {
		$this->store(
			array(
				'wc-first'  => 'First',
				'wc-second' => 'Second',
			)
		);
		$this->create_orders( 3, 'wc-first' );

		$rows = Command::rows();

		$this->assertSame( array( 'wc-first', 'wc-second' ), array_column( $rows, 'key' ) );
		$this->assertSame( array( 3, 0 ), array_column( $rows, 'orders' ) );
		$this->assertSame( array( 'off', 'off' ), array_column( $rows, 'email' ) );
	}

	public function test_rows_are_empty_without_statuses(): void {
		$this->assertSame( array(), Command::rows() );
	}

	public function test_key_adds_the_prefix_only_when_missing(): void {
		$this->assertSame( 'wc-in-production', Command::key( 'in-production' ) );
		$this->assertSame( 'wc-in-production', Command::key( 'wc-in-production' ) );
	}

	public function test_problem_refuses_the_same_status_and_an_unknown_target(): void {
		$this->assertNotNull( Command::problem( 'wc-in-production', 'wc-in-production' ) );
		$this->assertNotNull( Command::problem( 'wc-in-production', 'wc-nope' ) );
		$this->assertNull( Command::problem( 'wc-in-production', 'wc-completed' ) );
	}

	public function test_move_moves_every_order_in_batches_with_one_note_each_and_keeps_the_status(): void {
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids = $this->create_orders( 120, 'wc-in-production' );

		$batches = array();
		do {
			$moved     = Command::move_batch( 'wc-in-production', 'wc-completed' );
			$batches[] = $moved;
		} while ( $moved > 0 );

		$this->assertSame( array( Mover::BATCH_SIZE, Mover::BATCH_SIZE, 20, 0 ), $batches );
		$this->assertSame( 0, Mover::count( 'wc-in-production' ) );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ), 'The status must stay stored.' );
		foreach ( $ids as $id ) {
			$this->assertSame( 1, $this->move_notes( $id ), "Order {$id} needs exactly one move note." );
		}
	}

	public function test_move_takes_orders_from_a_key_that_no_status_is_stored_for(): void {
		$this->store( array( 'wc-gone' => 'Gone' ) );
		$ids = $this->create_orders( 2, 'wc-gone' );
		$this->store( array() );

		$this->assertSame( 2, Command::move_batch( 'wc-gone', 'wc-processing' ) );
		$this->assertSame( 0, Mover::count( 'wc-gone' ) );
		$this->assertSame( 'processing', wc_get_order( $ids[0] )->get_status() );
	}
}
