<?php
/**
 * SPEC §12 core-statuses: WooCommerce's own statuses are untouched.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

/**
 * Compares the list with and without our statuses.
 */
class CoreStatusesTest extends StatusTestCase {

	public function test_core_keys_labels_and_order_are_identical() {
		$empty = wc_get_order_statuses();

		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-packed'        => 'Packed',
			)
		);
		$with = wc_get_order_statuses();

		$this->assertSame( $empty, array_diff_key( $with, array_flip( array( 'wc-in-production', 'wc-packed' ) ) ) );
		$this->assertSame( array_keys( $empty ), array_slice( array_keys( $with ), 0, count( $empty ) ) );
	}

	public function test_a_stored_key_that_clashes_with_a_core_key_changes_nothing() {
		$before = wc_get_order_statuses();
		$this->store( array( 'wc-completed' => 'Done' ) );

		$this->assertSame( $before, wc_get_order_statuses() );
	}
}
