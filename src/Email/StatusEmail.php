<?php
/**
 * The optional customer email for a custom status: one WC_Email of our own per status (SPEC §8 F5, F6, §9).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Email;

use Performant\OrderStatuses\Status\Repository;

/**
 * One instance per stored status whose email is on, added after WooCommerce's own email classes and
 * never replacing, editing, reordering or removing one (SPEC §6 Must never 1). It goes to the order's
 * billing email only (Must never 2), through WooCommerce's mailer, so WooCommerce's own Enabled
 * switch, preview and template overrides work on it as on any email.
 */
final class StatusEmail extends \WC_Email {

	private const ID_PREFIX    = 'perfstatus_customer_status_';
	private const CLASS_PREFIX = 'PerfStatus_Customer_Status_';
	private const KEY_PREFIX   = 'wc-';
	private const BLOCK_BODY   = 'emails/block/customer-status.php';

	/**
	 * The status each order was emailed for in this request, order_id => slug (F6: one per actual change).
	 *
	 * @var array<int, string>
	 */
	private static array $sent = array();

	/**
	 * No Cc or Bcc setting: this email goes to the order's customer only (SPEC §6 Must never 2).
	 * WooCommerce then hides those fields and ignores any stored value.
	 *
	 * @var bool
	 */
	protected $supports_cc_bcc = false;

	/**
	 * The status label, as the owner wrote it.
	 *
	 * @var string
	 */
	private string $label;

	/**
	 * The subject and heading set on our status screen; '' uses the defaults.
	 *
	 * @var array{subject: string, heading: string}
	 */
	private array $owner_text;

	/**
	 * Build the email for one stored status.
	 *
	 * @param array<string, mixed> $status A stored status (Repository).
	 */
	public function __construct( array $status ) {
		$this->label      = self::text( $status, 'label' );
		$this->owner_text = array(
			'subject' => self::text( $status, 'subject' ),
			'heading' => self::text( $status, 'heading' ),
		);

		$this->id             = self::ID_PREFIX . self::slug( self::text( $status, 'key' ) );
		$this->customer_email = true;
		/* translators: %s: the custom order status name. */
		$this->title          = sprintf( __( 'Order status: %s', 'performant-order-statuses' ), $this->label );
		$this->description    = __( 'Sent to the customer when an order moves to this status. Turn it on or off for the status under WooCommerce → Order Statuses.', 'performant-order-statuses' );
		$this->template_html  = 'emails/customer-status.php';
		$this->template_plain = 'emails/plain/customer-status.php';
		$this->template_base  = PERFSTATUS_DIR . '/templates/';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
			'{status}'       => $this->label,
		);

