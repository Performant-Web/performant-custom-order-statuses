<?php
/**
 * Our customer email is listed, configured and previewed by WooCommerce (SPEC §8 F5; §15, 5; issue #111).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Tests;

use Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview;
use Performant\OrderStatuses\Email\Guard;
use Performant\OrderStatuses\Email\StatusEmail;
use Performant\OrderStatuses\Status\Repository;

/**
 * Runs WooCommerce's own email list, settings section and preview over our email.
 */
class EmailPreviewTest extends StatusTestCase {

	private const ON_KEY  = 'PerfStatus_Customer_Status_in-production';
	private const OFF_KEY = 'PerfStatus_Customer_Status_packed';

	/**
	 * Hooks registered for the core-email guard, and a site name for the preview. The test framework's
	 * hook snapshot drops the email header and footer hooks WooCommerce adds in the mailer's constructor,
	 * so the preview would have no heading; they are added back here as on a live site.
	 */
	public function set_up(): void {
		parent::set_up();
		StatusEmail::register();
		Guard::register();
		$this->restore_header_and_footer();
		update_option( 'blogname', 'Test Blog' );
	}

	/**
	 * Add WooCommerce's email header and footer hooks back if the test framework dropped them.
	 */
	private function restore_header_and_footer(): void {
		$mailer = WC()->mailer();
		if ( false === has_action( 'woocommerce_email_header', array( $mailer, 'email_header' ) ) ) {
			add_action( 'woocommerce_email_header', array( $mailer, 'email_header' ), 10, 2 );
		}
		if ( false === has_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ) ) ) {
			add_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ), 10, 1 );
		}
	}

	/**
	 * Leave WooCommerce's email list and settings as the other tests expect them.
	 */
	public function tear_down(): void {
		delete_option( 'woocommerce_feature_block_email_editor_enabled' );
		delete_option( 'woocommerce_perfstatus_customer_status_in-production_settings' );
		parent::tear_down();
		$this->reload_email_list();
	}

	/**
	 * Store two statuses, In production and Packed, each with its email on or off.
	 *
	 * @param bool $in_production_email Whether In production's email is on.
	 * @param bool $packed_email        Whether Packed's email is on.
	 */
	private function store_statuses( bool $in_production_email, bool $packed_email ): void {
		$this->store(
			array(
				'wc-in-production' => 'In production',
				'wc-packed'        => 'Packed',
			)
		);
		update_option(
			'perfstatus_statuses',
			array(
				array(
					'key'   => 'wc-in-production',
					'label' => 'In production',
					'email' => $in_production_email,
				),
				array(
					'key'   => 'wc-packed',
					'label' => 'Packed',
					'email' => $packed_email,
				),
			),
			true
		);
		Repository::flush_cache();
		$this->reload_email_list();
	}

	/**
	 * Build WooCommerce's email list again, as the next request's mailer would, keeping its own instances.
	 */
	private function reload_email_list(): void {
		$mailer = WC()->mailer();
		$core   = array_filter(
			$mailer->emails,
			static fn( $email ) => ! $email instanceof StatusEmail
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$mailer->emails = apply_filters( 'woocommerce_email_classes', $core );
	}

	/**
	 * The settings page's email table, as WooCommerce prints it.
	 */
	private function settings_table(): string {
		$page = new \WC_Settings_Emails();
		ob_start();
		$page->email_notification_setting();

		return (string) ob_get_clean();
	}

	/**
	 * WooCommerce's preview of our email, classic or with the block email editor on.
	 *
	 * @param bool $block_editor Whether the block email editor is on.
	 */
	private function preview_html( bool $block_editor ): string {
		update_option( 'woocommerce_feature_block_email_editor_enabled', $block_editor ? 'yes' : 'no' );
		$preview = EmailPreview::instance();
		$preview->set_email_type( StatusEmail::class );

		return $block_editor ? $preview->generate_placeholder_content( StatusEmail::class ) : $preview->render();
	}

	/**
	 * Skip when the installed WooCommerce has no preview to test.
	 */
	private function skip_without_preview(): void {
		if ( ! class_exists( EmailPreview::class ) ) {
			$this->markTestSkipped( 'This WooCommerce has no email preview class.' );
		}
	}

	/**
	 * F5: one email of ours for the enabled status, none for the disabled one; core emails unchanged.
	 */
	public function test_listed_once_for_the_enabled_status_and_not_for_the_disabled_one() {
		$this->store_statuses( true, false );

		$ours = array_keys(
			array_filter(
				WC()->mailer()->get_emails(),
				static fn( $email ) => $email instanceof StatusEmail
			)
		);

		$this->assertSame( array( self::ON_KEY ), $ours );
		$this->assertArrayNotHasKey( self::OFF_KEY, WC()->mailer()->get_emails() );
		$this->assertTrue( Guard::intact(), implode( ', ', Guard::problems() ) );
	}

	/**
	 * F5: WooCommerce's Emails table lists our email, with its own section link and no link for the disabled one.
	 */
	public function test_settings_table_lists_our_email_and_not_the_disabled_one() {
		$this->store_statuses( true, false );

		$table = $this->settings_table();

		$this->assertStringContainsString( 'section=' . strtolower( self::ON_KEY ), $table );
		$this->assertStringNotContainsString( 'section=' . strtolower( self::OFF_KEY ), $table );
	}

	/**
	 * F5: our email's settings section shows WooCommerce's enable switch, subject and heading.
	 */
	public function test_settings_section_shows_the_enable_switch_subject_and_heading() {
		$this->store_statuses( true, false );
		$email = WC()->mailer()->get_emails()[ self::ON_KEY ];

		ob_start();
		$email->admin_options();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Enable this email notification', $html );
		$this->assertStringContainsString( 'name="woocommerce_' . $email->id . '_subject"', $html );
		$this->assertStringContainsString( 'name="woocommerce_' . $email->id . '_heading"', $html );
		$this->assertTrue( $email->is_enabled() );
	}

	/**
	 * F5: WooCommerce's preview renders our email with the status label and heading, classic path.
	 */
	public function test_preview_renders_our_email_with_its_label_and_heading() {
		$this->skip_without_preview();
		$this->store_statuses( true, false );

		$html = $this->preview_html( false );

		$this->assertStringContainsString( 'In production', $html );
		$this->assertStringContainsString( 'Your order is now In production', $html );
		$this->assertTrue( Guard::intact(), implode( ', ', Guard::problems() ) );
	}

	/**
	 * F5: the same preview with the block email editor on renders our email, label and heading.
	 */
	public function test_preview_renders_our_email_with_the_block_email_editor() {
		$this->skip_without_preview();
		$this->store_statuses( true, false );

		$html = $this->preview_html( true );

		$this->assertStringContainsString( 'In production', $html );
		$this->assertStringContainsString( 'Your order is now In production', $html );
	}
}
