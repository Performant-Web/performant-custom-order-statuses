<?php
/**
 * A stand-in for WP-CLI's confirm prompt, so a test can read the question the move command asks.
 *
 * Declared only when WP-CLI is not loaded, which is always the case under PHPUnit.
 *
 * @package Performant\OrderStatuses
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Must be WP-CLI's own class name.
	/**
	 * WP-CLI's own class name, as the move command calls it.
	 */
	class WP_CLI {

		/**
		 * Throws with the question, where WP-CLI would wait for a yes or no.
		 *
		 * @param string $question The prompt.
		 * @throws \RuntimeException Always, with the question as its message.
		 */
		public static function confirm( string $question ): void {
			throw new \RuntimeException( $question ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}
	// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
}
