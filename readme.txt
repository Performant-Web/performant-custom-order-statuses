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

Performant Custom Order Statuses for WooCommerce adds your own order statuses, each with a colour and an optional email to the customer, and leaves WooCommerce's own statuses and emails as they are.

To add a status, give it a name and a colour. Its key (such as `wc-in-production`) is made once from the name and never changes, even if you rename the status later.

A custom status shows in the orders list (on both HPOS and classic order storage), with filter links and a count of orders. It is in the order's status menu, and it is in the "Change status to ..." bulk actions.

The customer email is optional and off by default. Each status can have one, sent to the order's billing email only, once per change of status. Its settings are listed under WooCommerce → Settings → Emails.

To delete a status, first choose the status its orders move to. The orders move in batches of 50, each with a note, and the status is removed only when no order holds it.

A custom status never changes WooCommerce's own statuses or emails. It counts as unpaid, makes no stock change and has no effect on reports.

== External services ==

This plugin makes no outside requests.

The optional status email is sent by your site through WooCommerce, to the order's own billing email only. The plugin stores no personal data of its own.

== Frequently Asked Questions ==

= What happens to my orders if I deactivate or delete the plugin? =

Your orders keep their status keys: the plugin never rewrites an order's status, and never removes an order note. WooCommerce then shows the raw key where it no longer knows the status (for example `wc-in-production`). To avoid that, delete each status on WooCommerce → Order Statuses first (its orders move to the status you choose), or keep the plugin active. With WP-CLI you can move a status's orders from the command line, for example `wp performant-statuses move wc-in-production wc-completed`; `wp performant-statuses list` shows the statuses and how many orders hold each.

Deactivating keeps all the plugin's data. Deleting the plugin removes its settings on each site (the statuses, their email settings and any pending order moves) unless Keep data is ticked on that site, in which case the statuses and their email settings stay for when you install it again.

= Will this stop WooCommerce's own emails? =

No. The plugin adds one email of its own for each status that has an email turned on. It does not change, replace, reorder or turn off any WooCommerce email. The core emails are tested on every change.

= Why is my status key shorter than its name? =

WooCommerce keeps status keys to 20 characters, including the `wc-` prefix. A long name gives a shorter key, cut and made unique so that no other status uses it. The full name is kept and shown everywhere.

= What do the error messages mean? =

Each message is shown verbatim, with what to do:

* "Enter a name for the status." Type a name, then save again.
* "The name can be at most 100 characters." Shorten the name to 100 characters or fewer.
* "Enter the colour as a hex value, such as #3366cc." Type a colour as a # and six hex digits, such as #3366cc.
* "The subject and heading can be at most 200 characters." Shorten the email subject or heading to 200 characters or fewer.
* "Choose the status to move the orders to." Pick a status from the list, then delete again.
* "That status no longer exists." Reload the page; the status has been deleted or moved already.
* "The move stopped. Delete again to continue." Start the delete again; the move picks up where it stopped.
* "You do not have permission to do this." Ask a site administrator to do it, or sign in with an account that can manage WooCommerce.

= How do I get help? =

Paste the Copy diagnostics block from WooCommerce → Order Statuses, or from Tools → Site Health → Info, into the support forum. It holds versions, the number of orders per status and the names of active plugins; no email addresses, names, order numbers or status labels. Nothing is sent from your site.

== Changelog ==

= 0.1.0 =
* First release.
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
* Deleting the plugin also removes its own rows (move actions, their logs and the `perfstatus` group) from Action Scheduler's tables, finished ones included; other plugins' actions are untouched.
* With WooCommerce inactive the plugin loads nothing: no menu, no orders-list style and no bulk actions, and no PHP notice; WordPress's Plugins screen says the plugin needs WooCommerce. Stored statuses are kept.
