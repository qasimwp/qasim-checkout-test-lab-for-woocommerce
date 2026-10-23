<?php
/**
 * DEV ONLY (not shipped in the ZIP). Regression test for "result card printed twice".
 *
 * The block Order Confirmation Status block runs woocommerce_before_thankyou itself, and our
 * render_block filter can also ask for the card. This replays every path that can ask for the
 * card or the checkout notice in one request and checks each is printed exactly once.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\card-once.php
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
	fwrite( STDERR, "Refusing to run: localhost only.\n" );
	exit( 1 );
}
require __DIR__ . '/ctlab-snapshot.php';

if ( ! class_exists( 'CTLab_Front' ) ) {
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
wp_set_current_user( $ctlab_admin ? (int) $ctlab_admin[0] : 0 );
CTLab_Front::register_for_testers();

$ctlab_pass = 0;
$ctlab_fail = 0;
$ctlab_order = null;

/**
 * Print PASS or FAIL.
 *
 * @param string $label Label.
 * @param bool   $ok    Result.
 * @return void
 */
function ctlab_card_check( $label, $ok ) {
	global $ctlab_pass, $ctlab_fail;
	$ok ? $ctlab_pass++ : $ctlab_fail++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . "\n";
}

try {
	$ctlab_order = wc_create_order( array( 'customer_id' => get_current_user_id() ) );
	$ctlab_order->save();
	CTLab_Orders::flag(
		$ctlab_order,
		array(
			'result'      => 'processing',
			'keep_stock'  => true,
			'send_emails' => false,
		)
	);
	add_filter( 'woocommerce_is_order_received_page', '__return_true' );
	set_query_var( 'order-received', $ctlab_order->get_id() );

	// Block confirmation: the Status block runs woocommerce_before_thankyou, then render_block filters its output.
	CTLab_Front::reset_printed();
	ob_start();
	do_action( 'woocommerce_before_thankyou', $ctlab_order->get_id() );
	$ctlab_html  = ob_get_clean();
	$ctlab_html  = CTLab_Front::render_block( '<div class="status">' . $ctlab_html . '</div>', array( 'blockName' => 'woocommerce/order-confirmation-status' ) );
	$ctlab_count = substr_count( $ctlab_html, 'class="ctlab-card"' );
	ctlab_card_check( "block confirmation (hook inside Status block + render_block): card printed {$ctlab_count} time(s)", 1 === $ctlab_count );

	// Classic confirmation: only woocommerce_before_thankyou; a second call in the same request must print nothing.
	CTLab_Front::reset_printed();
	ob_start();
	do_action( 'woocommerce_before_thankyou', $ctlab_order->get_id() );
	do_action( 'woocommerce_before_thankyou', $ctlab_order->get_id() );
	$ctlab_count = substr_count( ob_get_clean(), 'class="ctlab-card"' );
	ctlab_card_check( "classic confirmation (hook called twice): card printed {$ctlab_count} time(s)", 1 === $ctlab_count );

	// Checkout notice: classic hook and block filter in the same request.
	CTLab_Front::reset_printed();
	CTLab_Session::create(
		array(
			'result'      => 'processing',
			'keep_stock'  => true,
			'send_emails' => false,
			'items'       => array(),
			'coupon'      => '',
			'customer'    => CTLab_Settings::get_me(),
		)
	);
	remove_filter( 'woocommerce_is_order_received_page', '__return_true' );
	ob_start();
	do_action( 'woocommerce_before_checkout_form', null );
	$ctlab_html  = ob_get_clean();
	$ctlab_html .= CTLab_Front::render_block( '<div class="wc-block-checkout"></div>', array( 'blockName' => 'woocommerce/checkout' ) );
	$ctlab_html .= CTLab_Front::render_block( '<div class="wc-block-checkout"></div>', array( 'blockName' => 'woocommerce/checkout' ) );
	$ctlab_count = substr_count( $ctlab_html, 'class="ctlab-notice"' );
	ctlab_card_check( "checkout notice (classic hook + block filter twice): printed {$ctlab_count} time(s)", 1 === $ctlab_count );
} finally {
	CTLab_Session::end( 'manual' );
	if ( $ctlab_order ) {
		$ctlab_order->delete( true );
	}
}

printf( "TOTAL: %d passed, %d failed\n", $ctlab_pass, $ctlab_fail );
