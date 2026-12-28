<?php
/**
 * Test-only fixture for tests/e2e/org/security.spec.ts (the pilot plugins). tests/ never
 * ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it afterwards.
 * It answers one admin-ajax action, `e2e_security_probe`, for any logged-in user, with JSON:
 *
 * - `ajax`: the admin-ajax hooks (`wp_ajax_*`, `wp_ajax_nopriv_*`) named `perfstatus_*` or with a
 *   callback in our plugin's folder;
 * - `admin_post`: the same for `admin_post_*` and `admin_post_nopriv_*`;
 * - `rest`: the REST routes under `/perfstatus/` or with a callback in our plugin's folder;
 * - `nonce`: with `?nonce_for=<action>`, the current user's nonce for that action, so the spec can
 *   send a valid nonce from a user who lacks the capability;
 * - `statuses`: the raw `perfstatus_statuses` option, or false when absent;
 * - `keep`: the Keep data option (`perfstatus_keep_data`), '1' or '' when absent.
 *
 * It also answers `e2e_restore_statuses`, which writes `statuses` back (see below).
 *
 * admin-ajax.php runs as an admin request, so the plugin's admin hooks are all registered by then.
 *
 * @package Performant\OrderStatuses
 */

/**
 * Whether one hook callback is defined in a file of our plugin.
 *
 * @param mixed $callback A callable as WordPress stores it.
 */
function perfstatus_e2e_is_ours( $callback ): bool {
	if ( ! defined( 'PERFSTATUS_FILE' ) ) {
		return false;
	}
	try {
		if ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$reflection = new ReflectionMethod( $callback[0], (string) $callback[1] );
		} elseif ( $callback instanceof Closure || is_string( $callback ) ) {
			$reflection = new ReflectionFunction( $callback );
		} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
			$reflection = new ReflectionMethod( $callback, '__invoke' );
		} else {
			return false;
		}
	} catch ( ReflectionException $e ) {
		return false;
	}
	$file = realpath( (string) $reflection->getFileName() );
	$ours = realpath( dirname( PERFSTATUS_FILE ) );
	return false !== $file && false !== $ours && str_starts_with( $file, $ours . DIRECTORY_SEPARATOR );
}

/**
 * The hooks with one of these prefixes that are ours: by name (`<prefix>perfstatus`) or by callback.
 *
 * @param string[] $prefixes Hook name prefixes.
 * @return string[]
 */
function perfstatus_e2e_our_hooks( array $prefixes ): array {
	global $wp_filter;
	$found = array();
	foreach ( $wp_filter as $name => $hook ) {
		foreach ( $prefixes as $prefix ) {
			if ( ! str_starts_with( (string) $name, $prefix ) ) {
				continue;
			}
			$ours = str_starts_with( (string) $name, $prefix . 'perfstatus' );
			foreach ( $hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$ours = $ours || perfstatus_e2e_is_ours( $callback['function'] );
				}
			}
			if ( $ours ) {
				$found[] = (string) $name;
			}
		}
	}
	sort( $found );
	return array_values( array_unique( $found ) );
}

/**
 * The REST routes that are ours: under our namespace, or with a callback in our folder.
 *
 * @return string[]
 */
function perfstatus_e2e_our_routes(): array {
	$found = array();
	foreach ( rest_get_server()->get_routes() as $route => $endpoints ) {
		$ours = str_starts_with( $route, '/perfstatus/' );
		foreach ( $endpoints as $endpoint ) {
			foreach ( array( 'callback', 'permission_callback' ) as $key ) {
				$ours = $ours || ( isset( $endpoint[ $key ] ) && perfstatus_e2e_is_ours( $endpoint[ $key ] ) );
			}
		}
		if ( $ours ) {
			$found[] = $route;
		}
	}
	return $found;
}

add_action(
	'wp_ajax_e2e_security_probe',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a test-only probe, read only.
		$nonce_for = isset( $_GET['nonce_for'] ) ? sanitize_key( wp_unslash( $_GET['nonce_for'] ) ) : '';
		wp_send_json(
			array(
				'ajax'       => perfstatus_e2e_our_hooks( array( 'wp_ajax_', 'wp_ajax_nopriv_' ) ),
				'admin_post' => perfstatus_e2e_our_hooks( array( 'admin_post_', 'admin_post_nopriv_' ) ),
				'rest'       => perfstatus_e2e_our_routes(),
				'nonce'      => '' === $nonce_for ? '' : wp_create_nonce( $nonce_for ),
				'statuses'   => get_option( 'perfstatus_statuses', false ),
				'keep'       => get_option( 'perfstatus_keep_data', '' ),
			)
		);
	}
);

/**
 * Writes the status option back as the probe read it (`false` means it was absent), so a test's
 * control status leaves nothing behind. Only for a user with `manage_woocommerce` and the nonce.
 */
add_action(
	'wp_ajax_e2e_restore_statuses',
	static function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'e2e_restore_statuses', '_ajax_nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$value = json_decode( wp_unslash( (string) ( $_POST['statuses'] ?? 'false' ) ), true );
		if ( null === $value ) {
			wp_send_json_error( null, 400 );
		}
		false === $value ? delete_option( 'perfstatus_statuses' ) : update_option( 'perfstatus_statuses', $value, true );
		wp_send_json_success();
	}
);
