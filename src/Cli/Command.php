<?php
/**
 * The wp performant-statuses list and move commands (SPEC §14).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Cli;

use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Status\Repository;

/**
 * Only the two WP-CLI entry points touch WP_CLI. Everything else is static and called by the tests.
 *
 * A move never deletes a status: Delete\Mover does that once a status is empty, and it cannot be
 * used here, since it deletes the status after its last batch and refuses a key with no stored
 * status. So the batches are moved here, one note each, as Mover's are.
 */
final class Command {

	private const PREFIX = 'wc-';

	/**
	 * Register the commands with WP-CLI. Plugin::boot calls this only when WooCommerce is active.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-statuses', new self() );
		}
	}

	/**
	 * Lists the custom statuses: key, label, colour, email (on or off) and the number of orders in each.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string, mixed> $assoc_args The options.
	 */
	public function list( array $args, array $assoc_args ): void {
		$rows = self::rows();
		if ( array() === $rows ) {
			\WP_CLI::log( 'No custom statuses.' );
			return;
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'key', 'label', 'colour', 'email', 'orders' ) );
	}

	/**
	 * Moves every order that holds one status to another, 50 at a time. The status itself stays.
	 *
	 * ## OPTIONS
	 *
	 * <from>
	 * : The status key the orders hold now, with or without its wc- prefix.
	 *
	 * <to>
	 * : The status the orders move to, with or without its wc- prefix.
	 *
	 * [--yes]
	 * : Move without asking.
	 *
	 * @param string[]             $args       The from and to keys.
	 * @param array<string, mixed> $assoc_args The options.
	 */
	public function move( array $args, array $assoc_args ): void {
		$from = self::key( (string) $args[0] );
		$to   = self::key( (string) $args[1] );

		$problem = self::problem( $from, $to );
		if ( null !== $problem ) {
			\WP_CLI::error( $problem );
		}

		$count = Mover::count( $from );
		if ( 0 === $count ) {
			\WP_CLI::log( sprintf( 'No orders have %s.', $from ) );
			return;
		}

		if ( ! isset( $assoc_args['yes'] ) ) {
			\WP_CLI::confirm( sprintf( 'Move %d orders from %s to %s? Customers get the email the new status sends, if it is on.', $count, $from, $to ) );
		}

		$moved = 0;
		do {
			$batch  = self::move_batch( $from, $to );
			$moved += $batch;
			if ( $batch > 0 ) {
				\WP_CLI::log( sprintf( 'Moved %d of %d.', $moved, $count ) );
			}
		} while ( $batch > 0 );

		\WP_CLI::success( sprintf( 'moved %d orders to %s.', $moved, $to ) );
	}

	/**
	 * The rows for list: one per stored status, in stored order.
	 *
	 * @return array<int, array{key: string, label: string, colour: string, email: string, orders: int}>
	 */
	public static function rows(): array {
		$rows = array();
		foreach ( ( new Repository() )->all() as $key => $status ) {
			$rows[] = array(
				'key'    => (string) $key,
				'label'  => (string) ( $status['label'] ?? '' ),
				'colour' => (string) ( $status['colour'] ?? '' ),
				'email'  => ! empty( $status['email'] ) ? 'on' : 'off',
				'orders' => Mover::count( (string) $key ),
			);
		}

		return $rows;
	}

	/**
	 * A key with the wc- prefix, whether or not the owner or WP-CLI user typed it.
	 *
	 * @param string $key The key as typed.
	 */
	public static function key( string $key ): string {
		return str_starts_with( $key, self::PREFIX ) ? $key : self::PREFIX . $key;
	}

	/**
	 * Why a move cannot run, or null when it can.
	 *
	 * @param string $from The status the orders hold.
	 * @param string $to   The status they move to.
	 */
	public static function problem( string $from, string $to ): ?string {
		if ( $from === $to ) {
			return sprintf( 'The orders already hold %s; choose another status to move them to.', $from );
		}

		if ( ! array_key_exists( $to, wc_get_order_statuses() ) ) {
			return sprintf( 'Unknown order status %s.', $to );
		}

		return null;
	}

	/**
	 * Move up to Mover::BATCH_SIZE orders from one status to another, each with one private note.
	 *
	 * @param string $from The status the orders hold.
	 * @param string $to   The status they move to.
	 * @return int The number of orders moved; 0 when none is left.
	 */
	public static function move_batch( string $from, string $to ): int {
		$label = (string) ( ( new Repository() )->get( $from )['label'] ?? $from );
		/* translators: %s: the label of the order status the orders are moved from. */
		$note   = sprintf( __( 'Moved from status "%s" with WP-CLI.', 'performant-order-statuses' ), $label );
		$target = substr( $to, strlen( self::PREFIX ) );

		$orders = wc_get_orders(
			array(
				'status'  => array( $from ),
				'limit'   => Mover::BATCH_SIZE,
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		$moved = 0;
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			if ( $order instanceof \WC_Order ) {
				$order->update_status( $target, $note );
				++$moved;
			}
		}

		return $moved;
	}
}
