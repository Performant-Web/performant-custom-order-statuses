<?php
/**
 * Colours the status chips of custom statuses on the orders lists (SPEC §8 F2, F3, §9 component 5).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Display;

use Performant\OrderStatuses\Status\Repository;
use Performant\OrderStatuses\Status\Validator;

/**
 * Prints one CSS rule per status whose stored colour is a valid hex value. Only the validated hex and the
 * sanitised slug reach the CSS (SPEC §6, Must never 8). Nothing is enqueued, or read, on other screens.
 */
final class ListColours {

	private const HANDLE = 'perfstatus-order-list';

	/**
	 * Hook the enqueue. Called only in the admin, and does nothing without WooCommerce.
	 */
	public static function register(): void {
		// Without WooCommerce there are no orders screens to change (SPEC §12).
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'admin_enqueue_scripts', array( new self(), 'enqueue' ) );
	}

	/**
	 * Enqueue the stylesheet and the per-status rules on the orders list screens only.
	 */
	public function enqueue(): void {
		if ( ! $this->is_orders_list() ) {
			return;
		}

		wp_register_style( self::HANDLE, plugins_url( 'assets/css/order-list.css', PERFSTATUS_FILE ), array(), PERFSTATUS_VERSION );
		wp_enqueue_style( self::HANDLE );

		$css = $this->rules();
		if ( '' !== $css ) {
			wp_add_inline_style( self::HANDLE, $css );
		}
	}

	/**
	 * Black or white, whichever has the higher WCAG 2 contrast ratio against the colour.
	 *
	 * @param string $hex A valid #rgb or #rrggbb colour.
	 */
	public static function text_colour( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$lum = 0.0;
		foreach ( array( array( 0.2126, 0 ), array( 0.7152, 2 ), array( 0.0722, 4 ) ) as list( $weight, $offset ) ) {
			$c    = hexdec( substr( $hex, $offset, 2 ) ) / 255;
			$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
		}

		// Contrast with white is 1.05 / (L + 0.05); with black it is (L + 0.05) / 0.05.
		return ( 1.05 / ( $lum + 0.05 ) ) > ( ( $lum + 0.05 ) / 0.05 ) ? '#ffffff' : '#000000';
	}

	/**
	 * Whether the current screen is an orders list: HPOS (not an edit or new-order view) or classic.
	 */
	private function is_orders_list(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}

		if ( 'edit-shop_order' === $screen->id ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads a view selector only.
		return 'woocommerce_page_wc-orders' === $screen->id && ! isset( $_GET['action'] );
	}

	/**
	 * One rule per stored status with a valid colour.
	 */
	private function rules(): string {
		$css = '';
		foreach ( ( new Repository() )->all() as $status ) {
			$colour = $status['colour'] ?? '';
			$key    = $status['key'] ?? '';
			if ( ! Validator::is_hex( $colour ) || ! is_string( $key ) ) {
				continue;
			}

			$slug = sanitize_html_class( str_starts_with( $key, 'wc-' ) ? substr( $key, 3 ) : $key );
			if ( '' === $slug ) {
				continue;
			}

			$css .= sprintf(
				'.order-status.status-%1$s{--perfstatus-bg:%2$s;--perfstatus-fg:%3$s;background:var(--perfstatus-bg);color:var(--perfstatus-fg)}',
				$slug,
				strtolower( $colour ),
				self::text_colour( $colour )
			);
		}

		return $css;
	}
}
