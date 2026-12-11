<?php
/**
 * DEV ONLY (not shipped in the ZIP). Proves each of the 12 Checkout check rules reacts to a real
 * setting, for tests T23, T24 and T25. Every change is undone in a finally block, and again on
 * shutdown if PHP stops with a fatal error.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\check-scenarios.php
 *
 * Refuses to run unless the site address is http(s)://localhost/...
 *
 * @package CheckoutTestLab
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'Run this from the command line only.' );
}

$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( 'localhost' !== strtolower( (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) ) ) {
	fwrite( STDERR, "Refusing to run: this script changes store settings and only runs on a localhost site.\n" );
	exit( 1 );
}
require __DIR__ . '/ctlab-snapshot.php';
if ( ! class_exists( 'CTLab_Plugin' ) || ! function_exists( 'WC' ) ) {
	fwrite( STDERR, "Checkout Test Lab and WooCommerce must both be active.\n" );
	exit( 1 );
}

require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-fix-links.php';
require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-store-check.php';

// No emails (switching a payment method back on would otherwise email the admin).
add_filter( 'pre_wp_mail', '__return_false' );

$ctlab_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( $ctlab_admin ? (int) $ctlab_admin[0] : 0 );

/* ---------- Change registry: every change is recorded and undone ---------- */

$GLOBALS['ctlab_undo'] = array();

/**
 * Change an option and remember how to put it back (first change wins).
 *
 * @param string $name  Option name.
 * @param mixed  $value New value.
 * @return void
 */
function ctlab_set_option( $name, $value ) {
	if ( ! isset( $GLOBALS['ctlab_undo'][ 'option:' . $name ] ) ) {
		$exists = null !== get_option( $name, null );
		$old    = get_option( $name );
		$GLOBALS['ctlab_undo'][ 'option:' . $name ] = function () use ( $name, $exists, $old ) {
			if ( $exists ) {
				update_option( $name, $old );
			} else {
				delete_option( $name );
			}
		};
	}
	update_option( $name, $value );
}

/**
 * Switch a shipping zone method on or off through WooCommerce's own REST route, remembering the old state.
 *
 * @param int  $zone_id     Zone ID.
 * @param int  $instance_id Method instance ID.
 * @param bool $enabled     New state.
 * @return void
 */
function ctlab_set_zone_method( $zone_id, $instance_id, $enabled ) {
	$key = 'zone_method:' . $instance_id;
	if ( ! isset( $GLOBALS['ctlab_undo'][ $key ] ) ) {
		$was = null;
		foreach ( ( new WC_Shipping_Zone( $zone_id ) )->get_shipping_methods() as $method ) {
			if ( (int) $method->instance_id === (int) $instance_id ) {
				$was = 'yes' === $method->enabled;
			}
		}
		$GLOBALS['ctlab_undo'][ $key ] = function () use ( $zone_id, $instance_id, $was ) {
			ctlab_rest_toggle( $zone_id, $instance_id, (bool) $was );
		};
	}
	ctlab_rest_toggle( $zone_id, $instance_id, $enabled );
}

/**
 * PUT /wc/v3/shipping/zones/{zone}/methods/{instance} { enabled }.
 *
 * @param int  $zone_id     Zone ID.
 * @param int  $instance_id Method instance ID.
 * @param bool $enabled     New state.
 * @return void
 */
function ctlab_rest_toggle( $zone_id, $instance_id, $enabled ) {
	$request = new WP_REST_Request( 'PUT', '/wc/v3/shipping/zones/' . (int) $zone_id . '/methods/' . (int) $instance_id );
	$request->set_param( 'enabled', (bool) $enabled );
	rest_do_request( $request );
}

/**
 * Add a temporary in-process filter (nothing is stored) and remember to remove it.
 *
 * @param string   $hook     Filter.
 * @param callable $callback Callback.
 * @return void
 */
function ctlab_add_filter( $hook, $callback ) {
	add_filter( $hook, $callback, 999 );
	$GLOBALS['ctlab_undo'][ 'filter:' . $hook . ':' . spl_object_hash( (object) $callback ) . wp_rand() ] = function () use ( $hook, $callback ) {
		remove_filter( $hook, $callback, 999 );
	};
}

