<?php
/**
 * DEV ONLY (not shipped in the ZIP). Security checks for test T14.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\security-checks.php
 *
 * Creates a temporary customer and shop manager, temporary orders and logins, and removes them all
 * at the end. Restores Checkout Test Lab settings and the first administrator's cart and profile.
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';

global $wpdb;
$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
ctlab_t_track_sessions();

$ctlab_admin   = ctlab_t_admin_id();
$ctlab_product = ctlab_t_product_id();
$ctlab_gw      = WC()->payment_gateways()->payment_gateways()['ctlab_test'];

/**
 * Re-read the plugin's per-request session cache.
 *
 * @return void
 */
function ctlab_sec_reset_cache() {
	$prop = new ReflectionProperty( 'CTLab_Session', 'cache' );
	$prop->setAccessible( true );
	$prop->setValue( null, array() );
}

/**
 * Session data for CTLab_Session::create().
 *
 * @param string $result Result.
 * @return array
 */
function ctlab_sec_session_data( $result = 'processing' ) {
	return array(
		'result'      => $result,
		'keep_stock'  => true,
		'send_emails' => false,
		'items'       => array(),
		'coupon'      => '',
		'customer'    => CTLab_Settings::get_me(),
	);
}

try {
	// Protect what the checks write: plugin settings, every user's test and "Hide this message" choices,
	// and the administrator's cart, profile and WooCommerce session.
	ctlab_t_set_option( 'ctlab_settings', get_option( 'ctlab_settings', array() ) );
	ctlab_t_protect_usermeta( '_ctlab_session' );
	ctlab_t_protect_usermeta( '%ctlab_dismissed%' );
	$ctlab_meta = array();
	foreach ( (array) get_user_meta( $ctlab_admin ) as $key => $values ) {
		if ( preg_match( '/^(billing_|shipping_|_woocommerce_persistent_cart)/', (string) $key ) ) {
			$ctlab_meta[ $key ] = maybe_unserialize( $values[0] );
		}
	}
	$ctlab_wc_session = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", (string) $ctlab_admin ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test snapshot.
	ctlab_t_on_undo(
		'admin-profile',
		function () use ( $ctlab_admin, $ctlab_meta, $ctlab_wc_session, $wpdb ) {
			foreach ( $ctlab_meta as $key => $value ) {
				update_user_meta( $ctlab_admin, $key, $value );
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dev test restore of the administrator's own WooCommerce session row.
			$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $ctlab_admin ) );
			if ( $ctlab_wc_session ) {
				$wpdb->insert( $wpdb->prefix . 'woocommerce_sessions', $ctlab_wc_session );
			}
			// phpcs:enable
		}
	);

	$ctlab_customer = ctlab_t_user( 'customer' );
	$ctlab_manager  = ctlab_t_user( 'shop_manager' );

	/* ---------- 1. Payment method: hidden and refused without a tester with a live test ---------- */
	echo "\n== 1. Test payment method refused for people who must not use it\n";
	foreach ( array( 'logged-out visitor' => 0, 'customer' => $ctlab_customer, 'shop manager without a test' => $ctlab_manager ) as $ctlab_label => $ctlab_uid ) {
		wp_set_current_user( $ctlab_uid );
		ctlab_sec_reset_cache();
		ctlab_t_check( "{$ctlab_label}: is_available() is false", false === $ctlab_gw->is_available() );
		$ctlab_order = ctlab_t_checkout_order( $ctlab_uid );
		$ctlab_r     = $ctlab_gw->process_payment( $ctlab_order->get_id() );
		wc_clear_notices();
		$ctlab_fresh = wc_get_order( $ctlab_order->get_id() );
		ctlab_t_check( "{$ctlab_label}: process_payment() refuses and does not flag or pay the order", 'failure' === $ctlab_r['result'] && ! CTLab_Orders::is_flagged( $ctlab_fresh ) && $ctlab_fresh->has_status( 'pending' ) );
	}

	/* ---------- 2. Payment method works for testers with a live test ---------- */
	echo "\n== 2. Test payment method works for testers with a live test\n";
	foreach ( array( 'administrator' => $ctlab_admin, 'shop manager' => $ctlab_manager ) as $ctlab_label => $ctlab_uid ) {
		wp_set_current_user( $ctlab_uid );
		ctlab_sec_reset_cache();
		CTLab_Session::create( ctlab_sec_session_data() );
		ctlab_sec_reset_cache();
		ctlab_t_check( "{$ctlab_label} with a test: is_available() is true", true === $ctlab_gw->is_available() );
		$ctlab_order = ctlab_t_checkout_order( $ctlab_uid );
		$ctlab_r     = $ctlab_gw->process_payment( $ctlab_order->get_id() );
		wc_clear_notices();
		$ctlab_fresh = wc_get_order( $ctlab_order->get_id() );
		ctlab_sec_reset_cache();
		ctlab_t_check( "{$ctlab_label} with a test: payment succeeds, order is flagged and paid (" . $ctlab_fresh->get_status() . '), test ends', 'success' === $ctlab_r['result'] && CTLab_Orders::is_flagged( $ctlab_fresh ) && $ctlab_fresh->is_paid() && ! CTLab_Session::is_live() );
	}
	wp_set_current_user( $ctlab_manager );
	ctlab_sec_reset_cache();
	CTLab_Session::create( ctlab_sec_session_data() );
	$ctlab_other = ctlab_t_checkout_order( $ctlab_customer );
	$ctlab_r     = $ctlab_gw->process_payment( $ctlab_other->get_id() );
	wc_clear_notices();
	ctlab_t_check( 'shop manager with a test: refuses an order that belongs to someone else', 'failure' === $ctlab_r['result'] && ! CTLab_Orders::is_flagged( wc_get_order( $ctlab_other->get_id() ) ) && wc_get_order( $ctlab_other->get_id() )->has_status( 'pending' ) );
	CTLab_Session::end( 'manual' );

	/* ---------- 3. Test lifetime and start-link token ---------- */
	echo "\n== 3. Test lifetime (ctlab_session_lifetime) and start-link token\n";
	wp_set_current_user( $ctlab_admin );
	ctlab_sec_reset_cache();
	$ctlab_life = function () {
		return 60;
	};
	add_filter( 'ctlab_session_lifetime', $ctlab_life );
	$ctlab_created = CTLab_Session::create( ctlab_sec_session_data() );
	remove_filter( 'ctlab_session_lifetime', $ctlab_life );
	$ctlab_s = $ctlab_created['session'];
	ctlab_t_check( 'ctlab_session_lifetime filter sets the test to 60 seconds', 60 === $ctlab_s['expires'] - $ctlab_s['created'] );
	ctlab_t_check( 'token is 32 random bytes (64 hex characters) and only its HMAC is stored', 64 === strlen( $ctlab_created['token'] ) && ctype_xdigit( $ctlab_created['token'] ) && hash_hmac( 'sha256', $ctlab_created['token'], wp_salt( 'auth' ) ) === $ctlab_s['token_hash'] && false === strpos( maybe_serialize( get_user_meta( $ctlab_admin, '_ctlab_session', true ) ), $ctlab_created['token'] ) );
	ctlab_t_check( 'token lifetime is 300 seconds by default', 300 === $ctlab_s['token_expires'] - $ctlab_s['created'] );
	ctlab_t_check( 'valid token accepted', 'ok' === CTLab_Session::check_token( $ctlab_created['token'] ) );
	ctlab_t_check( 'wrong token rejected', 'invalid' === CTLab_Session::check_token( str_repeat( 'a', 64 ) ) );
	CTLab_Session::mark_token_used();
	ctlab_t_check( 'used token rejected (single use)', 'used' === CTLab_Session::check_token( $ctlab_created['token'] ) );
	$ctlab_created2              = CTLab_Session::create( ctlab_sec_session_data() );
	$ctlab_s2                    = get_user_meta( $ctlab_admin, '_ctlab_session', true );
	$ctlab_s2['token_expires']   = time() - 1;
	update_user_meta( $ctlab_admin, '_ctlab_session', $ctlab_s2 );
	ctlab_sec_reset_cache();
	ctlab_t_check( 'expired token rejected (token_expires moved into the past)', 'expired' === CTLab_Session::check_token( $ctlab_created2['token'] ) );
	wp_set_current_user( $ctlab_manager );
	ctlab_sec_reset_cache();
	ctlab_t_check( "another user cannot use the administrator's token (bound to user and test)", 'ok' !== CTLab_Session::check_token( $ctlab_created2['token'] ) );
	wp_set_current_user( $ctlab_admin );
	ctlab_sec_reset_cache();
	$ctlab_s2            = get_user_meta( $ctlab_admin, '_ctlab_session', true );
	$ctlab_s2['expires'] = time() - 1;
	update_user_meta( $ctlab_admin, '_ctlab_session', $ctlab_s2 );
	ctlab_sec_reset_cache();
	ctlab_t_check( 'expired test (expires moved into the past): payment method hidden and test removed', false === $ctlab_gw->is_available() && '' === get_user_meta( $ctlab_admin, '_ctlab_session', true ) );

	/* ---------- 4. Cleanup and results never touch a real order ---------- */
	echo "\n== 4. Cleanup and results never touch a real order\n";
	// The script's own orders are dated 2001 and cleanup is limited to orders created before 2001-01-02,
	// so no other order on the site (including your own test orders) can be deleted here.
	$ctlab_old     = strtotime( '2001-01-01 12:00:00 UTC' );
	$ctlab_real    = ctlab_t_order( $ctlab_customer, false );
	$ctlab_half    = ctlab_t_order( $ctlab_customer, false );
	$ctlab_half->set_created_via( 'ctlab_test' );
	$ctlab_halfm = ctlab_t_order( $ctlab_customer, false );
	$ctlab_halfm->update_meta_data( '_ctlab_test', 1 );
	$ctlab_flagged = ctlab_t_order( $ctlab_customer, true );
	foreach ( array( $ctlab_real, $ctlab_half, $ctlab_halfm, $ctlab_flagged ) as $ctlab_o ) {
		$ctlab_o->set_date_created( $ctlab_old );
		$ctlab_o->save();
	}
	$ctlab_scope = strtotime( '2001-01-02 00:00:00 UTC' );
	if ( ! ctlab_t_check( 'scope check: only this script\'s flagged order is older than 2001-01-02', 1 === CTLab_Orders::count( $ctlab_scope ) ) ) {
		throw new Exception( 'Other flagged orders are older than 2001-01-02; skipping the delete test so they are not touched.' );
	}
	CTLab_Cleanup::delete_batch( 25, $ctlab_scope );
	ctlab_t_check( 'delete_batch() kept the real order and both half-marked orders', wc_get_order( $ctlab_real->get_id() ) && wc_get_order( $ctlab_half->get_id() ) && wc_get_order( $ctlab_halfm->get_id() ) );
	ctlab_t_check( 'delete_batch() deleted the flagged order', false === wc_get_order( $ctlab_flagged->get_id() ) );
	ctlab_t_check( 'CTLab_Results::apply() refuses a real order and leaves its status', false === CTLab_Results::apply( 'completed', wc_get_order( $ctlab_real->get_id() ) ) && wc_get_order( $ctlab_real->get_id() )->has_status( 'pending' ) );

	/* ---------- 5. REST routes over HTTP ---------- */
	echo "\n== 5. Every REST route refuses people without manage_woocommerce (real HTTP)\n";
	$ctlab_routes = array(
		array( 'GET', 'ctlab/v1/products' ),
		array( 'POST', 'ctlab/v1/session' ),
		array( 'POST', 'ctlab/v1/session/end' ),
		array( 'POST', 'ctlab/v1/settings' ),
		array( 'GET', 'ctlab/v1/orders' ),
		array( 'POST', 'ctlab/v1/cleanup' ),
		array( 'POST', 'ctlab/v1/check' ),
		array( 'POST', 'ctlab/v1/preview' ),
	);
	$ctlab_registered = array_filter(
		array_keys( rest_get_server()->get_routes() ),
		function ( $route ) {
			return 0 === strpos( $route, '/ctlab/v1/' );
		}
	);
	ctlab_t_check( 'route list covers every registered ctlab/v1 route (' . implode( ', ', $ctlab_registered ) . ')', count( $ctlab_registered ) === count( $ctlab_routes ) );
	$ctlab_customer_login = ctlab_t_login( $ctlab_customer );
	$ctlab_body           = wp_json_encode(
		array(
			'items'   => array( array( 'product_id' => $ctlab_product, 'qty' => 1 ) ),
			'result'  => 'processing',
			'address' => array( 'country' => 'US' ),
		)
	);
	foreach ( $ctlab_routes as $ctlab_route ) {
		$ctlab_args = array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => 'POST' === $ctlab_route[0] ? $ctlab_body : null,
		);
		$ctlab_out  = wp_remote_retrieve_response_code( ctlab_t_http( $ctlab_route[0], rest_url( $ctlab_route[1] ), null, $ctlab_args ) );
		$ctlab_args['headers']['X-WP-Nonce'] = $ctlab_customer_login['nonces']['wp_rest'];
		$ctlab_cust = wp_remote_retrieve_response_code( ctlab_t_http( $ctlab_route[0], rest_url( $ctlab_route[1] ), $ctlab_customer_login, $ctlab_args ) );
		ctlab_t_check( "{$ctlab_route[0]} /{$ctlab_route[1]}: logged out {$ctlab_out}, customer {$ctlab_cust}", 401 === $ctlab_out && 403 === $ctlab_cust );
	}

	/* ---------- 6. Direct checkout attempts with payment_method=ctlab_test ---------- */
	echo "\n== 6. Direct Store API and classic checkout with payment_method=ctlab_test (real HTTP)\n";
	$ctlab_address  = array(
		'first_name' => 'CTLab',
		'last_name'  => 'Security',
		'address_1'  => '1 Test St',
		'city'       => 'New York',
		'state'      => 'NY',
		'postcode'   => '10001',
		'country'    => 'US',
		'email'      => 'ctlab-test-script@example.com',
		'phone'      => '5550001',
	);
	$ctlab_manager_login = ctlab_t_login( $ctlab_manager );
	// The classic POST needs a classic checkout page: use a temporary one, and put your checkout page back afterwards.
	$ctlab_classic_page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'CTLab temp classic checkout',
			'post_content' => '[woocommerce_checkout]',
		)
	);
	ctlab_t_on_undo(
		'post:' . $ctlab_classic_page,
		function () use ( $ctlab_classic_page ) {
			wp_delete_post( $ctlab_classic_page, true );
		}
	);
	ctlab_t_set_option( 'woocommerce_checkout_page_id', $ctlab_classic_page );
	$ctlab_max_order     = (int) max( (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ), (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}wc_orders" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test bookkeeping.
	foreach ( array( 'logged-out visitor' => null, 'customer' => $ctlab_customer_login, 'shop manager without a test' => $ctlab_manager_login ) as $ctlab_label => $ctlab_login ) {
		// Store API (block checkout).
		$ctlab_first = ctlab_t_http( 'GET', rest_url( 'wc/store/v1/cart' ), $ctlab_login );
		$ctlab_head  = array(
			'Nonce'        => wp_remote_retrieve_header( $ctlab_first, 'nonce' ),
			'Cart-Token'   => wp_remote_retrieve_header( $ctlab_first, 'cart-token' ),
			'Content-Type' => 'application/json',
		);
		ctlab_t_http( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), $ctlab_login, array( 'headers' => $ctlab_head, 'body' => wp_json_encode( array( 'id' => $ctlab_product, 'quantity' => 1 ) ) ) );
		$ctlab_res  = ctlab_t_http(
			'POST',
			rest_url( 'wc/store/v1/checkout' ),
			$ctlab_login,
			array(
				'headers' => $ctlab_head,
				'body'    => wp_json_encode(
					array(
						'billing_address'  => $ctlab_address,
						'shipping_address' => array_diff_key( $ctlab_address, array( 'email' => 1 ) ),
						'payment_method'   => 'ctlab_test',
					)
				),
			)
		);
		$ctlab_json = json_decode( wp_remote_retrieve_body( $ctlab_res ), true );
		$ctlab_code = wp_remote_retrieve_response_code( $ctlab_res );
		ctlab_t_check( "{$ctlab_label}: Store API checkout refused ({$ctlab_code} " . ( $ctlab_json['code'] ?? '' ) . ')', 400 === $ctlab_code && 'woocommerce_rest_checkout_payment_method_disabled' === ( $ctlab_json['code'] ?? '' ) );

		// Classic checkout: add to cart, read the checkout form's nonce, post the form.
		$ctlab_cookies = array();
		$ctlab_add     = ctlab_t_http( 'GET', add_query_arg( 'add-to-cart', $ctlab_product, home_url( '/' ) ), $ctlab_login );
		$ctlab_cookies = array_merge( $ctlab_cookies, wp_remote_retrieve_cookies( $ctlab_add ) );
		$ctlab_page    = ctlab_t_http( 'GET', wc_get_checkout_url(), $ctlab_login, array( 'cookies' => $ctlab_cookies ) );
		$ctlab_nonce   = preg_match( '/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/', wp_remote_retrieve_body( $ctlab_page ), $ctlab_m ) ? $ctlab_m[1] : '';
		if ( '' === $ctlab_nonce ) {
			ctlab_t_check( "{$ctlab_label}: classic checkout form found (needs the checkout page to use the classic checkout)", false, 'No checkout nonce found; is the checkout page using the block checkout?' );
			continue;
		}
		$ctlab_post = ctlab_t_http(
			'POST',
			add_query_arg( 'wc-ajax', 'checkout', home_url( '/' ) ),
			$ctlab_login,
			array(
				'cookies' => $ctlab_cookies,
				'body'    => array(
					'billing_first_name'                 => 'CTLab',
					'billing_last_name'                  => 'Security',
					'billing_address_1'                  => '1 Test St',
					'billing_city'                       => 'New York',
					'billing_state'                      => 'NY',
					'billing_postcode'                   => '10001',
					'billing_country'                    => 'US',
					'billing_email'                      => 'ctlab-test-script@example.com',
					'billing_phone'                      => '5550001',
					'payment_method'                     => 'ctlab_test',
					'terms'                              => '1',
					'woocommerce-process-checkout-nonce' => $ctlab_nonce,
				),
			)
		);
		$ctlab_cj = json_decode( wp_remote_retrieve_body( $ctlab_post ), true );
		ctlab_t_check( "{$ctlab_label}: classic checkout POST refused (result " . ( $ctlab_cj['result'] ?? '?' ) . ': ' . trim( wp_strip_all_tags( $ctlab_cj['messages'] ?? '' ) ) . ')', 'failure' === ( $ctlab_cj['result'] ?? '' ) );
	}
	// Any order those attempts created (for example a Store API draft) must not be flagged; remove them.
	$ctlab_new_ids = wc_get_orders(
		array(
			'limit'  => -1,
			'return' => 'ids',
			'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'checkout-draft' ) ),
		)
	);
	$ctlab_flagged_new = 0;
	foreach ( $ctlab_new_ids as $ctlab_id ) {
		$ctlab_o = $ctlab_id > $ctlab_max_order ? wc_get_order( $ctlab_id ) : null;
		if ( $ctlab_o && in_array( $ctlab_o->get_billing_email(), array( 'ctlab-test-script@example.com', '' ), true ) && in_array( (int) $ctlab_o->get_customer_id(), array( 0, $ctlab_customer, $ctlab_manager ), true ) ) {
			$ctlab_flagged_new += CTLab_Orders::is_flagged( $ctlab_o ) ? 1 : 0;
			$GLOBALS['ctlab_t']['orders'][] = $ctlab_id;
			if ( '' === $ctlab_o->get_billing_email() ) {
				$ctlab_o->set_billing_email( 'ctlab-test-script@example.com' );
				$ctlab_o->save();
			}
		}
	}
	ctlab_t_check( 'none of the refused attempts produced a flagged or paid test order', 0 === $ctlab_flagged_new );

	/* ---------- 7. admin-post actions need a valid nonce and the capability ---------- */
	echo "\n== 7. admin-post actions: nonce and capability (real HTTP)\n";
	$ctlab_admin_login = ctlab_t_login( $ctlab_admin );
	$ctlab_real_id     = $ctlab_real->get_id();
	$ctlab_actions     = array(
		'ctlab_end'            => array(),
		'ctlab_delete_order'   => array( 'order_id' => $ctlab_real_id ),
		'ctlab_dismiss_notice' => array(),
	);
	foreach ( $ctlab_actions as $ctlab_action => $ctlab_extra ) {
		$ctlab_base    = add_query_arg( array_merge( array( 'action' => $ctlab_action ), $ctlab_extra ), admin_url( 'admin-post.php' ) );
		$ctlab_missing = wp_remote_retrieve_response_code( ctlab_t_http( 'GET', $ctlab_base, $ctlab_admin_login ) );
		$ctlab_wrong   = wp_remote_retrieve_response_code( ctlab_t_http( 'GET', add_query_arg( '_wpnonce', 'wrongnonce', $ctlab_base ), $ctlab_admin_login ) );
		$ctlab_nonce_action = 'ctlab_delete_order' === $ctlab_action ? 'ctlab_delete_order_' . $ctlab_real_id : $ctlab_action;
		$ctlab_cust_status  = wp_remote_retrieve_response_code( ctlab_t_http( 'GET', add_query_arg( '_wpnonce', ctlab_t_nonce( $ctlab_customer_login, $ctlab_nonce_action ), $ctlab_base ), $ctlab_customer_login ) );
		ctlab_t_check( "{$ctlab_action}: administrator with no nonce {$ctlab_missing}, wrong nonce {$ctlab_wrong}; customer with a valid nonce {$ctlab_cust_status}", 403 === $ctlab_missing && 403 === $ctlab_wrong && 403 === $ctlab_cust_status );
	}
	$ctlab_del = ctlab_t_http( 'GET', add_query_arg( '_wpnonce', ctlab_t_nonce( $ctlab_admin_login, 'ctlab_delete_order_' . $ctlab_real_id ), add_query_arg( array( 'action' => 'ctlab_delete_order', 'order_id' => $ctlab_real_id ), admin_url( 'admin-post.php' ) ) ), $ctlab_admin_login );
	ctlab_t_check( 'administrator with a valid nonce cannot delete a real order (' . wp_remote_retrieve_header( $ctlab_del, 'location' ) . ')', false !== strpos( (string) wp_remote_retrieve_header( $ctlab_del, 'location' ), 'not_test_order' ) && wc_get_order( $ctlab_real_id ) );

	/* ---------- 8. Start link over HTTP (T16) ---------- */
	echo "\n== 8. Start link: works once, then refused (T16, real HTTP)\n";
	$ctlab_start = json_decode(
		wp_remote_retrieve_body(
			ctlab_t_http(
				'POST',
				rest_url( 'ctlab/v1/session' ),
				$ctlab_admin_login,
				array(
					'headers' => array(
						'X-WP-Nonce'   => $ctlab_admin_login['nonces']['wp_rest'],
						'Content-Type' => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'items'  => array( array( 'product_id' => $ctlab_product, 'qty' => 1 ) ),
							'result' => 'processing',
						)
					),
				)
			)
		),
		true
	);
	$ctlab_url    = isset( $ctlab_start['start_url'] ) ? $ctlab_start['start_url'] : '';
	$ctlab_first  = wp_remote_retrieve_header( ctlab_t_http( 'GET', $ctlab_url, $ctlab_admin_login ), 'location' );
	$ctlab_second = wp_remote_retrieve_header( ctlab_t_http( 'GET', $ctlab_url, $ctlab_admin_login ), 'location' );
	$ctlab_guest  = wp_remote_retrieve_header( ctlab_t_http( 'GET', $ctlab_url, null ), 'location' );
	ctlab_t_check( "first use goes to the checkout ({$ctlab_first})", '' !== $ctlab_url && untrailingslashit( wc_get_checkout_url() ) === untrailingslashit( (string) $ctlab_first ) );
	ctlab_t_check( "second use is refused ({$ctlab_second})", false !== strpos( (string) $ctlab_second, 'ctlab_notice=link_used' ) );
	ctlab_t_check( "a logged-out visitor with the same link gets nothing ({$ctlab_guest})", untrailingslashit( home_url( '/' ) ) === untrailingslashit( (string) $ctlab_guest ) );
	ctlab_t_http( 'POST', rest_url( 'ctlab/v1/session/end' ), $ctlab_admin_login, array( 'headers' => array( 'X-WP-Nonce' => $ctlab_admin_login['nonces']['wp_rest'] ) ) );
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	wp_set_current_user( 0 );
	ctlab_t_cleanup();
}

echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
