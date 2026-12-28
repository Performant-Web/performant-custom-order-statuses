<?php
/**
 * An order whose status no one registers (a deactivated status plugin) shows without notices from our files
 * and can be moved to one of ours (SPEC §12 edge case).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;
use Performant\OrderStatuses\Display\ListColours;

/**
 * The lists and the bulk action, with an order in a status key that is not registered.
 */
class UnknownStatusTest extends StatusTestCase {

	private const GONE   = 'wc-gone-status';
	private const OURS   = 'wc-in-production';
	private const HANDLE = 'perfstatus-order-list';

	/**
	 * Make sure WooCommerce's roles and capabilities exist, and no status stylesheet is left from another test.
	 */
	public function set_up(): void {
		parent::set_up();
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_dequeue_style( self::HANDLE );
		wp_deregister_style( self::HANDLE );
	}

	/**
	 * Requests and screen the tests set up.
	 */
	public function tear_down(): void {
		$_REQUEST = array();
		$_POST    = array();
		$_GET     = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Create an order in one of our registered statuses, or in WooCommerce's own.
	 *
	 * @param string $status The status.
	 */
	private function create_order( string $status = 'wc-processing' ): int {
		$order = wc_create_order();
		$order->set_status( $status );
		$order->save();

		return $order->get_id();
	}

	/**
	 * Create an order, then write a status no one registers straight into storage: set_status() refuses it.
	 *
	 * @param bool $hpos True for HPOS.
	 */
	private function create_order_in_gone_status( bool $hpos ): int {
		global $wpdb;

		$id = $this->create_order();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes the stored status set_status() refuses.
		if ( $hpos ) {
			$wpdb->update( $wpdb->prefix . 'wc_orders', array( 'status' => self::GONE ), array( 'id' => $id ) );
		} else {
			$wpdb->update( $wpdb->posts, array( 'post_status' => self::GONE ), array( 'ID' => $id ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
		clean_post_cache( $id );
		wp_cache_flush();
		// Without this, a failed write would leave a valid order and the tests below would pass for nothing.
		$this->assertSame( 'gone-status', wc_get_order( $id )->get_status() );

		return $id;
	}

	/**
	 * The filter links the orders list shows for the current storage, key => link HTML.
	 *
	 * @param bool $hpos True for the HPOS list table.
	 * @return array<string, string>
	 */
	private function views( bool $hpos ): array {
		if ( $hpos ) {
			$table = new ListTable();
			// order_type and wp_post_type are private WooCommerce ListTable internals, set as its screen sets them;
			// check these names when WooCommerce is upgraded.
			$this->set_property( $table, 'order_type', 'shop_order' );

			return $table->get_views();
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		set_current_screen( 'edit-shop_order' );

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Set as prepare_items() would.
		global $avail_post_stati;
		$avail_post_stati = array_keys( get_post_stati( array( 'show_in_admin_status_list' => true ) ) );
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		return ( new \WP_Posts_List_Table( array( 'screen' => 'edit-shop_order' ) ) )->get_views();
	}

	/**
	 * Load the list table for the current storage and run its query, as the screen does before it draws rows.
	 *
	 * @param bool $hpos True for HPOS.
	 */
	private function prepare_list( bool $hpos ): void {
		if ( $hpos ) {
			$table = new ListTable();
			$this->set_property( $table, 'order_type', 'shop_order' );
			$table->prepare_items();
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		set_current_screen( 'edit-shop_order' );
		( new \WP_Posts_List_Table( array( 'screen' => 'edit-shop_order' ) ) )->prepare_items();
	}

	/**
	 * Run a step and return the errors, notices and deprecations it raised from this plugin's files.
	 *
	 * @param callable $step The step.
	 * @return string[]
	 */
	private function errors_from_our_files( callable $step ): array {
		$errors = array();
		// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Captures, does not log.
		set_error_handler(
			static function ( int $number, string $message, string $file ) use ( &$errors ) {
				if ( str_starts_with( $file, PERFSTATUS_DIR ) ) {
					$errors[] = $file . ': ' . $message;
				}
				return true;
			}
		);
		// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		try {
			$step();
		} finally {
			restore_error_handler();
		}

		return $errors;
	}

	/**
	 * The capture must be able to fail: it reports a notice raised from a file under the plugin, and ignores one
	 * raised from outside it. Without this, the list test passes even if the capture returns nothing.
	 */
	public function test_error_capture_reports_only_notices_from_our_files() {
		$ours = $this->errors_from_our_files(
			static function () {
				include PERFSTATUS_DIR . '/tests/phpunit/fixtures/raise-notice.php';
			}
		);

		$outside = wp_tempnam( 'perfstatus-outside' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file the test includes and deletes.
		file_put_contents( $outside, "<?php\ntrigger_error( 'outside notice', E_USER_NOTICE );\n" );
		try {
			$elsewhere = $this->errors_from_our_files(
				static function () use ( $outside ) {
					include $outside;
				}
			);
		} finally {
			wp_delete_file( $outside );
		}

		$this->assertCount( 1, $ours );
		$this->assertStringContainsString( 'fixture notice', $ours[0] );
		$this->assertSame( array(), $elsewhere );
	}

	/**
	 * The bulk nonce the screen sends: HPOS's list table checks 'bulk-orders', the classic screen 'bulk-posts'.
	 *
	 * @param bool $hpos True for HPOS.
	 */
	private function bulk_nonce( bool $hpos ): string {
		return wp_create_nonce( $hpos ? 'bulk-orders' : 'bulk-posts' );
	}

	/**
	 * Run the bulk action as the screen does. Returns 'ran' when the screen's redirect ran, 'refused' when a gate stopped it.
	 *
	 * @param bool   $hpos   True for HPOS.
	 * @param int[]  $ids    The order ids.
	 * @param string $action The bulk action.
	 */
	private function run_bulk( bool $hpos, array $ids, string $action ): string {
		$_REQUEST = array(
			'action'   => $action,
			'id'       => $ids,
			'post'     => $ids,
			'_wpnonce' => $this->bulk_nonce( $hpos ),
		);

		$refuse      = static function () {
			throw new \RuntimeException( 'refused' );
		};
		$redirect    = static function () {
			throw new \RuntimeException( 'ran' );
		};
		$die_handler = static fn() => $refuse;
		add_filter( 'wp_die_handler', $die_handler );
		add_filter( 'wp_redirect', $redirect );
		try {
			if ( $hpos ) {
				$table = new ListTable();
				$this->set_property( $table, 'order_type', 'shop_order' );
				$this->set_property( $table, 'wp_post_type', get_post_type_object( 'shop_order' ) );
				$table->handle_bulk_actions();
			} else {
				// Classic returns the redirect URL rather than redirecting, so a normal return is the 'ran' outcome.
				check_admin_referer( 'bulk-posts' );
				require_once WC_ABSPATH . 'includes/admin/list-tables/class-wc-admin-list-table-orders.php';
				( new \WC_Admin_List_Table_Orders() )->handle_bulk_actions( admin_url( 'edit.php?post_type=shop_order' ), $action, $ids );
				return 'ran';
			}
			return 'not-reached';
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_die_handler', $die_handler );
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/**
	 * Count an order's notes.
	 *
	 * @param int $id The order id.
	 */
	private function note_count( int $id ): int {
		return count( wc_get_order_notes( array( 'order_id' => $id ) ) );
	}

	/**
	 * The lists show the order without a notice from our files, with no link or colour for its unregistered
	 * status, and our own status's link and count unchanged.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_lists_show_the_order_without_notices_from_our_files( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( self::OURS => 'In production' ), array( self::OURS => '#112233' ) );
		$this->create_order_in_gone_status( $hpos );
		$this->create_order( self::OURS );
		set_current_screen( $hpos ? 'woocommerce_page_wc-orders' : 'edit-shop_order' );

		$views  = array();
		$errors = $this->errors_from_our_files(
			function () use ( $hpos, &$views ) {
				$this->prepare_list( $hpos );
				$views = $this->views( $hpos );
				( new ListColours() )->enqueue();
			}
		);

		$this->assertSame( array(), $errors );
		$this->assertArrayNotHasKey( self::GONE, $views );
		$this->assertArrayHasKey( self::OURS, $views );
		$this->assertSame( 'In production (1)', trim( wp_strip_all_tags( $views[ self::OURS ] ) ) );

		// Our status's colour rule must be there, so the absence of the gone status's rule means something.
		$css = implode( "\n", (array) wp_styles()->get_data( self::HANDLE, 'after' ) );
		$this->assertStringContainsString( '.order-status.status-in-production', $css );
		$this->assertStringNotContainsString( 'gone-status', $css );
	}

	/**
	 * A shop manager with the nonce moves the order to one of ours: one note, no notice from our files.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_bulk_action_moves_the_order_and_adds_one_note( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( self::OURS => 'In production' ) );
		$id    = $this->create_order_in_gone_status( $hpos );
		$notes = $this->note_count( $id );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$result = 'not-reached';
		$errors = $this->errors_from_our_files(
			function () use ( $hpos, $id, &$result ) {
				$result = $this->run_bulk( $hpos, array( $id ), 'mark_in-production' );
			}
		);

		$this->assertSame( array(), $errors );
		$this->assertSame( 'ran', $result );
		$this->assertSame( 'in-production', wc_get_order( $id )->get_status() );
		$this->assertSame( $notes + 1, $this->note_count( $id ) );
	}
}
