# SPEC: Performant Custom Order Statuses for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-order-statuses` (free on WordPress.org: the plugin page redirected to search on 2026-12-25; recheck before submission). The display name keeps "for WooCommerce" at the end; the repository is `performant-custom-order-statuses` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-31 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-order-statuses.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfstatus_` (options, hooks, meta); no REST routes of our own in v0.1; PHP namespace `Performant\OrderStatuses`; text domain `performant-order-statuses`; email id `perfstatus_customer_status`; CLI `wp performant-statuses` |

## 1. One-liner

Add your own WooCommerce order statuses with a colour and an optional email to the customer, without touching WooCommerce's own emails.

(135 characters.)

## 2. The problem and who has it

A store whose orders spend weeks in a stage WooCommerce has no word for (a manufacturer's "In production", a dealer's "Ready to ship", "At the dock") has to leave those orders in "Processing" and keep the real stage in a note or a spreadsheet. The free plugins that add statuses are known for one failure: after they are activated, WooCommerce's own emails stop, and the owner finds out when customers write in.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner or shop manager | Name each stage of an order, see it at a glance in the order list, move many orders at once | The status is in the list, the filters and the bulk actions, in its colour, on HPOS and on the classic screens |
| Customer | Hear that the order moved to a stage that matters | One clear email, only when the owner turned it on, and every normal WooCommerce email still arrives |
| Agency or developer | Add stages to a client's store without risking its emails or reports | A status never changes core emails, paid logic, stock or reports unless switched; tests prove it |

## 3. Evidence: the pains we fix

