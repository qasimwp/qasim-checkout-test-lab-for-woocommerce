<?php
/**
 * Uninstall: remove the plugin's settings, saved check, test sessions and scheduled job.
 * Test orders are kept (they are real WooCommerce orders; delete them from the Test orders tab first).
 *
 * @package CheckoutTestLab
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ctlab_settings' );
delete_option( 'ctlab_presets' );
delete_option( 'ctlab_last_check' );

// WooCommerce stores this if someone presses Enable on our payment method; the plugin never writes it.
delete_option( 'woocommerce_ctlab_test_settings' );

// Test sessions of every user.
delete_metadata( 'user', 0, '_ctlab_session', '', true );

// "Hide this message" choices (per-user options on this site).
global $wpdb;
foreach ( array( 'ctlab_dismissed_plugins_notice', 'ctlab_dismissed_first_run' ) as $ctlab_key ) {
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . $ctlab_key, '', true );
}

// The auto-remove job.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'ctlab_cleanup_old_tests', array(), 'ctlab' );
}
