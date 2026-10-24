# Checkout Test Lab for WooCommerce: Build Spec (Free v1.0.0)

Status: ready to build. Written 22 Oct 2026. Background and evidence: https://claude.ai/artifact/Xj7i2Q9BN3gtTJrMsb6Aw5

---

## 0. How to use this file

**Owner (human):** give this whole file to your AI coding assistant together with the starter prompt below. The AI works one phase at a time and stops at the end of each phase. You test, then reply `Approved, go to Phase N`.

**Starter prompt to paste with the file:**

```
You are building the WordPress plugin described in the attached spec file. Read the whole file first.
Work one phase at a time, starting with Phase 0. At the end of each phase send the PHASE REPORT
(format in section 12) and stop. Do not start the next phase until I reply "Approved, go to Phase N".
Never say something works unless you ran it and can show the output. Anything you did not run goes
under "Not verified". Verify every WordPress and WooCommerce function, hook and class against the
installed source code before using it.
```

**Rules for the AI (all are mandatory):**

1. Read this whole file before writing code. Do not add features that are not in this file. If you think something is missing, list it in the phase report under "Suggestions" and do not build it.
2. Verify every WooCommerce and WordPress function, hook, class and filter signature against the source code installed in the local site (`wp-content/plugins/woocommerce/`) before using it. Where this file says **(verify)**, you must check and tell me what you found. If an API differs from this file, follow the installed source and tell me.
3. Never claim that code was tested, a command passed, or a feature works unless you actually ran it and can show the output. Separate **Verified** from **Not verified** in every report.
4. Write complete working files. No placeholders such as "rest of the code here". When you change a file, show the whole changed file.
5. Do not copy code from any other plugin. Write everything from the WordPress and WooCommerce documentation and source.
6. Smallest reliable change. Do not rewrite working code from an earlier phase unless a test proved it wrong, and say why.
7. Use only the technologies listed in section 3. No jQuery, no libraries, no build step, no Composer packages at runtime, no external requests of any kind.
8. After each phase: run PHP lint on every PHP file, run PHPCS if installed, and run every automated check you can. Commit with git (one commit per phase).
9. Ask the owner one focused question only if blocked. Otherwise make the most reasonable choice, state it in one line, and continue.
10. Security rules in section 10 are release blockers. If a rule cannot be met, stop and report it.

---

## 1. Product definition

| Item | Value |
| --- | --- |
| Name | Checkout Test Lab for WooCommerce |
| Slug and folder | `checkout-test-lab-for-woocommerce` (the slug was checked as free by the owner) |
| Main file | `checkout-test-lab-for-woocommerce.php` |
| Text domain | `checkout-test-lab-for-woocommerce` |
| Prefix | `ctlab_` for functions, options, hooks, meta keys; `CTLab_` for classes; `ctlab-` for CSS classes and HTML ids |
| Version | 1.0.0 |
| Licence | GPLv2 or later |

**One-line pitch:** Test your WooCommerce checkout in one click, and find out why a shipping or payment method is missing, before a customer does.

**What it is:** one screen under WooCommerce → Test Lab, with three tabs:

1. **Test checkout.** Pick what to buy, who is buying and what the payment should do. Press Start and land in a real checkout (classic or block) with a safe test payment method that only the logged-in tester can see. A **Preview** button shows what a customer would see (shipping and payment methods, and why any is hidden) without placing an order.
2. **Checkout check.** Twelve read-only checks that find store settings which stop customers paying, with a one-sentence verdict and a Fix link for each.
3. **Test orders.** Every test order, a Delete all button with a progress bar, and optional auto-remove.

**Why it must beat the other free test-checkout plugins (what we learned by reading their code):**

- Some let any customer use the test payment method. Ours is available only to a user with `manage_woocommerce` who has a live test session, and it is checked again at payment time.
- None work on the block checkout and classic checkout alike with a clean design. Ours has no fields in the payment step because the result is chosen before the test.
- Most leave no mark on test orders, so they pollute reports and cannot be cleaned up. Ours flags every test order and can delete them safely on HPOS and legacy storage.
- A global "bypass payment for admins" switch (the most popular plugin) removes real payment methods for the admin and can mark real orders Completed. Ours is a short test session that ends itself after one order or 30 minutes.
- None explain why a shipping or payment method is missing. Ours does.

**Planned for version 1.1, not in v1.0:** full payment-method simulation with a throwaway cart and session, exact filter attribution (which plugin removed a method), saved presets if skipped, and a list of the emails each test sent. Keep v1.0 smaller so the first WordPress.org review is quicker.

**Non-goals (do not build):** monitoring of real customer failures, card-testing detection, scheduled checks, email alerts, run history, scenario libraries, subscriptions or multi-currency scenarios, WP-CLI, a public API, paid tier or upsell UI, any licensing SDK, any top-level admin menu, colour settings, promotional images.

**Success for v1:** approved on WordPress.org, passes the manual test script in section 13 on classic and block checkout with HPOS on and off, and the owner can explain it in one sentence.

---

## 2. Owner inputs (the AI uses these placeholders until the owner fills them; all must be filled before Phase 6)

| Placeholder | Meaning | Used in |
| --- | --- | --- |
| `OWNER_NAME` | Author name shown in the plugin header | Main file, readme |
| `OWNER_WPORG_USERNAME` | WordPress.org username (exact, lowercase) | readme `Contributors` |
| `OWNER_SITE_URL` | Author website | Plugin header `Author URI` |
| `OWNER_SUPPORT_URL` | Page where users can ask the developer for help | "Ask the developer" link |

Filled in Phase 6 (owner values): `OWNER_NAME` = Muhammad Qasim; `OWNER_WPORG_USERNAME` = qasimwp; `OWNER_SITE_URL` = https://qasim-wordpress-developer.com/ (Author URI); `OWNER_SUPPORT_URL` = https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/. The Plugin URI is the plugin's own page, https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/, as the owner set in Phase 0 (section 3 says `OWNER_SITE_URL`; the owner's value wins).

---

## 3. Compatibility and coding rules

**Minimum versions (proposed; the AI must check the installed versions and confirm):** WordPress 6.5 (needed for the `Requires Plugins` header), PHP 8.0, WooCommerce 9.0. Declare `WC requires at least` and `WC tested up to` using the installed WooCommerce version.

**PHP:** use PHP 8.0 syntax only (typed properties, `match`, nullsafe operator and named arguments are fine). Do not use PHP 8.1+ features (enums, `readonly`, first-class callable syntax, `never`).

**Standards:** WordPress Coding Standards (tabs, Yoda conditions, docblocks). Every function, class, hook name, option, meta key and global is prefixed. Every PHP file starts with the ABSPATH guard (`defined( 'ABSPATH' ) || exit;`). No namespaces; classes are `CTLab_*` in files named `class-ctlab-*.php`. Plain `require_once` in the bootstrap, no autoloader.

**Front end:** vanilla JavaScript (ES2018, no transpiling), WordPress core scripts only (`wp-api-fetch`, `wp-i18n`, `wp-element`, `wc-blocks-registry`, `wc-settings`, `wp-html-entities` where needed). CSS uses logical properties (`margin-inline-start`, not `margin-left`) so no separate RTL file is needed. Use WordPress admin classes (`wrap`, `nav-tab-wrapper`, `button button-primary`, `notice`, `widefat`). All dynamic text in JavaScript goes in through `textContent` or `document.createElement`, never `innerHTML`.

**Internationalisation:** every user-visible string uses `__()`, `_e()`, `esc_html__()` and similar with the text domain above. In JavaScript use `wp.i18n.__` and `wp_set_script_translations`. Dates and numbers use WordPress and WooCommerce formatters.

**Forbidden:** jQuery, `eval`, `extract`, `$_REQUEST`, `wp_remote_*`, `file_get_contents` on URLs, `curl`, `ini_set`, `error_reporting`, the `@` operator, direct `$wpdb` queries on orders, external fonts or scripts, `innerHTML` with dynamic data, `alert()`/`confirm()` (use an inline confirmation UI), inline `<style>` or `<script>` blocks in PHP output (use enqueued files and `wp_add_inline_script` for the data object).

**Main plugin header (use exactly these keys):** Plugin Name, Plugin URI (`OWNER_SITE_URL`), Description, Version, Requires at least, Requires PHP, Requires Plugins (`woocommerce`), Author (`OWNER_NAME`), Author URI, License (GPL v2 or later), License URI, Text Domain, WC requires at least, WC tested up to.

