<?php
/**
 * Read-only check that WooCommerce's own emails are untouched (SPEC §6 Must never 1, §8 F7, §9).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Email;

/**
 * Records WooCommerce's email list as it enters the woocommerce_email_classes filter (before every
 * other callback) and compares it as it leaves (after every other callback). It never changes the
 * array: it only reports what any plugin, ours included, did to the core emails.
 */
final class Guard {

	/**
	 * The classes by key as the filter began; null until WooCommerce built its mailer.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $before = null;

	/**
	 * Keys missing, moved or replaced; null until the check ran.
	 *
	 * @var string[]|null
	 */
	private static ?array $problems = null;

	/**
	 * Hook into WooCommerce. Call only when WooCommerce is active.
	 */
	public static function register(): void {
		if ( false !== has_filter( 'woocommerce_email_classes', array( self::class, 'record' ) ) ) {
			return;
		}
		add_filter( 'woocommerce_email_classes', array( self::class, 'record' ), PHP_INT_MIN );
		add_filter( 'woocommerce_email_classes', array( self::class, 'compare' ), PHP_INT_MAX );
	}

	/**
	 * Whether the core emails came through intact; null before WooCommerce built its mailer.
	 */
	public static function intact(): ?bool {
		return null === self::$problems ? null : array() === self::$problems;
	}

	/**
	 * The keys that were removed, moved or replaced.
	 *
	 * @return string[]
	 */
	public static function problems(): array {
		return self::$problems ?? array();
	}

	/**
	 * Remember the incoming list.
	 *
	 * @param mixed $emails The email objects by key.
	 * @return mixed Unchanged.
	 */
	public static function record( $emails ) {
		self::$before   = self::classes( $emails );
		self::$problems = null;

		return $emails;
	}

	/**
	 * Compare the outgoing list with the recorded one.
	 *
	 * @param mixed $emails The email objects by key.
	 * @return mixed Unchanged.
	 */
	public static function compare( $emails ) {
		if ( null === self::$before ) {
			return $emails;
		}

		$after    = self::classes( $emails );
		$problems = array();
		foreach ( array_keys( self::$before ) as $key ) {
			if ( ! isset( $after[ $key ] ) || $after[ $key ] !== self::$before[ $key ] ) {
				$problems[] = $key;
			}
		}
		// Same relative order: the surviving recorded keys, in the order they now appear.
		$kept = array_values( array_intersect( array_keys( $after ), array_keys( self::$before ) ) );
		$was  = array_values( array_diff( array_keys( self::$before ), $problems ) );
		if ( array_values( array_diff( $kept, $problems ) ) !== $was ) {
			$problems = array_merge( $problems, array_diff( $was, $problems ) );
		}
		self::$problems = array_values( array_unique( $problems ) );
		self::$before   = null;

		return $emails;
	}

	/**
	 * Class name by key.
	 *
	 * @param mixed $emails The filter value.
	 * @return array<string, string>
	 */
	private static function classes( $emails ): array {
		$classes = array();
		foreach ( is_array( $emails ) ? $emails : array() as $key => $email ) {
			$classes[ (string) $key ] = is_object( $email ) ? get_class( $email ) : '';
		}

		return $classes;
	}
}
