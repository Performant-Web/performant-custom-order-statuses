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

== Frequently Asked Questions ==

= What happens to my orders if I deactivate or delete the plugin? =

Your orders keep their status keys: the plugin never rewrites an order's status, and never removes an order note. WooCommerce then shows the raw key where it no longer knows the status (for example `wc-in-production`). To avoid that, delete each status on WooCommerce → Order Statuses first (its orders move to the status you choose), or keep the plugin active. With WP-CLI you can move a status's orders from the command line, for example `wp performant-statuses move wc-in-production wc-completed`; `wp performant-statuses list` shows the statuses and how many orders hold each.

Deactivating keeps all the plugin's data. Deleting the plugin removes its settings on each site (the statuses, their email settings and any pending order moves) unless Keep data is ticked on that site, in which case the statuses and their email settings stay for when you install it again.

= How do I get help? =

Paste the Copy diagnostics block from WooCommerce → Order Statuses, or from Tools → Site Health → Info, into the support forum. It holds versions, the number of orders per status and the names of active plugins; no email addresses, names, order numbers or status labels. Nothing is sent from your site.

== Changelog ==

= 0.1.0 =
* In development.
* Activating on a multisite network creates the plugin's options on every site, and sites created while the plugin is network-active get them too, so no request pays a query for a missing option.
* Custom statuses are registered with WooCommerce (HPOS and classic storage): orders can be given one from the edit screen, by code or by REST, with no effect on payment, stock or reports.
* A status can email the customer when an order moves to it (off by default): one email of our own per status, beside WooCommerce's, sent to the order's billing email only, once per change. WooCommerce → Settings → Emails can turn it off, preview it and edit it; themes can override its template (woocommerce/emails/customer-status.php).
* WooCommerce → Order Statuses warns, on that screen only, when a status's key is also used by another plugin (WooCommerce shows that plugin's name for it) or when a status has no name.
* A status's email stays off when the owner turns it off, even when WooCommerce stored that setting without autoload: the setting is autoloaded on save, and read without a query.
* Deleting a status moves its orders first: in the background, 50 at a time, each to the status the owner picks with a private note; the status is removed only when no order holds it, and an interrupted move continues when started again. WooCommerce → Order Statuses has a Delete link on each row that asks where the orders go. Deleting a status while its orders are being moved starts no second move.
* Deleting the plugin removes its options and email settings and cancels its pending order moves on each site, unless that site has Keep data ticked; orders keep their status and notes.
* WP-CLI: `wp performant-statuses list` shows each custom status with its colour, email setting and order count; `wp performant-statuses move <from> <to>` moves every order holding one status to another, 50 at a time, with a note on each, and asks first unless `--yes` is given. The status itself is not deleted.
* Bulk actions on the orders list (HPOS and classic): "Change status to …" for each custom status, one order note per order.
* WooCommerce → Order Statuses ends with a Keep data box (keep the statuses and email settings when the plugin is deleted) and a Copy diagnostics block, also shown in Site Health → Info.
