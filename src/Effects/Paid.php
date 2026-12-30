<?php
/**
 * Counts orders in a custom status as paid when the status's paid switch is on (SPEC §7, v0.3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Effects;

use Performant\OrderStatuses\Status\Repository;

/**
 * Appends the slug (the key without its wc- prefix) of each custom status whose paid switch is on to
 * WooCommerce's list of paid statuses. Nothing else: the date paid and the is_paid() answer are
 * WooCommerce's own, and nothing stored on an order is written (SPEC §7). The filter is read live,
 * so the switch takes effect as soon as it is saved. Off by default, so with no switch on the list
 * is returned unchanged.
 */
final class Paid {

	private const PREFIX = 'wc-';

	/**
	 * Hook into WooCommerce. Call only when WooCommerce is active. Safe to call twice.
	 */
	public static function register(): void {
		if ( false !== has_filter( 'woocommerce_order_is_paid_statuses', array( self::class, 'add_paid_statuses' ) ) ) {
			return;
		}
		add_filter( 'woocommerce_order_is_paid_statuses', array( self::class, 'add_paid_statuses' ) );
	}

	/**
	 * Append our paid statuses after WooCommerce's own; never remove or reorder an existing entry.
	 *
	 * @param mixed $statuses WooCommerce's list of paid status slugs.
	 * @return mixed
	 */
	public static function add_paid_statuses( $statuses ) {
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}

		foreach ( ( new Repository() )->all() as $key => $status ) {
			if ( true !== ( $status['paid'] ?? false ) ) {
				continue;
			}

			$slug = substr( $key, strlen( self::PREFIX ) );
			if ( ! in_array( $slug, $statuses, true ) ) {
				$statuses[] = $slug;
			}
		}

		return $statuses;
	}
}
