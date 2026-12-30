<?php
/**
 * Status\Validator: label, colour and email fields, with their messages (SPEC §8 F1, F5, §9 component 3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\Validator;
use WP_UnitTestCase;

/**
 * Covers the accepted and refused forms of each field, and that refused input yields no values.
 */
class ValidatorTest extends WP_UnitTestCase {

	private const LABEL_MESSAGE  = 'Enter a name for the status.';
	private const MARKUP_MESSAGE = 'The name can\'t contain HTML.';
	private const LENGTH_MESSAGE = 'The name can be at most 100 characters.';
	private const COLOUR_MESSAGE = 'Enter the colour as a hex value, such as #3366cc.';
	private const TEXT_MARKUP    = 'The subject and heading can\'t contain HTML.';
	private const TEXT_LENGTH    = 'The subject and heading can be at most 200 characters.';

	private function valid( array $overrides = array() ): array {
		return array_merge(
			array(
				'label'  => 'In production',
				'colour' => '#3366CC',
			),
			$overrides
		);
	}

	public function test_a_valid_status_gives_normalised_values_and_no_errors() {
		$result = Validator::check( $this->valid() );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame(
			array(
				'label'   => 'In production',
				'colour'  => '#3366cc',
				'email'   => false,
				'subject' => '',
				'heading' => '',
				'paid'    => false,
				'stock'   => false,
				'reports' => '',
			),
			$result['values']
		);
	}

	public function test_empty_or_blank_labels_are_refused_with_one_label_error() {
		foreach ( array( '', '   ' ) as $label ) {
			$result = Validator::check( $this->valid( array( 'label' => $label ) ) );

			$this->assertSame( array( 'label' => self::LABEL_MESSAGE ), $result['errors'] );
			$this->assertSame( array(), $result['values'] );
		}
	}

	public function test_labels_with_markup_are_refused() {
		foreach ( array( '<b>Hot</b>', 'a > b' ) as $label ) {
			$result = Validator::check( $this->valid( array( 'label' => $label ) ) );

			$this->assertSame( array( 'label' => self::MARKUP_MESSAGE ), $result['errors'], $label );
			$this->assertSame( array(), $result['values'] ?? array(), $label );
		}
	}

	public function test_a_101_character_label_is_refused_and_a_100_character_one_is_kept() {
		$too_long = Validator::check( $this->valid( array( 'label' => str_repeat( 'a', 101 ) ) ) );
		$this->assertSame( array( 'label' => self::LENGTH_MESSAGE ), $too_long['errors'] );

		$at_limit = Validator::check( $this->valid( array( 'label' => str_repeat( 'a', 100 ) ) ) );
		$this->assertSame( array(), $at_limit['errors'] );
	}

	public function test_three_and_six_digit_hex_colours_pass_and_are_lowercased() {
		$this->assertSame( '#abc', Validator::check( $this->valid( array( 'colour' => '#ABC' ) ) )['values']['colour'] );
		$this->assertSame( '#a1b2c3', Validator::check( $this->valid( array( 'colour' => '#A1B2C3' ) ) )['values']['colour'] );
	}

	public function test_only_the_trimmed_short_hex_passes_among_the_bad_colours() {
		$bad = array( 'red', '#12345', '#ggg', 'rgb(0,0,0)', '#fff;}body{display:none', '' );
		foreach ( $bad as $colour ) {
			$result = Validator::check( $this->valid( array( 'colour' => $colour ) ) );
			$this->assertSame( array( 'colour' => self::COLOUR_MESSAGE ), $result['errors'], $colour );
			$this->assertSame( array(), $result['values'] ?? array(), $colour );
		}

		$trimmed = Validator::check( $this->valid( array( 'colour' => ' #fff ' ) ) );
		$this->assertSame( array(), $trimmed['errors'] );
		$this->assertSame( '#fff', $trimmed['values']['colour'] );
	}

	public function test_email_is_true_only_for_the_checked_value() {
		$this->assertTrue( Validator::check( $this->valid( array( 'email' => '1' ) ) )['values']['email'] );
		$this->assertFalse( Validator::check( $this->valid() )['values']['email'] );
		$this->assertFalse( Validator::check( $this->valid( array( 'email' => '0' ) ) )['values']['email'] );
	}

	public function test_paid_and_stock_are_true_only_for_the_checked_value() {
		foreach ( array( 'paid', 'stock' ) as $field ) {
			$this->assertTrue( Validator::check( $this->valid( array( $field => '1' ) ) )['values'][ $field ] );
			$this->assertFalse( Validator::check( $this->valid() )['values'][ $field ] );
			$this->assertFalse( Validator::check( $this->valid( array( $field => 'yes' ) ) )['values'][ $field ] );
		}
	}

	public function test_reports_keeps_the_two_choices_and_stores_empty_for_anything_else() {
		foreach ( array( 'excluded', 'actionable' ) as $choice ) {
			$this->assertSame( $choice, Validator::check( $this->valid( array( 'reports' => $choice ) ) )['values']['reports'] );
		}
		foreach ( array( 'yes', '<b>', array( 'excluded' ), '' ) as $bad ) {
			$result = Validator::check( $this->valid( array( 'reports' => $bad ) ) );
			$this->assertSame( array(), $result['errors'] );
			$this->assertSame( '', $result['values']['reports'] );
		}
	}

	public function test_a_subject_with_markup_is_refused_and_a_long_heading_is_refused() {
		$markup = Validator::check( $this->valid( array( 'subject' => '<script>x</script>' ) ) );
		$this->assertSame( array( 'subject' => self::TEXT_MARKUP ), $markup['errors'] );
		$this->assertSame( array(), $markup['values'] ?? array() );

		$long = Validator::check( $this->valid( array( 'heading' => str_repeat( 'h', 201 ) ) ) );
		$this->assertSame( array( 'heading' => self::TEXT_LENGTH ), $long['errors'] );
	}

	public function test_a_subject_and_heading_with_placeholders_are_kept() {
		$result = Validator::check(
			$this->valid(
				array(
					'subject' => 'Your order {order_number} is ready',
					'heading' => '{site_title}',
				)
			)
		);

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 'Your order {order_number} is ready', $result['values']['subject'] );
		$this->assertSame( '{site_title}', $result['values']['heading'] );
	}
}
