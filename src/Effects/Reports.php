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
 * option (get_option returns early then, without option_{name}). We add each slug once. The Analytics
 * settings screen saves the list it read back, which would store our slugs, so pre_update_option_{name}
 * removes them from a save unless the stored list already held them. Nothing else is written, no entry
 * is reordered, and the legacy reports filter is left alone.
 */
final class Reports {

	private const EXCLUDED   = 'woocommerce_excluded_report_order_statuses';
	private const ACTIONABLE = 'woocommerce_actionable_order_statuses';

	/**
	 * True while we read a stored list without our slugs, so add_slugs() hands the list back unchanged.
	 *
	 * @var bool
	 */
	private static bool $reading_stored = false;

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
			add_filter(
				'pre_update_option_' . $option,
				static fn( $incoming ) => $self->strip_slugs( $incoming, $option, $value )
			);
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
		if ( self::$reading_stored || ! is_array( $ids ) ) {
			return $ids;
		}
		foreach ( $this->slugs_for( $value ) as $slug ) {
			if ( ! in_array( $slug, $ids, true ) ) {
				$ids[] = $slug;
			}
		}

		return $ids;
	}

	/**
	 * Remove our slugs from a list being saved, unless the stored list already held them (the owner's own).
	 *
	 * @param mixed  $incoming The list being saved.
	 * @param string $option   The option name.
	 * @param string $value    'excluded' or 'actionable'.
	 * @return mixed
	 */
	public function strip_slugs( $incoming, string $option, string $value ) {
		if ( ! is_array( $incoming ) ) {
			return $incoming;
		}
		self::$reading_stored = true;
		$stored               = get_option( $option, array() );
		self::$reading_stored = false;
		$stored               = is_array( $stored ) ? $stored : array();
		$ours                 = $this->slugs_for( $value );

		return array_values(
			array_filter(
				$incoming,
				static fn( $slug ) => ! in_array( $slug, $ours, true ) || in_array( $slug, $stored, true )
			)
		);
	}

	/**
	 * The slugs of the statuses with this reports value.
	 *
	 * @param string $value 'excluded' or 'actionable'.
	 * @return string[]
	 */
	private function slugs_for( string $value ): array {
		$slugs = array();
		foreach ( ( new Repository() )->all() as $key => $status ) {
			if ( ( $status['reports'] ?? '' ) !== $value ) {
				continue;
			}
			$slugs[] = 0 === strpos( (string) $key, 'wc-' ) ? substr( (string) $key, 3 ) : (string) $key;
		}

		return $slugs;
	}
}
