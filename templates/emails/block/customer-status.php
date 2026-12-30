<?php
/**
 * Customer email for a custom order status, as the block email editor shows it (SPEC §8 F5).
 * WooCommerce uses this body for the editor and its preview; the sent email is customer-status.php.
 *
 * @package Performant\OrderStatuses
 *
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable Squiz.PHP.EmbeddedPhp.ContentBeforeOpen -- removed to prevent empty new lines.
// phpcs:disable Squiz.PHP.EmbeddedPhp.ContentAfterEnd -- removed to prevent empty new lines.
?>

<!-- wp:paragraph -->
<p><?php
	/* translators: %s: the customer's first name. */
	printf( esc_html__( 'Hi %s,', 'performant-order-statuses' ), '<!--[woocommerce/customer-first-name]-->' );
?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php
	/* translators: %s: the custom order status name. */
	printf( esc_html__( 'Your order is now %s.', 'performant-order-statuses' ), esc_html( $email->placeholders['{status}'] ?? '' ) );
?></p>
<!-- /wp:paragraph -->