---
## 4. Architecture

```
checkout-test-lab-for-woocommerce/
  checkout-test-lab-for-woocommerce.php   header, constants, load order, activation guard
  uninstall.php
  readme.txt
  includes/
    class-ctlab-plugin.php        hooks, HPOS and blocks compatibility declaration, plugin-row link, Plugins-screen notice
    class-ctlab-settings.php      get and sanitise settings and presets
    class-ctlab-session.php       the test session
    class-ctlab-results.php       the 7 results: slug, label, group, help text, apply()
    class-ctlab-gateway.php       WC_Payment_Gateway subclass, id ctlab_test
    class-ctlab-gateway-blocks.php  AbstractPaymentMethodType subclass
    class-ctlab-orders.php        flagging, queries, stock and email filters
    class-ctlab-cleanup.php       batched delete, auto-remove job
    class-ctlab-start.php         one-time start link, cart fill, customer prefill, end-test handler
    class-ctlab-front.php         admin-bar node, checkout notice, thank-you result card
    class-ctlab-rest.php          REST routes
    class-ctlab-admin.php         submenu, assets, screen shell
    diagnose/
      class-ctlab-preview.php
      class-ctlab-shipping-explainer.php
      class-ctlab-payment-explainer.php
      class-ctlab-filter-attributor.php
      class-ctlab-store-check.php
      class-ctlab-fix-links.php
  assets/
    admin.js  admin.css
    front.css
    gateway-blocks.js
```

Constants defined in the main file: `CTLAB_VERSION`, `CTLAB_FILE`, `CTLAB_DIR`, `CTLAB_URL`, `CTLAB_SLUG`.

**Load order.** The main file does nothing heavy. It requires `class-ctlab-plugin.php` and calls `CTLab_Plugin::init()` on `plugins_loaded` (priority 20). `init()` returns early if WooCommerce is not active (the `Requires Plugins` header normally prevents this; keep a safe guard). Classes that extend WooCommerce classes (`CTLab_Gateway`, `CTLab_Gateway_Blocks`) are loaded only after WooCommerce has loaded (on `woocommerce_loaded` and `woocommerce_blocks_loaded` respectively) so no fatal error is possible if WooCommerce is missing. The heavy `diagnose/` classes are required only inside our own REST callbacks.

**Compatibility declarations** on `before_woocommerce_init`, using `\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility()` for `custom_order_tables` and `cart_checkout_blocks`, guarded with `class_exists`.

---

## 5. Data model

| What | Where | Shape | Autoload |
| --- | --- | --- | --- |
| Settings | option `ctlab_settings` | `{ result: "processing", keep_stock: true, send_emails: true, auto_remove_days: 1, last_preset: "me", show_help_link: true, rated_dismissed: false, success_count: 0 }` | no |
| Presets | option `ctlab_presets` | list (max 10) of `{ id, label, first_name, last_name, email, phone, address_1, city, state, postcode, country }` | no |
| Last store check | option `ctlab_last_check` | `{ time, results: { check_code: status } }` | no |
| Test session | user meta `_ctlab_session` | see below | n/a |
| Order flag | order meta `_ctlab_test` = `1`, plus `created_via` = `ctlab_test` | via order object only | n/a |
| Order test options | order meta `_ctlab_opts` | `{ result, keep_stock, send_emails }` copied at payment time | n/a |

"Me" is not stored. It is built on demand from the current user's WooCommerce billing details, falling back to the store base country and the user's email.

**Session** (user meta `_ctlab_session`, one per user, never autoloaded):

```
{
  id: "16 hex chars",
  created: unix time,
  expires: unix time (created + 1800),
  token_hash: hash_hmac( 'sha256', token, wp_salt( 'auth' ) ),
  token_expires: unix time (created + 300),
  token_used: false,
  result: "processing",
  keep_stock: true,
  send_emails: true,
  items: [ { product_id, variation_id, qty } ],
  coupon: "",
  customer: { first_name, last_name, email, phone, address_1, city, state, postcode, country },
  order_id: 0
}
```

The session lifetime is 1800 seconds and the start-link token lifetime is 300 seconds. Both go through filters (`ctlab_session_lifetime`, `ctlab_token_lifetime`) so tests T16 and T17 can shorten them. The filters are documented in the code and have no UI.

`CTLab_Session` API (static, per-request cache):

- `get()` returns the live session array or `null`. A session is live only if the user is logged in, has `manage_woocommerce`, and `expires` is in the future.
- `is_live()`, `create( array $data )`, `mark_token_used()`, `end( string $reason )`, `set_order_id( int )`.
- **How the current user is identified in Store API requests (block checkout) must be verified in Phase 0 (spike P0-S2).** Primary method: `get_current_user_id()`. If that returns 0 in Store API requests, fallback: `WC()->session->get_customer_id()` (the WooCommerce session cookie is signed and cannot be forged), accepted only when it is a numeric user ID of a user with `manage_woocommerce`.

---

## 6. Feature specifications

Each feature has an ID, behaviour, and acceptance tests. IDs match the manual test script in section 13.

### F1 Quick test (M1)

On the Test checkout tab, steps 1 and 2 are pre-filled: the first purchasable in-stock simple product (auto-picked, shown as "Auto-picked: NAME"), quantity 1, no coupon, the "Me" preset, result Processing. One click on **Start test checkout** must work with no other input.

*Done when:* from a fresh install with one product, the owner clicks Start test checkout, then Place order, and reaches the order-received page showing the result card.

### F2 Test payment method (M2)

`CTLab_Gateway extends WC_Payment_Gateway`:

- `id = 'ctlab_test'`, `method_title = 'Checkout Test Lab'`, `method_description` explains it is managed automatically, `has_fields = false`, `supports = array( 'products' )`, title shown to the tester: "Test payment (no money moves)".
- No settings fields. `$this->enabled` is forced to `'yes'`. The plugin never writes this gateway's settings option.
- `is_available()` returns true only if `CTLab_Session::is_live()` and `current_user_can( 'manage_woocommerce' )`, and the parent `is_available()` is not false.
- `process_payment( $order_id )` **re-checks both conditions** (the block checkout's Store API does not use `is_available()` the same way) and returns a failure with a notice if either fails. Then it flags the order (F7), copies the session options to `_ctlab_opts`, applies the result (F3), ends the session (unless the result is Failed), and returns `array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) )`.
- Set the order's payment method title to "Test payment (Checkout Test Lab)".

Block checkout: `CTLab_Gateway_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType` with `name = 'ctlab_test'`. `is_active()` returns true only when the gateway is available for the current user and session. Script handle `ctlab-gateway-blocks` loads `assets/gateway-blocks.js`, which calls `registerPaymentMethod` with a label, a short content element ("No real payment is taken. The result you chose will be applied."), `canMakePayment: () => true`, `ariaLabel`, and `supports: { features: [ 'products' ] }`. No build step.

**(verify)** the exact registration hook and class names in the installed WooCommerce Blocks code, how WooCommerce decides which registered block payment methods to show, and where the gateway appears in WooCommerce → Settings → Payments (spike P0-S1). If it shows up there, label it "Managed by Checkout Test Lab" and make it impossible to misconfigure; do not trigger WooCommerce's "payment gateway enabled" email.

*Done when:* the method is invisible and unusable to logged-out visitors, customers, and shop managers without a session; a direct checkout or Store API request with `payment_method=ctlab_test` from such users is rejected; it works on classic and block checkout.

### F3 Seven results (M3)

Defined in `CTLab_Results` as an ordered list. Each has `slug`, `label`, `group`, `help`, and an `apply( WC_Order $order )` method.

| Slug | Label | Group | Help text | What `apply()` does |
| --- | --- | --- | --- | --- |
| `processing` | Processing | Payment works | Paid, and the order waits to be fulfilled. The most common result. | `payment_complete()` |
| `completed` | Completed | Payment works | Paid and fulfilled. Use this to test completed-order emails. | `payment_complete()`, then `update_status( 'completed' )` |
| `on-hold` | On hold | Payment waits | Waiting for payment, like a bank transfer. | `update_status( 'on-hold' )` |
| `pending` | Pending payment | Payment waits | The order exists but is not paid, like an abandoned redirect. | leave status as pending |
| `failed` | Fails | Payment does not work | The payment is refused and the customer sees an error. | `update_status( 'failed' )`, `wc_add_notice( 'error' )`, return a failure result |
| `cancelled` | Cancelled | Payment does not work | The order is cancelled straight away. | `update_status( 'cancelled' )` |
| `refunded` | Refunded | Payment does not work | Paid, then fully refunded. Use this to test refund emails. | `payment_complete()`, then `wc_create_refund()` for the full total with `refund_payment => false` |

Every `apply()` adds an order note: "Checkout Test Lab: result NAME applied." Edge cases (verify and show on the result card): an order that needs no payment (total 0) skips the payment step, so the card says "No payment step happened because the order total is zero"; a cart of only virtual downloadable products may end as Completed even when Processing was chosen, which is normal WooCommerce behaviour and the card says so.

### F4 Test customer (M4)

Step 2 offers "Me" and, if saved, presets. For v1 the **must** is: the "Me" preset plus editable fields for country, state and postcode per test (these drive shipping). Saved presets (up to 10, add, edit, delete) are **should**, built after everything else.

Prefill rule: the customer details go into the **WooCommerce session customer** (`WC()->customer`) on the start-link request, so both classic and block checkouts show them. This must not change the admin's saved profile.

**(verify)** (spike P0-S5) that after a test the admin's `billing_*` and `shipping_*` user meta are unchanged. WooCommerce can write checkout details back to the account after an order. Prevent this for tests by filtering `woocommerce_checkout_update_customer_data` to false while a session is live, and verify the Store API path as well. If it still changes the profile, take a snapshot of those user meta values when the session starts and restore them when the session ends.

### F5 Options (M5)

- **Leave stock unchanged** (default on): when on, return false from `woocommerce_can_reduce_order_stock` and `woocommerce_payment_complete_reduce_order_stock` for flagged orders. **(verify)** both filters exist in the installed version. Test with a product that manages stock.
- **Send order emails** (default on): when off, for flagged orders return false from each `woocommerce_email_enabled_{email_id}` filter (build the id list from `WC()->mailer()->get_emails()` at runtime). When on, WooCommerce sends its normal emails to the test customer's email address ("Me" uses the admin's own email).
- **Remove test orders after** (default 1 day; choices Never, 1 day, 7 days, 30 days): see F7.