/**
 * Remember a temporary post to delete.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function ctlab_track_post( $post_id ) {
	$GLOBALS['ctlab_undo'][ 'post:' . $post_id ] = function () use ( $post_id ) {
		wp_delete_post( $post_id, true );
	};
}

/**
 * Undo every recorded change, newest first. Safe to call more than once.
 *
 * @return void
 */
function ctlab_undo_all() {
	$undo                  = array_reverse( $GLOBALS['ctlab_undo'], true );
	$GLOBALS['ctlab_undo'] = array();
	foreach ( $undo as $fn ) {
		$fn();
	}
	WC()->payment_gateways()->init();
}
register_shutdown_function( 'ctlab_undo_all' );

/* ---------- Helpers ---------- */

$GLOBALS['ctlab_pass'] = 0;
$GLOBALS['ctlab_fail'] = 0;

/**
 * Run the checks and return one by code.
 *
 * @param string $code Check code.
 * @return array
 */
function ctlab_check( $code ) {
	foreach ( CTLab_Store_Check::checks() as $check ) {
		if ( $check['code'] === $code ) {
			return $check;
		}
	}
	return array();
}

/**
 * Assert a check's status (and optionally text in its title or meaning). Prints PASS or FAIL.
 *
 * @param string $label    What is being tested.
 * @param string $code     Check code.
 * @param string $expected Expected status.
 * @param string $contains Text that must appear in title + meaning (optional).
 * @return void
 */
function ctlab_expect( $label, $code, $expected, $contains = '' ) {
	$check = ctlab_check( $code );
	$text  = $check['title'] . ' | ' . $check['meaning'];
	$ok    = $check['status'] === $expected && ( '' === $contains || false !== strpos( $text, $contains ) );
	$ok ? $GLOBALS['ctlab_pass']++ : $GLOBALS['ctlab_fail']++;
	printf( "%s  %-20s %-58s got %-4s \"%s\"%s\n", $ok ? 'PASS' : 'FAIL', $code, $label, $check['status'], $check['title'], $check['fix_url'] ? ' [Fix: ' . $check['fix_url'] . ']' : '' );
	if ( '' !== $contains && 'shipping_coverage' === $code ) {
		echo '      meaning: ' . $check['meaning'] . "\n";
	}
}

/**
 * Run one scenario: apply changes, assert, always undo.
 *
 * @param callable $fn Scenario.
 * @return void
 */
function ctlab_scenario( $fn ) {
	try {
		$fn();
	} catch ( Throwable $e ) {
		$GLOBALS['ctlab_fail']++;
		echo 'FAIL  exception: ' . $e->getMessage() . "\n";
	} finally {
		ctlab_undo_all();
	}
}

/* ---------- Scenarios ---------- */

$ctlab_saved_last_check = get_option( 'ctlab_last_check', null );

echo 'Site: ' . home_url() . ' | WooCommerce ' . WC()->version . ' | environment ' . wp_get_environment_type() . "\n";
echo "Current store (no changes):\n";
foreach ( CTLab_Store_Check::checks() as $ctlab_c ) {
	printf( "      %-20s %-4s %s\n", $ctlab_c['code'], $ctlab_c['status'], $ctlab_c['title'] );
}
echo "\nScenarios:\n";

