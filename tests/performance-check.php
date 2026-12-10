<?php
/**
 * DEV ONLY (not shipped in the ZIP). Performance and readiness checks (T34 and spec section 10).
 *
 * Installs a temporary must-use plugin that reacts only to this script's own requests (they carry
 * the header X-CTLab-Probe). For each page it logs: database queries made from this plugin's files,
 * this plugin's scripts and styles on the page, and any outgoing HTTP request made from this plugin's
 * files. The must-use plugin and its log are removed at the end.
 *
 * Also checks: autoload of the plugin's options, the privacy policy text, that dismissed messages
 * stay hidden, and Preview speed with 20 cart lines.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\performance-check.php
 *
 * Localhost only.
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
ctlab_t_track_sessions();

$ctlab_mu_dir  = WPMU_PLUGIN_DIR;
$ctlab_mu_file = $ctlab_mu_dir . '/ctlab-perf-probe.php';
$ctlab_log     = WP_CONTENT_DIR . '/ctlab-perf-probe.log';
$ctlab_mu_made = ! is_dir( $ctlab_mu_dir );
if ( file_exists( $ctlab_mu_file ) ) {
	fwrite( STDERR, "Refusing to run: {$ctlab_mu_file} already exists.\n" );
	exit( 1 );
}

$ctlab_probe = <<<'PHP'
<?php
// TEMPORARY probe written by qasim-checkout-test-lab-for-woocommerce/tests/performance-check.php. Safe to delete.
if ( empty( $_SERVER['HTTP_X_CTLAB_PROBE'] ) ) {
	return;
}
$GLOBALS['ctlab_probe'] = array( 'queries' => 0, 'all' => 0, 'sample' => array(), 'http' => array() );
$GLOBALS['ctlab_probe_dir'] = wp_normalize_path( WP_PLUGIN_DIR . '/qasim-checkout-test-lab-for-woocommerce/' );
function ctlab_probe_from_plugin() {
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
		if ( isset( $frame['file'] ) && 0 === strpos( wp_normalize_path( $frame['file'] ), $GLOBALS['ctlab_probe_dir'] ) ) {
			return basename( $frame['file'] ) . ':' . $frame['line'];
		}
	}
	return '';
}
add_filter( 'query', function ( $sql ) {
	$GLOBALS['ctlab_probe']['all']++;
	$from = ctlab_probe_from_plugin();
	if ( '' !== $from ) {
		$GLOBALS['ctlab_probe']['queries']++;
		if ( count( $GLOBALS['ctlab_probe']['sample'] ) < 3 ) {
			$GLOBALS['ctlab_probe']['sample'][] = $from . ' ' . substr( preg_replace( '/\s+/', ' ', $sql ), 0, 90 );
		}
	}
	return $sql;
}, PHP_INT_MAX );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$from = ctlab_probe_from_plugin();
	if ( '' !== $from ) {
		$GLOBALS['ctlab_probe']['http'][] = $from . ' ' . $url;
	}
	return $pre;
}, PHP_INT_MAX, 3 );
add_action( 'shutdown', function () {
	$assets = array();
	foreach ( array( wp_scripts(), wp_styles() ) as $deps ) {
		foreach ( array_merge( (array) $deps->done, (array) $deps->queue ) as $handle ) {
			$src = isset( $deps->registered[ $handle ] ) ? (string) $deps->registered[ $handle ]->src : '';
			if ( 0 === strpos( $handle, 'ctlab' ) || false !== strpos( $src, 'qasim-checkout-test-lab-for-woocommerce' ) ) {
				$assets[ $handle ] = true;
			}
		}
	}
	$line = array(
		'uri'     => isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '',
		'user'    => get_current_user_id(),
		'queries' => $GLOBALS['ctlab_probe']['queries'],
		'all'     => $GLOBALS['ctlab_probe']['all'],
		'sample'  => $GLOBALS['ctlab_probe']['sample'],
		'assets'  => array_keys( $assets ),
		'http'    => $GLOBALS['ctlab_probe']['http'],
	);
	file_put_contents( WP_CONTENT_DIR . '/ctlab-perf-probe.log', wp_json_encode( $line ) . "\n", FILE_APPEND );
}, PHP_INT_MAX );
PHP;

/**
 * Remove the probe and its log.
 *
 * @return void
 */