### F6 Test-mode signals (M6)

While a session is live and the user is a tester:

- **Admin bar** node `ctlab-test-mode`: "Test mode on, ends in N min", children "Open Test Lab" and "End test". "End test" is a link to `admin-post.php?action=ctlab_end` with a nonce, handled by `admin_post_ctlab_end` (capability and nonce checked), which ends the session and redirects back.
- **Checkout notice** (visible only to the tester, only on the checkout page): "Test checkout: no real payment will be taken. Result: LABEL. End test". Classic: `woocommerce_before_checkout_form`. Block: prepend through the `render_block` filter on `woocommerce/checkout`. **(verify)** both.
- **Result card** on the order-received page for the tester, shown for any flagged order:

  ```
  Test order #1234: Processing
  Stock: unchanged   Emails: sent (to you@example.com)
  [View order] [Run again] [Delete this test order] [Back to Test Lab]
  ```

  Classic: `woocommerce_before_thankyou`. Block order confirmation: use the `render_block` filter on the order-confirmation status block. **(verify)** both pages show the card. "Run again" links to the Test Lab screen with the same choices pre-selected (store the last choices in `ctlab_settings`). "Delete this test order" is a nonce-protected `admin-post` action that first confirms the order is flagged.
- The result card and the checkout notice are printed at most once per request (owner change, Phase 3 fixes). The block Order Confirmation Status block runs `woocommerce_before_thankyou` itself, so every path goes through one shared render function with a static "already printed" guard. The card sits above the order details at the width of the order details on classic and block themes.
- Styles come from `assets/front.css`, enqueued only when a session is live or a flagged order is being shown, and only for testers.

### F7 Test orders (M7)

- Flagging: `$order->set_created_via( 'ctlab_test' )`, `$order->update_meta_data( '_ctlab_test', 1 )`, an order note. Use the order object and `save()` only. No SQL.
- Listing and cleanup use `wc_get_orders()` with the `created_via` argument. **(verify)** the argument works on both HPOS and legacy storage (spike P0-S3). If not, use a `meta_key` query on `_ctlab_test`.
- A "TEST" label appears next to flagged orders in WooCommerce's Orders list. **(verify)** the correct column hooks for HPOS and legacy lists (`woocommerce_shop_order_list_table_custom_column` and `manage_shop_order_posts_custom_column`); add the label next to the order number or status. If it proves hard, a "Test orders" view link is acceptable for v1.
- **Cleanup:** `CTLab_Cleanup::delete_batch( int $limit = 25 )` fetches the next `$limit` flagged order IDs (never an offset: the set shrinks as you delete), deletes each with `$order->delete( true )` after re-checking the flag, and returns `{ deleted, remaining }`. The browser calls the route repeatedly until `remaining` is 0 and shows a progress bar.
- **Auto-remove:** if `auto_remove_days` is above 0, schedule one recurring Action Scheduler action `ctlab_cleanup_old_tests` (daily, group `ctlab`) that deletes flagged orders older than N days, up to 10 batches per run. Unschedule it when the option is Never. Create the schedule only when the option is saved, never on every page load.

*Done when:* with HPOS on and off, 500 test orders are all deleted with none skipped; every route refuses non-testers; a non-flagged order can never be deleted by our code.

### F8 Preview (M8)

The "Preview what the customer sees" button calls `POST /ctlab/v1/preview` and shows the result under the form with no page reload. It never places an order and never changes the admin's real cart, session or profile.

**Build order inside this feature (ship each tier when it works):**

- **Tier A, shipping (must):** build a shipping package from the chosen products and address and use WooCommerce's own zone matching and method rate calculation. Do not use the global cart or `WC()->shipping()` packages (they cache in the session). Use `WC_Shipping_Zones::get_zone_matching_package( $package )` for the matched zone, `$zone->get_shipping_methods( false )` for all methods and `get_shipping_methods( true )` for enabled ones, and `$method->get_rates_for_package( $package )` for rates; then apply the `woocommerce_package_rates` filter yourself so the result equals what a customer sees. **(verify)** against `includes/class-wc-shipping.php` and `class-wc-shipping-zones.php`.
  - **Phase 4 findings (verified in WooCommerce 11.1.2):** Free shipping's own `is_available()` reads the global cart (`WC()->cart->get_coupons()`, `get_displayed_subtotal()`), so Preview works out its rule from the method's saved settings (`requires`, `min_amount`, `ignore_discounts`) with the same formula, then applies `woocommerce_shipping_free_shipping_is_available` itself. Other methods run through `get_rates_for_package()` on a cloned method with `tax_status` set to `none`, because shipping tax needs the customer and cart; Preview therefore shows shipping prices before tax and says so. Coupon discounts use WooCommerce's `WC_Discounts::set_items()` on the built lines (no cart, no order). Test T22 is measured over real HTTP calls, because a command-line process that sets a user makes WooCommerce save an empty guest session as it ends.
- **Payment methods, v1.0 = "limited" mode only:** do not simulate availability, and do not swap or touch `WC()->cart`, `WC()->customer` or `WC()->session`. List every payment method (except ours). For each, state whether it is switched on and, when the checkout page uses the block checkout, whether it supports the block checkout. Give a reason only when it can be read with certainty from settings (the core reasons in section 9.2); otherwise show `unavailable_unknown` honestly. Show the notice "Preview cannot test payment methods, so it lists the ones that are switched on." Full simulation with a throwaway cart and session is **version 1.1, not v1.0**.
- **Filter attribution, v1.0 = read-only list only:** see F9. Running other plugins' filter callbacks one at a time is **version 1.1, not v1.0**.

*Done when:* Preview places no order; the admin's cart contents and profile are identical before and after 100 Preview calls; shipping results match a real checkout in the test scenarios in section 13.

### F9 Missing-method explainer (M9)

Every hidden shipping or payment method gets a `reason_code`, a plain sentence, and where useful a Fix link built by `CTLab_Fix_Links` (a fixed allow-list of WooCommerce admin URLs; never URLs from request data). The catalogue is in section 9.

**Hidden by code (v1.0, read-only):** for shipping, compare the rates before and after applying `woocommerce_package_rates`; a method present before and gone after is `filter_removed`. Then list which plugins or themes have callbacks on that filter by reading `$wp_filter` and using reflection on each callback's file name (`plugin_basename`, theme directory). Show only the plugin or theme folder name, never a server path, in the sentence "Hidden by code, not by a setting. Code from these plugins or themes changes shipping methods: A, B." (owner change, Phase 4: the plain-language rule bans the words hook and filter) Do not run callbacks one at a time and do not claim which one removed the method. Wrap reflection in `try/catch`; for a closure or an unknown file say "unknown code". Payment methods have no `filter_removed` in v1.0. Exact attribution (running callbacks one at a time) is version 1.1.

