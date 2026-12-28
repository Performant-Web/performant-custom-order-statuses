# Rolling back Performant Custom Order Statuses

For site owners and the people who run their sites. Every claim here is checked against `uninstall.php`, `src/Lifecycle/Uninstall.php`, `performant-order-statuses.php` (the only activation hook; there is no deactivation hook) and `src/Delete/Mover.php`.

## Going back to an earlier version

- Version 0.1.0 is the first release, so there is no earlier zip to go back to yet.
- For a later release: upload the older zip over the installed plugin (Plugins → Add New → Upload, then replace). Uninstall does not run on an upgrade, so your statuses, orders and notes stay.
- Going back to an older version than the one your data was written by is not tested. Keep a copy of the database before you try it.

## What deactivating does

Deactivating stops the plugin and keeps all of its data. While it is inactive:

- Custom statuses are not registered with WooCommerce. Orders that hold one show the raw key (for example `wc-in-production`).
- The status chips, filter links, colours, bulk actions, the Order Statuses screen and the `wp performant-statuses` command are not there.
- No customer status emails are sent.
- A delete that was moving orders does not finish. A batch that runs while the plugin is inactive is marked failed and moves no orders; no further batch is queued. Orders moved before you deactivated stay moved, and the status and the rest of its orders stay as they were. This is tested by `DeleteMoverTest::test_batch_while_deactivated_fails_without_moving`. After you reactivate, the list shows the move as failed: run `wp performant-statuses list`, check the order counts, and start the delete again if you still want the status gone.

## What deleting the plugin removes

Deleting runs `uninstall.php` on each site of a network, one site at a time.

Always, on each site:

- Pending order moves are cancelled.
- The plugin's own order-move actions are removed from Action Scheduler's tables, finished ones included. Other plugins' actions are not touched.
- The plugin's `perfstatus_keep_data` and `perfstatus_db_version` options are removed.

Unless Keep data is ticked on that site:

- The `perfstatus_statuses` option (your statuses: name, key, colour, email settings).
- The email settings for each status, stored as `woocommerce_perfstatus_customer_status_<key>_settings`.

With Keep data ticked, those two stay in the database for when you install the plugin again.

## What deleting never changes

- Orders keep their status keys (`wc-…`). The plugin never rewrites an order's status.
- Order notes stay, including the notes the plugin added when it moved orders ("Status … was deleted", "Moved from status … with WP-CLI", "No email sent …").

## Before you delete the plugin

1. Delete each status on WooCommerce → Order Statuses, choosing where its orders go, or move them with `wp performant-statuses move <from> <to>`.
2. Run `wp performant-statuses list` and check that no status has orders.
3. Delete the plugin. Tick Keep data first only if you plan to install it again.

If you skip this, orders keep the raw key and WooCommerce shows it in place of the status name.

## Not checked here

- Downgrading from a later version: no later version exists yet.
