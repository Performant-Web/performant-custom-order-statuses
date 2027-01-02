<?php
/**
 * SPEC §12 edge case: WooCommerce deactivated while the plugin is active. The plugin loads nothing, adds no
 * screen and raises no PHP error; the Plugins screen's own dependency message tells the owner (#54).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Admin\StatusScreen;
use Performant\OrderStatuses\Plugin;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Every bin/check run has WooCommerce on, so each test runs in a child process whose bootstrap leaves
 * WooCommerce out (tests/phpunit/bootstrap.php reads PERFSTATUS_TESTS_WITHOUT_WOOCOMMERCE). The child skips
 * the database install, so the parent's tables are left as they are. WP_MULTISITE passes through, so the
 * multisite run covers a network too.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class NoWooCommerceTest extends WP_UnitTestCase {

	/**
	 * PHP errors raised while a handler from capture_errors() was set.
	 *
	 * @var string[]
	 */
	private array $errors = array();

	public static function set_up_before_class() {
		parent::set_up_before_class();
		putenv( 'PERFSTATUS_TESTS_WITHOUT_WOOCOMMERCE=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- For the child processes only; unset after the class.
		putenv( 'WP_TESTS_SKIP_INSTALL=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The parent has installed already.
	}

	public static function tear_down_after_class() {
		putenv( 'PERFSTATUS_TESTS_WITHOUT_WOOCOMMERCE' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment.
		putenv( 'WP_TESTS_SKIP_INSTALL' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment.
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		// A failure travels back from the child serialised, and a trace argument such as a closure can't be.
		ini_set( 'zend.exception_ignore_args', '1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- This child process only.
		if ( class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce is loaded in the child process: the bootstrap switch did not apply.' );
		}
		// A stored status, as after WooCommerce was deactivated, so a component that read it would show.
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'    => 'wc-packed',
					'label'  => 'Packed',
					'colour' => '#336699',
				),
			),
			true
		);
		Repository::flush_cache();
	}

	public function tear_down() {
		Repository::flush_cache();
		parent::tear_down();
	}

	public function test_the_admin_hooks_raise_no_error_and_add_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		$this->boot_again();

		$trash = array( 'trash' => 'Move to Trash' );
		$bulk  = array();
		$this->capture_errors();
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's and WooCommerce's hooks.
		do_action( 'admin_menu' );
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			set_current_screen( $screen );
			do_action( 'admin_enqueue_scripts', 'index.php' );
			$bulk[ $screen ] = apply_filters( 'bulk_actions-' . $screen, $trash );
		}
		// phpcs:enable
		restore_error_handler();

		$this->assertSame( array(), $this->errors );
		$this->assertNull( get_plugin_page_hook( StatusScreen::PAGE, 'woocommerce' ) );
		$this->assertNull( get_plugin_page_hook( StatusScreen::PAGE, '' ) );
		$this->assertFalse( wp_style_is( 'perfstatus-order-list', 'registered' ), 'The orders-list style is registered.' );
		$this->assertSame( array_fill_keys( array_keys( $bulk ), $trash ), $bulk );
	}

	public function test_a_front_end_request_runs_no_extra_query() {
		$this->capture_errors();
		$this->queries_for_home();
		$with_plugin = $this->queries_for_home();

		$this->remove_our_hooks();
		$without_plugin = $this->queries_for_home();
		restore_error_handler();

		$this->assertSame( array(), $this->errors );
		$this->assertSame( $without_plugin, $with_plugin );
	}

	/**
	 * Run Plugin::boot() again as an admin request would, since the bootstrap booted it outside the admin.
	 */
	private function boot_again(): void {
		$booted = perfstatus_accessible( new \ReflectionProperty( Plugin::class, 'booted' ) );
		if ( PHP_VERSION_ID < 80100 ) {
			$booted->setAccessible( true ); // Needed on PHP 8.0; deprecated on 8.5.
		}
		$booted->setValue( null, false );

		$this->capture_errors();
		Plugin::boot();
		restore_error_handler();
	}

	/**
	 * Record every PHP error, of any level, in $this->errors.
	 */
	private function capture_errors(): void {
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The test fails on any error.
			function ( int $level, string $message, string $file = '', int $line = 0 ): bool {
				$this->errors[] = "{$level}: {$message} ({$file}:{$line})";
				return true;
			}
		);
	}

	/**
	 * Queries run by the home page, from cold caches.
	 */
	private function queries_for_home(): int {
		global $wpdb;
		Repository::flush_cache();
		wp_cache_flush();

		$before = $wpdb->num_queries;
		$this->go_to( home_url() );

		return $wpdb->num_queries - $before;
	}

	/**
	 * Unhook every callback of the plugin, as if it were not active.
	 */
	private function remove_our_hooks(): void {
		global $wp_filter;
		foreach ( $wp_filter as $hook => $filters ) {
			foreach ( $filters->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( $this->is_ours( $callback['function'] ) ) {
						remove_filter( $hook, $callback['function'], $priority );
					}
				}
			}
		}
	}

	/**
	 * Whether a callback belongs to the plugin's namespace.
	 *
	 * @param mixed $callback A hook callback.
	 */
	private function is_ours( $callback ): bool {
		$target = is_array( $callback ) ? $callback[0] : $callback;
		$class  = is_object( $target ) ? get_class( $target ) : ( is_string( $target ) ? $target : '' );

		return str_starts_with( $class, 'Performant\\OrderStatuses\\' );
	}
}
