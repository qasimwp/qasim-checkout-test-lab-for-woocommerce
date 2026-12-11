# Qasim Checkout Test Lab – Test Orders for WooCommerce

**Version:** `1.0.1` | **Requires WordPress:** 6.5+ | **Tested up to:** 7.2 | **Requires PHP:** 8.0+ | **Requires:** WooCommerce | **License:** [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html)

Place a WooCommerce test order with a built-in test payment method. Check order statuses and emails, and find checkout and shipping problems.

**Place a test order in WooCommerce without a real card or a payment provider account.**

Checkout Test Lab adds a private test payment method that only you can see. Start a test from your dashboard, then place the order on your normal checkout page, classic or block. No money moves and your customers do not see anything different.

Choose what the payment should do: **Processing**, **Completed**, **On hold**, **Pending payment**, **Failed**, **Cancelled**, or **Refunded**.

It also helps you find checkout problems: why a shipping method is not showing for an address, and which store settings could stop people paying.

## Links & Documentation

- **Plugin Website:** [https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/](https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/)
- **Documentation:** [https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/documentation/](https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/documentation/)
- **WordPress.org Plugin Page:** [https://wordpress.org/plugins/qasim-checkout-test-lab-for-woocommerce/](https://wordpress.org/plugins/qasim-checkout-test-lab-for-woocommerce/)
- **Support Forum:** [https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/](https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/)
- **Developer Profile:** [https://profiles.wordpress.org/qasimwp/](https://profiles.wordpress.org/qasimwp/)
- **Other Free Plugin – Qasim PHP Upgrade Check & Guard:** [https://wordpress.org/plugins/qasim-php-upgrade-check-guard/](https://wordpress.org/plugins/qasim-php-upgrade-check-guard/)

## What You Can Do

### Place a WooCommerce test order
Choose a product, who is buying, and the result you want to test. Then check the order status, emails, stock, and error messages that follow.

### Preview what a customer would see
Enter a cart and an address to see which shipping methods appear and why each missing one is hidden—for example, a free-shipping minimum that was not met, a method switched off in its zone, or an address that matches no shipping zone. No order is placed. Preview also lists your payment methods and whether each one is switched on.

### Check your checkout settings
Twelve read-only checks look for settings that stop customers paying, such as guest checkout switched off, a country you sell to with no shipping zone, or a payment method left in test mode. Each result explains the problem in plain English and links to the right settings page.

### Keep test orders under control
Every test order is clearly marked and listed in one place. Delete one, delete them all at once, or let the plugin remove them automatically.

## How a Test Works

1. Go to **WooCommerce > Test Checkout**.
2. Choose a product, who is buying, and what the payment should do.
3. Press **Start test checkout** and place the order as a customer would.
4. A result card on the order confirmation page shows what happened.

A test ends by itself after one order or 30 minutes.

## Safe by Design

- Only users who can manage WooCommerce can see the test payment method, and only during a test they started. Customers and visitors never see it.
- The plugin never completes, refunds, or deletes an order it did not create.
- Works with the block checkout, the classic checkout, and High-Performance Order Storage (HPOS).
- No data leaves your site. No tracking, no external requests, no account to create.

## Good to Know

- The plugin does not connect to real payment providers, so it cannot confirm that a real card payment will go through.
- Preview does not test payment methods. It shows which ones are switched on and gives a reason only when the settings make it certain, for example cash on delivery limited to certain shipping methods.
- Preview shows shipping prices before tax. Tax on shipping is added at checkout.
- Test orders are real WooCommerce orders under your account, so they appear in reports until they are deleted.
- If your cart and checkout pages are cached, tests may not behave correctly. The Checkout check warns you about this.
- It does not monitor real customer orders.
- The Help tab has a few plain links to WordPress.org. See [Privacy & External Services](#privacy--external-services) below.

## Privacy & External Services

This plugin itself makes **zero remote requests**, loads no remote files, and sends no data about your site, store, or customers anywhere.

Inside its `wp-admin` **Help** tab, the plugin only outputs plain links to WordPress.org:

- **Documentation / Plugin Page:** [https://wordpress.org/plugins/qasim-checkout-test-lab-for-woocommerce/](https://wordpress.org/plugins/qasim-checkout-test-lab-for-woocommerce/)
- **Support Forum:** [https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/](https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/)
- **Developer Profile:** [https://profiles.wordpress.org/qasimwp/](https://profiles.wordpress.org/qasimwp/)
- **Qasim PHP Upgrade Check & Guard:** [https://wordpress.org/plugins/qasim-php-upgrade-check-guard/](https://wordpress.org/plugins/qasim-php-upgrade-check-guard/)

Nothing is loaded from these links. A page opens only if you click a link, and the [WordPress.org privacy policy](https://wordpress.org/about/privacy/) then applies.

You can hide the developer profile and other plugin links by switching off **Show developer links** under **More options** on the **Test checkout** tab.

## Installation

1. Install and activate **WooCommerce**.
2. Install and activate **Qasim Checkout Test Lab – Test Orders for WooCommerce**.
3. Go to **WooCommerce > Test Checkout** and press **Start test checkout**.

No setup is needed. The first test works with the default settings.

## Frequently Asked Questions

### How do I place a test order in WooCommerce without paying?
Open **WooCommerce > Test Checkout**, choose a product and what the payment should do, and press **Start test checkout**. You will see your normal checkout with a test payment method. Place the order as a customer would.

### Do I need to set up Stripe or PayPal test mode?
No. The plugin has its own test payment method. To check that Stripe, PayPal, or another provider works, use that provider's own test mode.

### Can customers see the test payment method?
No. It appears only for a logged-in user who can manage WooCommerce, and only while a test they started is running.

### Does it work with the block checkout and the classic checkout?
Yes, both.

### Does it work with High-Performance Order Storage?
Yes. Test orders are created and deleted through WooCommerce's own order functions.

### Will test orders affect my reports?
Yes, until they are deleted. Test orders are real WooCommerce orders, so Processing and Completed tests can appear in sales reports and Analytics, and can count towards coupon usage. By default, a daily cleanup removes test orders that are more than one day old, so a test order can stay for up to two days. You can change this setting or delete test orders at any time from the **Test orders** tab. Stock stays unchanged unless you choose otherwise.

### Why is my shipping method not showing at checkout?
Use **Preview**. It shows each shipping method for your cart and address and the reason a method is hidden, such as a free-shipping minimum that was not met, a method switched off in its zone, or an address that matches no shipping zone.

### Why is my payment method missing at checkout?
**Preview** lists each payment method and tells you when it is switched off or limited to certain shipping methods. It cannot test payment methods themselves, so a method that is switched on may still hide itself at checkout for reasons only that payment plugin knows. If your checkout page uses blocks and Preview cannot confirm that a payment method supports the block checkout, it tells you.

### What happens to my own cart when I start a test?
Starting a test replaces your cart with the test cart.

### Which products can I test with?
Simple products and product variations that are published, in stock, and have a price. Other product types, such as subscriptions and bundles, are not offered in the product search.

### Does it send data anywhere?
No. Everything stays on your site.

## Screenshots Overview

1. Setting up a test: the product, the customer, and what the payment should do.
2. Preview: the shipping methods a customer would get, why each hidden one is missing, and your payment methods.
3. The result card on the order confirmation page after a test.
4. Checkout check: an overall verdict and a plain-English fix for each issue.
5. All test orders in one list, with one-click cleanup.
6. The test-mode notice shown at checkout during a test.

## Changelog

### 1.0.1
- Fixed a false missing checkout form error on some page builder checkouts.
- Clearer plugin name, description, and page heading.
- The WooCommerce menu item is now called **Test Checkout**.
- Redesigned developer card on the Help tab, with a link to another free plugin by the same developer.
- Tested up to WordPress 7.2.

### 1.0.0
- First release.

## License

Licensed under the [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