**Copy report:** a button that copies plain text: plugin version, WordPress, WooCommerce and PHP versions, checkout type (block or classic), order storage (HPOS or legacy), theme, the scenario (country and state only), and each shipping and payment method with its status and reason. It must contain no names, emails, addresses, phones or postcodes.

### F10 Store check (M10)

`POST /ctlab/v1/check` runs the 12 checks in section 9, saves `ctlab_last_check`, and returns the verdict, each check's result, and a `changed` list (checks whose status differs from the last run). The verdict sentence logic is in section 9.

### F11 Clean and fast (M11)

- Nothing is enqueued or queried for customers or logged-out visitors. For logged-in users the only cost is reading one cached user-meta value, and only through code paths that already require `manage_woocommerce`.
- Admin assets load only on our screen (check the hook suffix returned by `add_submenu_page`).
- No remote requests, no tracking, no cron job unless auto-remove is on.
- Options are not autoloaded. Heavy classes load only inside our REST callbacks.

### F12 Easy start (M12)

- A plugin-row action link "Open Test Lab" (to the Test Lab screen). No forced redirect on activation.
- One dismissible notice on the Plugins screen only: "Checkout Test Lab is ready. Open Test Lab to run your first test." Dismissal is stored in a user option and never shown again.
- On the first visit to the Test Lab screen, a dismissible three-step panel: "1. Pick what to buy and who is buying. 2. Choose what the payment should do. 3. Press Start, or Preview first."
- All controls reachable by keyboard; results announced through an `aria-live="polite"` region; the layout works at 360 px wide.

### F13 Uninstall (M13)

`uninstall.php` (guard with `defined( 'WP_UNINSTALL_PLUGIN' )`) deletes the three options and the `_ctlab_session` user meta for all users, and unschedules the Action Scheduler action if the function exists. It does not delete test orders. (Phase 5 addition, proposed: it also deletes `woocommerce_ctlab_test_settings`, the option WooCommerce keeps for the test payment method, and the two per-user dismissal options `ctlab_dismissed_plugins_notice` and `ctlab_dismissed_first_run`, so nothing of the plugin is left.)

---

## 7. REST API

Namespace `ctlab/v1`. **Every route:** `permission_callback` returns `current_user_can( 'manage_woocommerce' )` (returns a `WP_Error` with status 401 or 403 otherwise); arguments declared with `args` including `type`, `sanitize_callback` and `validate_callback`; the browser uses `wp.apiFetch`, which sends the cookie nonce. Responses are JSON with plain text only (no HTML). Errors return a short, safe message.

| Method and route | Purpose | Request | Response |
| --- | --- | --- | --- |
| `GET /products?search=` | Product search for step 1 | `search` string (max 50 chars) | up to 10 `{ id, product_id, variation_id, name, price_text, in_stock, type, available, reason }`; published simple products and variations. Items that cannot be bought are included with `available: false` and a plain `reason` ("Out of stock", "No price set", "Cannot be bought") so the list can show them greyed out; they cannot be picked. (Owner change, Phase 3 fixes.) |
| `POST /session` | Validate choices, create session, return start link | `{ items[1..20], coupon, customer{...}, result, keep_stock, send_emails }` | `{ start_url, expires }` |
| `POST /session/end` | End the session | none | `{ ok }` |
| `POST /preview` | Preview (F8) | `{ items[1..20], coupon, address{ country, state, postcode, city } }` | `{ ok, mode: "full" or "limited", summary{...}, shipping{ zone, needs_shipping, methods[] }, payment{ methods[] }, attribution[], notes[] }` |
| `POST /check` | Store check (F10) | none | `{ verdict, status, checked_at, checks[], changed[] }` |
| `GET /presets`, `POST /presets`, `DELETE /presets/{id}` | Presets (should-have) | preset object | list |
| `POST /settings` | Save defaults (result, keep_stock, send_emails, auto_remove_days, show_help_link) | settings | saved settings |
| `GET /orders?page=` | Test orders list | `page` int | `{ items[{ id, date, result, total_text, shipping_text, edit_url }], total, pages }` |
| `POST /cleanup` | Delete the next batch | none | `{ deleted, remaining }` |

**Method object** (shipping and payment): `{ id, instance_id, title, status: "shown" or "hidden", reason_code, reason, rate_text, fix_label, fix_url }`. `rate_text` and all prices are plain text (strip tags, decode entities), never HTML.

**Input validation limits:** product IDs and quantities are positive integers (quantity 1 to 99); coupon through `wc_format_coupon_code`; country must exist in `WC()->countries->get_countries()`; state must be valid for that country when the country has states; postcode, city and names through `sanitize_text_field` with a 100-character limit; email through `sanitize_email` and `is_email`; `result` must be one of the seven slugs.

---
## 8. Admin UI and copy

**Screen:** submenu "Test Lab" under WooCommerce, capability `manage_woocommerce`, slug `ctlab`. The PHP side prints only the shell (`<div class="wrap ctlab" id="ctlab-app">` with the heading "Checkout Test Lab", one description line, an `<hr class="wp-header-end">` and a `<noscript>` message; owner change, Phase 6 fixes: the menu label stays "Test Lab") and enqueues `assets/admin.js` and `assets/admin.css` with an inline data object `CTLAB` (REST root is handled by `wp-api-fetch`; pass: settings, the "Me" preset, the seven results with labels and help text, checkout type, currency symbol, store base country, `showHelpLink`, `supportUrl`). The JavaScript builds the three tabs. Tab state is kept in the URL hash (`#run`, `#check`, `#orders`).

**Design rules:** native WordPress admin look; plain words (say "payment method", never "gateway"); one primary button per tab; no icons-only meaning (every status has an icon and a word); every failure message says what to do next; no colour settings; no images.

**Plain-language rules (owner change, Phase 3 fixes):** plain words at about a school grade 6 to 8 reading level; short sentences, at most two per message ("What it means" and "What to do" one short sentence each where possible); never show the words gateway, session, HPOS, REST, nonce, endpoint, token, filter, hook, slug, payload, instance or zone_id; say what happened and what to do next, with no blame, scare words or vague "an error occurred"; the same word for the same thing everywhere (test order, test checkout, payment method, shipping method, Checkout check, Test Lab); buttons start with a verb; every string stays in a translation function with the text domain; anything longer than two sentences goes behind a one-line "More info" toggle.

### Tab 1: Test checkout (default)

```
WooCommerce > Test Lab
[ Test checkout ]  Checkout check  Test orders

(status strip)  Your checkout looks ready. 1 thing to review > Checkout check
                (shown after a check has run; otherwise: "Run a quick check" link to the Checkout check tab)

1  What should the customer buy?
   Find a product [ Type a product name ]   (results open in a dropdown panel: bold name, stock word, price; arrow keys, Enter, Escape)
   | NAME  [Auto-picked]  PRICE  [In stock]        Quantity [1]  [Remove] |
   Coupon (optional) [          ]

2  Who is buying?
   (o) Me: NAME     ( ) PRESET NAME     ( ) + New preset (should-have)
   Country [select]  State [select]  Postcode [text]

3  What should the payment do?
   Payment works          Payment waits          Payment does not work
   [Processing]           [On hold]              [Fails]
   [Completed]            [Pending payment]      [Cancelled]
                                                 [Refunded]
   (the selected card shows its one-line help text)
   > More options
       [x] Leave stock unchanged
       [x] Send order emails
       Remove test orders after [1 day v]

[ Preview what the customer sees ]            [ Start test checkout > ]
(small note under the button: "Starting a test replaces your own cart. A test lasts for one order or 30 minutes.")
```

- Result cards are a radio group (use real `<input type="radio">` styled as cards, so the keyboard and screen readers work). Default Processing, or the last used.
- If there are no purchasable products: show "Add a product first" with a link to Products > Add New, and disable both buttons.
- While a session is live: show a chip above the form, "Test mode on, ends in N min. End test".
- **Preview result** appears below the buttons without a reload, in this layout:

