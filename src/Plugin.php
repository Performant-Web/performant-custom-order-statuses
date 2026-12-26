<?php
/**
 * Plugin entry point.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			( new Status\Registrar() )->register();
			Email\Guard::register();
			self::register_email();
			Delete\Mover::register();
		}

		if ( is_admin() ) {
			Admin\StatusScreen::register();
			Display\ListColours::register();
			Bulk\Actions::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfstatus_loaded' );
	}

	/**
	 * Hook up the customer email. StatusEmail extends WC_Email, which WooCommerce loads only with its
	 * mailer, so load that file first, from the path WooCommerce includes it from (include_once
	 * keeps it to one copy). Parsing it costs no query.
	 */
	private static function register_email(): void {
		$file = WC()->plugin_path() . '/includes/emails/class-wc-email.php';
		if ( ! class_exists( 'WC_Email', false ) && is_readable( $file ) ) {
			include_once $file;
		}
		if ( class_exists( 'WC_Email', false ) ) {
			Email\StatusEmail::register();
		}
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFSTATUS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFSTATUS_FILE, true );
		}
	}
}
