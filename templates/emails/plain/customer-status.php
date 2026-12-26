<?php
/**
 * Customer email for a custom order status (plain text). A theme can override it by copying it to
 * yourtheme/woocommerce/emails/plain/customer-status.php.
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

echo "=================================================================\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n";
echo "=================================================================\n\n";

/* translators: %s: the customer's first name. */
echo esc_html( sprintf( __( 'Hi %s,', 'performant-order-statuses' ), $order->get_billing_first_name() ) ) . "\n\n";
/* translators: 1: the order number, 2: the custom order status name. */
echo esc_html( sprintf( __( 'Your order #%1$s is now %2$s.', 'performant-order-statuses' ), $order->get_order_number(), $status_label ) ) . "\n\n";

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );

echo "\n----------------------------------------\n\n";

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

echo "\n\n----------------------------------------\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
