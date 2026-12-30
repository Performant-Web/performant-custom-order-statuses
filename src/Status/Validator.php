<?php
/**
 * Validates the fields of a custom status before anything is stored (SPEC §8 F1, F5, §9 component 3).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Status;

/**
 * Pure checks with no side effects. Refused input yields errors and no values, so nothing unchecked is
 * written. Output that prints a colour must use is_hex(), the one colour test (SPEC §6, Must never 8).
 */
final class Validator {

	private const LABEL_MAX = 100;
	private const TEXT_MAX  = 200;

	/**
	 * The colour forms accepted: #rgb or #rrggbb. The \z anchor matters: a plain $ would accept a
	 * trailing newline, which must never reach output.
	 */
	private const HEX_PATTERN = '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})\z/';

	/**
	 * Check the owner's input for one status.
	 *
	 * @param array<string, mixed> $input The raw fields: label, colour, email, subject, heading, paid, stock, reports.
	 * @return array{values: array<string, mixed>, errors: array<string, string>}
	 */
	public static function check( array $input ): array {
		$errors = array();
		$values = array();

		$label   = self::check_label( $input, $errors );
		$colour  = self::check_colour( $input, $errors );
		$subject = self::check_text( $input, 'subject', $errors );
		$heading = self::check_text( $input, 'heading', $errors );

		if ( array() === $errors ) {
			$values = array(
				'label'   => $label,
				'colour'  => $colour,
				'email'   => self::is_checked( $input['email'] ?? null ),
				'subject' => $subject,
				'heading' => $heading,
				'paid'    => self::is_checked( $input['paid'] ?? null ),
				'stock'   => self::is_checked( $input['stock'] ?? null ),
				'reports' => self::check_reports( $input['reports'] ?? null ),
			);
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Whether a colour is a valid hex value, exactly as given: no trimming, no other forms.
	 *
	 * @param mixed $colour The colour to test.
	 */
	public static function is_hex( $colour ): bool {
		return is_string( $colour ) && 1 === preg_match( self::HEX_PATTERN, $colour );
	}

	/**
	 * The label is required, plain text and at most LABEL_MAX characters.
	 *
	 * @param array<string, mixed>  $input  The raw fields.
	 * @param array<string, string> $errors Errors so far, by field; added to here.
	 */
	private static function check_label( array $input, array &$errors ): string {
		$label = self::trimmed( $input, 'label' );

		if ( '' === $label ) {
			$errors['label'] = __( 'Enter a name for the status.', 'performant-order-statuses' );
		} elseif ( self::has_markup( $label ) ) {
			$errors['label'] = __( "The name can't contain HTML.", 'performant-order-statuses' );
		} elseif ( mb_strlen( $label ) > self::LABEL_MAX ) {
			$errors['label'] = __( 'The name can be at most 100 characters.', 'performant-order-statuses' );
		}

		return sanitize_text_field( $label );
	}

	/**
	 * The colour is required and must be a valid hex value; it is stored lowercase.
	 *
	 * @param array<string, mixed>  $input  The raw fields.
	 * @param array<string, string> $errors Errors so far, by field; added to here.
	 */
	private static function check_colour( array $input, array &$errors ): string {
		$colour = strtolower( self::trimmed( $input, 'colour' ) );

		if ( ! self::is_hex( $colour ) ) {
			$errors['colour'] = __( 'Enter the colour as a hex value, such as #3366cc.', 'performant-order-statuses' );
		}

		return $colour;
	}

	/**
	 * The subject and heading are optional, plain text and at most TEXT_MAX characters. Empty means the
	 * default is used.
	 *
	 * @param array<string, mixed>  $input  The raw fields.
	 * @param string                $field  Either 'subject' or 'heading'.
	 * @param array<string, string> $errors Errors so far, by field; added to here.
	 */
	private static function check_text( array $input, string $field, array &$errors ): string {
		$text = self::trimmed( $input, $field );

		if ( self::has_markup( $text ) ) {
			$errors[ $field ] = __( "The subject and heading can't contain HTML.", 'performant-order-statuses' );
		} elseif ( mb_strlen( $text ) > self::TEXT_MAX ) {
			$errors[ $field ] = __( 'The subject and heading can be at most 200 characters.', 'performant-order-statuses' );
		}

		return sanitize_text_field( $text );
	}

	/**
	 * A field as a trimmed string; anything that is not a string reads as empty.
	 *
	 * @param array<string, mixed> $input The raw fields.
	 * @param string               $field The field name.
	 */
	private static function trimmed( array $input, string $field ): string {
		$value = $input[ $field ] ?? '';

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Any angle bracket, or anything WordPress would strip as a tag, counts as markup.
	 *
	 * @param string $text The trimmed text.
	 */
	private static function has_markup( string $text ): bool {
		return str_contains( $text, '<' )
			|| str_contains( $text, '>' )
			|| wp_strip_all_tags( $text ) !== $text;
	}

	/**
	 * The reports choice is exactly 'excluded' or 'actionable'; anything else is stored as ''.
	 *
	 * @param mixed $value The submitted value, or null when absent.
	 */
	private static function check_reports( $value ): string {
		return in_array( $value, array( 'excluded', 'actionable' ), true ) ? $value : '';
	}

	/**
	 * The email switch is a checkbox: present and '1' means on; anything else is off.
	 *
	 * @param mixed $value The submitted value, or null when absent.
	 */
	private static function is_checked( $value ): bool {
		return in_array( $value, array( '1', 1, true ), true );
	}
}
