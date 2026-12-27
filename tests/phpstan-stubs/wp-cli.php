<?php
/**
 * Signatures of the WP-CLI functions the plugin calls. WP-CLI is not a dependency: it loads only
 * under `wp`, so PHPStan needs these to know them.
 *
 * @package Performant\OrderStatuses
 */

// phpcs:disable WordPress.NamingConventions.ValidFunctionName, Squiz.Classes.ValidClassName.NotCamelCaps

namespace {

class WP_CLI {
	/** @param string $command */
	public static function add_command( $command, $callable, $args = array() ): bool {
		return true;
	}

	/** @param string $message */
	public static function log( $message ): void {}

	/** @param string $message */
	public static function success( $message ): void {}

	/** @param string|\WP_Error $message */
	public static function error( $message, $exit = true ): void {}

	/** @param string $question */
	public static function confirm( $question, $assoc_args = array() ): void {}
}

}

namespace WP_CLI\Utils {

/**
 * @param array<int, array<string, mixed>> $items
 * @param string[]                          $fields
 */
function format_items( $format, $items, $fields ): void {}
}
