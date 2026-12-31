<?php
/**
 * Leaves a custom status out of WooCommerce Analytics, or counts it as actionable (SPEC §7, v0.3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Effects;

use Performant\OrderStatuses\Status\Repository;

/**
 * Analytics reads two lists with get_option(): woocommerce_excluded_report_order_statuses and
 * woocommerce_actionable_order_statuses. The WooCommerce in the dev image applies no filter of its own
 * to either list (only a default for the actionable one), so we add our slugs through WordPress's
 * option_{name} read filter, and default_option_{name} for the case where the owner never saved the
 * option (get_option returns early then, without option_{name}). We never write either option, never
 * remove or reorder an entry, and add each slug once. The legacy reports filter is left alone.
 */
final class Reports {

	private const EXCLUDED   = 'woocommerce_excluded_report_order_statuses';
	private const ACTIONABLE = 'woocommerce_actionable_order_statuses';

	/**
	 * Hook the two reads.
	 */
	public static function register(): void {
		$self = new self();
		$map  = array(
			self::EXCLUDED   => 'excluded',
			self::ACTIONABLE => 'actionable',
		);
		foreach ( $map as $option => $value ) {
			$callback = static fn( $ids ) => $self->add_slugs( $ids, $value );
			add_filter( 'option_' . $option, $callback );
			add_filter( 'default_option_' . $option, $callback );
		}
	}

	/**
	 * Append the slugs of statuses with this reports value to a list.
	 *
	 * @param mixed  $ids   The list as read.
	 * @param string $value 'excluded' or 'actionable'.
	 * @return mixed
	 */
	public function add_slugs( $ids, string $value ) {
		if ( ! is_array( $ids ) ) {
			return $ids;
		}
		foreach ( ( new Repository() )->all() as $key => $status ) {
			if ( ( $status['reports'] ?? '' ) !== $value ) {
				continue;
			}
			$slug = 0 === strpos( (string) $key, 'wc-' ) ? substr( (string) $key, 3 ) : (string) $key;
			if ( ! in_array( $slug, $ids, true ) ) {
				$ids[] = $slug;
			}
		}

		return $ids;
	}
}
