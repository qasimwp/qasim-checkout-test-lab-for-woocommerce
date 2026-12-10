<?php
/**
 * DEV ONLY (not shipped in the ZIP). Test T30: what uninstall.php removes and keeps.
 *
 * Makes sure each item uninstall.php must remove exists (adding test values where needed), runs
 * uninstall.php, checks the result, then restores every option, user meta row and the scheduled job
 * exactly as they were, and deletes the test order and user it created.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\uninstall-check.php
 *
 * Localhost only.
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );

global $wpdb;
$ctlab_had_job = as_has_scheduled_action( 'ctlab_cleanup_old_tests', null, 'ctlab' );
ctlab_t_on_undo(
	'job',
	function () use ( $ctlab_had_job ) {
		as_unschedule_all_actions( 'ctlab_cleanup_old_tests', array(), 'ctlab' );
		if ( $ctlab_had_job ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'ctlab_cleanup_old_tests', array(), 'ctlab' );
		}
	}
);

try {
	// Snapshot (restored at the end) and make sure every item exists.
	ctlab_t_set_option( 'ctlab_settings', get_option( 'ctlab_settings', array( 'result' => 'processing' ) ) );
	ctlab_t_set_option( 'ctlab_presets', get_option( 'ctlab_presets', array( array( 'id' => 'uninstall-test' ) ) ) );
	ctlab_t_set_option( 'ctlab_last_check', get_option( 'ctlab_last_check', array( 'time' => time() ) ) );
	ctlab_t_set_option( 'woocommerce_ctlab_test_settings', get_option( 'woocommerce_ctlab_test_settings', array( 'enabled' => 'yes' ) ) );
	ctlab_t_protect_usermeta( '_ctlab_session' );
	ctlab_t_protect_usermeta( '%ctlab_dismissed%' );

	$ctlab_user = ctlab_t_user( 'shop_manager' );
	update_user_meta( $ctlab_user, '_ctlab_session', array( 'id' => 'uninstall-test' ) );
	update_user_option( $ctlab_user, 'ctlab_dismissed_plugins_notice', 1 );
	update_user_option( $ctlab_user, 'ctlab_dismissed_first_run', 1 );
	if ( ! as_has_scheduled_action( 'ctlab_cleanup_old_tests', null, 'ctlab' ) ) {
		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'ctlab_cleanup_old_tests', array(), 'ctlab' );
	}
	$ctlab_order = ctlab_t_order( ctlab_t_admin_id(), true );

	$ctlab_count_meta = function ( $like ) use ( $wpdb ) {
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test check.
	};
	printf(
		"\nBefore uninstall: options %s | _ctlab_session rows %d | dismissal rows %d | job %s | flagged test order #%d\n",
		implode( ', ', array_map( function ( $o ) { return $o . '=' . ( false === get_option( $o ) ? 'missing' : 'present' ); }, array( 'ctlab_settings', 'ctlab_presets', 'ctlab_last_check', 'woocommerce_ctlab_test_settings' ) ) ),
		$ctlab_count_meta( '_ctlab_session' ),
		$ctlab_count_meta( '%ctlab_dismissed%' ),
		as_has_scheduled_action( 'ctlab_cleanup_old_tests', null, 'ctlab' ) ? 'scheduled' : 'none',
		$ctlab_order->get_id()
	);

	// Run uninstall.php the way WordPress does: with WP_UNINSTALL_PLUGIN defined.
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', 'qasim-checkout-test-lab-for-woocommerce/qasim-checkout-test-lab-for-woocommerce.php' );
	}
	include dirname( __DIR__ ) . '/uninstall.php';
	wp_cache_flush();

	echo "\n== After uninstall.php\n";
	foreach ( array( 'ctlab_settings', 'ctlab_presets', 'ctlab_last_check', 'woocommerce_ctlab_test_settings' ) as $ctlab_option ) {
		ctlab_t_check( "option {$ctlab_option} removed", false === get_option( $ctlab_option ) );
	}
	ctlab_t_check( 'all _ctlab_session user meta removed (every user)', 0 === $ctlab_count_meta( '_ctlab_session' ) );
	ctlab_t_check( '"Hide this message" choices removed', 0 === $ctlab_count_meta( '%ctlab_dismissed%' ) );
	ctlab_t_check( 'auto-remove job unscheduled', ! as_has_scheduled_action( 'ctlab_cleanup_old_tests', null, 'ctlab' ) );
	ctlab_t_check( 'test order #' . $ctlab_order->get_id() . ' kept (uninstall never deletes orders)', (bool) wc_get_order( $ctlab_order->get_id() ) && CTLab_Orders::is_flagged( wc_get_order( $ctlab_order->get_id() ) ) );
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() );
} finally {
	ctlab_t_cleanup();
}

echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
