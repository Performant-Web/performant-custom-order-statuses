<?php
/**
 * Admin\StatusScreen: the list, the forms and the save handler (SPEC §8 F1, F10).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Admin\StatusScreen;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;
use WPDieException;

/**
 * Posts to the handler as the browser would; the redirect is caught as an exception.
 */
class StatusScreenTest extends WP_UnitTestCase {

	private const OPTION = 'perfstatus_statuses';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		Repository::flush_cache();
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
}
