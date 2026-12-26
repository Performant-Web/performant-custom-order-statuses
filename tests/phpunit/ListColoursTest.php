<?php
/**
 * Status chips in their validated colour on the orders lists (SPEC §8 F2, F3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Display\ListColours;

/**
 * Covers where the stylesheet is enqueued and the text colour choice.
 */
class ListColoursTest extends StatusTestCase {

	private const HANDLE = 'perfstatus-order-list';

	public function set_up() {
		parent::set_up();
		wp_dequeue_style( self::HANDLE );
		wp_deregister_style( self::HANDLE );
	}

	public function tear_down() {
		unset( $_GET['action'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Store one coloured status.
	 *
	 * @param string $colour The colour.
	 */
	private function store_coloured( string $colour = '#3366cc' ): void {
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'    => 'wc-in-production',
					'label'  => 'In production',
					'colour' => $colour,
				),
			)
		);
		\Performant\OrderStatuses\Status\Repository::flush_cache();
	}

	/**
	 * The inline CSS attached to our handle.
	 */
	private function inline_css(): string {
		return implode( "\n", (array) wp_styles()->get_data( self::HANDLE, 'after' ) );
	}

	/**
	 * Screens that show the orders list.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function list_screens(): array {
		return array(
			'hpos'    => array( 'woocommerce_page_wc-orders' ),
			'classic' => array( 'edit-shop_order' ),
		);
	}

	/**
	 * Screens that are not the orders list.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function other_screens(): array {
		return array(
			'dashboard'      => array( 'dashboard' ),
			'product'        => array( 'edit-product' ),
			'our own screen' => array( 'woocommerce_page_perfstatus' ),
		);
	}

	/**
	 * The colour rule is printed on both orders lists.
	 *
	 * @dataProvider list_screens
	 *
	 * @param string $screen The screen id.
	 */
	public function test_orders_list_gets_the_colour_rule( string $screen ) {
		$this->store_coloured();
		set_current_screen( $screen );
		( new ListColours() )->enqueue();

		$this->assertTrue( wp_style_is( self::HANDLE, 'enqueued' ) );
		$this->assertStringContainsString(
			'.order-status.status-in-production{--perfstatus-bg:#3366cc;--perfstatus-fg:#ffffff',
			$this->inline_css()
		);
	}

	public function test_hpos_edit_screen_gets_nothing() {
		$this->store_coloured();
		$_GET['action'] = 'edit';
		set_current_screen( 'woocommerce_page_wc-orders' );
		( new ListColours() )->enqueue();

		$this->assertFalse( wp_style_is( self::HANDLE, 'enqueued' ) );
	}

	/**
	 * Nothing is enqueued elsewhere.
	 *
	 * @dataProvider other_screens
	 *
	 * @param string $screen The screen id.
	 */
	public function test_other_screens_enqueue_nothing( string $screen ) {
		$this->store_coloured();
		set_current_screen( $screen );
		( new ListColours() )->enqueue();

		$this->assertFalse( wp_style_is( self::HANDLE, 'enqueued' ) );
	}

	public function test_front_end_enqueues_nothing_and_reads_no_status() {
		global $wpdb;
		$this->store_coloured();
		set_current_screen( 'front' );
		\Performant\OrderStatuses\Status\Repository::flush_cache();
		wp_cache_flush();

		$before = $wpdb->num_queries;
		( new ListColours() )->enqueue();

		$this->assertFalse( wp_style_is( self::HANDLE, 'enqueued' ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_text_colour_is_chosen_by_contrast() {
		$this->assertSame( '#ffffff', ListColours::text_colour( '#3366cc' ) );
		$this->assertSame( '#000000', ListColours::text_colour( '#ffff00' ) );
		$this->assertSame( '#ffffff', ListColours::text_colour( '#000000' ) );
		$this->assertSame( '#000000', ListColours::text_colour( '#fff' ) );
		$this->assertSame( '#000000', ListColours::text_colour( '#ffffff' ) );
	}
}
