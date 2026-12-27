<?php
/**
 * The foot of WooCommerce → Order Statuses: the Keep data box and the Copy diagnostics block, and the
 * same diagnostics in Site Health → Info (SPEC §9, §14; CORE C8).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Email\Guard;
use Performant\OrderStatuses\Status\Repository;

/**
 * Nothing personal is collected: no email addresses, names, order ids, status labels or URLs beyond the
 * home URL's scheme and host. The block is for the owner to paste into a support request; nothing is sent.
 */
final class ScreenFoot {

	public const ACTION  = 'perfstatus_keep';
	public const OPTION  = 'perfstatus_keep_data';
	public const SECTION = 'performant-order-statuses';

	/**
	 * Order counts by status key, read once per request.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $counts = null;

	/**
	 * The moves in flight by status key, when the screen has already read them.
	 *
	 * @var array<string, array{state: string, to: string}>|null
	 */
	private ?array $moves = null;

	/**
	 * Hook the keep handler and the Site Health section. Called only in the admin.
	 */
	public static function register(): void {
		$foot = new self();
		add_action( 'admin_post_' . self::ACTION, array( $foot, 'handle_keep' ) );
		add_filter( 'debug_information', array( $foot, 'site_health' ) );
	}

	/**
	 * Save the Keep data box, then go back to the list.
	 */
	public function handle_keep(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-order-statuses' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		// An unticked box sends nothing, so the field's presence is the answer.
		if ( isset( $_POST['keep'] ) && '1' === $_POST['keep'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
			update_option( self::OPTION, '1', false );
		} else {
			delete_option( self::OPTION );
		}

		$args = array(
			'page'            => StatusScreen::PAGE,
			'perfstatus_kept' => '1',
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Print the Keep data box and the diagnostics block.
	 *
	 * @param array<string, array{state: string, to: string}>|null $moves The moves the list already read, to save the queries.
	 */
	public function render( ?array $moves = null ): void {
		$this->moves = $moves;
		$kept        = '1' === get_option( self::OPTION, '' );

		echo '<hr>';
		if ( isset( $_GET['perfstatus_kept'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'performant-order-statuses' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<p><label><input type="checkbox" name="keep" value="1"' . checked( $kept, true, false ) . '> ';
		echo esc_html__( 'Keep the statuses and their email settings when the plugin is deleted', 'performant-order-statuses' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'performant-order-statuses' ) . '</button></p>';
		echo '</form>';

		echo '<h2>' . esc_html__( 'Diagnostics', 'performant-order-statuses' ) . '</h2>';
		echo '<p>' . esc_html__( 'Paste this into a support request. It holds no names, email addresses or order numbers.', 'performant-order-statuses' ) . '</p>';
		echo '<textarea id="perfstatus-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( $this->diagnostics_text() ) . '</textarea>';
		echo '<p><button type="button" class="button" id="perfstatus-copy" hidden>' . esc_html__( 'Copy diagnostics', 'performant-order-statuses' ) . '</button></p>';
		$this->print_script();
	}

	/**
	 * The few lines that show the Copy button: without JavaScript the button stays hidden.
	 */
	private function print_script(): void {
		$done = wp_json_encode( __( 'Copied.', 'performant-order-statuses' ) );
		echo '<script>( function () {'
			. 'var b = document.getElementById( "perfstatus-copy" ), t = document.getElementById( "perfstatus-diagnostics" );'
			. 'if ( ! b || ! t || ! navigator.clipboard ) { return; }'
			. 'b.hidden = false;'
			. 'b.addEventListener( "click", function () { navigator.clipboard.writeText( t.value ).then( function () {'
			. 'if ( window.wp && wp.a11y ) { wp.a11y.speak( ' . $done . ' ); } } ); } );' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A JSON-encoded string.
			. '} )();</script>';
	}

	/**
	 * The diagnostics as text, one `Label: value` per line.
	 */
	public function diagnostics_text(): string {
		$lines = array();
		foreach ( $this->diagnostics() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param mixed $info WordPress's sections.
	 * @return mixed
	 */
	public function site_health( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}

		$fields = array();
		foreach ( $this->diagnostics() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Custom Order Statuses', 'performant-order-statuses' ),
			'fields' => $fields,
		);

		return $info;
	}

	/**
	 * Every field, label => value, in the order support reads them.
	 *
	 * @return array<string, string>
	 */
	public function diagnostics(): array {
		global $wpdb;

		$statuses = ( new Repository() )->all();
		$moves    = array_count_values( array_column( $this->moves ??= Mover::states(), 'state' ) );
		$home     = (array) wp_parse_url( home_url() );
		$hpos     = $this->hpos();

		$fields = array(
			'Plugin version'      => defined( 'PERFSTATUS_VERSION' ) ? PERFSTATUS_VERSION : '',
			'WooCommerce version' => defined( 'WC_VERSION' ) ? WC_VERSION : 'not active',
			'WordPress version'   => get_bloginfo( 'version' ),
			'PHP version'         => PHP_VERSION,
			'Database version'    => (string) $wpdb->db_server_info(),
			'Web server'          => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
			'Order storage'       => $hpos ? 'HPOS' : 'classic',
			'Order sync'          => $this->sync() ? 'on' : 'off',
			'Custom statuses'     => (string) count( $statuses ),
		);

		$counts = $this->counts();
		foreach ( $statuses as $key => $status ) {
			$fields[ 'Status ' . $key ] = sprintf( 'email %s, %d orders', empty( $status['email'] ) ? 'off' : 'on', $counts[ (string) $key ] ?? 0 );
		}

		$fields['Keep data']      = '1' === get_option( self::OPTION, '' ) ? 'on' : 'off';
		$fields['DB version']     = (string) get_option( 'perfstatus_db_version', '' );
		$fields['Moves pending']  = (string) ( $moves['moving'] ?? 0 );
		$fields['Moves failed']   = (string) ( $moves['failed'] ?? 0 );
		$fields['Core emails']    = $this->core_emails();
		$fields['Key problems']   = $this->key_problems();
		$fields['Home URL']       = ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' );
		$fields['Active theme']   = wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' );
		$fields['Active plugins'] = $this->plugins();

		return $fields;
	}

	/**
	 * Whether orders live in the HPOS tables.
	 */
	private function hpos(): bool {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Whether the HPOS and post tables are kept in step.
	 */
	private function sync(): bool {
		return function_exists( 'wc_get_container' )
			&& class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )
			&& wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->data_sync_is_enabled();
	}

	/**
	 * Orders per status in one query, however many statuses there are, read once per request.
	 *
	 * @return array<string, int>
	 */
	private function counts(): array {
		global $wpdb;

		if ( null !== $this->counts ) {
			return $this->counts;
		}
		$this->counts = array();

		if ( $this->hpos() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- HPOS's table has this fixed name; one grouped count, nothing to cache.
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_order' GROUP BY status" );
			foreach ( (array) $rows as $row ) {
				$this->counts[ (string) $row->status ] = (int) $row->total;
			}
		} else {
			foreach ( (array) wp_count_posts( 'shop_order' ) as $status => $total ) {
				$this->counts[ (string) $status ] = (int) $total;
			}
		}

		return $this->counts;
	}

	/**
	 * Whether WooCommerce's own emails are all still there, naming the ones that are not.
	 */
	private function core_emails(): string {
		if ( function_exists( 'WC' ) ) {
			WC()->mailer(); // Builds the list so Guard has seen it.
		}
		$intact = Guard::intact();
		if ( null === $intact ) {
			return 'not checked';
		}

		return $intact ? 'intact' : 'changed: ' . implode( ', ', Guard::problems() );
	}

	/**
	 * Key clashes and nameless statuses, by key.
	 */
	private function key_problems(): string {
		$found = array();
		foreach ( ( new Notices() )->problems() as $problem ) {
			$found[] = ( 'clash' === $problem['type'] ? 'clash ' : 'no name ' ) . $problem['key'];
		}

		return array() === $found ? 'none' : implode( ', ', $found );
	}

	/**
	 * Active plugins, names and versions only.
	 */
	private function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$list = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$list[] = $data['Name'] . ' ' . $data['Version'];
			}
		}

		return implode( ', ', $list );
	}
}
