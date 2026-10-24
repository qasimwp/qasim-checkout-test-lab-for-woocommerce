<?php
/**
 * DEV ONLY (not shipped in the ZIP). Shared helpers for the test scripts in this folder.
 *
 * Safety rules every script follows:
 * - refuses to run unless the site host is localhost;
 * - records every change in an undo list and undoes it in a finally block and on shutdown;
 * - prints a fingerprint of the store before and after;
 * - deletes the orders, users and logins it creates; never touches other orders.
 *
 * @package CheckoutTestLab
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'Run this from the command line only.' );
}

$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';

if ( ! defined( 'ABSPATH' ) ) {
	require dirname( __DIR__, 4 ) . '/wp-load.php';
}

if ( 'localhost' !== strtolower( (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) ) ) {
	fwrite( STDERR, "Refusing to run: these scripts change the database and only run on a localhost site.\n" );
	exit( 1 );
}
if ( ! class_exists( 'CTLab_Plugin' ) || ! function_exists( 'WC' ) ) {
	fwrite( STDERR, "Checkout Test Lab and WooCommerce must both be active.\n" );
	exit( 1 );
}

// No email leaves the site while tests run.
add_filter( 'pre_wp_mail', '__return_false' );

$GLOBALS['ctlab_t'] = array(
	'pass'    => 0,
	'fail'    => 0,
	'undo'    => array(),
	'users'   => array(),
	'orders'  => array(),
	'tokens'  => array(),
	'session' => array(),
);

/**
 * Print PASS or FAIL.
 *
 * @param string $label Label.
 * @param bool   $ok    Result.
 * @param string $extra Detail line.
 * @return bool
 */
function ctlab_t_check( $label, $ok, $extra = '' ) {
	$ok ? $GLOBALS['ctlab_t']['pass']++ : $GLOBALS['ctlab_t']['fail']++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( '' !== $extra ? "\n      " . $extra : '' ) . "\n";
	return (bool) $ok;
}

/**
 * Print the total line.
 *
 * @return void
 */
function ctlab_t_total() {
	printf( "TOTAL: %d passed, %d failed\n", $GLOBALS['ctlab_t']['pass'], $GLOBALS['ctlab_t']['fail'] );
}

/**
 * Remember how to undo something (first registration per key wins).
 *
 * @param string   $key Key.
 * @param callable $fn  Undo callback.
 * @return void
 */
function ctlab_t_on_undo( $key, $fn ) {
	if ( ! isset( $GLOBALS['ctlab_t']['undo'][ $key ] ) ) {
		$GLOBALS['ctlab_t']['undo'][ $key ] = $fn;
	}
}

/**
 * Change an option and remember its old value and autoload setting.
 *
 * @param string $name  Option.
 * @param mixed  $value New value.
 * @return void
 */
function ctlab_t_set_option( $name, $value ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test snapshot.
	ctlab_t_on_undo(
		'option:' . $name,
		function () use ( $name, $row ) {
			delete_option( $name );
			if ( $row ) {
				add_option( $name, maybe_unserialize( $row->option_value ), '', in_array( $row->autoload, array( 'yes', 'on', 'auto-on', 'auto' ), true ) ? 'yes' : 'no' );
			}
		}
	);
	update_option( $name, $value );
}

/**
 * Snapshot every user meta row whose key matches a LIKE pattern, and restore exactly those rows at the end.
 *
 * @param string $like SQL LIKE pattern for meta_key.
 * @return void
 */
function ctlab_t_protect_usermeta( $like ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test snapshot.
	ctlab_t_on_undo(
		'usermeta:' . $like,
		function () use ( $wpdb, $like, $rows ) {
			$keys = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test restore.
			foreach ( $keys as $key ) {
				delete_user_meta( (int) $key['user_id'], $key['meta_key'] );
			}
			foreach ( $rows as $row ) {
				add_user_meta( (int) $row['user_id'], $row['meta_key'], maybe_unserialize( $row['meta_value'] ) );
			}
		}
	);
}

