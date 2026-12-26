<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Performant\OrderStatuses\Plugin;
use Performant\OrderStatuses\Status\Repository;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFSTATUS_VERSION' ) );
		$this->assertTrue( defined( 'PERFSTATUS_FILE' ) );
		$this->assertTrue( defined( 'PERFSTATUS_DIR' ) );
		$this->assertFileExists( PERFSTATUS_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFSTATUS_FILE, false, false );
		$this->assertSame( $data['Version'], PERFSTATUS_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFSTATUS_VERSION . "\n", (string) file_get_contents( PERFSTATUS_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_activation_creates_the_status_list() {
		$this->assertNotFalse( has_action( 'activate_' . plugin_basename( PERFSTATUS_FILE ), array( Repository::class, 'activate' ) ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfstatus_loaded' ) );
	}
}
