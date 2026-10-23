<?php
/**
 * DEV ONLY (not shipped in the ZIP). Preview scenarios for tests T20 and T21, plus permission checks.
 *
 * For shipping scenarios, the Preview result is compared with a real checkout: a guest cart in
 * WooCommerce's own Store API on this same site (localhost), with the same items and address.
 * Every setting change is undone in a finally block, and again on shutdown after a fatal error.
 * Guest cart sessions created for the comparison are removed at the end.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\preview-scenarios.php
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
if ( ! class_exists( 'CTLab_Plugin' ) ) {
	fwrite( STDERR, "Checkout Test Lab must be active.\n" );
	exit( 1 );
}

add_filter( 'pre_wp_mail', '__return_false' );
$ctlab_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$ctlab_admin = $ctlab_admin ? (int) $ctlab_admin[0] : 0;
wp_set_current_user( $ctlab_admin );

global $wpdb;
$ctlab_sessions_before = $wpdb->get_col( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test bookkeeping.

/* ---------- Undo registry ---------- */

$GLOBALS['ctlab_undo'] = array();

/**
 * Remember how to undo a change (first registration per key wins).
 *
 * @param string   $key Key.
 * @param callable $fn  Undo.
 * @return void
 */
function ctlab_on_undo( $key, $fn ) {
	if ( ! isset( $GLOBALS['ctlab_undo'][ $key ] ) ) {
		$GLOBALS['ctlab_undo'][ $key ] = $fn;
	}
}

/**
 * Change an option and remember the old value.
 *
 * @param string $name  Option.
 * @param mixed  $value Value.
 * @return void
 */
function ctlab_set_option( $name, $value ) {
	$exists = null !== get_option( $name, null );
	$old    = get_option( $name );
	ctlab_on_undo(
		'option:' . $name,
		function () use ( $name, $exists, $old ) {
			$exists ? update_option( $name, $old ) : delete_option( $name );
		}
	);
	update_option( $name, $value );
}

/**
 * Switch a zone method on or off through WooCommerce's REST route and remember the old state.
 *
 * @param int  $zone_id     Zone.
 * @param int  $instance_id Method instance.
 * @param bool $enabled     State.
 * @return void
 */
function ctlab_set_zone_method( $zone_id, $instance_id, $enabled ) {
	$was = null;
	foreach ( ( new WC_Shipping_Zone( $zone_id ) )->get_shipping_methods() as $method ) {
		if ( (int) $method->instance_id === (int) $instance_id ) {
			$was = 'yes' === $method->enabled;
		}
	}
	$toggle = function ( $state ) use ( $zone_id, $instance_id ) {
		$request = new WP_REST_Request( 'PUT', '/wc/v3/shipping/zones/' . (int) $zone_id . '/methods/' . (int) $instance_id );
		$request->set_param( 'enabled', (bool) $state );
		rest_do_request( $request );
	};
	ctlab_on_undo(
		'zone_method:' . $instance_id,
		function () use ( $toggle, $was ) {
			$toggle( (bool) $was );
		}
	);
	$toggle( $enabled );
}

/**
 * Undo every change, newest first.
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
 * Print PASS or FAIL.
 *
 * @param string $label Label.
 * @param bool   $ok    Result.
 * @param string $extra Extra detail.
 * @return void
 */
function ctlab_assert( $label, $ok, $extra = '' ) {
	$ok ? $GLOBALS['ctlab_pass']++ : $GLOBALS['ctlab_fail']++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( '' !== $extra ? "\n      " . $extra : '' ) . "\n";
}

/**
 * Call POST /ctlab/v1/preview as the current user.
 *
 * @param array $items   Items.
 * @param array $address Address.
 * @param string $coupon Coupon.
 * @return WP_REST_Response
 */