function ctlab_perf_remove_probe() {
	global $ctlab_mu_file, $ctlab_log, $ctlab_mu_made, $ctlab_mu_dir;
	if ( file_exists( $ctlab_mu_file ) ) {
		unlink( $ctlab_mu_file );
	}
	if ( file_exists( $ctlab_log ) ) {
		unlink( $ctlab_log );
	}
	if ( $ctlab_mu_made && is_dir( $ctlab_mu_dir ) && 2 === count( scandir( $ctlab_mu_dir ) ) ) {
		rmdir( $ctlab_mu_dir );
	}
}
ctlab_t_on_undo( 'probe', 'ctlab_perf_remove_probe' );

/**
 * Fetch a page with the probe header and return the probe's log line and the HTML.
 *
 * @param string     $url   URL.
 * @param array|null $login Login.
 * @param string     $method Method.
 * @param array      $args  Extra args.
 * @return array { log: array, html: string, code: int, time: float }
 */
function ctlab_perf_fetch( $url, $login, $method = 'GET', array $args = array() ) {
	global $ctlab_log;
	if ( file_exists( $ctlab_log ) ) {
		unlink( $ctlab_log );
	}
	$args['headers'] = array_merge( isset( $args['headers'] ) ? $args['headers'] : array(), array( 'X-CTLab-Probe' => '1' ) );
	$t               = microtime( true );
	$res             = ctlab_t_http( $method, $url, $login, $args );
	$time            = microtime( true ) - $t;
	$lines           = file_exists( $ctlab_log ) ? file( $ctlab_log ) : array();
	$log             = $lines ? json_decode( end( $lines ), true ) : array();
	return array(
		'log'  => $log,
		'html' => wp_remote_retrieve_body( $res ),
		'code' => (int) wp_remote_retrieve_response_code( $res ),
		'time' => $time,
	);
}