```
What your customer would see: COUNTRY, STATE | PRODUCT x QTY | TOTAL

Shipping   (zone "ZONE NAME", the Nth zone checked)
  OK   Flat rate         $5.00
  NO   Free shipping     Needs a $50 minimum; the cart is $20. Add $30.00.      [Fix]
  NO   Local pickup      Switched off in this zone.                             [Fix]

Payment
  OK   Cash on delivery
  NO   Stripe            Not supported by the block checkout.                   [Fix]
  NO   Bank transfer     Switched off.                                          [Fix]

Total: items $20.00 + shipping $5.00 + tax $0.00 = $25.00
[ Copy report ]      [ Run this exact cart as a test order > ]
```

  Use "OK" and "NO" with a check and cross icon plus the word; hidden methods are always listed. "Run this exact cart as a test order" starts a session with the same items, coupon and address using the currently selected result. In limited mode show the notice from F8 above the Payment list.

### Tab 2: Checkout check

```
VERDICT SENTENCE                                   Last checked DATE TIME   [ Recheck ]
Changed since last check: Guest checkout is now off.   (only when something changed)

FAIL  Title                                                                    [Fix]
      What it means: ...   What to do: ...
WARN  Title                                                                    [Fix]
Working well (N)                                     [Hide passed checks]
OK    Title
      one short line
INFO  Title
```

Order: fails, warnings, info, then the passed checks, shown open by default under "Working well (N)" with a Hide/Show toggle (a button with aria-expanded; the choice may be remembered in the browser). (Owner change, Phase 3 fixes.) Running the check happens automatically on first open and on Recheck; show a "Checking..." state.

### Tab 3: Test orders

A `widefat` table: order number (link to the edit screen), date, result, total, shipping method. Above it: **Delete all test orders** (button, opens an inline confirmation "Delete N test orders? Real orders are never touched." with Delete and Cancel), a progress bar (`<progress>` plus text "Deleted 75 of 200") and an `aria-live` region. Below: the auto-remove select. Empty state: "No test orders yet. Run your first test on the Test checkout tab."

### Copy table (use these strings; translators will see them)

| Place | String |
| --- | --- |
| Tab names | Test checkout, Checkout check, Test orders |
| Step titles | What should the customer buy? / Who is buying? / What should the payment do? |
| Group labels | Payment works / Payment waits / Payment does not work |
| Buttons | Preview what the customer sees / Start test checkout / Copy report / Run this exact cart as a test order / Recheck / Delete all test orders |
| Admin bar | Test mode on, ends in %d min / Open Test Lab / End test |
| Checkout notice | Test checkout: no real payment will be taken. Result: %s. |
| Gateway title and content | Test payment (no money moves) / No real payment is taken. The result you chose will be applied. |
| Verdict, all clear | Your checkout looks ready. |
| Verdict, fails | %d thing could stop customers paying. / %d things could stop customers paying. (use `_n`) |
| Verdict, warnings only | Your checkout works, but %d thing deserves a look. / ...%d things deserve a look. |
| Help link (if enabled) | Stuck? Ask the developer (links to `OWNER_SUPPORT_URL`, opens in a new tab with `rel="noopener noreferrer"`) |
| Limited preview notice | Preview cannot test payment methods, so it lists the ones that are switched on. (Owner change, Phase 4: plain-language rule.) |
| Generic error | That did not work. Reload the page and try again. (Owner change, Phase 3 fixes: plain-language rule.) |

The "Ask the developer" link appears in the footer of our screen and inside an explainer result that contains a hidden method, only when `show_help_link` is on. Add a checkbox "Show the Ask the developer link" under More options on tab 1. No banners, popups or images anywhere.

### Optional review line (should-have)

After the third successful test (`success_count` reaches 3), show one dismissible line on our screen only: "Was Checkout Test Lab useful? A short review helps other store owners find it." with a link to the plugin's WordPress.org reviews page and a Dismiss button. Show it once; store the dismissal in `ctlab_settings`.

---

## 9. Catalogues

### 9.1 Shipping reason codes

| Code | Sentence (use `%s` placeholders) | Fix link |
| --- | --- | --- |
| `zone_none` | No shipping zone matches this address, so no shipping method can show. | Shipping zones |
| `zone_no_methods` | The matched zone ("%s") has no shipping methods. | That zone's edit page |
| `method_disabled` | Switched off in this zone. | That zone's edit page |
| `free_min_not_met` | Needs a %s minimum; the cart is %s. Add %s. | That zone's edit page |
| `free_needs_coupon` | Free shipping needs a valid free-shipping coupon. | That zone's edit page |
| `no_shipping_needed` | Nothing in the cart needs shipping (all items are virtual or have shipping turned off). | Product edit screen |
| `country_not_allowed` | Your store does not ship to this country (Settings > General > Shipping location(s)). | General settings |
| `address_incomplete` | This zone needs a postcode or state and none was entered. | none |
| `filter_removed` | Hidden by code, not by a setting. %s | none |
| `unavailable_unknown` | The method reported itself unavailable and gave no reason. | That zone's edit page |

### 9.2 Payment reason codes

| Code | Sentence | Fix link |
| --- | --- | --- |
| `gateway_disabled` | Switched off. | Payments settings |
| `block_support_unconfirmed` | We could not confirm block checkout support. If it does not show at checkout, ask the plugin's developer, or switch to the classic checkout. (Owner change, Phase 5: replaces `no_block_support`. Support is confirmed only when a block integration is registered under the payment method's ID; a missing match is not proof, so the method is listed as switched on with this warning, never as a definite "not supported".) | Payments settings |
| `cod_shipping_restriction` | Cash on delivery is limited to certain shipping methods and none of them matches. | That gateway's settings |
| `cod_virtual` | Cash on delivery is not allowed for virtual items. | That gateway's settings |
| `bacs_no_accounts` | Shows, but no bank account details are set, so customers will not know where to send money. (Bank transfer does not hide itself without account details in WooCommerce 11.1.2, so this is a warning on a shown method, not a hiding reason.) | That payment method's settings |
| `no_payment_needed` | The cart total is zero, so no payment step is needed. | none |
| `filter_removed` | Hidden by code, not by a setting. %s | none |
| `unavailable_unknown` | The payment method reported itself unavailable and gave no reason. | That gateway's settings |

**(verify)** the exact property names for core gateways (`enable_for_methods`, `enable_for_virtual`, `account_details`) in the installed WooCommerce source. When the reason is not certain, use `unavailable_unknown`. A wrong reason is worse than an honest "no reason given".

### 9.3 The 12 store checks

Each check returns `{ code, status: "pass" | "warn" | "fail" | "info", title, meaning, action, fix_label, fix_url }`. Texts are plain English, one or two sentences each for `meaning` and `action`. Checks use option reads and cheap WooCommerce calls only. No page requests to the site itself, no scans of all products.

| # | Code | Fails or warns when | Fix link |
| --- | --- | --- | --- |
| 1 | `checkout_page` | Checkout page is not set, not published, or contains neither the checkout block nor the `[woocommerce_checkout]` shortcode (fail). Reports "Block checkout" or "Classic checkout" in the title when it passes. | Advanced settings |
| 2 | `cart_page` | Cart page is not set or not published (fail). | Advanced settings |
| 3 | `payment_enabled` | No payment method is enabled other than ours (fail). | Payments settings |
| 4 | `gateway_test_mode` | An enabled payment method has a setting named `testmode`, `test_mode`, `sandbox` or `test` equal to `yes` on a site whose `wp_get_environment_type()` is `production` and whose host is not `localhost` (warn: "may be in test mode"). Heuristic: say "may". | Payments settings |
| 5 | `shipping_coverage` | Shipping is on, at least one published product needs shipping, and a country you sell to matches no shipping zone and zone 0 has no enabled method (fail). List up to 5 countries, then "and N more". | Shipping zones |
| 6 | `zone_methods` | A zone with locations has no enabled method (warn). | That zone |
| 7 | `guest_checkout` | Guest checkout and account creation at checkout are both off, so nobody can check out (fail). | Accounts settings |
| 8 | `store_basics` | Store base country or currency is missing (fail); store address empty (warn). | General settings |
| 9 | `tax_rates` | Taxes are on and no tax rate matches the store's base country (warn). | Tax settings |
| 10 | `purchasable_product` | No published, in-stock, purchasable product exists (fail). | Add product |
| 11 | `https` | The checkout URL does not start with `https://` on a non-local site (warn). | General settings |
| 12 | `cache_plugin` | A known page-cache plugin or `WP_CACHE` is active (info: "Make sure Cart, Checkout and My account pages are excluded from caching"). Detect by constants and classes only. | none |

