<?php
/**
 * Admin\StatusScreen: the list, the forms and the save handler (SPEC §8 F1, F10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Admin\StatusScreen;
use Performant\OrderStatuses\Delete\Mover;
use Performant\OrderStatuses\Status\Repository;
use WPDieException;

/**
 * Posts to the handler as the browser would; the redirect is caught as an exception.
 */
class StatusScreenTest extends StatusTestCase {

	private const OPTION = 'perfstatus_statuses';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		Repository::flush_cache();
		// A post status left registered by an earlier test would make the key maker pick a suffix.
		unset( $GLOBALS['wp_post_statuses']['wc-in-production'] );
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		// WooCommerce's capability; the test site may not have WooCommerce's roles.
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
	}

	public function tear_down() {
		delete_option( self::OPTION );
		Repository::flush_cache();
		remove_all_filters( 'pre_update_option_perfstatus_statuses' );
		$_POST    = array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test cleanup.
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	public function catch_redirect( $location ) {
		throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	public function die_handler() {
		return static function ( $message, $title = '', $args = array() ) {
			throw new WPDieException( (string) ( $args['response'] ?? 500 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
	}

	/**
	 * Post a form; returns the redirect location.
	 *
	 * @param array<string, string> $fields Form fields.
	 * @param string|null           $nonce  Nonce action, or null for none.
	 */
	private function post( array $fields, ?string $nonce = 'perfstatus_save' ): string {
		$_REQUEST = $fields;
		if ( null !== $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
		}
		$_POST = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification -- A test double of the browser's post.

		try {
			( new StatusScreen() )->handle_save();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		$this->fail( 'No redirect.' );
	}

	/**
	 * The form fields for a status with the default colour.
	 *
	 * @param string               $label The label.
	 * @param array<string, mixed> $extra More fields.
	 * @return array<string, mixed>
	 */
	private function fields( string $label, array $extra = array() ): array {
		return array_merge(
			array(
				'label'  => $label,
				'colour' => '#3366cc',
			),
			$extra
		);
	}

	private function render( array $get = array() ): string {
		$_GET = $get;
		ob_start();
		( new StatusScreen() )->render_page();
		return (string) ob_get_clean();
	}

	private function add_status(): void {
		$this->post( $this->fields( 'In production' ) );
	}

	public function test_add_stores_the_status_and_the_list_shows_its_key() {
		$location = $this->post( $this->fields( 'In production' ) );
		$status   = ( new Repository() )->get( 'wc-in-production' );

		$this->assertStringContainsString( 'perfstatus_saved=1', $location );
		$this->assertSame( 'In production', $status['label'] );
		$this->assertFalse( $status['email'] );
		$this->assertStringContainsString( '<code>wc-in-production</code>', $this->render() );
	}

	public function test_the_three_switches_are_stored() {
		$extra = array(
			'paid'    => '1',
			'stock'   => '1',
			'reports' => 'actionable',
		);
		$this->post( $this->fields( 'Packed', $extra ) );
		$status = ( new Repository() )->get( 'wc-packed' );

		$this->assertTrue( $status['paid'] );
		$this->assertTrue( $status['stock'] );
		$this->assertSame( 'actionable', $status['reports'] );
	}

	public function test_a_refused_save_shows_the_entered_switches() {
		$extra    = array(
			'colour'  => 'red',
			'paid'    => '1',
			'stock'   => '1',
			'reports' => 'excluded',
		);
		$location = $this->post( $this->fields( 'Packed', $extra ) );
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$html = $this->render( $query + array( 'action' => 'add' ) );

		$this->assertMatchesRegularExpression( '/name="paid" value="1" checked/', $html );
		$this->assertMatchesRegularExpression( '/name="stock" value="1" checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="excluded" selected/', $html );
	}

	public function test_edit_form_shows_the_stored_switches() {
		$extra = array(
			'paid'    => '1',
			'stock'   => '1',
			'reports' => 'actionable',
		);
		$this->post( $this->fields( 'Packed', $extra ) );
		$html = $this->render(
			array(
				'action' => 'edit',
				'key'    => 'wc-packed',
			)
		);

		$this->assertMatchesRegularExpression( '/name="paid" value="1" checked/', $html );
		$this->assertMatchesRegularExpression( '/name="stock" value="1" checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="actionable" selected/', $html );

		// An entry written before the switches existed has none of their keys: the form shows them off.
		update_option(
			self::OPTION,
			array(
				array(
					'key'     => 'wc-legacy',
					'label'   => 'Legacy',
					'colour'  => '#3366cc',
					'email'   => false,
					'subject' => '',
					'heading' => '',
				),
			),
			true
		);
		Repository::flush_cache();
		$html = $this->render(
			array(
				'action' => 'edit',
				'key'    => 'wc-legacy',
			)
		);

		$this->assertDoesNotMatchRegularExpression( '/name="paid" value="1" checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="stock" value="1" checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="" selected/', $html );
	}

	public function test_edit_keeps_the_key() {
		$this->add_status();
		$fields = $this->fields(
			'Being made',
			array(
				'key'   => 'wc-in-production',
				'email' => '1',
			)
		);
		$this->post( $fields );

		$this->assertSame( array( 'wc-in-production' ), ( new Repository() )->keys() );
		$this->assertSame( 'Being made', ( new Repository() )->get( 'wc-in-production' )['label'] );
		$this->assertTrue( ( new Repository() )->get( 'wc-in-production' )['email'] );
	}

	public function test_edit_ignores_a_key_that_is_not_stored() {
		$location = $this->post( $this->fields( 'X', array( 'key' => 'wc-gone' ) ) );

		$this->assertStringContainsString( 'action=edit', $location );
		$this->assertSame( array(), ( new Repository() )->keys() );
		$html = $this->render(
			array(
				'action' => 'edit',
				'key'    => 'wc-gone',
			)
		);
		$this->assertStringContainsString( 'That status no longer exists.', $html );
	}

	/**
	 * Bad input is refused, and the form shows the message and the values.
	 *
	 * @dataProvider bad_input
	 * @param array<string, string> $fields The posted fields.
	 * @param string                $field  The field with the error.
	 */
	public function test_bad_input_stores_nothing_and_the_form_shows_message_and_values( array $fields, string $field ) {
		$location = $this->post( $fields );
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );

		$this->assertSame( array(), ( new Repository() )->keys() );
		$this->assertStringContainsString( $field, $query['perfstatus_error'] );

		$html = $this->render( $query );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'name="label" value="' . esc_attr( $query['label'] ) . '"', $html );
	}

	public function bad_input(): array {
		return array(
			'empty label' => array( $this->fields( '' ), 'label' ),
			'markup'      => array( $this->fields( '<b>x</b>' ), 'label' ),
			'bad colour'  => array( $this->fields( 'Fine', array( 'colour' => 'red' ) ), 'colour' ),
		);
	}

	/**
	 * Roles without the capability get a 403 and nothing is stored.
	 *
	 * @dataProvider other_roles
	 * @param string $role The role.
	 */
	public function test_other_roles_get_403( string $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$_POST = $this->fields( 'X', array( '_wpnonce' => wp_create_nonce( 'perfstatus_save' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- A test double.
		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( '403' );
		try {
			( new StatusScreen() )->handle_save();
		} finally {
			$this->assertSame( array(), ( new Repository() )->keys() );
		}
	}

	public function other_roles(): array {
		return array(
			'subscriber' => array( 'subscriber' ),
			'customer'   => array( 'customer' ),
		);
	}

	public function test_a_missing_or_foreign_nonce_is_refused() {
		foreach ( array( null, 'something_else' ) as $nonce ) {
			try {
				$this->post( $this->fields( 'X' ), $nonce );
				$this->fail( 'Accepted.' );
			} catch ( WPDieException $e ) {
				$this->assertSame( array(), ( new Repository() )->keys() );
			}
		}
	}

	public function test_a_failed_write_shows_the_retry_message_and_the_values() {
		add_filter( 'pre_update_option_perfstatus_statuses', fn( $value, $old ) => $old, 10, 2 );
		$location = $this->post( $this->fields( 'In production' ) );
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$html = $this->render( $query );

		$this->assertSame( 'save', $query['perfstatus_error'] );
		$this->assertStringContainsString( "The status couldn't be saved. Please try again.", html_entity_decode( $html, ENT_QUOTES ) );
		$this->assertStringContainsString( 'value="In production"', $html );
	}

	public function test_empty_state_and_query_budget() {
		global $wpdb;
		$html = $this->render();
		$this->assertStringContainsString( 'No custom statuses yet.', $html );
		$this->assertStringContainsString( 'Add status', $html );

		$list = array();
		for ( $i = 0; $i < 100; $i++ ) {
			$list[] = array(
				'key'     => 'wc-s' . $i,
				'label'   => 'S' . $i,
				'colour'  => '#ff8800',
				'email'   => false,
				'subject' => '',
				'heading' => '',
			);
		}
		update_option( self::OPTION, $list, false );
		Repository::flush_cache();

		$before = $wpdb->num_queries;
		$html   = $this->render();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'wc-s99', $html );
	}

	public function test_list_with_100_statuses_and_one_pending_move_stays_within_budget() {
		global $wpdb;
		$this->status_with_orders( 3 );
		$this->assertSame( 'moving', Mover::start( 'wc-in-production', 'wc-completed' ) );

		$list = (array) get_option( self::OPTION, array() );
		for ( $i = 0; $i < 99; $i++ ) {
			$list[] = array(
				'key'     => 'wc-s' . $i,
				'label'   => 'S' . $i,
				'colour'  => '#ff8800',
				'email'   => false,
				'subject' => '',
				'heading' => '',
			);
		}
		update_option( self::OPTION, $list, false );
		Repository::flush_cache();

		$before = $wpdb->num_queries;
		$html   = $this->render();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'Moving orders to Completed…', $html );
		as_unschedule_all_actions( Mover::HOOK );
	}

	/**
	 * Post the delete form; returns the redirect location.
	 *
	 * @param array<string, string> $fields Form fields.
	 * @param string|null           $nonce  Nonce action, or null for none.
	 */
	private function post_delete( array $fields, ?string $nonce = 'perfstatus_delete' ): string {
		$_REQUEST = $fields;
		if ( null !== $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce );
		}
		$_POST = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification -- A test double of the browser's post.

		try {
			( new StatusScreen() )->handle_delete();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		$this->fail( 'No redirect.' );
	}

	/**
	 * Store a status and give it orders.
	 *
	 * @param int $orders How many orders.
	 */
	private function status_with_orders( int $orders ): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		if ( ! has_action( Mover::HOOK, array( Mover::class, 'run_batch' ) ) ) {
			Mover::register();
		}
		as_unschedule_all_actions( Mover::HOOK );
		$this->add_status();
		\WC_Post_Types::register_post_status();
		for ( $i = 0; $i < $orders; $i++ ) {
			$order = wc_create_order();
			$order->set_status( 'in-production' );
			$order->save();
		}
	}

	public function test_delete_page_without_orders_has_no_select_and_the_handler_removes_the_status() {
		$this->status_with_orders( 0 );
		$html = $this->render(
			array(
				'action' => 'delete',
				'key'    => 'wc-in-production',
			)
		);
		$this->assertStringContainsString( 'No orders have it.', $html );
		$this->assertStringNotContainsString( '<select', $html );

		$location = $this->post_delete( array( 'key' => 'wc-in-production' ) );
		$this->assertStringContainsString( 'perfstatus_deleted=1', $location );
		$this->assertNull( ( new Repository() )->get( 'wc-in-production' ) );
	}

	public function test_delete_page_with_orders_lists_targets_and_a_missing_target_changes_nothing() {
		$this->status_with_orders( 3 );
		$html = $this->render(
			array(
				'action' => 'delete',
				'key'    => 'wc-in-production',
			)
		);

		$stored = wc_orders_count( 'in-production' );
		$this->assertSame( 3, $stored, 'The known state must hold three orders before the page is read.' );
		$this->assertStringContainsString( $stored . ' orders have the status In production', $html );
		$this->assertStringContainsString( 'value="wc-processing"', $html );
		$this->assertStringNotContainsString( '<option value="wc-in-production"', $html );

		$location = $this->post_delete( array( 'key' => 'wc-in-production' ) );
		$this->assertStringContainsString( 'perfstatus_error=target', $location );
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );
		$this->assertSame( $stored, Mover::count( 'wc-in-production' ) );
		$again = $this->render(
			array(
				'action'           => 'delete',
				'key'              => 'wc-in-production',
				'perfstatus_error' => 'target',
			)
		);
		$this->assertStringContainsString( 'Choose the status to move the orders to.', $again );
	}

	/**
	 * Known state: 7 orders in the status, 2 in processing, 1 in another custom status. The number the delete page
	 * prints must be WooCommerce's own count and Mover's, on HPOS and classic storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos True for HPOS.
	 */
	public function test_delete_page_count_matches_the_store( bool $hpos ): void {
		$this->use_storage( $hpos );
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-other'         => 'Other',
			)
		);
		$this->create_orders_in( 7, 'wc-in-production' );
		$this->create_orders_in( 2, 'wc-processing' );
		$this->create_orders_in( 1, 'wc-other' );

		$html  = $this->render(
			array(
				'action' => 'delete',
				'key'    => 'wc-in-production',
			)
		);
		$count = wc_orders_count( 'in-production' );

		$this->assertSame( 7, $count );
		$this->assertSame( $count, Mover::count( 'wc-in-production' ) );
		$this->assertStringContainsString( $count . ' orders have the status In production', $html );
	}

	public function test_delete_with_a_target_enqueues_the_move_and_the_row_shows_it() {
		$this->status_with_orders( 3 );
		$location = $this->post_delete(
			array(
				'key' => 'wc-in-production',
				'to'  => 'wc-processing',
			)
		);
		$this->assertStringContainsString( 'perfstatus_moving=3', $location );
		$this->assertStringContainsString( 'perfstatus_to=wc-processing', $location );
		$notice = array( 'perfstatus_to' => 'wc-processing' );
		$this->assertStringContainsString( 'Moving 3 orders to Processing. The status is deleted once every order is moved.', $this->render( $notice + array( 'perfstatus_moving' => '3' ) ) );
		$this->assertStringContainsString( 'Moving 1 order to Processing.', $this->render( $notice + array( 'perfstatus_moving' => '1' ) ) );
		$pending = as_get_scheduled_actions(
			array(
				'hook'   => Mover::HOOK,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			),
			'ids'
		);
		$this->assertCount( 1, $pending );
		$this->assertStringContainsString( 'Moving orders to Processing…', html_entity_decode( $this->render(), ENT_QUOTES ) );
		as_unschedule_all_actions( Mover::HOOK );
	}

	public function test_delete_refuses_other_roles_and_a_missing_nonce() {
		$this->status_with_orders( 0 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		try {
			$this->post_delete( array( 'key' => 'wc-in-production' ) );
			$this->fail( 'Expected a 403.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( '403', $e->getMessage() );
		}
		$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );

		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		try {
			$this->post_delete( array( 'key' => 'wc-in-production' ), null );
			$this->fail( 'Expected the nonce to be refused.' );
		} catch ( WPDieException $e ) {
			$this->assertNotNull( ( new Repository() )->get( 'wc-in-production' ) );
		}
	}

	public function test_delete_page_query_budget() {
		global $wpdb;
		$this->status_with_orders( 3 );
		$before = $wpdb->num_queries;
		$this->render(
			array(
				'action' => 'delete',
				'key'    => 'wc-in-production',
			)
		);
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}

	public function test_a_second_delete_with_another_target_queues_nothing() {
		$this->status_with_orders( 3 );
		$this->post_delete(
			array(
				'key' => 'wc-in-production',
				'to'  => 'wc-processing',
			)
		);
		$location = $this->post_delete(
			array(
				'key' => 'wc-in-production',
				'to'  => 'wc-completed',
			)
		);
		$this->assertStringContainsString( 'perfstatus_to=wc-processing', $location );
		$pending = as_get_scheduled_actions(
			array(
				'hook'   => Mover::HOOK,
				'group'  => 'perfstatus',
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			),
		);
		$this->assertCount( 1, $pending );
		$this->assertSame( array( 'wc-in-production', 'wc-processing' ), array_values( reset( $pending )->get_args() ) );
		as_unschedule_all_actions( Mover::HOOK );
	}
}
