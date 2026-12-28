<?php
/**
 * Plugin Name:       Performant Custom Order Statuses for WooCommerce
 * Description:       Add your own WooCommerce order statuses with a colour and an optional email to the customer, without touching WooCommerce's own emails.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.4.1
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-order-statuses
 *
 * @package Performant\OrderStatuses
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFSTATUS_VERSION', '0.1.0' );
define( 'PERFSTATUS_FILE', __FILE__ );
define( 'PERFSTATUS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\OrderStatuses\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\OrderStatuses\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\OrderStatuses\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\OrderStatuses\Status\Repository::class, 'activate' ) );
add_action( 'plugins_loaded', array( Performant\OrderStatuses\Plugin::class, 'boot' ) );
