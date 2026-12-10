=== Qasim Checkout Test Lab for WooCommerce ===
Contributors: qasimwp
Tags: woocommerce, test order, checkout, payment gateway, shipping
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Place safe test orders in one click and see why a shipping or payment method is missing from your WooCommerce checkout.

== Description ==

Checkout Test Lab lets you test your WooCommerce checkout the way a customer uses it, without taking a real payment, and tells you why a shipping or payment method is not showing.

**Test checkout.** Pick what to buy, who is buying and what the payment should do: succeed, wait, fail, be cancelled or be refunded. Press one button and you land in a real checkout, classic or block, with a test payment method that only you can see. Check your emails, stock changes, order statuses and error messages before customers do.

**Preview.** See which shipping methods a customer would get for a cart and an address, and the reason each hidden one is hidden, without placing an order. Preview also lists your payment methods and whether each is switched on.

**Checkout check.** Twelve read-only checks catch settings that stop customers paying, such as guest checkout switched off, no shipping zone for a country you sell to, or a payment method left in test mode. Each result has a plain-English explanation and a link to the right settings page.

**Test orders.** Every test order is marked, listed in one place and can be deleted in one click. You can also remove them automatically.

A Help tab links to the plugin's page on WordPress.org and the support forum.

= Safe by design =

* The test payment method is available only to users who can manage WooCommerce, and only during a test they started. Customers and visitors never see it.
* A test ends by itself after one order or 30 minutes.
* The plugin never completes, refunds or deletes orders it did not create.
* Works with the block checkout, the classic checkout and High-Performance Order Storage.
* No data leaves your site. No tracking, no external requests, no accounts.

= What it does not do =

It does not talk to real payment providers, so it cannot prove that a real card payment will succeed. It does not monitor real customer failures.

Preview does not test payment methods. It lists the payment methods that are switched on and gives a reason only when it can be sure (for example a method that is switched off, or cash on delivery limited to certain shipping methods).

Preview shows shipping prices before tax. Tax on shipping is added at checkout.

The Help tab has optional developer links that can be hidden in More options.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Qasim Checkout Test Lab for WooCommerce.
3. Go to WooCommerce > Test Lab and press Start test checkout.

== Frequently Asked Questions ==

= How do I test my WooCommerce checkout without paying? =
Open WooCommerce > Test Lab, choose a product and what the payment should do, and press Start test checkout. You will see a normal checkout with a test payment method.

= Can customers see the test payment method? =
No. It appears only for a logged-in user who can manage WooCommerce, and only while a test they started is running.

= Does it work with the block checkout and the classic checkout? =
Yes, both.

= Does it work with High-Performance Order Storage? =
Yes. Test orders are created and deleted through WooCommerce's own order functions.

= Will test orders affect my reports? =
Test orders are real WooCommerce orders under your account, so Processing and Completed test orders can appear in sales reports and Analytics, and coupon usage can count them, until they are deleted. By default they are removed automatically one day after your first test. You can also delete them from the Test orders tab. Stock is left unchanged unless you choose otherwise.

= Why is my shipping method not showing at checkout? =
Use Preview. It shows each shipping method for your cart and address and the reason a method is hidden, such as a free-shipping minimum that was not met, a method switched off in its zone, or an address that matches no shipping zone.

= Why is my payment method missing at checkout? =
Preview lists each payment method and says when it is switched off or limited to certain shipping methods. It cannot test payment methods themselves, so a method that is switched on may still hide itself at checkout for reasons only that payment plugin knows. When the checkout page uses blocks and Preview cannot confirm a payment method supports the block checkout, it says so.

= Does it send data anywhere? =
No.

= What happens to my cart when I start a test? =
Starting a test replaces your own cart with the test cart.

= Which products can I test with? =
Simple products and product variations that are published, in stock and have a price. Other product types, such as subscriptions and bundles, are not offered in the product search.

= What does it not cover? =
Page caching can interfere if the cart and checkout pages are cached (the Checkout check warns you). Test orders sit under your own admin account until they are deleted.

== Screenshots ==

1. Set up a test: product, customer and what the payment should do.
2. Preview: which shipping and payment methods a customer would see and why others are hidden.
3. The test result card on the order confirmation page.
4. Checkout check: a verdict and plain-English fixes.
5. Test orders with one-click cleanup.
6. The test-mode notice at checkout.

== Changelog ==

= 1.0.0 =
* First release.