function ctlab_preview( array $items, array $address, $coupon = '' ) {
	$request = new WP_REST_Request( 'POST', '/ctlab/v1/preview' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body(
		wp_json_encode(
			array(
				'items'   => $items,
				'coupon'  => $coupon,
				'address' => $address,
			)
		)
	);
	return rest_do_request( $request );
}

/**
 * Shipping lines of a preview as "OK id:instance cost" / "NO id:instance code".
 *
 * @param array $data Preview response data.
 * @return string[]
 */
function ctlab_preview_lines( array $data ) {
	$lines = array();
	foreach ( $data['shipping']['methods'] as $method ) {
		$lines[] = 'shown' === $method['status']
			? sprintf( 'OK %s:%d %.2f', $method['id'], $method['instance_id'], $method['cost'] )
			: sprintf( 'NO %s:%d %s "%s"', $method['id'], $method['instance_id'], $method['reason_code'], $method['reason'] );
	}
	if ( '' !== $data['shipping']['reason_code'] ) {
		$lines[] = 'SHIPPING ' . $data['shipping']['reason_code'] . ' "' . $data['shipping']['reason'] . '"';
	}
	return $lines;
}

/**
 * Shown shipping rates of a real guest checkout (Store API) for the same items and address.
 *
 * @param array $items   Items.
 * @param array $address Address.
 * @return array { needs_shipping: bool, rates: string[] "id:instance cost" }
 */
function ctlab_real_checkout( array $items, array $address ) {
	$base  = home_url( '/wp-json/wc/store/v1/' );
	$first = wp_remote_get( $base . 'cart', array( 'timeout' => 60 ) );
	$head  = array(
		'Nonce'        => wp_remote_retrieve_header( $first, 'nonce' ),
		'Cart-Token'   => wp_remote_retrieve_header( $first, 'cart-token' ),
		'Content-Type' => 'application/json',
	);
	foreach ( $items as $item ) {
		wp_remote_post(
			$base . 'cart/add-item',
			array(
				'timeout' => 60,
				'headers' => $head,
				'body'    => wp_json_encode(
					array(
						'id'       => $item['variation_id'] ? $item['variation_id'] : $item['product_id'],
						'quantity' => $item['qty'],
					)
				),
			)
		);
	}
	$address  = array_merge( array( 'city' => '' ), $address );
	$response = wp_remote_post(
		$base . 'cart/update-customer',
		array(
			'timeout' => 60,
			'headers' => $head,
			'body'    => wp_json_encode(
				array(
					'shipping_address' => $address,
					'billing_address'  => $address,
				)
			),
		)
	);
	$cart  = json_decode( wp_remote_retrieve_body( $response ), true );
	$rates = array();
	foreach ( (array) ( $cart['shipping_rates'][0]['shipping_rates'] ?? array() ) as $rate ) {
		$minor   = (int) $cart['totals']['currency_minor_unit'];
		$rates[] = sprintf( '%s:%d %.2f', $rate['method_id'], $rate['instance_id'], (int) $rate['price'] / pow( 10, $minor ) );
	}
	sort( $rates );
	return array(
		'needs_shipping' => ! empty( $cart['needs_shipping'] ),
		'rates'          => $rates,
	);
}

/**
 * Compare Preview's shown rates with the real checkout's.
 *
 * @param string $label   Label.
 * @param array  $data    Preview data.
 * @param array  $items   Items.
 * @param array  $address Address.
 * @return void
 */
function ctlab_compare_with_checkout( $label, array $data, array $items, array $address ) {
	$shown = array();
	foreach ( $data['shipping']['methods'] as $method ) {
		if ( 'shown' === $method['status'] ) {
			$shown[] = sprintf( '%s:%d %.2f', $method['id'], $method['instance_id'], $method['cost'] );
		}
	}
	sort( $shown );
	$real = ctlab_real_checkout( $items, $address );
	ctlab_assert(
		$label . ': Preview matches a real checkout',
		$shown === $real['rates'] && $data['shipping']['needs_shipping'] === $real['needs_shipping'],
		'preview shows [' . implode( ', ', $shown ) . '] | real checkout shows [' . implode( ', ', $real['rates'] ) . '] needs shipping: ' . var_export( $real['needs_shipping'], true )
	);
}

/**
 * Find a method row by id and instance.
 *
 * @param array  $methods Rows.
 * @param string $id      Method or payment ID.
 * @param int    $instance Instance (shipping) or -1 to ignore.
 * @return array
 */
function ctlab_row( array $methods, $id, $instance = -1 ) {
	foreach ( $methods as $method ) {
		if ( $method['id'] === $id && ( -1 === $instance || (int) $method['instance_id'] === $instance ) ) {
			return $method;
		}
	}
	return array(
		'status'      => 'missing',
		'reason_code' => '',
		'reason'      => '',
	);
}

/**
 * Run one scenario and always undo.
 *
 * @param string   $title Title.
 * @param callable $fn    Scenario.
 * @return void
 */
function ctlab_scenario( $title, $fn ) {
	echo "\n== {$title}\n";
	try {
		$fn();
	} catch ( Throwable $e ) {
		ctlab_assert( 'no exception', false, $e->getMessage() );
	} finally {
		ctlab_undo_all();
		wp_set_current_user( $GLOBALS['ctlab_admin_id'] );
	}
}
$GLOBALS['ctlab_admin_id'] = $ctlab_admin;

/* ---------- Fixtures from this store ---------- */

$ctlab_product = null;
foreach ( wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple' ), 'limit' => 20 ) ) as $ctlab_p ) {
	if ( $ctlab_p->is_purchasable() && $ctlab_p->is_in_stock() && $ctlab_p->needs_shipping() && (float) $ctlab_p->get_price() > 0 ) {
		$ctlab_product = $ctlab_p;
		break;
	}
}
if ( ! $ctlab_product ) {
	fwrite( STDERR, "Needs a published, in-stock, priced simple product that needs shipping.\n" );
	exit( 1 );
}
$GLOBALS['ctlab_pid']   = $ctlab_product->get_id();
$GLOBALS['ctlab_price'] = (float) $ctlab_product->get_price();

$ctlab_us = array(
	'country'  => 'US',
	'state'    => 'NY',
	'postcode' => '10001',
);
$ctlab_gb = array(
	'country'  => 'GB',
	'state'    => '',
	'postcode' => 'SW1A 1AA',
);

echo 'Site ' . home_url() . ' | WooCommerce ' . WC()->version . ' | product #' . $ctlab_product->get_id() . ' "' . $ctlab_product->get_name() . '" at ' . $ctlab_product->get_price() . "\n";

/* ---------- T20 shipping ---------- */

ctlab_scenario(
	'T20 domestic (US, NY) and free-shipping minimum NOT met',
	function () use ( $ctlab_us ) {
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$t     = microtime( true );
		$res   = ctlab_preview( $items, $ctlab_us );
		$data  = $res->get_data();
		printf( "      HTTP %d in %.2f s\n", $res->get_status(), microtime( true ) - $t );
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		ctlab_assert( 'zone matched is "' . $data['shipping']['zone']['name'] . '"', $data['shipping']['zone']['id'] > 0 );
		$hidden_min = array_filter(
			$data['shipping']['methods'],
			function ( $m ) {
				return 'free_min_not_met' === $m['reason_code'];
			}
		);
		$first      = reset( $hidden_min );
		ctlab_assert( 'a free shipping method is hidden with a minimum reason', (bool) $first && preg_match( '/^Needs a .+ minimum\. Your cart is .+\. Add .+\.$/u', $first['reason'] ), $first ? $first['reason'] : '' );
		ctlab_compare_with_checkout( 'domestic', $data, $items, $ctlab_us );
	}
);

ctlab_scenario(
	'T20 free-shipping minimum MET (quantity raised above the minimum)',
	function () use ( $ctlab_us ) {
		$min = 0.0;
		foreach ( WC_Shipping_Zones::get_zone_matching_package( array( 'destination' => array( 'country' => 'US', 'state' => 'NY', 'postcode' => '10001' ) ) )->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' === $method->id && 'min_amount' === $method->requires ) {
				$min = max( $min, (float) $method->min_amount );
			}
		}
		if ( $min <= 0 ) {
			echo "SKIP  no free shipping method with a minimum in the US zone\n";
			return;
		}
		$qty   = (int) ceil( $min / $GLOBALS['ctlab_price'] ) + 1;
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => min( 99, $qty ) ) );
		$data  = ctlab_preview( $items, $ctlab_us )->get_data();
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		$still_hidden = array_filter(
			$data['shipping']['methods'],
			function ( $m ) {
				return 'free_min_not_met' === $m['reason_code'];
			}
		);
		ctlab_assert( "quantity {$qty} reaches the minimum: no free shipping method is hidden for the minimum", empty( $still_hidden ) );
		ctlab_compare_with_checkout( 'minimum met', $data, $items, $ctlab_us );
	}
);

