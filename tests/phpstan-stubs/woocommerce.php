<?php
/**
 * The parts of WooCommerce our code calls, for PHPStan only (no WooCommerce stubs package: no new
 * dependency without approval). Signatures follow WooCommerce's own.
 *
 * @package Performant\OrderStatuses
 */

// phpcs:ignoreFile -- Stubs of WooCommerce's classes and functions, never loaded at runtime.

class WC_DateTime extends DateTime {}

class WC_Order {
	/** @return int */
	public function get_id() {}
	/** @return string */
	public function get_billing_email( $context = 'view' ) {}
	/** @return string */
	public function get_billing_first_name( $context = 'view' ) {}
	/** @return string */
	public function get_order_number() {}
	/** @return WC_DateTime|null */
	public function get_date_created( $context = 'view' ) {}
	/** @return int */
	public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false, $meta_data = array() ) {}
	/** @return bool */
	public function update_status( $new_status, $note = '', $manual = false ) {}
}

class WC_Settings_API {
	/** @var array<string, mixed> */
	public $settings = array();
	/** @return void */
	public function init_settings() {}
	/** @return string */
	public function get_option_key() {}
	/** @return array<string, array<string, mixed>> */
	public function get_form_fields() {}
	/** @return mixed */
	public function get_option( $key, $empty_value = null ) {}
}

class WC_Email extends WC_Settings_API {
	/** @var string */
	public $id;
	/** @var string */
	public $title;
	/** @var string */
	public $description;
	/** @var bool */
	public $customer_email = false;
	/** @var string */
	public $template_html;
	/** @var string */
	public $template_plain;
	/** @var string */
	public $template_base;
	/** @var array<string, string> */
	public $placeholders = array();
	/** @var mixed */
	public $object;
	/** @var bool */
	protected $supports_cc_bcc = true;
	/** @var string */
	public $recipient;
	public function __construct() {}
	/** @return bool */
	public function is_enabled() {}
	/** @return string */
	public function get_recipient() {}
	/** @return string */
	public function get_subject() {}
	/** @return string */
	public function get_heading() {}
	/** @return string */
	public function get_default_subject() {}
	/** @return string */
	public function get_default_heading() {}
	/** @return string */
	public function get_additional_content() {}
	/** @return string */
	public function get_content() {}
	/** @return string */
	public function get_content_html() {}
	/** @return string */
	public function get_content_plain() {}
	/** @return string */
	public function get_headers() {}
	/** @return array<int, string> */
	public function get_attachments() {}
	/** @return bool */
	public function send( $to, $subject, $message, $headers, $attachments ) {}
	/** @return void */
	public function setup_locale() {}
	/** @return void */
	public function restore_locale() {}
}

class WC_Emails {
	/** @return array<string, WC_Email> */
	public function get_emails() {}
}

class WooCommerce {
	/** @return string */
	public function plugin_path() {}
	/** @return WC_Emails */
	public function mailer() {}
}

/** @return WooCommerce */
function WC() {}

/** @return WC_Order|false */
function wc_get_order( $the_order = false ) {}

/** @return string */
function wc_format_datetime( $date, $format = '' ) {}

/** @return string */
function wc_get_template_html( $template_name, $args = array(), $template_path = '', $default_path = '' ) {}

/** @return array<string, string> */
function wc_get_order_statuses() {}

/**
 * @param array<string, mixed> $args
 * @return WC_Order[]|int[]|object
 */
function wc_get_orders( $args ) {}

/** @return void */
function wc_maybe_reduce_stock_levels( $order_id ) {}

/** @return void */
function wc_maybe_increase_stock_levels( $order_id ) {}

// Action Scheduler, which ships with WooCommerce.

class ActionScheduler_Store {
	const STATUS_COMPLETE = 'complete';
	const STATUS_PENDING  = 'pending';
	const STATUS_RUNNING  = 'in-progress';
	const STATUS_FAILED   = 'failed';
	const STATUS_CANCELED = 'canceled';
}

class ActionScheduler_Action {
	/** @return array<mixed> */
	public function get_args() {}
}

/**
 * @param array<mixed> $args
 * @return int
 */
function as_enqueue_async_action( $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {}

/**
 * @param array<mixed>|null $args
 * @return bool
 */
function as_has_scheduled_action( $hook, $args = null, $group = '' ) {}

/**
 * @param array<string, mixed> $args
 * @return array<int, ActionScheduler_Action>
 */
function as_get_scheduled_actions( $args = array(), $return_format = OBJECT ) {}