**Verdict logic:** any fail: `%d thing(s) could stop customers paying.` Else any warn: `Your checkout works, but %d thing(s) deserve a look.` Else `Your checkout looks ready.` Status for the strip on tab 1 is the same sentence.

**Changed since last check:** compare each check's status with `ctlab_last_check.results`; list the checks whose status changed as "TITLE is now STATUS (was STATUS)".

---

## 10. Security, privacy and performance (release blockers)

**Security**

1. Capability is `manage_woocommerce` on every screen, REST route and admin-post action. Never check a role name.
2. The test payment method checks capability and a live session in `is_available()` and again in `process_payment()`.
3. Every action that changes or deletes an order first confirms `created_via === 'ctlab_test'` and the `_ctlab_test` meta. Never complete, refund, edit or delete any other order. (Owner change, Phase 6 fixes, CTL-01/CTL-02:) An order may be flagged only through `CTLab_Orders::is_eligible_for_session()`: the tester's own order, created during the live session (5 seconds slack), from WooCommerce's checkout (`created_via` 'checkout' or 'store-api') and not flagged yet, or already flagged by us (Fails retry), status pending or failed, and paid with `ctlab_test` when a payment is taken. Any other order is left alone with the notice "This order was not created by the current test, so it was left alone."
4. The start link token is 32 random bytes (hex), stored only as an HMAC, valid 5 minutes, single use, accepted only for a logged-in user with the capability and the matching session.
5. REST: `permission_callback` on every route, declared and validated args, cookie nonce through `wp-api-fetch`. `admin-post` actions: nonce plus capability.
6. Escape all output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses` with an explicit allow-list for the few HTML tags used). JavaScript uses `textContent`.
7. Fix links come only from `CTLab_Fix_Links` (a fixed list of admin URLs built with `admin_url()` and IDs cast to int).
8. No raw SQL. No `eval`. No remote requests. No tracking. No external fonts or scripts.
9. Reflection in the attributor reads file names only, and the report shows the plugin or theme folder name, never a server path.

**Privacy**

- Presets, test orders and the session hold test-customer data entered by the admin. They are removed by auto-remove and uninstall (orders by auto-remove or the Delete button).
- Register suggested text with `wp_add_privacy_policy_content()`: "Checkout Test Lab stores test-customer details you enter and test orders you create on your own site only. It sends no data anywhere."
- Copy report contains no personal data (see F9).

**Performance budget**

| Where | Budget |
| --- | --- |
| Customer page view | 0 assets and 0 queries from this plugin |
| Admin outside our screen | 0 assets and 0 notices (except the one dismissible Plugins-screen notice) |
| Package | under 150 KB zipped; under 60 KB of JavaScript in total for assets/*.js (owner change, Phase 5: raised from 40 KB; no minified copy and no build step); no images in the plugin folder |
| Preview | under 3 seconds on a 50-product store (measure and report); at most 20 cart lines |
| Store check | options and counts only |
| Cleanup | 25 orders per request |
| Options | not autoloaded |

---
## 11. Phases (stop at the end of each one)

**Plan for 2 days (estimates, not promises).** Day 1: Phases 0, 1 and 2. Day 2: Phases 3, 4 and 5, then the owner's QA in Phase 6. Time boxes: P0 1.5 h, P1 4 h, P2 2.5 h, P3 1.5 h, P4 2.5 h, P5 3 h, P6 2 h. The schedule depends on the block checkout working early (Phase 0) and on the owner testing quickly after each phase. If a phase overruns, use the cut list in section 17 and do not skip testing.

### Phase 0: Scaffold and spike (1.5 h)

**Goal:** prove the risky parts before building on them.

Tasks:

1. Create the plugin folder and `git init`. Create the main file with the header (section 3), constants, and `CTLab_Plugin` with HPOS and block compatibility declarations. Plugin activates cleanly with `WP_DEBUG` on.
2. Add a **temporary stub** gateway (id `ctlab_test`, no fields, always available for users with `manage_woocommerce`, `process_payment` calls `payment_complete()`), plus the block integration and `assets/gateway-blocks.js`. Mark everything temporary with `// TEMP-SPIKE`.
3. Run the five spikes and record evidence (code, output, or "owner must check"):
   - **P0-S1:** the stub appears and a test order completes on **classic and block** checkout. Where does the gateway appear in WooCommerce → Settings → Payments? Does enabling or registering it send a "payment gateway enabled" email?
   - **P0-S2:** is the logged-in admin identified inside Store API requests on block checkout (`get_current_user_id()`)? If not, does the signed WooCommerce session customer ID work as the fallback in section 5?
   - **P0-S3:** does `wc_get_orders( array( 'created_via' => 'ctlab_test' ) )` find flagged orders on both HPOS and legacy storage? If not, does `meta_key` work?
   - **P0-S4:** does the vanilla JavaScript block registration work with no build step, using `window.wc.wcBlocksRegistry`?
   - **P0-S5:** after a checkout by the admin with an overridden customer address, is the admin's saved billing and shipping user meta unchanged? Does `woocommerce_checkout_update_customer_data` prevent profile writes on classic, and what happens on block?
4. Decide and write down: **primary path** (session plus test payment method, as in this spec) or **fallback path** (section 17: session-scoped no-payment bypass) if S1 or S4 fails.

**Done when:** a SPIKE REPORT (use the phase report format) is delivered with a verdict for each of S1 to S5 and the chosen path. **Owner action:** place a test order on classic checkout and on block checkout with the stub and report what you saw.

### Phase 1: Test engine (4 h)

Build, replacing the stub: `CTLab_Settings`, `CTLab_Session`, `CTLab_Results` (all 7), `CTLab_Gateway`, `CTLab_Gateway_Blocks`, `CTLab_Orders` (flagging, stock and email filters, `woocommerce_checkout_update_customer_data` handling), `CTLab_Start` (one-time link, cart fill, customer prefill, `admin_post_ctlab_end`, `admin_post_ctlab_delete_order`), `CTLab_Front` (admin bar, checkout notice, result card), the REST routes `POST /session`, `POST /session/end`, `GET /products`, `POST /settings`, and a **minimal** Test Lab screen with the product auto-pick, a result radio group and the Start button (the full UI comes in Phase 2).

**Done when:** F1 to F6 pass on classic and block checkout for all 7 results (manual tests T1 to T13, T15 to T17 in section 13), and the PHASE REPORT lists every function or hook checked against installed source.

### Phase 2: Full admin screen, test orders and cleanup (2.5 h)

Build `assets/admin.js` and `admin.css` for the full Tab 1 (steps, More options, Preview button wired later), Tab 3 (list, Delete all with progress, auto-remove), the REST routes `GET /orders`, `POST /cleanup`, the Action Scheduler job, the TEST label in the Orders list, and the first-run panel, the Plugins-row link and the notice (F12). Tab 2 shows "Checkout check is coming in the next build" until Phase 3. Saved presets are skipped unless time remains.

**Done when:** F7 and F12 pass; tests T18, T19, T26 pass; screen works by keyboard.

### Phase 3: Checkout check (1.5 h)

Build `CTLab_Store_Check`, `CTLab_Fix_Links`, `POST /check`, and Tab 2 (verdict, list, Recheck, changed-since-last-check, the status strip on Tab 1).

**Done when:** each of the 12 checks was proven to pass and to fail (or warn) by changing a real setting (T23, T24, T25).

### Phase 4: Preview and explainer (2.5 h)

Scope for v1.0 (decided by the owner): **Tier A** shipping preview and reasons, **limited-mode** payment preview, and the read-only "hidden by code" list (F8, F9). Do **not** build the throwaway cart and session swap, and do **not** build step-by-step filter attribution; both are version 1.1. Then the Preview UI, Copy report and "Run this exact cart as a test order".

**Done when:** F8 and F9 pass tests T20 to T22 (T21 expects limited mode). The PHASE REPORT states how Preview works and confirms that it never touches the cart, customer or session objects.

### Phase 5: Hardening and packaging (3 h)

1. Security pass: walk every item in section 10 against the code and list file and line for each.
2. Write `tests/security-checks.php` (run from the plugin folder with `C:\xampp\php\php.exe tests\security-checks.php`) that loads WordPress and proves: the gateway is unavailable and `process_payment` refuses for a logged-out user, a customer and a shop manager without a session; the gateway works with a session; `CTLab_Cleanup` refuses to delete a non-flagged order; all REST routes return 401 or 403 without the capability. Write `tests/make-test-orders.php` (creates N flagged orders and 5 real orders) and `tests/backdate-test-orders.php`. These files are dev-only and excluded from the ZIP.
3. Run PHP lint, PHPCS (WordPress standard), Plugin Check; fix everything that is an error and explain any warning left.
4. Run the performance checks (Query Monitor on a customer page: zero queries and zero assets from this plugin).
5. Write `uninstall.php`, final `readme.txt` (section 15), a packaging script (section 16), and the `.distignore`.
6. Bump nothing; the version stays 1.0.0.

