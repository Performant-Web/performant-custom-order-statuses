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

require_once __DIR__ . '/WpCliStub.php';

/**
 * The commands' logic is in static methods the WP-CLI entry points call; WP_CLI itself is not loaded here.
 */
class CliTest extends StatusTestCase {

	/**
	 * The question the move command asks, read from the confirm stub.
	 *
	 * @param string $from The status key the orders hold now.
	 */
	private function move_prompt( string $from ): string {
		try {
			( new Command() )->move( array( $from, 'processing' ), array() );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		$this->fail( 'The move command did not ask.' );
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
		$this->create_orders_in( 3, 'wc-first' );

		$rows = Command::rows();

		$this->assertSame( array( 'wc-first', 'wc-second' ), array_column( $rows, 'key' ) );
		$this->assertSame( array( 3, 0 ), array_column( $rows, 'orders' ) );
		$this->assertSame( array( 'off', 'off' ), array_column( $rows, 'email' ) );
	}

	/**
	 * Known state: 7 orders in one status, 2 in WooCommerce's processing, 1 in another custom status. The list's
	 * "orders" column and the move prompt must give WooCommerce's own counts, not just a number the code computed.
	 *
	 * @dataProvider storages
	 * @param bool $hpos True for HPOS.
	 */
	public function test_cli_order_counts_and_move_prompt_match_the_store( bool $hpos ): void {
		$this->use_storage( $hpos );
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-other'         => 'Other',
			)
		);
		$this->create_orders_in( 7, 'wc-in-production' );
		$this->create_orders_in( 2, 'wc-processing' );
		$this->create_orders_in( 1, 'wc-other' );

		$orders = array_column( Command::rows(), 'orders', 'key' );

		$this->assertSame( 7, $orders['wc-in-production'] );
		$this->assertSame( 1, $orders['wc-other'] );
		$this->assertSame( wc_orders_count( 'in-production' ), $orders['wc-in-production'], 'The list must match WooCommerce.' );
		$this->assertSame( wc_orders_count( 'other' ), $orders['wc-other'], 'The list must match WooCommerce.' );
		$this->assertStringContainsString( 'Move 7 orders from wc-in-production', $this->move_prompt( 'wc-in-production' ) );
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
		$ids = $this->create_orders_in( 120, 'wc-in-production' );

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
		$ids = $this->create_orders_in( 2, 'wc-gone' );
		$this->store( array() );

		$this->assertSame( 2, Command::move_batch( 'wc-gone', 'wc-processing' ) );
		$this->assertSame( 0, Mover::count( 'wc-gone' ) );
		$this->assertSame( 'processing', wc_get_order( $ids[0] )->get_status() );
	}
}