// 1. checkout_page (T25 included).
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_checkout_page_id', 0 );
		ctlab_expect( 'checkout page not set -> fail', 'checkout_page', 'fail' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp block checkout', 'post_content' => '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'page with Checkout block -> pass, "Block checkout"', 'checkout_page', 'pass', 'Block checkout' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp classic checkout', 'post_content' => '[woocommerce_checkout]' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'page with [woocommerce_checkout] -> pass, "Classic checkout"', 'checkout_page', 'pass', 'Classic checkout' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp classic block', 'post_content' => '<!-- wp:woocommerce/classic-shortcode {"shortcode":"checkout"} /-->' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'page with Classic Checkout block -> pass, "Classic"', 'checkout_page', 'pass', 'Classic checkout' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp Divi checkout', 'post_content' => '[et_pb_section][et_pb_row][et_pb_column][et_pb_wc_checkout_billing][/et_pb_wc_checkout_billing][et_pb_wc_checkout_payment_info _builder_version="4.27.0"][/et_pb_wc_checkout_payment_info][/et_pb_column][/et_pb_row][/et_pb_section]' ) );
		update_post_meta( $id, '_et_pb_use_builder', 'on' );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'Divi with payment module -> pass', 'checkout_page', 'pass', 'Divi checkout' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp Divi billing only', 'post_content' => '[et_pb_section][et_pb_row][et_pb_column][et_pb_wc_checkout_billing][/et_pb_wc_checkout_billing][/et_pb_column][/et_pb_row][/et_pb_section]' ) );
		update_post_meta( $id, '_et_pb_use_builder', 'on' );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'Divi with billing only -> warn', 'checkout_page', 'warn', 'We could not confirm the checkout form' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp Elementor checkout', 'post_content' => '' ) );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'sec1', 'elType' => 'section', 'elements' => array( array( 'id' => 'col1', 'elType' => 'column', 'elements' => array( array( 'id' => 'w1', 'elType' => 'widget', 'widgetType' => 'woocommerce-checkout-page', 'settings' => array() ) ) ) ) ) ) ) ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'Elementor with checkout widget -> pass', 'checkout_page', 'pass', 'Elementor checkout' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp unknown builder page', 'post_content' => '<!-- wp:divi/section --><div class="et_pb_section"></div><!-- /wp:divi/section -->' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'unknown builder page (Divi 5 block) -> warn', 'checkout_page', 'warn', 'We could not confirm the checkout form' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp Beaver Builder page', 'post_content' => '' ) );
		update_post_meta( $id, '_fl_builder_enabled', '1' );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'unknown builder page (Beaver Builder) -> warn', 'checkout_page', 'warn', 'We could not confirm the checkout form' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CTLab temp empty page', 'post_content' => 'Hello' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'plain page with no form -> fail', 'checkout_page', 'fail', 'no checkout form' );
	}
);
ctlab_scenario(
	function () {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'CTLab temp draft checkout', 'post_content' => '[woocommerce_checkout]' ) );
		ctlab_track_post( $id );
		ctlab_set_option( 'woocommerce_checkout_page_id', $id );
		ctlab_expect( 'draft checkout page -> fail', 'checkout_page', 'fail', 'not published' );
	}
);

// 2. cart_page.
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_cart_page_id', 0 );
		ctlab_expect( 'cart page not set -> fail', 'cart_page', 'fail' );
	}
);

// 3. payment_enabled: switch off every enabled payment method except ours.
ctlab_scenario(
	function () {
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'ctlab_test' !== $id && 'yes' === $gateway->enabled ) {
				$settings            = (array) get_option( $gateway->get_option_key(), array() );
				$settings['enabled'] = 'no';
				ctlab_set_option( $gateway->get_option_key(), $settings );
			}
		}
		WC()->payment_gateways()->init();
		ctlab_expect( 'all payment methods off (ours ignored) -> fail', 'payment_enabled', 'fail' );
	}
);

// 4. gateway_test_mode.
ctlab_scenario(
	function () {
		ctlab_expect( 'localhost site -> info (not checked)', 'gateway_test_mode', 'info' );
	}
);
ctlab_scenario(
	function () {
		if ( 'production' !== wp_get_environment_type() ) {
			echo "SKIP  gateway_test_mode    environment is not production, so the warn path cannot be shown here\n";
			return;
		}
		$enabled = null;
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'ctlab_test' !== $id && 'yes' === $gateway->enabled ) {
				$enabled = $gateway;
				break;
			}
		}
		if ( ! $enabled ) {
			throw new Exception( 'no enabled payment method to test with' );
		}
		// Pretend the site is live (in-process only), then turn a test-mode setting on for real.
		ctlab_add_filter(
			'home_url',
			function ( $url ) {
				return str_replace( 'http://localhost', 'https://shop.example.com', $url );
			}
		);
		ctlab_expect( 'live site, no test setting -> pass', 'gateway_test_mode', 'pass' );
		$settings             = (array) get_option( $enabled->get_option_key(), array() );
		$settings['testmode'] = 'yes';
		ctlab_set_option( $enabled->get_option_key(), $settings );
		ctlab_expect( 'live site, testmode=yes on ' . $enabled->id . ' -> warn, "may"', 'gateway_test_mode', 'warn', 'may be in test mode' );
	}
);