ctlab_scenario(
	'T20 international (GB) -> "Locations not covered by your other zones"',
	function () use ( $ctlab_gb ) {
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$data  = ctlab_preview( $items, $ctlab_gb )->get_data();
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		ctlab_assert( 'zone is "' . $data['shipping']['zone']['name'] . '"', 0 === $data['shipping']['zone']['id'] );
		ctlab_compare_with_checkout( 'international', $data, $items, $ctlab_gb );
	}
);

ctlab_scenario(
	'T20 no matching zone (every method in "Locations not covered" switched off)',
	function () use ( $ctlab_gb ) {
		foreach ( ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() as $method ) {
			ctlab_set_zone_method( 0, (int) $method->instance_id, false );
		}
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$data  = ctlab_preview( $items, $ctlab_gb )->get_data();
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		$disabled = array_filter(
			$data['shipping']['methods'],
			function ( $m ) {
				return 'method_disabled' === $m['reason_code'];
			}
		);
		ctlab_assert( 'zone 0 methods reported as switched off', ! empty( $disabled ) && empty( array_filter( $data['shipping']['methods'], function ( $m ) { return 'shown' === $m['status']; } ) ) );
		ctlab_compare_with_checkout( 'no zone', $data, $items, $ctlab_gb );
	}
);

ctlab_scenario(
	'T20 no zone at all (zone 0 has no methods): spec reason zone_none',
	function () use ( $ctlab_gb ) {
		// Delete-free version: hide zone 0 methods from WooCommerce in this process only.
		$hide = function ( $methods, $raw, $allowed, $zone ) {
			return 0 === (int) $zone->get_id() ? array() : $methods;
		};
		add_filter( 'woocommerce_shipping_zone_shipping_methods', $hide, 999, 4 );
		ctlab_on_undo(
			'filter:zone0',
			function () use ( $hide ) {
				remove_filter( 'woocommerce_shipping_zone_shipping_methods', $hide, 999 );
			}
		);
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$data  = ctlab_preview( $items, $ctlab_gb )->get_data();
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		ctlab_assert( 'reason zone_none with a Fix link to shipping zones', 'zone_none' === $data['shipping']['reason_code'] && false !== strpos( $data['shipping']['fix_url'], 'tab=shipping' ) );
	}
);

