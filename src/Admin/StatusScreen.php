<?php
/**
 * WooCommerce → Order Statuses: the list of custom statuses and the add and edit forms (SPEC §8 F1, F10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Status\KeyMaker;
use Performant\OrderStatuses\Status\Repository;
use Performant\OrderStatuses\Status\Validator;

/**
 * Owns the screen, its forms and the save handler. The key of a status is shown, never edited (SPEC §6).
 */
final class StatusScreen {

	public const PAGE   = 'perfstatus';
	public const ACTION = 'perfstatus_save';

	private const FIELDS = array( 'label', 'colour', 'subject', 'heading' );

	/**
	 * Hook the menu and the save handler. Called only in the admin.
	 */
	public static function register(): void {
		$screen = new self();
		add_action( 'admin_menu', array( $screen, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $screen, 'handle_save' ) );
		add_action( 'admin_post_' . DeleteForm::ACTION, array( $screen, 'handle_delete' ) );
	}

	/**
	 * The only menu entry, under WooCommerce. Without WooCommerce there is no parent, so no menu.
	 */
	public function add_menu(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_submenu_page(
			'woocommerce',
			__( 'Order Statuses', 'performant-order-statuses' ),
			__( 'Order Statuses', 'performant-order-statuses' ),
			'manage_woocommerce', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Save the add or edit form, then redirect. Nothing is stored unless every check passes.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-order-statuses' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$post = wp_unslash( $_POST );
		$key  = isset( $post['key'] ) && is_string( $post['key'] ) ? $post['key'] : '';
		$repo = new Repository();

		if ( '' !== $key && null === $repo->get( $key ) ) {
			$this->redirect( $this->target( $key ) );
		}

		$result = Validator::check( $post );
		$back   = $this->entered( $post ) + $this->target( $key );

		if ( array() !== $result['errors'] ) {
			$this->redirect( $back + array( 'perfstatus_error' => implode( ',', array_keys( $result['errors'] ) ) ) );
		}

		$values = $result['values'];
		$saved  = '' === $key
			? $repo->add( array( 'key' => ( new KeyMaker() )->make( $values['label'] ) ) + $values )
			: $repo->update( $key, $values );

		if ( ! $saved ) {
			$this->redirect( $back + array( 'perfstatus_error' => 'save' ) );
		}

		$this->redirect( array( 'perfstatus_saved' => '1' ) );
	}

	/**
	 * Delete a status: start the move of its orders, which removes it once none is left.
	 */
	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-order-statuses' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( DeleteForm::ACTION );

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		$key = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$to  = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
        // phpcs:enable

		if ( null === ( new Repository() )->get( $key ) ) {
			$this->redirect( $this->delete_target( $key ) );
		}

		$orders = Mover::count( $key );
		$to     = 0 === $orders && '' === $to ? 'wc-completed' : $to; // No orders: any valid target will do.

		// One move at a time: a second POST must not queue another target (SPEC §6).
		$running = Mover::state( $key );
		if ( 'moving' === ( $running['state'] ?? '' ) ) {
			$this->redirect( $this->moving_args( $orders, $running['to'] ) );
		}

		$result = Mover::start( $key, $to );
		if ( 'invalid' === $result ) {
			$this->redirect( $this->delete_target( $key ) + array( 'perfstatus_error' => 'target' ) );
		}

		$this->redirect( 'moving' === $result ? $this->moving_args( $orders, $to ) : array( 'perfstatus_' . $result => '1' ) );
	}

	/**
	 * The query args of the moving notice.
	 *
	 * @param int    $orders How many orders are to move.
	 * @param string $to     The target status key.
	 * @return array<string, string>
	 */
	private function moving_args( int $orders, string $to ): array {
		return array(
			'perfstatus_moving' => (string) $orders,
			'perfstatus_to'     => $to,
		);
	}

	/**
	 * The screen: the list, or the add or edit form.
	 */
	public function render_page(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only; nothing is written.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$key    = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$notice = isset( $_GET['perfstatus_saved'] ) ? 'saved' : ( isset( $_GET['perfstatus_deleted'] ) ? 'deleted' : ( isset( $_GET['perfstatus_moving'] ) ? 'moving' : '' ) );
		$error  = isset( $_GET['perfstatus_error'] );
        // phpcs:enable

		echo '<div class="wrap">';
		if ( 'add' === $action ) {
			( new StatusForm() )->render( array(), '', $this->url( array() ) );
		} elseif ( 'edit' === $action ) {
			$status = ( new Repository() )->get( $key );
			null === $status ? $this->render_missing() : ( new StatusForm() )->render( $status, $key, $this->url( array() ) );
		} elseif ( 'delete' === $action ) {
			$this->render_delete( $key, $error );
		} else {
			$this->render_list( $notice );
		}
		echo '</div>';
	}

