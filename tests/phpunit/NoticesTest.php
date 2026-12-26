<?php
/**
 * Admin\Notices: the warnings on our own screen for a key clash and a status with no name (SPEC §9, §11).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Admin\Notices;
use Performant\OrderStatuses\Admin\StatusScreen;

/**
 * Stores statuses, adds a rival label the way another plugin would, and reads the screen's output.
 */
class NoticesTest extends StatusTestCase {

	private const KEY = 'wc-in-production';

	public function tear_down() {
		remove_filter( 'wc_order_statuses', array( $this, 'rival_label' ), 5 );
		remove_filter( 'wc_order_statuses', array( $this, 'rival_html' ), 5 );
		parent::tear_down();
	}

	/**
	 * Another plugin's status under our key, added before ours, as WooCommerce's list filter sees it.
	 *
	 * @param mixed $statuses Key => label.
	 * @return mixed
	 */
	public function rival_label( $statuses ) {
		$statuses[ self::KEY ] = 'Making';
		return $statuses;
	}

	/**
	 * A rival label that is markup, to check it is escaped on our screen.
	 *
	 * @param mixed $statuses Key => label.
	 * @return mixed
	 */
	public function rival_html( $statuses ) {
		$statuses[ self::KEY ] = '<b>x</b>';
		return $statuses;
	}

	/**
	 * The list screen as WordPress would print it.
	 */
	private function screen(): string {
		$_GET = array();
		ob_start();
		( new StatusScreen() )->render_page();
		return (string) ob_get_clean();
	}

	public function test_a_key_another_plugin_also_uses_is_reported_and_shown_once() {
		$this->store( array( self::KEY => 'In production' ) );
		add_filter( 'wc_order_statuses', array( $this, 'rival_label' ), 5 );

		$problems = ( new Notices() )->problems();
		$this->assertCount( 1, $problems );
		$this->assertSame( 'clash', $problems[0]['type'] );
		$this->assertSame( self::KEY, $problems[0]['key'] );
		$this->assertSame( 'Making', $problems[0]['shown_as'] );

		$html = $this->screen();
		$this->assertSame( 1, substr_count( $html, 'Another plugin also uses the key' ) );
		$this->assertStringContainsString( 'notice-warning', $html );
	}

	public function test_a_status_with_no_name_is_reported_with_an_edit_link() {
		$this->store( array( self::KEY => '  ' ) );

		$problems = ( new Notices() )->problems();
		$this->assertCount( 1, $problems );
		$this->assertSame( 'no_label', $problems[0]['type'] );
		$this->assertSame( self::KEY, $problems[0]['key'] );

		$html = $this->screen();
		$this->assertSame( 1, substr_count( $html, 'has no name' ) );
		$this->assertStringContainsString( 'action=edit', $html );
		$this->assertStringContainsString( 'key=' . self::KEY, $html );
	}

	public function test_nothing_is_reported_or_shown_when_all_is_well() {
		$this->store( array( self::KEY => 'In production' ) );

		$this->assertSame( array(), ( new Notices() )->problems() );
		$this->assertStringNotContainsString( 'notice-warning', $this->screen() );
	}

	public function test_no_notice_appears_on_other_admin_pages() {
		$this->store( array( self::KEY => 'In production' ) );
		add_filter( 'wc_order_statuses', array( $this, 'rival_label' ), 5 );
		set_current_screen( 'dashboard' );

		ob_start();
		do_action( 'admin_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, fired on purpose.
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'Another plugin also uses the key', $html );
	}

	public function test_another_plugins_label_is_escaped() {
		$this->store( array( self::KEY => 'In production' ) );
		add_filter( 'wc_order_statuses', array( $this, 'rival_html' ), 5 );

		$html = $this->screen();
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
	}
}