		parent::__construct();
	}

	/**
	 * Hook into WooCommerce. Call only when WooCommerce is active.
	 */
	public static function register(): void {
		if ( false !== has_filter( 'woocommerce_email_classes', array( self::class, 'add_classes' ) ) ) {
			return;
		}
		add_filter( 'woocommerce_email_classes', array( self::class, 'add_classes' ) );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_status_changed' ), 10, 4 );
		add_action( 'added_option', array( self::class, 'autoload_saved_setting' ) );
		add_action( 'updated_option', array( self::class, 'autoload_saved_setting' ) );
	}

	/**
	 * Keep a saved email setting autoloaded, so init_settings() can read it without a query. A write
	 * without autoload (WP-CLI, another plugin) would otherwise be missed and the owner's "off" ignored.
	 *
	 * @param string $option The option name.
	 */
	public static function autoload_saved_setting( string $option ): void {
		if ( str_starts_with( $option, 'woocommerce_' . self::ID_PREFIX ) && str_ends_with( $option, '_settings' ) ) {
			wp_set_option_autoload( $option, true );
		}
	}

	/**
	 * The default subject, shown as the placeholder on our status screen.
	 */
	public static function default_subject(): string {
		return __( 'Your {site_title} order #{order_number} is now {status}', 'performant-order-statuses' );
	}

	/**
	 * The default heading, shown as the placeholder on our status screen.
	 */
	public static function default_heading(): string {
		return __( 'Your order is now {status}', 'performant-order-statuses' );
	}

	/**
	 * Append one email per status whose email is on, after every existing entry. Existing entries are
	 * never touched; a key that is already taken is left as it is.
	 *
	 * @param mixed $emails Class key => WC_Email.
	 * @return mixed
	 */
	public static function add_classes( $emails ) {
		if ( ! is_array( $emails ) ) {
			return $emails;
		}

		foreach ( self::emailed_statuses() as $key => $status ) {
			$class_key = self::class_key( $key );
			if ( ! isset( $emails[ $class_key ] ) ) {
				$emails[ $class_key ] = new self( $status );
			}
		}

		return $emails;
	}

	/**
	 * Send the email when an order moves to a status whose email is on.
	 *
	 * @param int|string $order_id The order id.
	 * @param string     $from     The old status, without wc-.
	 * @param string     $to       The new status, without wc-.
	 * @param mixed      $order    The order.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order = null ): void {
		$order_id = (int) $order_id;
		if ( isset( self::$sent[ $order_id ] ) && self::$sent[ $order_id ] !== $to ) {
			unset( self::$sent[ $order_id ] ); // It moved away: a move back is a new change.
		}

		$key = self::KEY_PREFIX . $to;
		if ( $from === $to || ! isset( self::emailed_statuses()[ $key ] ) || ( self::$sent[ $order_id ] ?? '' ) === $to ) {
			return;
		}

		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		$email = WC()->mailer()->get_emails()[ self::class_key( $key ) ] ?? null;
		if ( ! $order instanceof \WC_Order || ! $email instanceof self || ! $email->is_enabled() ) {
			return;
		}

		self::$sent[ $order_id ] = $to;
		$email->trigger( $order );
	}

	/**
	 * Send to the order's billing email, or note on the order why nothing was sent.
	 *
	 * @param \WC_Order $order The order.
	 */
	public function trigger( \WC_Order $order ): void {
		$this->setup_locale();
		$this->object    = $order;
		$this->recipient = $order->get_billing_email();

		if ( '' === $this->recipient ) {
			/* translators: %s: the custom order status name. */
			$order->add_order_note( sprintf( __( 'No email sent for the status %s: the order has no billing email.', 'performant-order-statuses' ), $this->label ) );
			$this->restore_locale();
			return;
		}

		$date = $order->get_date_created();

		$this->placeholders['{order_date}']   = $date ? wc_format_datetime( $date ) : '';
		$this->placeholders['{order_number}'] = $order->get_order_number();

		$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
	}

	/**
	 * Read WooCommerce's settings for this email without a query when there are none. WooCommerce
	 * saves an email's settings autoloaded; until the owner saves ours the option is missing, and
	 * asking for a missing option costs a query on every request that loads the mailer, front end
	 * included (SPEC §10, Must never 10). The defaults are then the ones WooCommerce would use.
	 */
	public function init_settings() {
		$key = $this->get_option_key();
		if ( array_key_exists( $key, wp_load_alloptions() ) || false !== wp_cache_get( $key, 'options' ) ) {
			parent::init_settings();
			return;
		}

		$fields         = $this->get_form_fields();
		$this->settings = array_merge( array_fill_keys( array_keys( $fields ), '' ), wp_list_pluck( $fields, 'default' ) );
	}

	/**
	 * The subject from our status screen, or the default.
	 */
	public function get_default_subject() {
		return '' !== $this->owner_text['subject'] ? $this->owner_text['subject'] : self::default_subject();
	}

	/**
	 * The heading from our status screen, or the default.
	 */
	public function get_default_heading() {
		return '' !== $this->owner_text['heading'] ? $this->owner_text['heading'] : self::default_heading();
	}

	/**
	 * The HTML body.
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * The body the block email editor and its preview show. WooCommerce would look for it in its own
	 * templates, so it is loaded here from ours, as the sent HTML body is.
	 */
	public function get_block_editor_email_template_content(): string {
		return wc_get_template_html( self::BLOCK_BODY, array( 'email' => $this ), '', $this->template_base );
	}

	/**
	 * The plain-text body.
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/**
	 * The variables the templates use.
	 *
	 * @param bool $plain_text Whether this is the plain-text body.
	 * @return array<string, mixed>
	 */
	private function template_args( bool $plain_text ): array {
		return array(
			'order'              => $this->object,
			'status_label'       => $this->label,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}

	/**
	 * The stored statuses whose email is on, keyed by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function emailed_statuses(): array {
		$statuses = array();
		foreach ( ( new Repository() )->all() as $key => $status ) {
			if ( str_starts_with( $key, self::KEY_PREFIX ) && ! empty( $status['email'] ) ) {
				$statuses[ $key ] = $status;
			}
		}

		return $statuses;
	}

	/**
	 * The mailer's array key for a status key: PerfStatus_Customer_Status_<slug>.
	 *
	 * @param string $key The status key.
	 */
	private static function class_key( string $key ): string {
		return self::CLASS_PREFIX . self::slug( $key );
	}

	/**
	 * The key without wc-.
	 *
	 * @param string $key The status key.
	 */
	private static function slug( string $key ): string {
		return str_starts_with( $key, self::KEY_PREFIX ) ? substr( $key, strlen( self::KEY_PREFIX ) ) : $key;
	}

	/**
	 * A string field of a status, or ''.
	 *
	 * @param array<string, mixed> $status The status.
	 * @param string               $field  The field.
	 */
	private static function text( array $status, string $field ): string {
		return is_string( $status[ $field ] ?? null ) ? $status[ $field ] : '';
	}
}
