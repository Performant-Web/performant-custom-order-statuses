<?php
/**
 * Makes a status key from a label, once, when a status is added (SPEC §9, F1).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Status;

/**
 * A pure helper: reads the taken keys, writes nothing. Editing a status never calls it (SPEC §6).
 */
final class KeyMaker {

	private const PREFIX   = 'wc-';
	private const MAX_SLUG = 17;
	private const FALLBACK = 'status';

	/**
	 * A key of `wc-` plus at most 17 characters that no other status uses.
	 *
	 * @param string $label The status label.
	 * @return string
	 */
	public function make( string $label ): string {
		$base  = $this->slug( $label );
		$taken = $this->taken();
		$slug  = $base;

		$n = 2;
		while ( $this->is_taken( $slug, $taken ) ) {
			$suffix = '-' . $n;
			$slug   = $this->cut( $base, self::MAX_SLUG - strlen( $suffix ) ) . $suffix;
			++$n;
		}

		return self::PREFIX . $slug;
	}

	/**
	 * The label as a slug of at most 17 characters, or the fallback when nothing is left.
	 *
	 * @param string $label The status label.
	 * @return string
	 */
	private function slug( string $label ): string {
		$slug = strtolower( remove_accents( $label ) );
		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $slug ), '-' );
		$slug = $this->cut( $slug, self::MAX_SLUG );

		return '' === $slug ? self::FALLBACK : $slug;
	}

	/**
	 * Cut to a length and drop a trailing dash.
	 *
	 * @param string $slug   The slug.
	 * @param int    $length The most characters to keep.
	 * @return string
	 */
	private function cut( string $slug, int $length ): string {
		return rtrim( substr( $slug, 0, $length ), '-' );
	}

	/**
	 * Whether `wc-<slug>` is a taken key, or the bare slug is a registered post status.
	 *
	 * @param string        $slug  The candidate slug.
	 * @param array<string> $taken Lower-case taken keys, with `wc-`.
	 * @return bool
	 */
	private function is_taken( string $slug, array $taken ): bool {
		return in_array( self::PREFIX . $slug, $taken, true ) || in_array( $slug, $taken, true );
	}

	/**
	 * Every key in use by us, WooCommerce or any other post status, lower-cased.
	 *
	 * @return array<string>
	 */
	private function taken(): array {
		$keys = array_merge(
			( new Repository() )->keys(),
			array_keys( get_post_stati() )
		);

		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$keys = array_merge( $keys, array_keys( wc_get_order_statuses() ) );
		}

		return array_map( 'strtolower', array_map( 'strval', $keys ) );
	}
}
