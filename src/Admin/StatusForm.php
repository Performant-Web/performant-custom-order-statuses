<?php
/**
 * The add and edit form of the Order Statuses screen (SPEC §8 F1, F10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

use Performant\OrderStatuses\Email\StatusEmail;
use Performant\OrderStatuses\Status\Validator;

/**
 * Prints the form. Saving is StatusScreen's job; the key is shown, never edited (SPEC §6).
 */
final class StatusForm {

	private const DEFAULT_COLOUR = '#3366cc';
	private const FIELDS         = array( 'label', 'colour', 'subject', 'heading' );

	/**
	 * The add or edit form. After a refused or failed save it shows the entered values and the messages.
	 *
	 * @param array<string, mixed> $status   The stored status, or empty when adding.
	 * @param string               $key      The key being edited, or '' when adding.
	 * @param string               $back_url The list URL.
	 */
	public function render( array $status, string $key, string $back_url ): void {
		[ $values, $errors ] = $this->state( $status );

		$title = '' === $key ? __( 'Add status', 'performant-order-statuses' ) : __( 'Edit status', 'performant-order-statuses' );
		$hex   = Validator::is_hex( $values['colour'] ) ? strtolower( $values['colour'] ) : self::DEFAULT_COLOUR;
		$hex   = 4 === strlen( $hex ) ? '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3] : $hex;

		echo '<h1>' . esc_html( $title ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( StatusScreen::ACTION ) . '">';
		wp_nonce_field( StatusScreen::ACTION );
		if ( '' !== $key ) {
			echo '<input type="hidden" name="key" value="' . esc_attr( $key ) . '">';
		}
		echo '<table class="form-table" role="presentation">';
		if ( '' !== $key ) {
			$this->row( 'key', __( 'Key', 'performant-order-statuses' ), '<code id="perfstatus-key">' . esc_html( $key ) . '</code>' );
		}
		$this->row( 'label', __( 'Name', 'performant-order-statuses' ), $this->text( 'label', $values['label'], true ), $errors['label'] ?? '' );
		$this->row(
			'colour',
			__( 'Colour', 'performant-order-statuses' ),
			'<input type="color" id="perfstatus-colour" name="colour" value="' . esc_attr( $hex ) . '" oninput="this.nextElementSibling.textContent=this.value"> <code>' . esc_html( $hex ) . '</code>',
			$errors['colour'] ?? ''
		);
		$this->row(
			'email',
			__( 'Email', 'performant-order-statuses' ),
			'<label><input type="checkbox" id="perfstatus-email" name="email" value="1"' . checked( (bool) $values['email'], true, false ) . '> ' . esc_html__( 'Email the customer when an order moves to this status', 'performant-order-statuses' ) . '</label>'
		);
		$this->row( 'subject', __( 'Email subject', 'performant-order-statuses' ), $this->text( 'subject', $values['subject'], false, self::email_default( 'subject' ) ), $errors['subject'] ?? '' );
		$this->row( 'heading', __( 'Email heading', 'performant-order-statuses' ), $this->text( 'heading', $values['heading'], false, self::email_default( 'heading' ) ), $errors['heading'] ?? '' );
		$this->switch_rows( $values );
		echo '</table>';
		submit_button( __( 'Save status', 'performant-order-statuses' ) );
		echo '<p><a href="' . esc_url( $back_url ) . '">' . esc_html__( 'Back to the list', 'performant-order-statuses' ) . '</a></p></form>';
	}

	/**
	 * The rows of the paid, stock and analytics switches (SPEC §7, v0.3).
	 *
	 * @param array<string, mixed> $values The values to show.
	 */
	private function switch_rows( array $values ): void {
		$this->row(
			'paid',
			__( 'Paid', 'performant-order-statuses' ),
			'<label><input type="checkbox" id="perfstatus-paid" name="paid" value="1"' . checked( (bool) $values['paid'], true, false ) . '> ' . esc_html__( 'Count orders in this status as paid', 'performant-order-statuses' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Orders already in this status count as paid as soon as you save.', 'performant-order-statuses' ) . '</p>'
		);
		$this->row(
			'stock',
			__( 'Stock', 'performant-order-statuses' ),
			'<label><input type="checkbox" id="perfstatus-stock" name="stock" value="1"' . checked( (bool) $values['stock'], true, false ) . '> ' . esc_html__( "Reduce stock when an order moves to this status, and restore it when the order moves to a status that doesn't", 'performant-order-statuses' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Only orders moved after you turn this on.', 'performant-order-statuses' ) . '</p>'
		);
		$options = array(
			''           => __( 'As WooCommerce treats any other status', 'performant-order-statuses' ),
			'excluded'   => __( 'Leave out of Analytics', 'performant-order-statuses' ),
			'actionable' => __( 'Show as needing action', 'performant-order-statuses' ),
		);
		$select  = '<select id="perfstatus-reports" name="reports">';
		foreach ( $options as $value => $text ) {
			$select .= '<option value="' . esc_attr( $value ) . '"' . selected( $values['reports'], $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		$this->row( 'reports', __( 'Analytics', 'performant-order-statuses' ), $select . '</select>' );
	}

	/**
	 * The notice at the top of a form that was refused or failed.
	 *
	 * @param array<string, string> $errors The messages by field.
	 * @param bool                  $failed Whether the write itself failed.
	 */
	private function render_errors( array $errors, bool $failed ): void {
		echo '<div class="notice notice-error">';
		if ( $failed ) {
			echo '<p>' . esc_html__( "The status couldn't be saved. Please try again.", 'performant-order-statuses' ) . '</p>';
		}
		foreach ( $errors as $message ) {
			echo '<p>' . esc_html( $message ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * One row of the form table. The control is already escaped HTML.
	 *
	 * @param string $id      The field id suffix.
	 * @param string $label   The row label.
	 * @param string $control Escaped HTML for the control.
	 * @param string $error   The message for this field, if any.
	 */
	private function row( string $id, string $label, string $control, string $error = '' ): void {
		echo '<tr><th scope="row"><label for="perfstatus-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		if ( '' !== $error ) {
			echo '<p class="description" style="color:#b32d2e">' . esc_html( $error ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * A text input, escaped.
	 *
	 * @param string $name        The field name.
	 * @param mixed  $value       The value.
	 * @param bool   $required    Whether the browser should require it.
	 * @param string $placeholder The placeholder, or '' for none.
	 */
	private function text( string $name, $value, bool $required = false, string $placeholder = '' ): string {
		$extra = ( $required ? ' required' : '' ) . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' );

		return '<input type="text" class="regular-text" id="perfstatus-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . $extra . '>';
	}

	/**
	 * The email's default subject or heading, used when the field is left empty. StatusEmail extends
	 * WooCommerce's WC_Email, so it is only asked when WooCommerce is loaded.
	 *
	 * @param string $field 'subject' or 'heading'.
	 */
	private static function email_default( string $field ): string {
		if ( ! class_exists( 'WC_Email' ) ) {
			return '';
		}

		return 'subject' === $field ? StatusEmail::default_subject() : StatusEmail::default_heading();
	}

	/**
	 * The values to show and the messages. After a refused or failed save, the entered values come back.
	 *
	 * @param array<string, mixed> $status The stored status, or empty when adding.
	 * @return array{0: array<string, mixed>, 1: array<string, string>}
	 */
	private function state( array $status ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$failed = isset( $_GET['perfstatus_error'] ) && is_string( $_GET['perfstatus_error'] ) ? sanitize_text_field( wp_unslash( $_GET['perfstatus_error'] ) ) : '';
		$values = $status + array(
			'label'   => '',
			'colour'  => self::DEFAULT_COLOUR,
			'email'   => false,
			'subject' => '',
			'heading' => '',
			'paid'    => false,
			'stock'   => false,
			'reports' => '',
		);
		$errors = array();

		if ( '' !== $failed ) {
			$values = $this->from_query() + $values;
			// Re-check the entered values: the messages are the validator's, not copied through the URL.
			$errors = 'save' === $failed ? array() : Validator::check( $values )['errors'];
			$this->render_errors( $errors, 'save' === $failed );
		}

		return array( $values, $errors );
	}

	/**
	 * The entered values the redirect carried, sanitised.
	 *
	 * @return array<string, mixed>
	 */
	private function from_query(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		$values  = array(
			'email'   => isset( $_GET['email'] ) && '1' === $_GET['email'],
			'paid'    => isset( $_GET['paid'] ) && '1' === $_GET['paid'],
			'stock'   => isset( $_GET['stock'] ) && '1' === $_GET['stock'],
			'reports' => '',
		);
		$reports = isset( $_GET['reports'] ) && is_string( $_GET['reports'] ) ? sanitize_text_field( wp_unslash( $_GET['reports'] ) ) : '';
		if ( in_array( $reports, array( 'excluded', 'actionable' ), true ) ) {
			$values['reports'] = $reports;
		}
		// phpcs:enable
		foreach ( self::FIELDS as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			$values[ $field ] = isset( $_GET[ $field ] ) && is_string( $_GET[ $field ] ) ? sanitize_text_field( wp_unslash( $_GET[ $field ] ) ) : '';
		}

		return $values;
	}
}
