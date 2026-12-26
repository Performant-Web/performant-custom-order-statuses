<?php
/**
 * The delete confirmation of the Order Statuses screen (SPEC §8 F8).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

/**
 * Prints the page. Deleting is StatusScreen's handler and Delete\Mover's job.
 */
final class DeleteForm {

	public const ACTION = 'perfstatus_delete';

	/**
	 * The confirmation page.
	 *
	 * @param array<string, mixed> $status The stored status.
	 * @param int                  $count  How many orders have it.
	 * @param bool                 $error  Whether to show "choose a status" (a refused post).
	 * @param string               $back   The list URL.
	 */
	public function render( array $status, int $count, bool $error, string $back ): void {
		$key = (string) $status['key'];

		echo '<h1>' . esc_html__( 'Delete status', 'performant-order-statuses' ) . '</h1>';
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Choose the status to move the orders to.', 'performant-order-statuses' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="key" value="' . esc_attr( $key ) . '">';

		if ( 0 === $count ) {
			/* translators: %s: the label of the status. */
			echo '<p>' . esc_html( sprintf( __( 'Delete the status %s? No orders have it.', 'performant-order-statuses' ), $status['label'] ) ) . '</p>';
			$button = __( 'Delete status', 'performant-order-statuses' );
		} else {
			$this->render_choice( $status, $count );
			$button = __( 'Move orders and delete', 'performant-order-statuses' );
		}

		submit_button( $button, 'primary', 'submit', false );
		echo ' <a href="' . esc_url( $back ) . '" class="button">' . esc_html__( 'Cancel', 'performant-order-statuses' ) . '</a></form>';
	}

	/**
	 * The count, the required choice of a target and the note about emails.
	 *
	 * @param array<string, mixed> $status The stored status.
	 * @param int                  $count  How many orders have it.
	 */
	private function render_choice( array $status, int $count ): void {
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: number of orders, 2: the label of the status. */
				_n( '%1$d order has the status %2$s. Before it is deleted, it is moved to the status you choose.', '%1$d orders have the status %2$s. Before it is deleted, they are moved to the status you choose.', $count, 'performant-order-statuses' ),
				$count,
				$status['label']
			)
		) . '</p>';
		echo '<p><label for="perfstatus-to">' . esc_html__( 'Move them to', 'performant-order-statuses' ) . '</label> ';
		echo '<select id="perfstatus-to" name="to" required><option value="">' . esc_html__( 'Choose a status', 'performant-order-statuses' ) . '</option>';
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			if ( $slug !== $status['key'] ) {
				echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</option>';
			}
		}
		echo '</select></p>';
		echo '<p>' . esc_html__( 'Each order gets a note, and customers get the email the new status sends, if that email is on.', 'performant-order-statuses' ) . '</p>';
	}
}