// 5. shipping_coverage, including the owner's example: zone "USA" with Free shipping x2 + Flat rate, nothing else.
ctlab_scenario(
	function () {
		$now = ctlab_check( 'shipping_coverage' );
		echo '      shipping_coverage    current store: ' . $now['status'] . ' "' . $now['title'] . "\"\n";
		foreach ( ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() as $method ) {
			ctlab_set_zone_method( 0, (int) $method->instance_id, false );
		}
		ctlab_set_option( 'woocommerce_allowed_countries', 'all' );
		ctlab_set_option( 'woocommerce_ship_to_countries', '' );
		ctlab_expect( 'example: only zone USA, sell to all -> fail', 'shipping_coverage', 'fail', 'more' );
		ctlab_set_option( 'woocommerce_allowed_countries', 'specific' );
		ctlab_set_option( 'woocommerce_specific_allowed_countries', array( 'US' ) );
		ctlab_expect( 'example: sell to US only -> pass', 'shipping_coverage', 'pass' );
		ctlab_set_option( 'woocommerce_specific_allowed_countries', array( 'US', 'CA' ) );
		ctlab_expect( 'example: sell to US and Canada -> fail, names Canada', 'shipping_coverage', 'fail', 'Canada' );
		ctlab_set_option( 'woocommerce_ship_to_countries', 'disabled' );
		ctlab_expect( 'shipping switched off -> pass (not needed)', 'shipping_coverage', 'pass', 'switched off' );
	}
);

// 6. zone_methods: switch off every method in the first zone that has locations.
ctlab_scenario(
	function () {
		$zones = WC_Shipping_Zones::get_zones();
		$zone  = null;
		foreach ( $zones as $data ) {
			if ( ! empty( $data['zone_locations'] ) ) {
				$zone = $data;
				break;
			}
		}
		if ( ! $zone ) {
			throw new Exception( 'no shipping zone with locations to test with' );
		}
		foreach ( ( new WC_Shipping_Zone( $zone['zone_id'] ) )->get_shipping_methods() as $method ) {
			ctlab_set_zone_method( (int) $zone['zone_id'], (int) $method->instance_id, false );
		}
		ctlab_expect( 'zone "' . $zone['zone_name'] . '" with all methods off -> warn', 'zone_methods', 'warn', $zone['zone_name'] );
		$check = ctlab_check( 'zone_methods' );
		$ok    = false !== strpos( $check['fix_url'], 'zone_id=' . (int) $zone['zone_id'] );
		$ok ? $GLOBALS['ctlab_pass']++ : $GLOBALS['ctlab_fail']++;
		echo ( $ok ? 'PASS' : 'FAIL' ) . '  zone_methods         Fix link opens that zone (' . $check['fix_url'] . ")\n";
	}
);

// 7. guest_checkout.
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_enable_guest_checkout', 'no' );
		ctlab_set_option( 'woocommerce_enable_signup_and_login_from_checkout', 'no' );
		ctlab_expect( 'guest checkout and signup both off -> fail', 'guest_checkout', 'fail' );
		ctlab_set_option( 'woocommerce_enable_signup_and_login_from_checkout', 'yes' );
		ctlab_expect( 'signup at checkout on -> pass', 'guest_checkout', 'pass' );
	}
);

// 8. store_basics.
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_currency', '' );
		ctlab_expect( 'currency empty -> fail', 'store_basics', 'fail' );
	}
);
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_store_address', '' );
		ctlab_expect( 'store address empty -> warn', 'store_basics', 'warn' );
		ctlab_set_option( 'woocommerce_store_address', '1 Test Street' );
		ctlab_expect( 'store address filled in -> pass', 'store_basics', 'pass' );
	}
);

// 9. tax_rates (this store has one rate, for Germany).
ctlab_scenario(
	function () {
		ctlab_set_option( 'woocommerce_calc_taxes', 'yes' );
		ctlab_set_option( 'woocommerce_default_country', 'IS' );
		ctlab_expect( 'taxes on, base country Iceland (no rate) -> warn', 'tax_rates', 'warn', 'Iceland' );
		ctlab_set_option( 'woocommerce_calc_taxes', 'no' );
		ctlab_expect( 'taxes off -> pass', 'tax_rates', 'pass' );
	}
);