ctlab_scenario(
	'T20 virtual product (nothing needs shipping)',
	function () {
		$virtual = new WC_Product_Simple();
		$virtual->set_name( 'CTLab temp virtual' );
		$virtual->set_regular_price( '5' );
		$virtual->set_virtual( true );
		$virtual->set_status( 'publish' );
		$virtual->save();
		$vid = $virtual->get_id();
		ctlab_on_undo(
			'product:' . $vid,
			function () use ( $vid ) {
				$p = wc_get_product( $vid );
				if ( $p ) {
					$p->delete( true );
				}
			}
		);
		$items   = array( array( 'product_id' => $vid, 'variation_id' => 0, 'qty' => 1 ) );
		$address = array(
			'country'  => 'US',
			'state'    => 'NY',
			'postcode' => '10001',
		);
		$data    = ctlab_preview( $items, $address )->get_data();
		foreach ( ctlab_preview_lines( $data ) as $line ) {
			echo '      ' . $line . "\n";
		}
		ctlab_assert( 'reason no_shipping_needed and needs_shipping false', 'no_shipping_needed' === $data['shipping']['reason_code'] && false === $data['shipping']['needs_shipping'] );
		ctlab_compare_with_checkout( 'virtual', $data, $items, $address );
	}
);

ctlab_scenario(
	'Hidden by code: a closure on woocommerce_package_rates removes Flat rate',
	function () use ( $ctlab_us ) {
		$drop = function ( $rates ) {
			foreach ( array_keys( $rates ) as $rate_id ) {
				if ( 0 === strpos( $rate_id, 'flat_rate' ) ) {
					unset( $rates[ $rate_id ] );
				}
			}
			return $rates;
		};
		add_filter( 'woocommerce_package_rates', $drop, 10, 2 );
		ctlab_on_undo(
			'filter:drop',
			function () use ( $drop ) {
				remove_filter( 'woocommerce_package_rates', $drop, 10 );
			}
		);
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$data  = ctlab_preview( $items, $ctlab_us )->get_data();
		$flat  = ctlab_row( $data['shipping']['methods'], 'flat_rate' );
		echo '      flat rate: ' . $flat['status'] . ' ' . $flat['reason_code'] . ' "' . $flat['reason'] . "\"\n";
		echo '      attribution: ' . wp_json_encode( $data['attribution'] ) . "\n";
		ctlab_assert( 'flat rate hidden with filter_removed and "unknown code" (a closure), no server path', 'filter_removed' === $flat['reason_code'] && false !== strpos( $flat['reason'], 'unknown code' ) && false === strpos( wp_json_encode( $data ), 'xampp' ) );
	}
);