**Done when:** all automated checks pass and the PHASE REPORT contains the lint, PHPCS and Plugin Check output.

### Phase 6: Owner QA, assets, submission (2 h, owner)

Run the full manual script (section 13), take six screenshots, prepare the icon and banner, fill the owner inputs (section 2), build the ZIP, run Plugin Check on the ZIP's installed copy, and submit (section 16). Send any failures back to the AI as bug reports using the format "Test ID, what I did, what I expected, what happened".

---

## 12. Phase report format (the AI sends this at the end of every phase)

```
PHASE REPORT: Phase N
Files changed: (list with one line each; the whole changed files are in the message)
Done: (what is built, mapped to feature IDs)
Verified: (what you actually ran, with the command and output)
Not verified: (what you did not or could not run)
Spike and API findings: (what you checked in the installed WooCommerce/WordPress source and what differed from the spec)
Known issues: (bugs or risks, with severity)
Suggestions: (ideas not built)
Owner action needed: (exact steps the owner must do to test, from which folder, with which URLs)
```

---

## 13. Manual test script (owner runs it; run each row on classic and on block checkout unless noted)

To switch the checkout type: Pages > Checkout > edit; either keep the Checkout block (block) or replace the content with a Shortcode block containing `[woocommerce_checkout]` (classic). Test with HPOS on and with HPOS off (WooCommerce > Settings > Advanced > Features). Use a private browser window for logged-out tests.

| ID | Steps | Expected | Classic | Block |
| --- | --- | --- | --- | --- |
| T1 | Start test, result Processing, place order | Result card shows Processing; order has TEST label and the order note | | |
| T2 | Same with Completed | Status Completed | | |
| T3 | On hold | Status On hold | | |
| T4 | Pending payment | Status Pending payment | | |
| T5 | Fails | Visible error at checkout; order Failed; test mode still on; End test works | | |
| T6 | Cancelled | Status Cancelled | | |
| T7 | Refunded | Status Refunded and a full refund exists | | |
| T8 | Stock: use a product with stock 10; run with Leave stock unchanged on, then off | On: stays 10. Off: becomes 9 | | |
| T9 | Emails on, then off (use a mail-log plugin) | On: admin and customer emails logged. Off: none | | |
| T10 | Check the prefilled checkout fields; afterwards open Users > your profile | Fields show the test customer; your saved addresses are unchanged | | |
| T11 | Logged out, add product, open checkout | No test payment method | | |
| T12 | Log in as a customer, add product, open checkout | No test payment method | | |
| T13 | Shop manager: without a session, then after starting a test | Hidden, then shown | | |
| T14 | Run `C:\xampp\php\php.exe tests\security-checks.php` from the plugin folder | All checks pass | n/a | n/a |
| T15 | As admin, open the order-received page of a real customer order | Order status unchanged | | |
| T16 | Open the same start link twice | Second time shows a notice and does nothing | n/a | n/a |
| T17 | Let a session expire (the AI provides a way to shorten it for testing) | Test method hidden; admin bar item gone | | |
| T18 | With 500 test orders and 5 real orders, press Delete all test orders | All 500 deleted, none skipped, 5 real orders intact; progress bar works | n/a | n/a |
| T19 | Auto-remove 1 day with backdated test orders; run the scheduled action | Old test orders removed; newer ones stay | n/a | n/a |
| T20 | Preview shipping: domestic, international, free-shipping threshold not met and met, no zone, virtual product | Matches what a real checkout offers; reasons are correct | n/a | n/a |
| T21 | Preview payment: cash on delivery with a shipping restriction, bank transfer without account details, a gateway without block support | Correct reasons, or limited mode with the notice | n/a | n/a |
| T22 | Put items in your cart; run Preview 20 times; compare cart, profile and the `wp_woocommerce_sessions` row count | Nothing changed | n/a | n/a |
| T23 | For each of the 12 checks, create the failing condition, press Recheck, then undo it | Correct status and Fix link, then pass | n/a | n/a |
| T24 | Change a setting between two checks | "Changed since last check" line appears | n/a | n/a |
| T25 | Switch the checkout page type | Check 1 title says Block or Classic correctly | n/a | n/a |
| T26 | Repeat T1, T18 with HPOS on and off | Same results | n/a | n/a |
| T27 | Repeat T1 with Storefront and with Twenty Twenty-Five | Same results | | |
| T28 | Run the whole Test checkout flow by keyboard only | Every control reachable, focus visible, results announced | n/a | n/a |
| T29 | Switch the site language to Arabic (RTL) and open Test Lab | Layout mirrors correctly | n/a | n/a |
| T30 | Delete the plugin | Options and session meta removed; test orders remain | n/a | n/a |
| T31 | Run Plugin Check on the plugin | No errors | n/a | n/a |
| T32 | Activate a payment plugin such as Stripe in test mode | Test method appears alongside it; Preview lists it | | |
| T33 | WP_DEBUG on while doing T1 to T9 | No PHP notices or JavaScript console errors | | |
| T34 | Query Monitor on a customer page | Zero queries and zero assets from Checkout Test Lab | n/a | n/a |

---

## 14. Local setup on Windows with XAMPP (beginner steps, not yet verified on the owner's machine)

1. Install XAMPP with PHP 8.2 or 8.3. In the XAMPP Control Panel start **Apache** and **MySQL**.
2. Open `http://localhost/phpmyadmin`, create a database named `ctlab_dev`.
3. Download WordPress from wordpress.org and extract it so `wp-config-sample.php` sits in `C:\xampp\htdocs\ctlab\`. Open `http://localhost/ctlab` and run the installer (database `ctlab_dev`, user `root`, empty password, host `localhost`).
4. Edit `C:\xampp\htdocs\ctlab\wp-config.php`. Above the line "That's all, stop editing", add:
   ```php
   define( 'WP_DEBUG', true );
   define( 'WP_DEBUG_LOG', true );
   define( 'WP_DEBUG_DISPLAY', false );
   define( 'SCRIPT_DEBUG', true );
   ```
5. In wp-admin install and activate: **WooCommerce**, **Query Monitor**, **Plugin Check**, a mail-log plugin (for example **WP Mail Logging**). Install the themes **Storefront** (classic) and **Twenty Twenty-Five** (block).
6. Run the WooCommerce setup. Enable **Cash on delivery** and **Direct bank transfer**. Create shipping zones: your home country (flat rate plus a free-shipping method with a minimum order amount), and Rest of the world (flat rate). Import the sample products (Products > Import, file `wp-content\plugins\woocommerce\sample-data\sample_products.csv`). Set one product to manage stock with quantity 10.
7. Create two customer users and one shop manager user for the visibility tests.
8. The plugin lives in `C:\xampp\htdocs\ctlab\wp-content\plugins\checkout-test-lab-for-woocommerce\`. Open Command Prompt **in that folder** and run `git init`.
9. Optional code checks (run from the plugin folder): install Composer from getcomposer.org, then
   ```
   composer require --dev wp-coding-standards/wpcs:"^3.0" dealerdirect/phpcodesniffer-composer-installer
   vendor\bin\phpcs --standard=WordPress .
   ```
   PHP lint of one file: `C:\xampp\php\php.exe -l includes\class-ctlab-plugin.php`.
10. Never test on a live store. Back up the XAMPP folder before large changes.

---

## 15. readme.txt (the AI writes the final file from this; replace the bracketed items)

```
=== Checkout Test Lab for WooCommerce ===
Contributors: OWNER_WPORG_USERNAME
Tags: woocommerce, test order, checkout, payment gateway, shipping
Requires at least: 6.5
Tested up to: [installed WordPress version]
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Place safe test orders in one click and see why a shipping or payment method is missing from your WooCommerce checkout.

== Description ==

Checkout Test Lab lets you test your WooCommerce checkout the way a customer uses it, without taking a real payment, and tells you why a shipping or payment method is not showing.

**Test checkout.** Pick what to buy, who is buying and what the payment should do: succeed, wait, fail, be cancelled or be refunded. Press one button and you land in a real checkout, classic or block, with a test payment method that only you can see. Check your emails, stock changes, order statuses and error messages before customers do.

