<?php
/**
 * "Change status to …" bulk actions on both orders lists (SPEC §8 F4, §9 component 7).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Bulk;

use Performant\OrderStatuses\Status\Repository;

/**
 * Adds one menu entry per custom status. Running them is WooCommerce's own job: both its HPOS list table and
 * the classic one handle any `mark_<slug>` whose `wc-<slug>` is in wc_get_order_statuses(), checking the
 * capability and nonce, calling update_status() once per order (one note each) and showing the count notice.
 * So there is deliberately no handler here (design-guidance 4).
 */
final class Actions {

	/**
	 * Hook the menu entries on the HPOS and classic orders screens. Called only in the admin; does nothing without WooCommerce.
	 */
	public static function register(): void {
		// Without WooCommerce there are no orders screens to change (SPEC §12).
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$actions = new self();
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $actions, 'add' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( $actions, 'add' ) );
	}

	/**
	 * Append "Change status to <label>" for each stored status, after WooCommerce's own entries.
	 *
	 * @param mixed $actions The bulk actions, action => label.
	 * @return mixed
	 */
	public function add( $actions ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}

		foreach ( ( new Repository() )->all() as $key => $status ) {
			$slug = preg_replace( '/^wc-/', '', (string) $key );
			/* translators: %s: status label */
			$actions[ 'mark_' . $slug ] = sprintf( __( 'Change status to %s', 'performant-order-statuses' ), $status['label'] );
		}

		return $actions;
	}
}