From the 1–2★ review titles of the plugins in §4 (review lists read 2026-12-25; titles only, no names).

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The plugin breaks WooCommerce's emails: "Breaks email notifications", "Stop Email Sending", "Blocking standard email notification", "Plugin kills e-mail notifications" | [reviews of custom-order-statuses-woocommerce, 1★](https://wordpress.org/support/plugin/custom-order-statuses-woocommerce/reviews/?filter=1) | Our one email class is added beside WooCommerce's and never replaces, edits or removes one; a test sends the core processing, completed and on-hold emails with custom statuses on (F7) |
| P2 | Statuses are not recognised: "Woocommerce does not recognize statuses" | [reviews of bp-custom-order-status-for-woocommerce](https://wordpress.org/support/plugin/bp-custom-order-status-for-woocommerce/reviews/) | Statuses are registered the way WooCommerce registers its own, for HPOS and the classic screens; tests on both (F2, F4) |
| P3 | "Not working", "It doesnt work correctly for virtual products" | [reviews of bp-custom-order-status-for-woocommerce](https://wordpress.org/support/plugin/bp-custom-order-status-for-woocommerce/reviews/) | A status is a status of the order, whatever is in it; a test with a virtual-only order (F4) |
| P4 | A status made from a long label stops working: the database column holds 20 characters (the `wc-` prefix and 17 more) | WooCommerce source, `wc_order_statuses` and the orders tables, to verify by test (§15, 1) | The key is made once from the label, cut to 17 characters, made unique, and never renamed (F1) |

## 4. Competitors and our angle

Read on 2026-12-25 from the WordPress.org plugin API and review lists; no plugin was installed.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Custom Order Status for WooCommerce](https://wordpress.org/plugins/custom-order-statuses-woocommerce/) | 10,000+ | 2026-12-23 | 66% (32 ratings: 16, 2, 1, 2, 11) | Adds statuses | 13 of 32 ratings are one or two stars; the 1★ titles are about email |
| [Custom Order Status Manager for WooCommerce](https://wordpress.org/plugins/bp-custom-order-status-for-woocommerce/) | 20,000+ | 2026-11-18 | 94% (118 ratings: 109, 1, 0, 1, 7) | Adds statuses | 8 of 118 ratings are one or two stars: "Not working", "does not recognize statuses" |

Paid extensions were not read: no feature, price or count is claimed for them (§15, 2).

**Our angle in one sentence:** custom statuses that never touch WooCommerce's own emails, with one clearly optional email per status.

**Parity with the closest competitor's free version.** The closest free plugin, Custom Order Status Manager for WooCommerce, was read on 2026-12-26 from its WordPress.org page and the plugin information API (`bp-custom-order-status-for-woocommerce`; no plugin installed); its free features are the rows below that name them (§15, 3 resolved). Other rows state what the category's norm says a custom-status plugin does and were not re-read. Free features the page marks as premium (time-based transitions, reports, stock) are not rows.

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Add a status with a name | v0.1 | F1 |
| A status colour | v0.1 (validated hex) | F1, F3 |
| Statuses in the order list, filter and the order's status menu | v0.1 | F2, F3 |
| Bulk actions to move orders to a status | v0.1 | F4 |
| An email to the customer when an order moves to a status | v0.1 (one per status, off by default) | F5, F6 |
| Delete a status | v0.1 (orders are moved first) | F8 |
| Per-status switches (paid, stock, reports) | later (decided 2026-12-30: free, v0.3 banked work, each switch off by default; through WooCommerce's own filters) | §7 |
| Move orders to a status after N days | later: Pro candidate (decided 2026-12-30, #116; manual, bulk and WP-CLI moves stay free) | §7 |
| Status icon (the colour is the row above) | later (decided 2026-12-28: none in v0.1; the colour chip is the cue; first users' feedback decides if it returns as a free feature) | §7 |
| Default order status when a payment method pays (default and third-party gateways) | not doing | §6 7 |
| Email to the store administrator when a status is set | not doing | §6 2 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | custom order statuses for WooCommerce |
| Tags (up to 5) | woocommerce, order status, custom order status, orders, email |
| Other phrases for the readme | add order status, WooCommerce order status colour, "in production" status, order status email |

How these were chosen: the competitors' names and the phrases in their review titles (§3). Search volumes were not measured (§15, 4).

## 6. Must never

On top of STANDARDS.md §1.

1. **Never change, replace, reorder, disable or suppress a WooCommerce email** (its settings, subject, template, recipient or sending). We add one email class of our own and touch no other.
2. **Never send mail to anyone but the order's own customer** (the billing email of that order). No copy, no admin copy, no third party.
3. **Never send an email for a status unless the owner turned it on for that status.** Off by default.
4. **Never rename a status key.** Editing the label or colour never changes the key; an order keeps its key.
5. **Never delete a status while orders use it,** and never delete without moving its orders to a status the owner picks first.
6. **Never change WooCommerce's own statuses,** their labels or their behaviour.
7. **Never change stock, payment state or reports** because of a custom status by default: a custom status counts as unpaid, makes no stock change and has no effect on reports in v0.1. From v0.3 the owner may switch each effect on per status; each switch is off by default, so a status without a switch on behaves as in v0.1.
8. **Never print a colour that is not a validated hex value** (`#rgb` or `#rrggbb`); never write raw CSS from owner input.
9. **Never make an outside request** and never send telemetry.
10. **Never add work to a front-end page.**

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Create, edit and delete statuses: label, key (made once), colour | yes |
| Statuses in the order list (HPOS and classic), filters, the order's status menu | yes |
| Bulk actions "Change status to …" for each custom status | yes |
| One optional customer email per status, off by default, through WooCommerce's email system | yes |
| Moving orders to another status before a delete | yes |
| A custom status counts as unpaid, no stock change, no reports effect | yes (fixed) |

**Decided 2026-12-30 (issue #115), for v0.3, not built in v0.1:** three per-status switches, free, each off by default, through WooCommerce's own filters only. Each applies only to moves made after it is turned on; nothing is rewritten for past orders.
- **Paid:** "counts as paid" (`woocommerce_order_is_paid_statuses`).
- **Stock:** reduce stock on entering the status, restore it on leaving, once per change, with an order note.
- **Reports:** the status is excluded from, or counted as actionable in, WooCommerce Analytics (its excluded and actionable statuses).

Each switch gets its own issue and tests. Pro is not the default for these; a switch that moves to Pro would be marked "Pro candidate" here first.

**Decided 2026-12-30 (issue #116), not built:** moving orders to a status automatically after N days is a **Pro candidate**. Reason: it is automation that can send customer emails without a person acting, and design-guidance 3 names automation as what Pro gates on. The free plugin keeps manual, bulk and WP-CLI moves. Nothing is built in this repo; the Pro feature would be planned in the Pro repo.

**Not doing (v1), and why:** changing or hiding WooCommerce's own statuses; moving orders by rule after N days (Pro candidate, above); a status icon (later); any email to the owner or a third party; importing statuses from another plugin; custom statuses on anything but orders.

## 8. User flows and acceptance criteria

1. **F1. Create a status:** WooCommerce → Order Statuses → Add status: label, colour, "Send an email to the customer" (off) → Save.
   - [x] Given a label "In production" and colour `#3366cc`, when saved, then the status exists with key `wc-in-production` and the key is shown read-only.
   - [x] Given a label longer than 17 characters after the prefix is removed, when saved, then the key is cut to `wc-` plus at most 17 characters (20 in all) and the full label is kept.
   - [x] Given two labels that make the same key, when the second is saved, then its key gets a number and is still at most 20 characters.
   - [x] Given a key that WooCommerce or another plugin already uses, when saved, then the key is made unique.
   - [x] Given a colour that is not a valid hex, an empty label or a label with markup, when saved, then it is refused with a message; nothing is stored.
   - [x] Given a saved status, when its label is edited, then the key is unchanged and orders keep their status.
2. **F2. See statuses in the list:** open the orders list on HPOS and on the classic screen.
   - [x] Given orders with a custom status, when the list opens, then each shows its label in its colour, the status appears in the status filter links with a count, and filtering by it lists those orders.
   - [x] Given an order with a custom status, when its edit page opens, then the status is in the status menu and can be saved.
3. **F3. Colour:** the status chip uses the stored colour.
   - [x] Given a stored hex, when the list prints, then the colour comes from a validated value in a CSS custom property, with readable text colour chosen by contrast; no raw CSS from the owner.
4. **F4. Bulk actions and any order:** select orders, choose "Change status to In production".
   - [x] Given three selected orders, when the bulk action runs by a user with edit rights and a valid nonce, then all three change and one order note is added to each.
   - [x] Given an order of only virtual products, when moved to a custom status, then it changes like any other.
   - [x] Given a user without the capability to edit orders, when they post the action, then it is refused.
5. **F5. Turn on the customer email for a status:** edit the status → "Email the customer when an order moves to this status" → subject and heading (defaults given) → Save.
   - [x] Given the box is off, when an order moves to the status, then no email is sent.
   - [x] Given the box is on, when an order moves to the status, then exactly one email is sent to that order's billing email and to no one else, through WooCommerce's mailer, so an email log plugin sees it.
   - [x] Given an order with no billing email, when it moves to the status, then no email is sent and a note on the order says so.
   - [x] Given the email is on, when it is also listed in WooCommerce → Settings → Emails, then it appears as one email of our own that WooCommerce's own settings can enable, disable and preview.
6. **F6. One email only:** a move triggers our email once.
   - [x] Given an order moves to a status twice in one request or a retry, when the email runs, then one email is sent per actual change.
7. **F7. WooCommerce's own emails still send (the test for P1):** with the plugin active and at least two custom statuses, one with its email on.
   - [x] Given an order, when it moves to Processing, then WooCommerce's processing email (and the new-order email to the owner) is sent as it is without the plugin.
   - [x] Given an order, when it moves to Completed, then the completed email is sent as it is without the plugin.
   - [x] Given an order, when it moves to On hold, then the on-hold email is sent as it is without the plugin.
   - [x] Given any of the above, when the list of registered email classes is read, then every core class is present, in the same order and with the same settings as without the plugin.
8. **F8. Delete a status:** Order Statuses → Delete.
   - [x] Given a status with orders, when the owner deletes it, then the screen requires choosing another status (WooCommerce's or a custom one), moves every order to it in batches, adds a note to each, and only then deletes the status.
   - [x] Given a move that fails part way, when it is interrupted, then the status remains and the remaining orders keep it; running again continues.
   - [x] Given a status with no orders, when deleted, then it is removed after a confirmation.
9. **F9. Paid, stock and reports are unchanged:**
   - [x] Given an order moved to a custom status, when read, then it is not paid-by-status, no stock was changed by the move, and WooCommerce's reports include exactly what they include for any status they do not list.
   - This is the v0.1 behaviour. The v0.3 switches (§7) have their own criteria in their own issues; with every switch off, this criterion still holds.
10. **F10. Admin screen states:**
   - [x] Given no custom statuses, when the screen opens, then it shows an empty state with the Add status button.
   - [x] Given a screen failure, when it happens, then the error text and a retry are shown.

## 9. Design

**Components** (one job each; CORE.md components excluded):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Status\Repository` | Reads and writes the list of statuses (the one option) | none |
| 2 | `Status\KeyMaker` | Makes a unique key, at most 20 characters with `wc-`, once | Repository |
| 3 | `Status\Validator` | Validates label, colour and the email fields | none |
| 4 | `Status\Registrar` | Registers statuses for classic (post status) and HPOS, and adds them to WooCommerce's status list | Repository |
| 5 | `Display\ListColours` | Prints colours in the orders list, HPOS and classic, with a validated hex | Repository |
| 6 | `Display\StatusFilters` | Counts and filter links for custom statuses | Registrar |
| 7 | `Bulk\Actions` | Adds and runs "Change status to …" bulk actions on both list screens | Registrar |
| 8 | `Email\StatusEmail` | One `WC_Email` subclass per enabled status, added beside the core classes | Repository |
| 9 | `Email\Guard` | Test-only helper and runtime check that the core email classes are untouched (reads, never writes) | none |
| 10 | `Delete\Mover` | Moves a status's orders to another status in batches, with notes | Repository, Registrar |
| 11 | `Admin\StatusScreen` (with `Admin\StatusForm`, the add and edit form, `Admin\DeleteForm`, the delete confirmation, and `Admin\StatusRow`, one row of the list) | The list, add, edit and delete forms | Repository, Validator, Mover |
| 12 | `Admin\Notices` | On our screen only: warnings (a key clash, a status with no label) | Repository |
| 13 | `Lifecycle\Uninstall` | Cleans up unless "keep" is ticked | Repository |
| 14 | `Cli\Command` | `wp performant-statuses list` and `move` | Repository, Mover |
| 15 | `Admin\ScreenFoot` | The foot of the list screen: the Keep data box and the Copy diagnostics block; the same diagnostics in Site Health → Info (CORE C8) | Repository, Mover, Guard, Notices |
| 16 | `Effects\Paid` | v0.3: counts orders in a status as paid when its `paid` switch is on (off by default) | Repository |
| 17 | `Effects\Stock` | v0.3: reduces and restores stock as orders move into and out of a status with its `stock` switch on (off by default) | Repository |
| 18 | `Effects\Reports` | v0.3: leaves a status out of Analytics, or shows it as needing action, per its `reports` choice (off by default) | Repository |

**Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `perfstatus_statuses` (list of key, label, colour, email on/off, email subject and heading; from v0.3 also `paid` bool, `stock` bool, `reports` `''`, `'excluded'` or `'actionable'`, all off when missing) | one option, autoloaded (a short list, read wherever order statuses are listed, so reading it costs no query; created empty on activation) | empty | yes, unless "keep" ticked |
| `perfstatus_keep_data` | option | off | yes |
| `perfstatus_db_version` | option | current | yes |
| The order's status | WooCommerce's own order status field | none | **no: the order keeps its status key; we never rewrite it** |
| Order notes from moves | order notes | none | **no** |
| One move action per batch (group `perfstatus`) | Action Scheduler | none | yes (cancelled, then its rows and the group removed) |
| The email's settings | WooCommerce's own email settings option for our email id | off | yes, unless "keep" ticked |

**Hooks and REST.** Statuses reach WooCommerce through its documented filters (`wc_order_statuses`, the post-status registration for classic storage, `woocommerce_email_classes`, the bulk-action filters for both list screens, and `woocommerce_order_status_changed` for the email trigger); the developer confirms the names against the current version (§15, 1). Our filter: `perfstatus_statuses` (read the list); our action: `perfstatus_loaded` (fires once the plugin has booted). `perfstatus_email_recipient` is **not** offered, so the recipient cannot be changed (Must never 2). No REST routes in v0.1; the screen posts to `admin-post.php` with a nonce.

**Admin UI.** One submenu, WooCommerce → Order Statuses. Native WordPress components. Assets load only on that screen and on the orders list (a few lines of CSS for chips).

**Component → flows map** (approved with the spec):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Status/*` | F1, F2 | shop_manager, administrator |
| `src/Display/*` | F2, F3 | shop_manager, administrator |
| `src/Bulk/*` | F4 | shop_manager, administrator, customer (refused) |
| `src/Email/StatusEmail*` | F5, F6 | customer (receives), administrator |
| `src/Email/Guard*` | F7 | administrator |
| `src/Delete/*` | F8 | administrator |
| `src/Admin/*` | F1, F5, F8, F10 | shop_manager, administrator |
| `src/Lifecycle/*` | F9 and §14 | administrator |
| `src/Cli/*` | F8, §14 | administrator |
| `src/Effects/*` | F9 | shop_manager, administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Any request that loads statuses | at most 0 extra queries (the one option is autoloaded, so reading it costs none, WP-CLI included) | a test comparing query counts |
| Orders list of 50 orders (active vs inactive) | at most 2 more queries | PHPUnit with the large fixture |
| An order moving to a custom status with the email on | at most 6 queries beyond WooCommerce's own, and one email | a PHPUnit test on the status change |
| Our admin screen | at most 10 queries and 300 ms on the large fixture | PHPUnit and the nightly fixture |
| Background work | 50 orders per batch, 20 seconds per batch | a test with 10,000 orders |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix; `Requires Plugins: woocommerce`.
- Runs alongside: other status plugins (a notice on our screen when another plugin registers a key that clashes), email-customiser and email-log plugins (our email is a normal `WC_Email`), PDF invoice plugins that react to status changes, Action Scheduler.
- Multisite: each site has its own statuses; no network screen. A test runs on multisite.
- Block editor, classic editor, shortcodes, widgets: not used.
- WooCommerce: HPOS on and off, the classic orders list and the block-based admin screens, block and classic checkout; declared compatible. Block-based emails: §15, 5.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, Must never 1, F7 | PHPUnit `core-emails` | processing, completed and on-hold emails send as without the plugin, with custom statuses on and one email on; the core email class list and settings are identical |
| P2, F2 | CI matrix `hpos-legacy-multisite` | F1, F2, F4 pass on HPOS, classic and multisite |
| P3, F4 | PHPUnit `virtual-order` | an order of virtual products moves to a custom status |
| P4, Must never 4, F1 | PHPUnit `keys` | 20-character limit, unique keys, key unchanged on edit, clash with another plugin's key |
| F1 | PHPUnit + Playwright `create-status` | validation, hex only, key read-only |
| F2, F3 | Playwright `list-and-colour` | list chip, filter link and count, edit menu; no raw CSS |
| F4 | PHPUnit `bulk` | three orders moved, notes added, capability and nonce refused |
| Must never 2, 3, F5, F6 | PHPUnit `status-email` | off sends nothing; on sends exactly one to the billing email only; no billing email gives a note |
| Must never 5, F8 | PHPUnit `delete-mover` | orders moved first; an interrupted move resumes; delete refused while orders use it |
| Must never 6 | PHPUnit `core-statuses` | WooCommerce's statuses, labels and transitions are unchanged |
| Must never 7, F9 | PHPUnit `no-side-effects` | no stock change, unpaid, reports as for an unknown status |
| Must never 8 | PHPUnit `colour-output` | only validated hex reaches output |
| Must never 9 | PHPUnit `no-outside-calls` | no HTTP request |
| Must never 10 | PHPUnit `zero-queries` | +0 queries on a front-end page |
| F10 | Playwright `screen-states` | empty and error states |
| §14 | PHPUnit `uninstall` | options removed unless "keep"; orders keep their status |
| Nightly | CI `woocommerce-latest` | the core-email test and F2 pass on the newest WooCommerce |

Edge cases: a label that is only spaces or only symbols (the key is made from a fallback such as `status`); a label in a language that makes no Latin characters; 100 custom statuses; an order that has a status whose plugin was deactivated (it shows its key and can be moved); another plugin that also adds our key; the email on while WooCommerce's emails are disabled (our email follows WooCommerce's own switch for it); an order created by REST with a custom status; a status changed by a webhook twice; an object cache plugin active; WooCommerce deactivated while the plugin is active (the screen says so).

## 13. Privacy, security and outside connections

- **External requests:** none. Never telemetry. Readme "External services": "This plugin makes no outside requests."
- **Email:** the optional email goes to the order's own billing email through WooCommerce's email system; it is the site's own mail (design-guidance 7). The plugin stores no personal data of its own; the order and its email address stay where WooCommerce keeps them. The readme says so.
- **Personal data stored:** none by the plugin; the order notes hold no email address.
- **Capability and nonce:** the screen and its actions need `manage_woocommerce`; bulk actions need the capability to edit orders; every write needs a nonce. Output is escaped; label and subject are sanitised text; the colour is a validated hex; queries are prepared.

## 14. Install, upgrade, deactivate, uninstall

Install creates the options (empty list) and nothing else. Upgrade runs by `perfstatus_db_version`; no released version exists. **Deactivate** keeps all data; orders that hold a custom status keep it, and WooCommerce then shows the raw key where it does not know the status, so the readme says to move orders first or leave the plugin active. **Uninstall** removes the options and the email's settings unless "keep" is ticked; it always cancels pending moves and removes the plugin's scheduled actions from Action Scheduler, keep or not; it never rewrites an order's status (§9, data). The readme says that after uninstall orders still hold the old status keys, and how to move them (a WP-CLI command and the plugin's delete flow before uninstall).

## 15. Open questions

1. The exact WooCommerce hooks and the current database column limit for HPOS and classic status keys: **Answered:** the 20-character key is proved on HPOS and classic by `KeysTest::test_database_columns_hold_20_characters` and `RegistrarTest::test_status_is_listed_after_core_and_orders_can_use_it` (both run on each storage).
2. Paid extensions' features: not reached ; the maintainers read their pages before the first release. Nothing in v0.1 depends on it.
3. Resolved 2026-12-26: the closest free plugin's page and plugin information (`bp-custom-order-status-for-woocommerce`, sources in §16) were read and the parity table in §4 was confirmed against them.
4. Search volumes for §5: measured after release.
5. How WooCommerce's block-based emails and the email preview show our email: **Answered:** one email goes to the customer with the block email editor on (`StatusEmailTest::test_block_email_editor_one_email_to_the_customer`) and core emails are unchanged (`CoreEmailsTest::test_core_emails_send_as_without_the_plugin_with_block_email_editor`). The email preview is covered by `EmailPreviewTest` (#111): listed once for an enabled status, its settings section, and WooCommerce's preview with the block email editor off and on. The block editor's body was empty for our email; it now has its own template (`templates/emails/block/customer-status.php`).
6. Whether a status key that is also stored by another plugin's integrations needs a warning on delete: **Answered (planner, 2026-12-29):** no extra warning; the plugin cannot know which other plugins store a status key without guessing, the delete form already makes the owner choose where the orders go before anything is deleted (F8, Must never 5), and the existing clash notice (`Admin\Notices`) covers a key another plugin registers.

## 16. Sources

- Plugin figures and the competitors' pages: `api.wordpress.org` plugin information and the plugin pages linked in §4 (read 2026-12-25; no competitor plugin was installed).
- One-star topics: the plugins' review lists linked in §3 (read 2026-12-25).
- Free features of `bp-custom-order-status-for-woocommerce`: its WordPress.org page and `api.wordpress.org` plugin information (read 2026-12-26; no plugin installed).
- WooCommerce's order status registration, email class and bulk-action hooks: WooCommerce source and developer documentation, to verify against the current version by test (§15, 1).
