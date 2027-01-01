<?php
/**
 * SPEC §7 reports switch: exclude a status from Analytics or count it as actionable, off by default.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Status\Repository;

/**
 * Reads the two Analytics lists with and without a reports value.
 */
class ReportsSwitchTest extends StatusTestCase {

	private const EXCLUDED   = 'woocommerce_excluded_report_order_statuses';
	private const ACTIONABLE = 'woocommerce_actionable_order_statuses';

	/**
	 * Store statuses with the given reports values.
	 *
	 * @param array<string, string> $values Key => reports value.
	 */
	private function with_reports( array $values ): void {
		$list = array();
		foreach ( $values as $key => $value ) {
			$list[] = array(
				'key'     => $key,
				'label'   => $key,
				'reports' => $value,
			);
		}
		update_option( 'perfstatus_statuses', $list, true );
		Repository::flush_cache();
	}

	/**
	 * Read an option with our read filters removed.
	 *
	 * @param string $name Option name.
	 * @return mixed
	 */
	private function stored( string $name ) {
		remove_all_filters( 'option_' . $name );
		remove_all_filters( 'default_option_' . $name );
		$value = get_option( $name );
		\Performant\OrderStatuses\Effects\Reports::register();

		return $value;
	}

	/**
	 * Excluded adds to the excluded list only, after WooCommerce's entries.
	 */
	public function test_excluded_value_adds_to_excluded_list(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		update_option( self::ACTIONABLE, array( 'processing' ) );
		$this->with_reports( array( 'wc-shipped' => 'excluded' ) );

		$this->assertSame( array( 'pending', 'shipped' ), get_option( self::EXCLUDED ) );
		$this->assertSame( array( 'processing' ), get_option( self::ACTIONABLE ) );
	}

	/**
	 * Actionable adds to the actionable list only.
	 */
	public function test_actionable_value_adds_to_actionable_list(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		update_option( self::ACTIONABLE, array( 'processing' ) );
		$this->with_reports( array( 'wc-packing' => 'actionable' ) );

		$this->assertSame( array( 'processing', 'packing' ), get_option( self::ACTIONABLE ) );
		$this->assertSame( array( 'pending' ), get_option( self::EXCLUDED ) );
	}

	/**
	 * Off by default: nothing changes, and the legacy filter is untouched.
	 */
	public function test_empty_value_changes_nothing(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		update_option( self::ACTIONABLE, array( 'processing' ) );
		$this->with_reports( array( 'wc-shipped' => '' ) );

		$this->assertSame( array( 'pending' ), get_option( self::EXCLUDED ) );
		$this->assertSame( array( 'processing' ), get_option( self::ACTIONABLE ) );
		$this->assertSame( array( 'completed', 'processing', 'on-hold' ), apply_filters( 'woocommerce_reports_order_statuses', array( 'completed', 'processing', 'on-hold' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
	}

	/**
	 * Nothing is written, and a slug already in the list is not added twice.
	 */
	public function test_stored_options_unchanged_and_no_duplicates(): void {
		update_option( self::EXCLUDED, array( 'shipped' ) );
		$before = $this->stored( self::EXCLUDED );
		$this->with_reports(
			array(
				'wc-shipped' => 'excluded',
				'wc-packing' => 'actionable',
			)
		);

		$this->assertSame( array( 'shipped' ), get_option( self::EXCLUDED ) );
		$this->assertSame( array( 'shipped' ), $this->stored( self::EXCLUDED ) );
		$this->assertSame( $before, $this->stored( self::EXCLUDED ) );
		$this->assertFalse( $this->stored( self::ACTIONABLE ) );
	}

	/**
	 * The Analytics settings screen reads the list with filters, then saves it back: our slug must not be stored.
	 */
	public function test_settings_save_round_trip_stores_no_slug_of_ours(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		$this->with_reports( array( 'wc-shipped' => 'excluded' ) );
		$before = $this->stored( self::EXCLUDED );

		update_option( self::EXCLUDED, get_option( self::EXCLUDED ) );

		$this->assertSame( $before, $this->stored( self::EXCLUDED ) );
		$this->assertNotContains( 'shipped', $this->stored( self::EXCLUDED ) );
	}

	/**
	 * The owner saves the list after adding an entry: the save must store the owner's entry, not our slug.
	 */
	public function test_settings_save_with_owner_change_stores_no_slug_of_ours(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		$this->with_reports( array( 'wc-shipped' => 'excluded' ) );

		$posted   = get_option( self::EXCLUDED );
		$posted[] = 'refunded';
		update_option( self::EXCLUDED, $posted );

		$this->assertSame( array( 'pending', 'refunded' ), $this->stored( self::EXCLUDED ) );
	}

	/**
	 * The same for the actionable list, which was never saved (WooCommerce passes its default).
	 */
	public function test_settings_save_unsaved_actionable_stores_no_slug_of_ours(): void {
		$this->with_reports( array( 'wc-packing' => 'actionable' ) );

		$posted   = get_option( self::ACTIONABLE, array() );
		$posted[] = 'refunded';
		update_option( self::ACTIONABLE, $posted );

		$this->assertSame( array( 'refunded' ), $this->stored( self::ACTIONABLE ) );
	}

	/**
	 * A slug the owner stored themselves survives the round trip, once.
	 */
	public function test_owner_stored_slug_survives_round_trip_once(): void {
		update_option( self::EXCLUDED, array( 'shipped' ) );
		$this->with_reports( array( 'wc-shipped' => 'excluded' ) );

		update_option( self::EXCLUDED, get_option( self::EXCLUDED ) );

		$this->assertSame( array( 'shipped' ), $this->stored( self::EXCLUDED ) );
	}

	/**
	 * Turning the switch off after a round trip leaves no slug of ours in the list.
	 */
	public function test_switch_off_after_round_trip_leaves_no_slug(): void {
		update_option( self::EXCLUDED, array( 'pending' ) );
		$this->with_reports( array( 'wc-shipped' => 'excluded' ) );
		update_option( self::EXCLUDED, get_option( self::EXCLUDED ) );

		$this->with_reports( array( 'wc-shipped' => '' ) );

		$this->assertNotContains( 'shipped', get_option( self::EXCLUDED ) );
		$this->assertSame( array( 'pending' ), $this->stored( self::EXCLUDED ) );
	}
}
