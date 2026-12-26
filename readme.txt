=== Performant Custom Order Statuses for WooCommerce ===
Tags: woocommerce, order status, custom order status, orders, email
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add your own WooCommerce order statuses with a colour and an optional email to the customer, without touching WooCommerce's own emails.

== Description ==

Performant Custom Order Statuses for WooCommerce is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* Activating on a multisite network creates the plugin's options on every site, and sites created while the plugin is network-active get them too, so no request pays a query for a missing option.
* Custom statuses are registered with WooCommerce (HPOS and classic storage): orders can be given one from the edit screen, by code or by REST, with no effect on payment, stock or reports.
* A status can email the customer when an order moves to it (off by default): one email of our own per status, beside WooCommerce's, sent to the order's billing email only, once per change. WooCommerce → Settings → Emails can turn it off, preview it and edit it; themes can override its template (woocommerce/emails/customer-status.php).
* WooCommerce → Order Statuses warns, on that screen only, when a status's key is also used by another plugin (WooCommerce shows that plugin's name for it) or when a status has no name.
* Deleting a status moves its orders first: in the background, 50 at a time, each to the status the owner picks with a private note; the status is removed only when no order holds it, and an interrupted move continues when started again. WooCommerce → Order Statuses has a Delete link on each row that asks where the orders go. Deleting a status while its orders are being moved starts no second move.