// 10. purchasable_product: no product data is touched; WooCommerce's own filter says nothing can be bought.
ctlab_scenario(
	function () {
		ctlab_add_filter( 'woocommerce_is_purchasable', '__return_false' );
		ctlab_expect( 'nothing purchasable (in-process filter) -> fail', 'purchasable_product', 'fail' );
	}
);

// 11. https: the site address is simulated in-process (the real one is never changed).
ctlab_scenario(
	function () {
		ctlab_expect( 'localhost -> info (not checked)', 'https', 'info' );
		ctlab_add_filter(
			'home_url',
			function ( $url ) {
				return str_replace( 'http://localhost', 'http://shop.example.com', $url );
			}
		);
		ctlab_expect( 'live site on http:// -> warn', 'https', 'warn' );
	}
);
ctlab_scenario(
	function () {
		ctlab_add_filter(
			'home_url',
			function ( $url ) {
				return str_replace( 'http://localhost', 'https://shop.example.com', $url );
			}
		);
		ctlab_expect( 'live site on https:// -> pass', 'https', 'pass' );
	}
);

// Verdict and "changed since last check" (T24), on the real REST route.
ctlab_scenario(
	function () {
		rest_do_request( new WP_REST_Request( 'POST', '/ctlab/v1/check' ) );
		ctlab_set_option( 'woocommerce_enable_guest_checkout', 'no' );
		ctlab_set_option( 'woocommerce_enable_signup_and_login_from_checkout', 'no' );
		$response = rest_do_request( new WP_REST_Request( 'POST', '/ctlab/v1/check' ) );
		$data     = $response->get_data();
		$ok       = 200 === $response->get_status() && in_array( 'Only existing customers can check out is now Fail (was OK)', $data['changed'], true ) && 'fail' === $data['status'];
		$ok ? $GLOBALS['ctlab_pass']++ : $GLOBALS['ctlab_fail']++;
		echo ( $ok ? 'PASS' : 'FAIL' ) . '  verdict + changed     "' . $data['verdict'] . '" | changed: ' . implode( '; ', $data['changed'] ) . "\n";
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'ctlab_last_check' ) );
		$ok       = in_array( $autoload, array( 'no', 'off' ), true );
		$ok ? $GLOBALS['ctlab_pass']++ : $GLOBALS['ctlab_fail']++;
		echo ( $ok ? 'PASS' : 'FAIL' ) . "  ctlab_last_check      autoload = {$autoload}\n";
	}
);

// 12. cache_plugin: last, because a constant cannot be undefined (it exists only in this process).
ctlab_scenario(
	function () {
		$before = ctlab_check( 'cache_plugin' );
		echo '      cache_plugin         current store: ' . $before['status'] . ' "' . $before['title'] . "\"\n";
		if ( ! defined( 'WP_CACHE' ) ) {
			define( 'WP_CACHE', true );
		}
		if ( WP_CACHE ) {
			ctlab_expect( 'WP_CACHE true -> info', 'cache_plugin', 'info', 'WP_CACHE' );
		} elseif ( ! defined( 'WP_ROCKET_VERSION' ) ) {
			// WP_CACHE is already defined as false (WordPress's default) and cannot be redefined; use a cache plugin's constant instead.
			define( 'WP_ROCKET_VERSION', '0.0.0-ctlab-test' );
			ctlab_expect( 'cache plugin constant present -> info', 'cache_plugin', 'info', 'WP Rocket' );
		} else {
			echo "SKIP  cache_plugin         no free constant to simulate a cache plugin\n";
		}
	}
);

// Put the owner's last saved check back exactly as it was.
if ( null === $ctlab_saved_last_check ) {
	delete_option( 'ctlab_last_check' );
} else {
	update_option( 'ctlab_last_check', $ctlab_saved_last_check, false );
}

echo "\nAfter all scenarios (must match the first list; cache_plugin may differ only because a cache constant was defined inside this process):\n";
foreach ( CTLab_Store_Check::checks() as $ctlab_c ) {
	printf( "      %-20s %-4s %s\n", $ctlab_c['code'], $ctlab_c['status'], $ctlab_c['title'] );
}
printf( "\nTOTAL: %d passed, %d failed\n", $GLOBALS['ctlab_pass'], $GLOBALS['ctlab_fail'] );