/* ---------- T21 payment (limited mode) ---------- */

ctlab_scenario(
	'T21 Cash on delivery limited to Flat rate',
	function () use ( $ctlab_us, $ctlab_gb ) {
		$settings                       = (array) get_option( 'woocommerce_cod_settings', array() );
		$settings['enabled']            = 'yes';
		$settings['enable_for_methods'] = array( 'flat_rate' );
		ctlab_set_option( 'woocommerce_cod_settings', $settings );
		WC()->payment_gateways()->init();
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		$gb    = ctlab_row( ctlab_preview( $items, $ctlab_gb )->get_data()['payment']['methods'], 'cod' );
		$us    = ctlab_row( ctlab_preview( $items, $ctlab_us )->get_data()['payment']['methods'], 'cod' );
		echo '      GB (only free shipping shows): ' . $gb['status'] . ' ' . $gb['reason_code'] . ' "' . $gb['reason'] . "\"\n";
		echo '      US (flat rate shows): ' . $us['status'] . "\n";
		ctlab_assert( 'GB hidden with cod_shipping_restriction, US shown', 'cod_shipping_restriction' === $gb['reason_code'] && 'shown' === $us['status'] );
	}
);

ctlab_scenario(
	'T21 Cash on delivery not allowed for virtual orders',
	function () {
		$settings                       = (array) get_option( 'woocommerce_cod_settings', array() );
		$settings['enabled']            = 'yes';
		$settings['enable_for_virtual'] = 'no';
		ctlab_set_option( 'woocommerce_cod_settings', $settings );
		WC()->payment_gateways()->init();
		$virtual = new WC_Product_Simple();
		$virtual->set_name( 'CTLab temp virtual 2' );
		$virtual->set_regular_price( '5' );
		$virtual->set_virtual( true );
		$virtual->set_status( 'publish' );
		$virtual->save();
		$vid = $virtual->get_id();
		ctlab_on_undo(
			'product:' . $vid,
			function () use ( $vid ) {
				$p = wc_get_product( $vid );
				if ( $p ) {
					$p->delete( true );
				}
			}
		);
		$cod = ctlab_row( ctlab_preview( array( array( 'product_id' => $vid, 'variation_id' => 0, 'qty' => 1 ) ), array( 'country' => 'US', 'state' => 'NY', 'postcode' => '10001' ) )->get_data()['payment']['methods'], 'cod' );
		echo '      cod: ' . $cod['status'] . ' ' . $cod['reason_code'] . ' "' . $cod['reason'] . "\"\n";
		ctlab_assert( 'hidden with cod_virtual', 'cod_virtual' === $cod['reason_code'] );
	}
);

ctlab_scenario(
	'T21 Bank transfer switched on with no account details',
	function () use ( $ctlab_us ) {
		$settings            = (array) get_option( 'woocommerce_bacs_settings', array() );
		$settings['enabled'] = 'yes';
		ctlab_set_option( 'woocommerce_bacs_settings', $settings );
		ctlab_set_option( 'woocommerce_bacs_accounts', array() );
		WC()->payment_gateways()->init();
		$bacs = ctlab_row( ctlab_preview( array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) ), $ctlab_us )->get_data()['payment']['methods'], 'bacs' );
		echo '      bacs: ' . $bacs['status'] . ' ' . $bacs['reason_code'] . ' "' . $bacs['reason'] . "\"\n";
		ctlab_assert( 'shown (it still shows at checkout) with the bacs_no_accounts warning', 'shown' === $bacs['status'] && 'bacs_no_accounts' === $bacs['reason_code'] );
	}
);

/**
 * A switched-on test payment method with no block checkout support, registered in this process only.
 */
