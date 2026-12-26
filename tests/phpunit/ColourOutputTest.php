<?php
/**
 * Only a validated hex colour is ever printed (SPEC §6 Must never 8, §12 colour-output).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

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
}
