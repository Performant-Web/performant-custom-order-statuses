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
	 * Run the bulk action as the list does. Returns true when it ran, false when it was refused.
	 *
	 * @param bool   $hpos  True for HPOS.
	 * @param int[]  $ids   The order ids.
	 * @param string $nonce The bulk nonce to send, or '' for none.
	 */
	private function run_bulk( bool $hpos, array $ids, string $nonce ): bool {
		if ( ! $hpos ) {
			// On the classic screen wp-admin/edit.php checks the capability and the nonce before this runs.
			if ( ! $this->can_edit_orders() || '' === $nonce ) {
				return false;
			}
			require_once WC_ABSPATH . 'includes/admin/list-tables/class-wc-admin-list-table-orders.php';
			( new \WC_Admin_List_Table_Orders() )->handle_bulk_actions( admin_url( 'edit.php?post_type=shop_order' ), 'mark_in-production', $ids );

			return true;
		}

		$_REQUEST = array(
			'action'   => 'mark_in-production',
			'id'       => $ids,
			'_wpnonce' => $nonce,
		);
		$stop     = static function () {
			throw new \RuntimeException( 'stop' );
		};
		add_filter( 'wp_redirect', $stop ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress hook.
		add_filter( 'wp_die_handler', static fn() => $stop );

		$table = new ListTable();
		( new \ReflectionProperty( $table, 'order_type' ) )->setValue( $table, 'shop_order' );
		( new \ReflectionProperty( $table, 'wp_post_type' ) )->setValue( $table, get_post_type_object( 'shop_order' ) );

		$ran = false;
		try {
			$table->handle_bulk_actions();
		} catch ( \RuntimeException $e ) {
			$ran = true;
		}
		remove_filter( 'wp_redirect', $stop );

		return $ran && '' !== $nonce && $this->can_edit_orders();
	}

	/**
	 * Whether the current user may edit other users' orders.
	 */
	private function can_edit_orders(): bool {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capability.
		return current_user_can( 'edit_others_shop_orders' );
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

		$this->assertTrue( $this->run_bulk( $hpos, $ids, wp_create_nonce( 'bulk-orders' ) ) );

		foreach ( $ids as $i => $id ) {
			$this->assertSame( 'in-production', wc_get_order( $id )->get_status() );
			$this->assertSame( $notes[ $i ] + 1, $this->note_count( $id ) );
		}
	}

	/**
	 * A customer, and a shop manager without the nonce, change nothing.
	 *
	 * @dataProvider storages
	 *
	 * @param bool $hpos True for HPOS.
	 */
	public function test_customer_and_missing_nonce_change_nothing( bool $hpos ) {
		$this->use_storage( $hpos );
		$this->store( array( 'wc-in-production' => 'In production' ) );
		$ids   = $this->create_orders( 2 );
		$notes = array_map( array( $this, 'note_count' ), $ids );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertFalse( $this->run_bulk( $hpos, $ids, wp_create_nonce( 'bulk-orders' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertFalse( $this->run_bulk( $hpos, $ids, '' ) );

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

		$this->run_bulk( $hpos, $ids, wp_create_nonce( 'bulk-orders' ) );

		$this->assertSame( 0, $requests );
	}
}
