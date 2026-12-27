<?php
/**
 * Bulk "Change status to …" actions on both orders lists (SPEC §8 F4, §13).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;
use Performant\OrderStatuses\Bulk\Actions;

/**
 * The menu entries, and running them through WooCommerce's own handlers (HPOS and classic).
 */
class BulkTest extends StatusTestCase {

	/**
	 * Make sure WooCommerce's roles and capabilities exist.
	 */
	public function set_up(): void {
		parent::set_up();
		\WC_Install::create_roles();
		wp_roles()->for_site();
	}

	/**
	 * Requests the tests set up.
	 */
	public function tear_down(): void {
		$_REQUEST = array();
		$_POST    = array();
		$_GET     = array();
		parent::tear_down();
	}

	/**
	 * The filter name of the bulk menu for the storage.
	 *
	 * @param bool $hpos True for HPOS.
	 */
	private function menu_filter( bool $hpos ): string {
		return $hpos ? 'bulk_actions-woocommerce_page_wc-orders' : 'bulk_actions-edit-shop_order';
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
	 * Create orders in a status.
	 *
	 * @param int    $count  How many.
	 * @param string $status The status.
	 * @return int[]
	 */
	private function create_orders( int $count, string $status = 'wc-processing' ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$order = wc_create_order();
			$order->set_status( $status );
			$order->save();
			$ids[] = $order->get_id();
		}

		return $ids;
	}

	/**
	 * An order of one virtual product.
	 */
	private function create_virtual_order(): int {
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->set_virtual( true );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_status( 'processing' );
		$order->save();

		return $order->get_id();
	}

	/**
	 * Run one step with the screen's two stops in place: a wp_die() or a redirect ends it.
	 *
	 * @param callable $step The step.
	 * @return string 'refused' when wp_die() ran, 'ran' when a redirect did, 'not-reached' when neither did.
	 */
	private function outcome( callable $step ): string {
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
			$step();
			return 'not-reached';
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_die_handler', $die_handler );
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/**
	 * Run the bulk action as the screen does, through the gate that decides it.
	 *
	 * @param bool   $hpos   True for HPOS.
	 * @param int[]  $ids    The order ids.
	 * @param string $nonce  The bulk nonce to send, or '' for none.
	 * @param string $action The bulk action.
	 * @return string 'ran', 'refused' (a gate stopped it) or 'not-reached'.
	 */
	private function run_bulk( bool $hpos, array $ids, string $nonce, string $action = 'mark_in-production' ): string {
		$_REQUEST = array(
			'action'   => $action,
			'id'       => $ids,
			'post'     => $ids,
			'_wpnonce' => $nonce,
		);

		if ( ! $hpos ) {
			// wp-admin/edit.php checks the nonce and the capability before WooCommerce's handler runs.
			$post_type = get_post_type_object( 'shop_order' );
			$gate      = $this->outcome(
				static function () use ( $post_type ) {
					check_admin_referer( 'bulk-posts' );
					if ( ! current_user_can( $post_type->cap->edit_posts ) ) {
						wp_die( 'Not allowed' );
					}
				}
			);
			if ( 'not-reached' !== $gate ) {
				return 'refused';
			}

			require_once WC_ABSPATH . 'includes/admin/list-tables/class-wc-admin-list-table-orders.php';
			( new \WC_Admin_List_Table_Orders() )->handle_bulk_actions( admin_url( 'edit.php?post_type=shop_order' ), $action, $ids );

			return 'ran';
		}

		$table = new ListTable();
		( new \ReflectionProperty( $table, 'order_type' ) )->setValue( $table, 'shop_order' );
		( new \ReflectionProperty( $table, 'wp_post_type' ) )->setValue( $table, get_post_type_object( 'shop_order' ) );

		return $this->outcome( array( $table, 'handle_bulk_actions' ) );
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
	 * The menu has the custom entry after WooCommerce's own, which stay.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_menu_has_the_entry_after_woocommerce_entries( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		Actions::register();

		$core = array(
			'mark_processing' => 'Change status to processing',
			'mark_completed'  => 'Change status to completed',
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WordPress's hook.
		$actions = apply_filters( $this->menu_filter( $hpos ), $core );

		$this->assertSame( 'Change status to In production', $actions['mark_in-production'] );
		$this->assertSame( array( 'mark_processing', 'mark_completed', 'mark_in-production' ), array_keys( $actions ) );
		$this->assertSame( 'Change status to processing', $actions['mark_processing'] );
	}

	/**
	 * A shop manager with the nonce moves three orders, one a virtual-only order, with one note each.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_shop_manager_changes_three_orders_with_one_note_each( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids   = array_merge( $this->create_orders( 2 ), array( $this->create_virtual_order() ) );
		$notes = array_map( array( $this, 'note_count' ), $ids );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->assertSame( 'ran', $this->run_bulk( $hpos, $ids, $this->bulk_nonce( $hpos ) ) );

		foreach ( $ids as $i => $id ) {
			$this->assertSame( 'in-production', wc_get_order( $id )->get_status() );
			$this->assertSame( $notes[ $i ] + 1, $this->note_count( $id ) );
		}
	}

	/**
	 * A customer, a shop manager without the nonce and one with a wrong nonce change nothing.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_refused_requests_change_nothing( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids   = $this->create_orders( 2 );
		$notes = array_map( array( $this, 'note_count' ), $ids );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		// HPOS's list table returns silently for a user without the capability, so nothing is refused or run.
		$this->assertSame( $hpos ? 'not-reached' : 'refused', $this->run_bulk( $hpos, $ids, $this->bulk_nonce( $hpos ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertSame( 'refused', $this->run_bulk( $hpos, $ids, '' ) );
		$this->assertSame( 'refused', $this->run_bulk( $hpos, $ids, wp_create_nonce( 'other' ) ) );

		foreach ( $ids as $i => $id ) {
			$this->assertSame( 'processing', wc_get_order( $id )->get_status() );
			$this->assertSame( $notes[ $i ], $this->note_count( $id ) );
		}
	}

	/**
	 * A status that is not registered changes nothing, even with a valid nonce.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_unregistered_status_changes_nothing( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids   = $this->create_orders( 2 );
		$notes = array_map( array( $this, 'note_count' ), $ids );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->run_bulk( $hpos, $ids, $this->bulk_nonce( $hpos ), 'mark_not-registered' );

		foreach ( $ids as $i => $id ) {
			$this->assertSame( 'processing', wc_get_order( $id )->get_status() );
			$this->assertSame( $notes[ $i ], $this->note_count( $id ) );
		}
	}

	/**
	 * The action makes no outside request.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_no_outbound_http_request( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids      = $this->create_orders( 1 );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->run_bulk( $hpos, $ids, $this->bulk_nonce( $hpos ) );

		$this->assertSame( 0, $requests );
	}
}