/**
 * Create a temporary user (deleted at the end).
 *
 * @param string $role Role.
 * @return int
 */
function ctlab_t_user( $role ) {
	$login = 'ctlab_tmp_' . $role . '_' . wp_generate_password( 6, false );
	$id    = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.com',
			'role'       => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new Exception( 'could not create a temporary user: ' . $id->get_error_message() );
	}
	$GLOBALS['ctlab_t']['users'][] = (int) $id;
	return (int) $id;
}

/**
 * Create a temporary order (deleted at the end). Flagged when $flag is true.
 *
 * @param int  $customer_id Customer.
 * @param bool $flag        Flag as a test order.
 * @return WC_Order
 */
function ctlab_t_order( $customer_id, $flag ) {
	$order   = wc_create_order( array( 'customer_id' => (int) $customer_id ) );
	$product = wc_get_product( ctlab_t_product_id() );
	if ( $product ) {
		$order->add_product( $product, 1 );
	} else {
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'CTLab test line' );
		$fee->set_total( '10' );
		$order->add_item( $fee );
	}
	$order->set_billing_first_name( $flag ? 'CTLab test' : 'CTLab REAL control' );
	$order->set_billing_email( 'ctlab-test-script@example.com' );
	$order->calculate_totals();
	$order->save();
	if ( $flag ) {
		CTLab_Orders::flag(
			$order,
			array(
				'result'      => 'processing',
				'keep_stock'  => true,
				'send_emails' => false,
			)
		);
	}
	$GLOBALS['ctlab_t']['orders'][] = $order->get_id();
	return $order;
}

/**
 * A temporary order shaped like one WooCommerce's checkout creates (deleted at the end): created_via
 * 'checkout' (classic, class-wc-checkout.php:451) or 'store-api' (block, OrderController.php:56),
 * payment method ctlab_test, status pending, not flagged.
 *
 * @param int    $customer_id Customer (0 for a guest).
 * @param string $via         'checkout' or 'store-api'.
 * @param bool   $zero        Zero total (a 100% coupon order) instead of a priced line.
 * @return WC_Order
 */
function ctlab_t_checkout_order( $customer_id, $via = 'checkout', $zero = false ) {
	$order = ctlab_t_order( $customer_id, false );
	if ( $zero ) {
		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item_id => $item ) {
			$order->remove_item( $item_id );
		}
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'CTLab zero line' );
		$fee->set_total( '0' );
		$order->add_item( $fee );
		$order->calculate_totals();
	}
	$order->set_created_via( $via );
	$order->set_payment_method( 'ctlab_test' );
	$order->set_status( 'pending' );
	$order->save();
	return $order;
}

/**
 * A login cookie and a REST nonce for a user, for HTTP requests (login removed at the end).
 *
 * @param int $user_id User.
 * @return array { cookies: WP_Http_Cookie[], nonce: string, header: string }
 */
function ctlab_t_login( $user_id ) {
	$expire    = time() + HOUR_IN_SECONDS;
	$logged_in = wp_generate_auth_cookie( $user_id, $expire, 'logged_in' );
	$token     = wp_parse_auth_cookie( $logged_in, 'logged_in' )['token'];
	$GLOBALS['ctlab_t']['tokens'][] = array( $user_id, $token );
	// wp-admin pages also need the auth cookie (http scheme on this localhost site), with the same login token.
	$auth = wp_generate_auth_cookie( $user_id, $expire, 'auth', $token );

	$previous_cookie             = isset( $_COOKIE[ LOGGED_IN_COOKIE ] ) ? $_COOKIE[ LOGGED_IN_COOKIE ] : null;
	$previous_user               = get_current_user_id();
	$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_in;
	wp_set_current_user( $user_id );
	$nonces = array(
		'wp_rest'                      => wp_create_nonce( 'wp_rest' ),
		'woocommerce-process_checkout' => wp_create_nonce( 'woocommerce-process_checkout' ),
		'ctlab_end'                    => wp_create_nonce( 'ctlab_end' ),
		'ctlab_dismiss_notice'         => wp_create_nonce( 'ctlab_dismiss_notice' ),
	);
	if ( null === $previous_cookie ) {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	} else {
		$_COOKIE[ LOGGED_IN_COOKIE ] = $previous_cookie;
	}
	wp_set_current_user( $previous_user );

	return array(
		'user_id' => $user_id,
		'cookies' => array(
			new WP_Http_Cookie(
				array(
					'name'  => LOGGED_IN_COOKIE,
					'value' => $logged_in,
				)
			),
			new WP_Http_Cookie(
				array(
					'name'  => AUTH_COOKIE,
					'value' => $auth,
				)
			),
		),
		'raw'     => $logged_in,
		'nonces'  => $nonces,
	);
}

