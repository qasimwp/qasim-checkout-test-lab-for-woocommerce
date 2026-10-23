<?php
/**
 * DEV ONLY (not shipped in the ZIP). Include right after the localhost check in a test script.
 *
 * Snapshots the WooCommerce session rows and the "Hide this message" choices, and puts them back
 * at shutdown. Running a script from the command line as a logged-in user makes WooCommerce save an
 * empty guest session row when PHP shuts down, after the script's own checks; this removes it.
 * The callback is registered after WordPress's own shutdown hook, so it runs after that save.
 *
 * @package CheckoutTestLab
 */

$GLOBALS['ctlab_snap'] = array(
	'sessions'  => $GLOBALS['wpdb']->get_col( "SELECT session_key FROM {$GLOBALS['wpdb']->prefix}woocommerce_sessions" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test snapshot.
	'dismissed' => $GLOBALS['wpdb']->get_results( "SELECT user_id, meta_key, meta_value FROM {$GLOBALS['wpdb']->usermeta} WHERE meta_key LIKE '%ctlab\\_dismissed\\_%'", ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test snapshot.
);

register_shutdown_function(
	static function () {
		global $wpdb;
		$snap    = $GLOBALS['ctlab_snap'];
		$created = array_diff( $wpdb->get_col( "SELECT session_key FROM {$wpdb->prefix}woocommerce_sessions" ), $snap['sessions'] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test restore.
		foreach ( $created as $key ) {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test restore.
		}
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '%ctlab\\_dismissed\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test restore.
		foreach ( $snap['dismissed'] as $row ) {
			$wpdb->insert( $wpdb->usermeta, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Dev test restore.
		}
		wp_cache_flush();
		echo 'snapshot restored: ' . count( $created ) . ' new WooCommerce session row(s) removed, ' . count( $snap['dismissed'] ) . " \"Hide this message\" row(s) put back\n";
	}
);