**Preview.** See which shipping and payment methods a customer would get for a cart and an address, and the reason each hidden method is hidden, without placing an order.

**Checkout check.** Twelve read-only checks catch settings that stop customers paying, such as guest checkout switched off, no shipping zone for a country you sell to, or a payment method left in test mode. Each result has a plain-English explanation and a link to the right settings page.

**Test orders.** Every test order is marked, listed in one place and can be deleted in one click. You can also remove them automatically.

= Safe by design =

* The test payment method is available only to users who can manage WooCommerce, and only during a test you started. Customers and visitors never see it.
* A test ends by itself after one order or 30 minutes.
* The plugin never completes, refunds or deletes orders it did not create.
* Works with the block checkout, the classic checkout and High-Performance Order Storage.
* No data leaves your site. No tracking, no external requests, no accounts.

= What it does not do =

It does not talk to real payment providers, so it cannot prove that a real card payment will succeed. It does not monitor real customer failures.

An optional "Ask the developer" link can be hidden in the screen's options.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Checkout Test Lab for WooCommerce.
3. Go to WooCommerce > Test Lab and press Start test checkout.

== Frequently Asked Questions ==

= How do I test my WooCommerce checkout without paying? =
Open WooCommerce > Test Lab, choose a product and what the payment should do, and press Start test checkout. You will see a normal checkout with a test payment method.

= Can customers see the test payment method? =
No. It appears only for a logged-in user who can manage WooCommerce, and only while a test you started is running.

= Does it work with the block checkout and the classic checkout? =
Yes, both.

= Does it work with High-Performance Order Storage? =
Yes. Test orders are created and deleted through WooCommerce's own order functions.

= Will test orders affect my reports? =
Test orders are real WooCommerce orders under your account, so Processing and Completed test orders can appear in sales reports until they are deleted. By default they are removed automatically after one day. You can also delete them from the Test orders tab. Stock is left unchanged unless you choose otherwise.

= Why is my shipping method not showing at checkout? =
Use Preview. It shows each shipping method for your cart and address and the reason a method is hidden, such as a free-shipping minimum that was not met or a zone that does not match.

= Why is my payment method missing at checkout? =
Use Preview. It lists each payment method and the reason it is hidden, for example that it is switched off or that it does not support the block checkout.

= Does it send data anywhere? =
No.

= What happens to my cart when I start a test? =
Starting a test replaces your own cart with the test cart.

= What does it not cover? =
Page caching can interfere if the cart and checkout pages are cached (the Checkout check warns you). Products that are not simple products or variations, such as subscriptions and bundles, are not offered in the product picker.

== Screenshots ==

1. Set up a test: product, customer and what the payment should do.
2. Preview: which shipping and payment methods a customer would see and why others are hidden.
3. The test result card on the order confirmation page.
4. Checkout check: a verdict and plain-English fixes.
5. Test orders with one-click cleanup.
6. The test-mode bar at checkout.

== Changelog ==

= 1.0.0 =
* First release.
```

Rules: no competitor names; no "Pro" or upsell wording; tags exactly five; short description under 150 characters (the one above is 119).

---

## 16. Packaging and submission

**ZIP rules:** one top-level folder named `checkout-test-lab-for-woocommerce`; contains only the main file, `uninstall.php`, `readme.txt`, `includes/`, `assets/`. Exclude `.git`, `vendor`, `node_modules`, `tests`, `tools`, `composer.*`, `phpcs.xml.dist`, `.gitignore`, `.distignore`. The AI writes `tools\build-zip.bat` that copies the allowed files into `build\checkout-test-lab-for-woocommerce\` and then runs (Windows 10 or later; **not yet verified on the owner's machine**):

```
tar -a -c -f checkout-test-lab-for-woocommerce.zip -C build checkout-test-lab-for-woocommerce
tar -tf checkout-test-lab-for-woocommerce.zip
```

The second line lists the ZIP contents so you can confirm the paths use forward slashes and have one top folder. Do not use PowerShell's `Compress-Archive` (older versions write backslash paths).

**Before submitting:** install the ZIP on a clean site, activate with `WP_DEBUG` on, run Plugin Check, run T1 on both checkouts.

**Submit:** sign in at wordpress.org (enable two-factor authentication on your account; WordPress.org requires it to commit plugins, verify in your account settings), open the plugin submission page (`https://wordpress.org/plugins/developers/add/`), upload the ZIP, and answer the reviewer emails quickly. The review queue has no fixed date.

**After approval:** the plugin gets an SVN repository `https://plugins.svn.wordpress.org/checkout-test-lab-for-woocommerce`. Put the plugin files in `trunk/`, copy to `tags/1.0.0/`, and set `Stable tag: 1.0.0`. Directory images go in the SVN `assets/` folder (not in the plugin): `icon-256x256.png`, `icon-128x128.png`, `banner-1544x500.png`, `banner-772x250.png`, and `screenshot-1.png` to `screenshot-6.png` (numbers match the readme list).

---

## 17. Cut list and fallbacks

**If you run behind, cut in this order (never cut anything above the line):**

1. The read-only "plugins that hook this filter" list (F9)
2. Optional review line
3. Saved presets (keep "Me" plus per-test country, state, postcode)
4. The Refunded result
5. Email list on the result card
6. "Changed since last check"
7. TEST label in the WooCommerce Orders list (keep only the Test orders tab)
8. Shipping rate calculation detail beyond zone, methods and the reason (keep the zone and the reasons)

**Never cut:** every rule in section 10, HPOS and block compatibility, F1 to F3, F7 cleanup, the basic Store check, the readme, and testing.

**Fallback if the block-checkout test payment method cannot be made to work (spike P0-S1 or P0-S4 fails):** keep the session, but instead of a payment method make the test **session-scoped no-payment**: while a session is live and the user can `manage_woocommerce`, return false from `woocommerce_cart_needs_payment` and `woocommerce_order_needs_payment` only for that user's requests, and apply the result in `woocommerce_checkout_order_processed` (classic) and `woocommerce_store_api_checkout_order_processed` (block) after confirming the session is live and flagging the order. This is the mechanism used by a popular competitor but limited to one test session, so real payment methods keep working for everyone else and nothing stays switched on. **(verify)** hook names and arguments. Tell the owner which path was chosen.

---

## 18. Points that were not covered before, and what the owner must do

1. **The AI cannot test in your browser.** Only you can run section 13 on classic and block checkout. The 2-day plan fails if testing waits.
2. **Fill the owner inputs (section 2).** WordPress.org username, author name and URLs, or the readme and header cannot be finished.
3. **Icon, banner and screenshots.** Someone must design them. Plan an hour: a simple icon (256 px and 128 px), a banner (1544 x 500 and 772 x 250), and six screenshots taken from the finished plugin at about 1280 px wide.
4. **WordPress.org account.** Verified email and two-factor authentication before submitting.
5. **Support.** Turn on email notifications for the plugin's support forum after approval and reply within 48 hours. Early replies decide whether installs become reviews.
6. **You are responsible for every line.** Read the security-critical files yourself (gateway, session, REST, cleanup) or give them to a second AI with the review prompt below.
7. **Be honest in what you claim.** Minimum versions (WordPress 6.5, WooCommerce 9.0, PHP 8.0) are proposals; state "tested up to" only for what you actually ran, and say in the release notes what was and was not tested.
8. **Maintenance.** Plan to retest within two weeks of each major WooCommerce release and bump "tested up to".
9. **Git and backups.** One commit per phase; back up the XAMPP folder.
10. **Do not test on a live store.**
11. **No competitor names** in the readme or the plugin.
12. **Known limits to say openly:** page caching, products other than simple and variations, test orders sit under your admin account until deleted, Analytics and coupon usage may count test orders until they are deleted.

**Second-AI security review prompt (paste with the plugin files):**

```
You are a WordPress plugin security reviewer. Review the attached files of the plugin
"Checkout Test Lab for WooCommerce" against these rules: capability checks (manage_woocommerce) on every
route and action; nonces and permission_callbacks; the test payment method must be unusable by customers,
visitors and shop managers without a live session, including through direct Store API requests; no action may
modify or delete an order that is not flagged ctlab_test; all output escaped; all input validated; no raw SQL;
no remote requests. List every finding with file, line, severity (critical, high, medium, low), a proof
scenario, and the smallest fix. Do not rewrite the plugin. Say clearly what you could not verify.
```