/**
 * A nonce for an action, created as a logged-in user from ctlab_t_login().
 *
 * @param array  $login  Login from ctlab_t_login().
 * @param string $action Action.
 * @return string
 */
function ctlab_t_nonce( array $login, $action ) {
	$previous_user               = get_current_user_id();
	$_COOKIE[ LOGGED_IN_COOKIE ] = $login['raw'];
	wp_set_current_user( $login['user_id'] );
	$nonce = wp_create_nonce( $action );
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	wp_set_current_user( $previous_user );
	return $nonce;
}

/**
 * HTTP request to this site.
 *
 * @param string     $method  GET or POST.
 * @param string     $url     URL.
 * @param array|null $login   Login from ctlab_t_login(), or null for logged out.
 * @param array      $args    Extra wp_remote_request() args (headers, body, cookies).
 * @return array|WP_Error
 */
function ctlab_t_http( $method, $url, $login = null, array $args = array() ) {
	$cookies = isset( $args['cookies'] ) ? $args['cookies'] : array();
	if ( $login ) {
		$cookies = array_merge( $cookies, $login['cookies'] );
	}
	return wp_remote_request(
		$url,
		array_merge(
			$args,
			array(
				'method'      => $method,
				'timeout'     => 90,
				'redirection' => 0,
				'cookies'     => $cookies,
			)
		)
	);
}

/**
 * Store fingerprint: everything the scripts might touch.
 *
 * @return array
 */
