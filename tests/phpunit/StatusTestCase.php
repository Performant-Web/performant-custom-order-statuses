<?php
/**
 * Shared set-up for tests that need stored statuses and either order storage.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Internal\Features\FeaturesController;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Stores statuses and switches between HPOS and classic storage.
 */
abstract class StatusTestCase extends WP_UnitTestCase {

	/**
	 * Keys stored by this test, unregistered as post statuses in tear_down so later tests don't see them.
	 *
	 * @var string[]
	 */
	private array $stored_keys = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		\WC_Install::create_roles();
		$this->store( array() );
	}

	public function tear_down() {
		global $wp_post_statuses;
		foreach ( $this->stored_keys as $key ) {
			unset( $wp_post_statuses[ $key ] );
		}
		delete_option( 'perfstatus_statuses' );
		Repository::flush_cache();
		parent::tear_down();
	}

	/**
	 * Data provider: both order storage engines.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function storages(): array {
		return array(
			'hpos'    => array( true ),
			'classic' => array( false ),
		);
	}

	/**
	 * Store statuses, key => label, and register post statuses again as the next request's init would.
	 *
	 * @param array<string, string> $statuses The statuses.
	 * @param array<string, string> $colours  Optional key => hex colour, for the statuses that have one.
	 */
	protected function store( array $statuses, array $colours = array() ): void {
		$list              = array();
		$this->stored_keys = array_unique( array_merge( $this->stored_keys, array_keys( $statuses ) ) );
		foreach ( $statuses as $key => $label ) {
			$list[] = array(
				'key'    => $key,
				'label'  => $label,
				'colour' => $colours[ $key ] ?? '',
			);
		}
		update_option( 'perfstatus_statuses', $list, true );
		Repository::flush_cache();
		\WC_Post_Types::register_post_status();
	}

	/**
	 * Create orders in a status, lowest id first.
	 *
	 * @param int    $count  How many.
	 * @param string $status The status key, with its wc- prefix.
	 * @return int[]
	 */
	protected function create_orders_in( int $count, string $status ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$order = wc_create_order();
			$order->set_status( $status );
			$order->save();
			$ids[] = $order->get_id();
		}

		return $ids;
	}

	/**
	 * Use HPOS (no sync) or classic storage for the rest of the test.
	 *
	 * @param bool $hpos True for HPOS.
	 */
	protected function use_storage( bool $hpos ): void {
		update_option( DataSynchronizer::ORDERS_DATA_SYNC_ENABLED_OPTION, 'no' );
		wc_get_container()->get( FeaturesController::class )->change_feature_enable( 'custom_order_tables', $hpos );
		$this->assertSame( $hpos, wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled() );
	}

	/**
	 * Set a non-public property. PHP 8.0 (our floor) needs setAccessible(); 8.1+ does not and 8.5 deprecates it.
	 *
	 * @param object $target The object.
	 * @param string $name   The property.
	 * @param mixed  $value  The value.
	 */
	protected function set_property( object $target, string $name, $value ): void {
		$property = perfstatus_accessible( new \ReflectionProperty( $target, $name ) );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $target, $value );
	}
}
