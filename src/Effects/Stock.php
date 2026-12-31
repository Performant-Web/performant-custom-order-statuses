<?php
/**
 * Moves stock as orders enter and leave a custom status whose stock switch is on (SPEC §7, v0.3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Effects;

use Performant\OrderStatuses\Status\Repository;

/**
 * Uses WooCommerce's own stock functions, which keep the order's stock-reduced flag and add the
 * "Stock levels reduced/increased" notes, so a move is made once per change. Statuses of WooCommerce
 * keep WooCommerce's own rules (SPEC §6 Must never 6): we only restore when the order moves to a
 * custom status that has the switch off. The switch is read at the time of the move.
 */
final class Stock {

	/**
	 * Hook the status change.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_status_changed', array( new self(), 'on_change' ), 10, 3 );
	}

	/**
	 * Reduce or restore stock for a status change.
	 *
	 * @param int    $order_id The order id.
	 * @param string $from     The old status, without the wc- prefix.
	 * @param string $to       The new status, without the wc- prefix.
	 */
	public function on_change( $order_id, $from = '', $to = '' ): void {
		$repository = new Repository();
		$entering   = $repository->get( 'wc-' . $to );

		if ( null !== $entering ) {
			if ( ! empty( $entering['stock'] ) ) {
				wc_maybe_reduce_stock_levels( $order_id );
				return;
			}
			$leaving = $repository->get( 'wc-' . $from );
			if ( null !== $leaving && ! empty( $leaving['stock'] ) ) {
				wc_maybe_increase_stock_levels( $order_id );
			}
		}
	}
}