function ctlab_t_fingerprint() {
	global $wpdb;
	wp_cache_flush();
	$options = array( 'ctlab_settings', 'ctlab_presets', 'ctlab_last_check', 'woocommerce_ctlab_test_settings', 'template', 'stylesheet', 'woocommerce_checkout_page_id', 'woocommerce_cart_page_id', 'woocommerce_cod_settings', 'woocommerce_bacs_settings', 'woocommerce_custom_orders_table_enabled' );
	$out     = array();
	foreach ( $options as $name ) {
		$row            = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test fingerprint.
		$out[ $name ] = $row ? md5( $row->option_value ) . '/' . $row->autoload : '(none)';
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dev test fingerprint.
	$out['orders (all types and statuses)'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('shop_order','shop_order_placehold','shop_order_refund')" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders" );
	$out['flagged test orders']             = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_ctlab_test'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = '_ctlab_test'" );
	$out['users']                           = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users}" );
	$out['user meta _ctlab_session']        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = '_ctlab_session'" );
	$out['user meta ctlab_dismissed_*']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ctlab_dismissed%'" );
	$out['pending auto-remove jobs']        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE hook = 'ctlab_cleanup_old_tests' AND status = 'pending'" );
	$out['woocommerce sessions']            = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_sessions" );
	$out['login sessions (all users)']      = md5( (string) $wpdb->get_var( "SELECT GROUP_CONCAT(umeta_id, ':', MD5(meta_value)) FROM {$wpdb->usermeta} WHERE meta_key = 'session_tokens'" ) );
	$out['products and pages']              = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation','page')" );
	$admin                                  = (int) $wpdb->get_var( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '{$wpdb->prefix}capabilities' AND meta_value LIKE '%administrator%' ORDER BY user_id LIMIT 1" );
	$out['first admin: profile and cart']   = md5( (string) $wpdb->get_var( $wpdb->prepare( "SELECT GROUP_CONCAT(meta_key, '=', MD5(meta_value) ORDER BY meta_key) FROM {$wpdb->usermeta} WHERE user_id = %d AND (meta_key LIKE 'billing\\_%%' OR meta_key LIKE 'shipping\\_%%' OR meta_key LIKE '\\_woocommerce\\_persistent\\_cart%%')", $admin ) ) );
	// phpcs:enable
	return $out;
}

/**
 * Print a fingerprint.
 *
 * @param string $title Title.
 * @param array  $print Fingerprint.
 * @return void
 */
function ctlab_t_print_fingerprint( $title, array $print ) {
	echo $title . "\n";
	foreach ( $print as $key => $value ) {
		printf( "      %-34s %s\n", $key, $value );
	}
}

/**
 * Compare two fingerprints and print the result.
 *
 * @param array $before Before.
 * @param array $after  After.
 * @return void
 */
function ctlab_t_compare_fingerprints( array $before, array $after ) {
	$diff = array();
	foreach ( $before as $key => $value ) {
		if ( $after[ $key ] !== $value ) {
			$diff[] = $key . ': ' . $value . ' -> ' . $after[ $key ];
		}
	}
	ctlab_t_check( 'store fingerprint identical before and after', empty( $diff ), implode( ' | ', $diff ) );
}

/**
 * Undo everything: changes, created orders, users, logins and WooCommerce sessions created by HTTP calls.
 *
 * @return void
 */
function ctlab_t_cleanup() {
	global $wpdb;
	$t = &$GLOBALS['ctlab_t'];

	foreach ( array_reverse( $t['undo'], true ) as $fn ) {
		$fn();
	}
	$t['undo'] = array();

	foreach ( $t['orders'] as $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && 'ctlab-test-script@example.com' === $order->get_billing_email() ) {
			$order->delete( true );
		}
	}
	$t['orders'] = array();

	foreach ( $t['tokens'] as $pair ) {
		WP_Session_Tokens::get_instance( $pair[0] )->destroy( $pair[1] );
	}
	$t['tokens'] = array();

	if ( $t['users'] ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $t['users'] as $user_id ) {
			// Orders a temporary user placed during an HTTP test (for example a refused draft order).
			foreach ( wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'checkout-draft', 'trash' ) ) ) ) as $order ) {
				$order->delete( true );
			}
			wp_delete_user( $user_id );
		}
	}
	$t['users'] = array();

	if ( isset( $t['session_baseline'] ) ) {
		$now = $wpdb->get_col( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test cleanup.
		foreach ( array_diff( $now, $t['session_baseline'] ) as $key ) {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test cleanup.
		}
	}
}
register_shutdown_function( 'ctlab_t_cleanup' );

// Running as a user makes WooCommerce re-save that user's saved cart; put every saved cart back exactly,
// once before the script's "after" fingerprint and again at shutdown (ctlab-snapshot.php).
ctlab_t_protect_usermeta( '\_woocommerce\_persistent\_cart%' );
require_once __DIR__ . '/ctlab-snapshot.php';

/**
 * Start tracking WooCommerce session rows so the ones HTTP calls create can be removed.
 *
 * @return void
 */
function ctlab_t_track_sessions() {
	global $wpdb;
	$GLOBALS['ctlab_t']['session_baseline'] = $wpdb->get_col( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test bookkeeping.
}

/**
 * First administrator.
 *
 * @return int
 */
function ctlab_t_admin_id() {
	$ids = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'fields'  => 'ID',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * A published, in-stock, priced simple product that needs shipping.
 *
 * @return int
 */
function ctlab_t_product_id() {
	foreach ( wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple' ), 'limit' => 20 ) ) as $product ) {
		if ( $product->is_purchasable() && $product->is_in_stock() && (float) $product->get_price() > 0 && $product->needs_shipping() ) {
			return $product->get_id();
		}
	}
	return 0;
}
