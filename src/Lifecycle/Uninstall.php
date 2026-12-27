<?php
/**
 * Removes the plugin's own data when it is deleted, unless "keep" is ticked (SPEC §14, §9 data).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Lifecycle;

use Performant\OrderStatuses\Delete\Mover;

/**
 * Deletes our options and cancels our pending actions on each site. Never touches an order, an order
 * note or a WooCommerce option of its own: orders keep their status keys (SPEC §14).
 */
final class Uninstall {

	private const KEEP_OPTION    = 'perfstatus_keep_data';
	private const VERSION_OPTION = 'perfstatus_db_version';
	private const LIST_OPTION    = 'perfstatus_statuses';
	private const EMAIL_PREFIX   = 'woocommerce_perfstatus_customer_status_';
	private const EMAIL_SUFFIX   = '_settings';
	private const SITE_BATCH     = 100;

	/**
	 * Clean every site of a network, a batch at a time, or this one site.
	 */
	public static function run(): void {
		if ( ! is_multisite() ) {
			self::site();
			return;
		}

		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITE_BATCH,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::site();
				restore_current_blog();
			}
			$more    = count( $ids ) === self::SITE_BATCH;
			$offset += self::SITE_BATCH;
		} while ( $more );
	}

	/**
	 * Clean the current site by its own "keep" setting. Each step runs even if an earlier one failed.
	 */
	public static function site(): void {
		$keep = filter_var( get_option( self::KEEP_OPTION, false ), FILTER_VALIDATE_BOOLEAN );

		delete_option( self::KEEP_OPTION );
		delete_option( self::VERSION_OPTION );
		self::cancel_actions();

		if ( $keep ) {
			return;
		}
		delete_option( self::LIST_OPTION );
		self::delete_email_settings();
	}

	/**
	 * Cancel our pending actions. Finished ones are left to Action Scheduler's own clean-up, and with
	 * WooCommerce inactive the pending ones are left too: no direct SQL on its tables.
	 */
	private static function cancel_actions(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		try {
			as_unschedule_all_actions( '', array(), Mover::GROUP );
		} catch ( \Throwable $e ) {
			// A failure here must not stop the options from being removed; uninstall prints nothing.
			unset( $e );
		}
	}

	/**
	 * Delete the settings WooCommerce saved for each of our emails, one option per status.
	 */
	private static function delete_email_settings(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No API lists options by prefix; runs once, at uninstall.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::EMAIL_PREFIX ) . '%' . $wpdb->esc_like( self::EMAIL_SUFFIX )
			)
		);
		foreach ( (array) $names as $name ) {
			delete_option( (string) $name );
		}
	}
}