class CTLab_Dev_No_Blocks_Gateway extends WC_Payment_Gateway {
	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'ctlab_dev_noblocks';
		$this->method_title = 'Dev method without block support';
		$this->title        = 'Dev method without block support';
		$this->enabled      = 'yes';
	}
}

ctlab_scenario(
	'T21 payment method without block checkout support (checkout page uses blocks)',
	function () use ( $ctlab_us ) {
		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'CTLab temp block checkout',
				'post_content' => '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->',
			)
		);
		ctlab_on_undo(
			'post:' . $page,
			function () use ( $page ) {
				wp_delete_post( $page, true );
			}
		);
		ctlab_set_option( 'woocommerce_checkout_page_id', $page );
		$add = function ( $gateways ) {
			$gateways[] = 'CTLab_Dev_No_Blocks_Gateway';
			return $gateways;
		};
		add_filter( 'woocommerce_payment_gateways', $add );
		ctlab_on_undo(
			'filter:gateway',
			function () use ( $add ) {
				remove_filter( 'woocommerce_payment_gateways', $add );
			}
		);
		WC()->payment_gateways()->init();
		$methods = ctlab_preview( array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) ), $ctlab_us )->get_data()['payment']['methods'];
		$dev     = ctlab_row( $methods, 'ctlab_dev_noblocks' );
		$cod     = ctlab_row( $methods, 'cod' );
		echo '      dev method: ' . $dev['status'] . ' ' . $dev['reason_code'] . ' "' . $dev['reason'] . "\"\n";
		echo '      cod (has block support): ' . $cod['status'] . ' ' . $cod['reason_code'] . "\n";
		ctlab_assert( 'dev method: shown with the honest block_support_unconfirmed warning (not a definite "not supported"); cod is not marked', 'shown' === $dev['status'] && 'block_support_unconfirmed' === $dev['reason_code'] && false !== strpos( $dev['reason'], 'could not confirm' ) && '' === $cod['reason_code'] );
		ctlab_assert( 'our own test payment method is never listed', 'missing' === ctlab_row( $methods, 'ctlab_test' )['status'] );
	}
);

/* ---------- Permissions and validation ---------- */

ctlab_scenario(
	'Permissions and validation',
	function () use ( $ctlab_us ) {
		$items = array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'variation_id' => 0, 'qty' => 1 ) );
		wp_set_current_user( 0 );
		$status = ctlab_preview( $items, $ctlab_us )->get_status();
		ctlab_assert( "logged out -> {$status}", 401 === $status );
		$customer = get_users(
			array(
				'role'   => 'customer',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		if ( $customer ) {
			wp_set_current_user( (int) $customer[0] );
			$status = ctlab_preview( $items, $ctlab_us )->get_status();
			ctlab_assert( "customer -> {$status}", 403 === $status );
		}
		wp_set_current_user( $GLOBALS['ctlab_admin_id'] );
		$status = ctlab_preview( array(), $ctlab_us )->get_status();
		ctlab_assert( "no items -> {$status}", 400 === $status );
		$status = ctlab_preview( $items, array( 'country' => 'ZZ' ) )->get_status();
		ctlab_assert( "unknown country -> {$status}", 400 === $status );
		$status = ctlab_preview( array( array( 'product_id' => $GLOBALS['ctlab_pid'], 'qty' => 100 ) ), $ctlab_us )->get_status();
		ctlab_assert( "quantity 100 -> {$status}", 400 === $status );
		$many = array_fill( 0, 21, array( 'product_id' => $GLOBALS['ctlab_pid'], 'qty' => 1 ) );
		$status = ctlab_preview( $many, $ctlab_us )->get_status();
		ctlab_assert( "21 lines -> {$status}", 400 === $status );
	}
);

// Remove guest cart sessions created by the real-checkout comparisons.
$ctlab_sessions_after = $wpdb->get_col( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test bookkeeping.
$ctlab_new_sessions   = array_diff( $ctlab_sessions_after, $ctlab_sessions_before );
foreach ( $ctlab_new_sessions as $ctlab_key ) {
	$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $ctlab_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test cleanup.
}
echo "\nRemoved " . count( $ctlab_new_sessions ) . " guest cart session(s) created for the real-checkout comparison.\n";

printf( "TOTAL: %d passed, %d failed\n", $GLOBALS['ctlab_pass'], $GLOBALS['ctlab_fail'] );
