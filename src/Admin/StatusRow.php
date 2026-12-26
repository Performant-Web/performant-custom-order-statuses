<?php
/**
 * One row of the list of statuses (SPEC §8 F1, F8).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

use Performant\OrderStatuses\Status\Validator;

/**
 * Prints a row: name with swatch, key, email state, and the links or the move state.
 */
final class StatusRow {

	/**
	 * Print one row.
	 *
	 * @param array<string, mixed>                  $status     The status.
	 * @param array{state: string, to: string}|null $move       Its move, if one is pending or failed.
	 * @param string                                $edit_url   The edit URL.
	 * @param string                                $delete_url The delete confirmation URL.
	 */
	public function render( array $status, ?array $move, string $edit_url, string $delete_url ): void {
		$colour = $status['colour'];
		// The swatch is built only from a validated hex value (SPEC §6), so it is safe to print.
		$swatch = Validator::is_hex( $colour ) ? '<span aria-hidden="true" style="display:inline-block;width:1em;height:1em;vertical-align:middle;margin-right:.4em;border:1px solid #c3c4c7;background:' . esc_attr( $colour ) . '"></span>' : '';

		echo '<tr><td>' . $swatch . esc_html( $status['label'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $swatch is escaped above.
		echo '<td><code>' . esc_html( $status['key'] ) . '</code></td>';
		echo '<td>' . esc_html( $status['email'] ? __( 'On', 'performant-order-statuses' ) : __( 'Off', 'performant-order-statuses' ) ) . '</td>';
		echo '<td>' . $this->actions( $move, $edit_url, $delete_url ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in actions().
	}

	/**
	 * The links or the state at the end of a row.
	 *
	 * @param array{state: string, to: string}|null $move       Its move.
	 * @param string                                $edit_url   The edit URL.
	 * @param string                                $delete_url The delete URL.
	 */
	private function actions( ?array $move, string $edit_url, string $delete_url ): string {
		if ( null !== $move && 'moving' === $move['state'] ) {
			$names = wc_get_order_statuses();
			/* translators: %s: the label of the status the orders move to. */
			return esc_html( sprintf( __( 'Moving orders to %s…', 'performant-order-statuses' ), $names[ $move['to'] ] ?? $move['to'] ) );
		}

		$html = '';
		if ( null !== $move ) {
			$html = esc_html__( 'The move stopped. Delete again to continue.', 'performant-order-statuses' ) . ' ';
		}

		return $html . '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'performant-order-statuses' ) . '</a> | <a href="' . esc_url( $delete_url ) . '">' . esc_html__( 'Delete', 'performant-order-statuses' ) . '</a>';
	}

	/**
	 * The moving notice: the count and target from the redirect, or the generic sentence without them.
	 */
	public function moving_message(): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only; nothing is written.
		$n  = isset( $_GET['perfstatus_moving'] ) && is_string( $_GET['perfstatus_moving'] ) ? sanitize_text_field( wp_unslash( $_GET['perfstatus_moving'] ) ) : '';
		$to = isset( $_GET['perfstatus_to'] ) && is_string( $_GET['perfstatus_to'] ) ? sanitize_text_field( wp_unslash( $_GET['perfstatus_to'] ) ) : '';
        // phpcs:enable
		if ( ! ctype_digit( $n ) || '' === $to ) {
			return __( 'The orders are being moved. The status is deleted once every order is moved.', 'performant-order-statuses' );
		}

		$names = wc_get_order_statuses();
		return sprintf(
			/* translators: 1: number of orders, 2: label of the status they move to. */
			_n( 'Moving %1$s order to %2$s. The status is deleted once every order is moved.', 'Moving %1$s orders to %2$s. The status is deleted once every order is moved.', (int) $n, 'performant-order-statuses' ),
			number_format_i18n( (int) $n ),
			$names[ $to ] ?? $to
		);
	}
}