	/**
	 * The list of statuses, or the empty state.
	 *
	 * @param string $notice 'saved', 'deleted', 'moving' or '' for no notice.
	 */
	private function render_list( string $notice ): void {
		$statuses = ( new Repository() )->all();
		$add_url  = $this->url( array( 'action' => 'add' ) );

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Order Statuses', 'performant-order-statuses' ) . '</h1> ';
		echo '<a href="' . esc_url( $add_url ) . '" class="page-title-action">' . esc_html__( 'Add status', 'performant-order-statuses' ) . '</a><hr class="wp-header-end">';
		( new Notices() )->render();

		$messages = array(
			'saved'   => __( 'Status saved.', 'performant-order-statuses' ),
			'deleted' => __( 'Status deleted.', 'performant-order-statuses' ),
			'moving'  => ( new StatusRow() )->moving_message(),
		);
		if ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
		}

		if ( array() === $statuses ) {
			echo '<p>' . esc_html__( 'No custom statuses yet. Add one to name a stage your orders go through.', 'performant-order-statuses' ) . '</p>';
			echo '<p><a href="' . esc_url( $add_url ) . '" class="button button-primary">' . esc_html__( 'Add status', 'performant-order-statuses' ) . '</a></p>';
			( new ScreenFoot() )->render();
			return;
		}

		$moves = Mover::states();
		$row   = new StatusRow();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'performant-order-statuses' ), __( 'Key', 'performant-order-statuses' ), __( 'Customer email', 'performant-order-statuses' ), '' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $statuses as $status ) {
			$row->render(
				$status,
				$moves[ $status['key'] ] ?? null,
				$this->url( $this->target( $status['key'] ) ),
				$this->url( $this->delete_target( $status['key'] ) )
			);
		}
		echo '</tbody></table>';
		( new ScreenFoot() )->render( $moves );
	}

	/**
	 * The delete confirmation for a key, or the missing page.
	 *
	 * @param string $key   The status key.
	 * @param bool   $error Whether a refused post sent us back.
	 */
	private function render_delete( string $key, bool $error ): void {
		$status = ( new Repository() )->get( $key );
		null === $status
			? $this->render_missing()
			: ( new DeleteForm() )->render( $status, Mover::count( $key ), $error, $this->url( array() ) );
	}

	/**
	 * The query args for the delete confirmation of a key.
	 *
	 * @param string $key The key.
	 * @return array<string, string>
	 */
	private function delete_target( string $key ): array {
		return array(
			'action' => 'delete',
			'key'    => $key,
		);
	}

	/**
	 * The shown-again notice for a key that no longer exists.
	 */
	private function render_missing(): void {
		echo '<h1>' . esc_html__( 'Order Statuses', 'performant-order-statuses' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'That status no longer exists.', 'performant-order-statuses' ) . '</p></div>';
		echo '<p><a href="' . esc_url( $this->url( array() ) ) . '">' . esc_html__( 'Back to the list', 'performant-order-statuses' ) . '</a></p>';
	}

	/**
	 * The entered values from a posted form, as query args for the redirect back.
	 *
	 * @param array<string, mixed> $post The unslashed post.
	 * @return array<string, string>
	 */
	private function entered( array $post ): array {
		$args = array();
		foreach ( self::FIELDS as $field ) {
			$args[ $field ] = isset( $post[ $field ] ) && is_string( $post[ $field ] ) ? sanitize_text_field( $post[ $field ] ) : '';
		}
		foreach ( array( 'email', 'paid', 'stock' ) as $switch ) {
			if ( isset( $post[ $switch ] ) && '1' === $post[ $switch ] ) {
				$args[ $switch ] = '1';
			}
		}
		if ( isset( $post['reports'] ) && in_array( $post['reports'], array( 'excluded', 'actionable' ), true ) ) {
			$args['reports'] = $post['reports'];
		}

		return $args;
	}

	/**
	 * The query args for the add form, or for the edit form of a key.
	 *
	 * @param string $key The key, or '' for the add form.
	 * @return array<string, string>
	 */
	private function target( string $key ): array {
		if ( '' === $key ) {
			return array( 'action' => 'add' );
		}

		return array(
			'action' => 'edit',
			'key'    => $key,
		);
	}

	/**
	 * A URL on this screen.
	 *
	 * @param array<string, string> $args Query args.
	 */
	private function url( array $args ): string {
		// add_query_arg() does not encode values, and a colour's # would start a fragment.
		return add_query_arg( urlencode_deep( array( 'page' => self::PAGE ) + $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect to this screen and stop.
	 *
	 * @param array<string, string> $args Query args.
	 */
	private function redirect( array $args ): void {
		wp_safe_redirect( $this->url( $args ) );
		exit;
	}
}
