<?php
/**
 * DEV ONLY (not shipped in the ZIP). Loads a clean copy of the plugin (unzipped from the built ZIP)
 * in place of this development folder, for this process only, and reports every PHP notice,
 * warning or deprecation raised from the copy's files while WordPress loads it, the Test Lab
 * screen renders and the REST routes run.
 *
 * Run from the plugin folder, after unzipping the ZIP into wp-content\plugins\<folder>:
 *   D:\xampp\php\php.exe tests\clean-copy-check.php <folder>
 * where <folder> is the copy's path under wp-content\plugins, for example
 *   ctlab-clean-copy\qasim-checkout-test-lab-for-woocommerce
 *
 * The active plugins option is filtered in memory only; nothing is activated or deactivated.
 *
 * @package CheckoutTestLab
 */

if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( "Usage: php tests/clean-copy-check.php <folder under wp-content/plugins>\n" );
}

$ctlab_copy_slug = trim( str_replace( '\\', '/', $argv[1] ), '/' );
$ctlab_copy_dir  = str_replace( '\\', '/', dirname( __DIR__, 2 ) ) . '/' . $ctlab_copy_slug . '/';
if ( ! is_file( $ctlab_copy_dir . 'qasim-checkout-test-lab-for-woocommerce.php' ) ) {
	exit( "No plugin main file in {$ctlab_copy_dir}\n" );
}

// Record every PHP error raised from the copy's files (called whatever error_reporting says).
$GLOBALS['ctlab_cc_errors'] = array();
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Dev test: collects notices.
	static function ( $no, $str, $file, $line ) use ( $ctlab_copy_dir ) {
		if ( 0 === strpos( str_replace( '\\', '/', $file ), $ctlab_copy_dir ) ) {
			$GLOBALS['ctlab_cc_errors'][] = "[{$no}] {$str} at " . substr( str_replace( '\\', '/', $file ), strlen( $ctlab_copy_dir ) ) . ":{$line}";
		}
		return false;
	}
);

// Swap the development plugin for the copy in the active plugins list, in memory only.
$GLOBALS['wp_filter']['option_active_plugins'][10][] = array(
	'function'      => static function ( $plugins ) use ( $ctlab_copy_slug ) {
		foreach ( (array) $plugins as $i => $plugin ) {
			if ( 'qasim-checkout-test-lab-for-woocommerce/qasim-checkout-test-lab-for-woocommerce.php' === $plugin ) {
				$plugins[ $i ] = $ctlab_copy_slug . '/qasim-checkout-test-lab-for-woocommerce.php';
			}
		}
		return $plugins;
	},
	'accepted_args' => 1,
);

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
// Load as an admin request so the plugin registers its admin hooks (it does so only when is_admin()).
define( 'WP_ADMIN', true );
require dirname( __DIR__, 4 ) . '/wp-load.php';
require __DIR__ . '/ctlab-test-helpers.php';
require __DIR__ . '/ctlab-snapshot.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
echo "\n";

try {
	ctlab_t_check( 'WP_DEBUG is on', defined( 'WP_DEBUG' ) && WP_DEBUG );
	ctlab_t_check( 'the copy is the one loaded (' . $ctlab_copy_slug . ')', 0 === strpos( wp_normalize_path( CTLAB_DIR ), wp_normalize_path( $ctlab_copy_dir ) ) );

	ctlab_t_track_sessions();
	ctlab_t_set_option( 'ctlab_last_check', get_option( 'ctlab_last_check' ) );
	ctlab_t_protect_usermeta( '_ctlab_session' );
	wp_set_current_user( ctlab_t_admin_id() );

	// Test Lab screen: menu, assets and page markup.
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	do_action( 'admin_menu' );
	$ctlab_hook = get_plugin_page_hookname( 'ctlab', 'woocommerce' );
	// Like wp-admin does before printing a screen; without it WooCommerce and core code log "non-object" notices.
	set_current_screen( $ctlab_hook );
	do_action( 'admin_enqueue_scripts', $ctlab_hook );
	ob_start();
	CTLab_Admin::render();
	$ctlab_html = ob_get_clean();
	ctlab_t_check( 'Test Lab screen renders and loads admin.js from the copy', false !== strpos( $ctlab_html, 'id="ctlab-app"' ) && false !== strpos( wp_scripts()->registered['ctlab-admin']->src, $ctlab_copy_slug ) );

	// REST routes.
	$ctlab_pid = ctlab_t_product_id();
	$ctlab_req = array(
		array( 'GET', '/ctlab/v1/products', array( 'search' => 'a' ) ),
		array( 'GET', '/ctlab/v1/orders', array() ),
		array( 'POST', '/ctlab/v1/check', array() ),
		array(
			'POST',
			'/ctlab/v1/preview',
			array(
				'items'   => array(
					array(
						'product_id'   => $ctlab_pid,
						'variation_id' => 0,
						'qty'          => 1,
					),
				),
				'address' => array(
					'country'  => 'US',
					'state'    => 'NY',
					'postcode' => '10001',
				),
			),
		),
	);
	foreach ( $ctlab_req as $ctlab_r ) {
		$ctlab_request = new WP_REST_Request( $ctlab_r[0], $ctlab_r[1] );
		if ( 'GET' === $ctlab_r[0] ) {
			$ctlab_request->set_query_params( $ctlab_r[2] );
		} else {
			$ctlab_request->set_header( 'content-type', 'application/json' );
			$ctlab_request->set_body( wp_json_encode( (object) $ctlab_r[2] ) );
		}
		$ctlab_status = rest_do_request( $ctlab_request )->get_status();
		ctlab_t_check( "{$ctlab_r[0]} {$ctlab_r[1]} returns {$ctlab_status}", 200 === $ctlab_status );
	}

	ctlab_t_check( 'no PHP notice, warning or deprecation from the copy (' . count( $GLOBALS['ctlab_cc_errors'] ) . ')', array() === $GLOBALS['ctlab_cc_errors'], implode( "\n      ", $GLOBALS['ctlab_cc_errors'] ) );
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
} finally {
	wp_set_current_user( 0 );
	ctlab_t_cleanup();
}

echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
exit( $GLOBALS['ctlab_t']['fail'] ? 1 : 0 );
