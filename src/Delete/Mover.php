<?php
/**
 * Moves a status's orders to another status in batches, then deletes the status (SPEC §8 F8).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Delete;

use Performant\OrderStatuses\Status\Repository;

/**
 * A status is removed only once no order holds it (SPEC §6 Must never 5). The orders are moved
 * through Action Scheduler, 50 at a time (SPEC §10). No cursor is stored: the orders still holding
 * the status are the work left, so a failed or interrupted move continues when started again.
 *
 * No capability check here: the action runs without a user. Callers check manage_woocommerce and a nonce.
 */
final class Mover {

	public const HOOK       = 'perfstatus_move_batch';
	public const GROUP      = 'perfstatus';
	public const BATCH_SIZE = 50;
	public const TIME_LIMIT = 20;

	private const STATES = array(
		\ActionScheduler_Store::STATUS_PENDING => 'moving',
		\ActionScheduler_Store::STATUS_RUNNING => 'moving',
		\ActionScheduler_Store::STATUS_FAILED  => 'failed',
	);

	private const EMAIL_OPTION = 'woocommerce_perfstatus_customer_status_%s_settings';

	/**
	 * Hook the batch callback. Action Scheduler ships with WooCommerce.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run_batch' ), 10, 2 );
	}

	/**
	 * The action's callback: an action returns nothing.
	 *
	 * @param string $from The status being deleted.
	 * @param string $to   The status its orders move to.
	 */
	public static function run_batch( string $from, string $to ): void {
		self::batch( $from, $to );
	}

	/**
	 * The number of orders holding a status. A paginated query with a limit of one reads only the
	 * total (a COUNT on HPOS, FOUND_ROWS on classic), so no ids are loaded.
	 *
	 * @param string $key The status key, with its wc- prefix.
	 */
	public static function count( string $key ): int {
		$result = wc_get_orders(
			array(
				'status'   => array( $key ),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);

		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Start deleting $from, moving its orders to $to.
	 *
	 * @param string $from The stored status to delete.
	 * @param string $to   The status its orders move to.
	 * @return string 'deleted', 'moving' or 'invalid'.
	 */
	public static function start( string $from, string $to ): string {
		if ( ! self::is_valid_pair( $from, $to ) ) {
			return 'invalid';
		}

		if ( 0 === self::count( $from ) ) {
			self::finish( $from );
			return 'deleted';
		}

		$args = self::args( $from, $to );
		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		}

		return 'moving';
	}

	/**
	 * Move up to BATCH_SIZE orders, lowest ids first, stopping early after TIME_LIMIT seconds. Queues
	 * the next batch while orders remain; deletes the status when none do.
	 *
	 * @param string $from The status being deleted.
	 * @param string $to   The status its orders move to.
	 * @return int The number of orders moved.
	 */
	public static function batch( string $from, string $to ): int {
		if ( ! self::is_valid_pair( $from, $to ) ) {
			return 0;
		}

		$moved = self::move_orders( $from, $to );

		if ( self::count( $from ) > 0 ) {
			// Not as_has_scheduled_action(): it counts the action running now.
			as_enqueue_async_action( self::HOOK, self::args( $from, $to ), self::GROUP );
		} else {
			self::finish( $from );
		}

		return $moved;
	}

	/**
	 * Where a status's move stands: pending or running is 'moving', failed is 'failed'.
	 *
	 * @param string $key The status key.
	 * @return array{state: string, to: string}|null Null when no move is pending or failed.
	 */
	public static function state( string $key ): ?array {
		foreach ( self::STATES as $status => $state ) {
			$to = self::target_of( $key, $status );
			if ( null !== $to ) {
				return array(
					'state' => $state,
					'to'    => $to,
				);
			}
		}

		return null;
	}

	/**
	 * The state of every status with a pending, running or failed move, in one pass (three queries
	 * however many statuses there are), for the list.
	 *
	 * @return array<string, array{state: string, to: string}> By status key.
	 */
	public static function states(): array {
		$found = array();
		// Lowest priority first, so a pending move overwrites a failed one; the newest action of a status wins.
		foreach ( array_reverse( self::STATES, true ) as $status => $state ) {
			$seen = array();
			foreach ( self::actions( $status ) as $action ) {
				$args = $action->get_args();
				if ( is_string( $args['from'] ?? null ) && is_string( $args['to'] ?? null ) && ! isset( $seen[ $args['from'] ] ) ) {
					$seen[ $args['from'] ]  = true;
					$found[ $args['from'] ] = array(
						'state' => $state,
						'to'    => $args['to'],
					);
				}
			}
		}

		return $found;
	}

	/**
	 * The move actions in an Action Scheduler status, newest first.
	 *
	 * @param string $status An Action Scheduler status.
	 * @return \ActionScheduler_Action[]
	 */
	private static function actions( string $status ): array {
		return as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'group'    => self::GROUP,
				'status'   => $status,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'per_page' => 100,
			)
		);
	}

	/**
	 * The target of the newest action in a status that moves $key, or null.
	 *
	 * @param string $key    The status key.
	 * @param string $status An Action Scheduler status.
	 */
	private static function target_of( string $key, string $status ): ?string {
		foreach ( self::actions( $status ) as $action ) {
			$args = $action->get_args();
			if ( ( $args['from'] ?? null ) === $key && is_string( $args['to'] ?? null ) ) {
				return $args['to'];
			}
		}

		return null;
	}

	/**
	 * Move one batch of orders, each with one private note naming the deleted status.
	 *
	 * @param string $from The status being deleted.
	 * @param string $to   The target status.
	 */
	private static function move_orders( string $from, string $to ): int {
		$started = microtime( true );
		$label   = (string) ( ( new Repository() )->get( $from )['label'] ?? $from );
		/* translators: %s: the label of the deleted order status. */
		$note   = sprintf( __( 'Status "%s" was deleted.', 'performant-order-statuses' ), $label );
		$target = substr( $to, strlen( 'wc-' ) );
		$moved  = 0;

		$orders = wc_get_orders(
			array(
				'status'  => array( $from ),
				'limit'   => self::BATCH_SIZE,
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			if ( microtime( true ) - $started >= self::TIME_LIMIT ) {
				break;
			}
			if ( $order instanceof \WC_Order ) {
				$order->update_status( $target, $note );
				++$moved;
			}
		}

		return $moved;
	}

	/**
	 * Remove the status and its email settings. Called only when no order holds it.
	 *
	 * @param string $key The status key.
	 */
	private static function finish( string $key ): void {
		( new Repository() )->delete( $key );
		delete_option( sprintf( self::EMAIL_OPTION, substr( $key, strlen( 'wc-' ) ) ) );
	}

	/**
	 * $from is a stored status; $to is a different, registered order status.
	 *
	 * @param string $from The status to delete.
	 * @param string $to   The target.
	 */
	private static function is_valid_pair( string $from, string $to ): bool {
		return $from !== $to
			&& null !== ( new Repository() )->get( $from )
			&& array_key_exists( $to, wc_get_order_statuses() );
	}

	/**
	 * The action's arguments.
	 *
	 * @param string $from The status to delete.
	 * @param string $to   The target.
	 * @return array{from: string, to: string}
	 */
	private static function args( string $from, string $to ): array {
		return array(
			'from' => $from,
			'to'   => $to,
		);
	}
}
