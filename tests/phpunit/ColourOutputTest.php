<?php
/**
 * Only a validated hex colour is ever printed (SPEC §6 Must never 8, §12 colour-output).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Display\ListColours;
use Performant\OrderStatuses\Status\Repository;
use Performant\OrderStatuses\Status\Validator;
use WP_UnitTestCase;

/**
 * Covers the one colour test every printer uses.
 */
class ColourOutputTest extends WP_UnitTestCase {

	/**
	 * Colours that are valid hex and may be printed.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function valid_colours(): array {
		return array(
			'three digit'      => array( '#fff' ),
			'six digit'        => array( '#3366cc' ),
			'six digit upper'  => array( '#3366CC' ),
			'mixed case three' => array( '#AbC' ),
		);
	}

	/**
	 * Strings that must never reach output as a colour.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function hostile_colours(): array {
		return array(
			'word'             => array( 'red' ),
			'five digits'      => array( '#12345' ),
			'not hex'          => array( '#ggg' ),
			'rgb function'     => array( 'rgb(0,0,0)' ),
			'css injection'    => array( '#fff;}body{display:none' ),
			'leading space'    => array( ' #fff' ),
			'trailing newline' => array( "#fff\n" ),
			'script tag'       => array( '<script>alert(1)</script>' ),
			'empty'            => array( '' ),
			'url function'     => array( 'url(https://example.test/x)' ),
		);
	}

	/**
	 * A valid hex colour is accepted.
	 *
	 * @dataProvider valid_colours
	 *
	 * @param string $colour The colour to test.
	 */
	public function test_is_hex_accepts_three_and_six_digit_hex( string $colour ) {
		$this->assertTrue( Validator::is_hex( $colour ) );
	}

	/**
	 * A hostile or malformed string is refused.
	 *
	 * @dataProvider hostile_colours
	 *
	 * @param string $colour The colour to test.
	 */
	public function test_is_hex_refuses_every_hostile_string( string $colour ) {
		$this->assertFalse( Validator::is_hex( $colour ) );
	}

	/**
	 * The inline CSS the orders list prints for the given stored entries.
	 *
	 * @param array<int, array<string, string>> $entries Stored entries, written to the option directly.
	 */
	private function css_for( array $entries ): string {
		wp_dequeue_style( 'perfstatus-order-list' );
		wp_deregister_style( 'perfstatus-order-list' );
		update_option( 'perfstatus_statuses', $entries );
		Repository::flush_cache();
		set_current_screen( 'edit-shop_order' );
		( new ListColours() )->enqueue();

		return implode( "\n", (array) wp_styles()->get_data( 'perfstatus-order-list', 'after' ) );
	}

	public function tear_down() {
		set_current_screen( 'front' );
		delete_option( 'perfstatus_statuses' );
		Repository::flush_cache();
		parent::tear_down();
	}

	public function test_a_stored_hostile_colour_prints_no_rule() {
		$css = $this->css_for(
			array(
				array(
					'key'    => 'wc-evil',
					'label'  => 'Evil',
					'colour' => '#fff;}body{display:none',
				),
			)
		);

		$this->assertStringNotContainsString( 'status-evil', $css );
		$this->assertStringNotContainsString( ';}body', $css );
		$this->assertStringNotContainsString( 'display', $css );
	}

	public function test_a_hostile_key_prints_only_safe_characters_in_the_selector() {
		$css = $this->css_for(
			array(
				array(
					'key'    => 'wc-a"><script>',
					'label'  => 'X',
					'colour' => '#3366cc',
				),
			)
		);

		$this->assertSame( 1, preg_match( '/\.status-([^{]*)\{/', $css, $m ) );
		$this->assertSame( 1, preg_match( '/^[A-Za-z0-9_-]+$/', $m[1] ) );
		foreach ( array( '<', '>', '"' ) as $char ) {
			$this->assertStringNotContainsString( $char, $css );
		}
	}
}
