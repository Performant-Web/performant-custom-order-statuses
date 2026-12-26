<?php
/**
 * Uninstall: removes the plugin's options and cancels its actions on each site unless Keep data is
 * ticked; orders keep their status (SPEC §14). The work is in Lifecycle\Uninstall.
 *
 * @package Performant\OrderStatuses
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

if ( Performant\OrderStatuses\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\OrderStatuses\Autoloader::register( __DIR__ . '/src' );
	Performant\OrderStatuses\Lifecycle\Uninstall::run();
}
