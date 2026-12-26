<?php
/**
 * Customer email for a custom order status (HTML). A theme can override it by copying it to
 * yourtheme/woocommerce/emails/customer-status.php.
 *
 * @package Performant\OrderStatuses
 *
 * @var WC_Order $order
 * @var string   $status_label
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hooks.

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
/* translators: %s: the customer's first name. */
printf( esc_html__( 'Hi %s,', 'performant-order-statuses' ), esc_html( $order->get_billing_first_name() ) );
?>
</p>
<p>
<?php
/* translators: 1: the order number, 2: the custom order status name. */
printf( esc_html__( 'Your order #%1$s is now %2$s.', 'performant-order-statuses' ), esc_html( $order->get_order_number() ), esc_html( $status_label ) );
?>
</p>
<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