try {
	if ( $ctlab_mu_made ) {
		wp_mkdir_p( $ctlab_mu_dir );
	}
	file_put_contents( $ctlab_mu_file, $ctlab_probe );
	echo "\nTemporary probe installed: {$ctlab_mu_file}\n";

	ctlab_t_protect_usermeta( '%ctlab_dismissed%' );
	ctlab_t_protect_usermeta( '_ctlab_session' );
	// The Checkout check run below saves its result; put the owner's last result back afterwards.
	ctlab_t_set_option( 'ctlab_last_check', get_option( 'ctlab_last_check' ) );
	$ctlab_admin    = ctlab_t_admin_id();
	$ctlab_customer = ctlab_t_user( 'customer' );
	$ctlab_cust     = ctlab_t_login( $ctlab_customer );
	$ctlab_adm      = ctlab_t_login( $ctlab_admin );
	$ctlab_pages    = array(
		'home'     => home_url( '/' ),
		'shop'     => wc_get_page_permalink( 'shop' ),
		'cart'     => wc_get_cart_url(),
		'checkout' => wc_get_checkout_url(),
		'product'  => get_permalink( ctlab_t_product_id() ),
	);

	echo "\n== Customer pages: no assets, no queries, no outgoing requests from this plugin (T34)\n";
	foreach ( array( 'logged-out visitor' => null, 'customer' => $ctlab_cust ) as $ctlab_who => $ctlab_login ) {
		foreach ( $ctlab_pages as $ctlab_name => $ctlab_url ) {
			$r       = ctlab_perf_fetch( $ctlab_url, $ctlab_login );
			// The temporary customer's own login name (ctlab_tmp_...) can be printed by the theme; it is not plugin output.
			$ctlab_html = $ctlab_login ? str_ireplace( get_userdata( $ctlab_customer )->user_login, '[temp customer]', $r['html'] ) : $r['html'];
			$in_html    = preg_match_all( '/.{0,60}(?:ctlab|qasim-checkout-test-lab-for-woocommerce).{0,60}/i', $ctlab_html, $ctlab_hits );
			if ( $in_html ) {
				$r['log']['sample'] = array_merge( isset( $r['log']['sample'] ) ? $r['log']['sample'] : array(), array_map( 'trim', $ctlab_hits[0] ) );
			}
			ctlab_t_check(
				sprintf( '%-18s %-8s HTTP %d: plugin queries %d (of %d), plugin assets %d, "ctlab" in HTML %d, outgoing requests %d', $ctlab_who, $ctlab_name, $r['code'], $r['log']['queries'] ?? -1, $r['log']['all'] ?? -1, count( $r['log']['assets'] ?? array( 1 ) ), $in_html, count( $r['log']['http'] ?? array() ) ),
				isset( $r['log']['queries'] ) && 0 === $r['log']['queries'] && empty( $r['log']['assets'] ) && 0 === $in_html && empty( $r['log']['http'] ),
				empty( $r['log']['sample'] ) ? '' : 'queries: ' . implode( ' | ', $r['log']['sample'] )
			);
		}
	}

	echo "\n== Admin screens outside Test Lab: no assets; only the one Plugins-screen notice\n";
	delete_user_option( $ctlab_admin, 'ctlab_dismissed_plugins_notice' );
	$ctlab_admin_pages = array(
		'Dashboard'       => admin_url( 'index.php' ),
		'Plugins'         => admin_url( 'plugins.php' ),
		'Orders'          => Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' ),
		'WC Settings'     => admin_url( 'admin.php?page=wc-settings' ),
		'Posts'           => admin_url( 'edit.php' ),
	);
	foreach ( $ctlab_admin_pages as $ctlab_name => $ctlab_url ) {
		$r       = ctlab_perf_fetch( $ctlab_url, $ctlab_adm );
		$notices = substr_count( $r['html'], 'ctlab-plugins-notice' );
		$expect  = 'Plugins' === $ctlab_name ? 1 : 0;
		ctlab_t_check( sprintf( '%-15s HTTP %d: plugin assets %d, Checkout Test Lab notices %d (expected %d)', $ctlab_name, $r['code'], count( $r['log']['assets'] ?? array( 1 ) ), $notices, $expect ), empty( $r['log']['assets'] ) && $expect === $notices && 200 === $r['code'] );
	}
	$r = ctlab_perf_fetch( admin_url( 'admin.php?page=ctlab' ), $ctlab_adm );
	ctlab_t_check( 'Test Lab screen loads its own assets (' . implode( ', ', $r['log']['assets'] ?? array() ) . ')', in_array( 'ctlab-admin', $r['log']['assets'] ?? array(), true ) );

	echo "\n== Dismissed messages stay hidden\n";
	$ctlab_dismiss = add_query_arg( array( 'action' => 'ctlab_dismiss_notice', '_wpnonce' => $ctlab_adm['nonces']['ctlab_dismiss_notice'] ), admin_url( 'admin-post.php' ) );
	ctlab_t_http( 'GET', $ctlab_dismiss, $ctlab_adm, array( 'headers' => array( 'Referer' => admin_url( 'plugins.php' ) ) ) );
	$ctlab_a = substr_count( ctlab_perf_fetch( admin_url( 'plugins.php' ), $ctlab_adm )['html'], 'ctlab-plugins-notice' );
	$ctlab_b = substr_count( ctlab_perf_fetch( admin_url( 'plugins.php' ), $ctlab_adm )['html'], 'ctlab-plugins-notice' );
	ctlab_t_check( "Plugins-screen notice after \"Hide this message\": shown {$ctlab_a} then {$ctlab_b} times on two later visits", 0 === $ctlab_a && 0 === $ctlab_b );
	delete_user_option( $ctlab_admin, 'ctlab_dismissed_first_run' );
	$ctlab_first = strpos( ctlab_perf_fetch( admin_url( 'admin.php?page=ctlab' ), $ctlab_adm )['html'], '"firstRun":true' );
	ctlab_t_http( 'POST', rest_url( 'ctlab/v1/settings' ), $ctlab_adm, array( 'headers' => array( 'X-WP-Nonce' => $ctlab_adm['nonces']['wp_rest'], 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'dismiss_first_run' => true ) ) ) );
	$ctlab_a = strpos( ctlab_perf_fetch( admin_url( 'admin.php?page=ctlab' ), $ctlab_adm )['html'], '"firstRun":false' );
	$ctlab_b = strpos( ctlab_perf_fetch( admin_url( 'admin.php?page=ctlab' ), $ctlab_adm )['html'], '"firstRun":false' );
	ctlab_t_check( 'first-run panel: shown before "Hide these tips", hidden on the next two visits', false !== $ctlab_first && false !== $ctlab_a && false !== $ctlab_b );

	echo "\n== Privacy policy text\n";
	$r = ctlab_perf_fetch( admin_url( 'options-privacy.php?tab=policyguide' ), $ctlab_adm );
	ctlab_t_check( 'Settings > Privacy > Policy Guide shows the plugin\'s text', false !== strpos( $r['html'], 'Checkout Test Lab stores test-customer details you enter and test orders you create on your own site only. It sends no data anywhere.' ) );

	echo "\n== Outgoing requests from the plugin while it works (admin)\n";
	$ctlab_http = array();
	$ctlab_head = array(
		'X-WP-Nonce'   => $ctlab_adm['nonces']['wp_rest'],
		'Content-Type' => 'application/json',
	);
	$ctlab_calls = array(
		array( 'GET', admin_url( 'admin.php?page=ctlab' ), array() ),
		array( 'POST', rest_url( 'ctlab/v1/check' ), array( 'headers' => $ctlab_head ) ),
		array( 'GET', rest_url( 'ctlab/v1/products' ) . '?search=a', array( 'headers' => $ctlab_head ) ),
		array( 'GET', rest_url( 'ctlab/v1/orders' ), array( 'headers' => $ctlab_head ) ),
		array( 'POST', rest_url( 'ctlab/v1/preview' ), array( 'headers' => $ctlab_head, 'body' => wp_json_encode( array( 'items' => array( array( 'product_id' => ctlab_t_product_id(), 'qty' => 1 ) ), 'address' => array( 'country' => 'US', 'state' => 'NY' ) ) ) ) ),
	);
	foreach ( $ctlab_calls as $ctlab_call ) {
		$r          = ctlab_perf_fetch( $ctlab_call[1], $ctlab_adm, $ctlab_call[0], $ctlab_call[2] );
		$ctlab_http = array_merge( $ctlab_http, $r['log']['http'] ?? array() );
	}
	ctlab_t_check( 'no outgoing HTTP request from the plugin\'s files on the Test Lab screen, Checkout check, product search, Test orders and Preview', empty( $ctlab_http ), implode( ' | ', $ctlab_http ) );

	echo "\n== Options are not autoloaded\n";
	global $wpdb;
	foreach ( array( 'ctlab_settings', 'ctlab_presets', 'ctlab_last_check' ) as $ctlab_option ) {
		$ctlab_auto = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $ctlab_option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test check.
		ctlab_t_check( "{$ctlab_option}: autoload = " . ( null === $ctlab_auto ? '(option not created; the plugin never creates presets in v1.0)' : $ctlab_auto ), null === $ctlab_auto || in_array( $ctlab_auto, array( 'no', 'off' ), true ) );
	}

	echo "\n== Preview speed, 20 cart lines (limit 3 s)\n";
	$ctlab_items = array();
	for ( $i = 0; $i < 20; $i++ ) {
		$ctlab_items[] = array( 'product_id' => ctlab_t_product_id(), 'qty' => 1 + $i % 3 );
	}
	$ctlab_times = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$r             = ctlab_perf_fetch( rest_url( 'ctlab/v1/preview' ), $ctlab_adm, 'POST', array( 'headers' => $ctlab_head, 'body' => wp_json_encode( array( 'items' => $ctlab_items, 'address' => array( 'country' => 'US', 'state' => 'NY', 'postcode' => '10001' ) ) ) ) );
		$ctlab_times[] = sprintf( '%.2f s (HTTP %d)', $r['time'], $r['code'] );
		$ctlab_slow    = max( isset( $ctlab_slow ) ? $ctlab_slow : 0, $r['time'] );
	}
	ctlab_t_check( 'Preview with 20 lines, every run under 3 s (whole HTTP request, WordPress start-up included): ' . implode( ', ', $ctlab_times ), $ctlab_slow < 3.0 );

	// For comparison: a plain REST call (start-up cost only) and the Preview work alone in this process.
	$ctlab_base = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$ctlab_base[] = sprintf( '%.2f s', ctlab_perf_fetch( rest_url( 'ctlab/v1/orders' ), $ctlab_adm, 'GET', array( 'headers' => $ctlab_head ) )['time'] );
	}
	echo '      for comparison, GET /ctlab/v1/orders over HTTP: ' . implode( ', ', $ctlab_base ) . "\n";
	wp_set_current_user( $ctlab_admin );
	$ctlab_inproc = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$ctlab_request = new WP_REST_Request( 'POST', '/ctlab/v1/preview' );
		$ctlab_request->set_header( 'content-type', 'application/json' );
		$ctlab_request->set_body( wp_json_encode( array( 'items' => $ctlab_items, 'address' => array( 'country' => 'US', 'state' => 'NY', 'postcode' => '10001' ) ) ) );
		$t              = microtime( true );
		$ctlab_status   = rest_do_request( $ctlab_request )->get_status();
		$ctlab_inproc[] = sprintf( '%.2f s (%d)', microtime( true ) - $t, $ctlab_status );
	}
	wp_set_current_user( 0 );
	echo '      Preview work alone, in this process after start-up: ' . implode( ', ', $ctlab_inproc ) . "\n";
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() );
} finally {
	ctlab_t_cleanup();
}

ctlab_t_check( 'temporary probe and its log removed (' . ( file_exists( $ctlab_mu_file ) || file_exists( $ctlab_log ) ? 'still present' : 'gone' ) . ')', ! file_exists( $ctlab_mu_file ) && ! file_exists( $ctlab_log ) );
echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
