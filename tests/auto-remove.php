<?php
/**
 * DEV ONLY (not shipped in the ZIP). Test T19: the auto-remove job.
 *
 * Proves the Action Scheduler job ctlab_cleanup_old_tests:
 * - is scheduled only when "Remove test orders after" is above 0, once (never duplicated);
 * - is removed when the setting is "Never";
 * - is not created by page loads (home page, Test Lab screen, a REST call);
 * - removes flagged test orders older than the setting and keeps newer ones and real orders.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\auto-remove.php
 *
 * Refuses to run if flagged test orders already exist. Restores the setting and the job as they were.
 * Localhost only.
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
ctlab_t_track_sessions();

if ( CTLab_Orders::count() > 0 ) {
	fwrite( STDERR, 'Refusing to run: ' . CTLab_Orders::count() . " flagged test orders already exist. Delete them first so this script cannot touch them.\n" );
	exit( 1 );
}

/**
 * Number of pending auto-remove jobs.
 *
 * @return int
 */
function ctlab_ar_jobs() {
	return count(
		as_get_scheduled_actions(
			array(
				'hook'     => 'ctlab_cleanup_old_tests',
				'group'    => 'ctlab',
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 20,
			),
			'ids'
		)
	);
}

$ctlab_had_job = ctlab_ar_jobs() > 0;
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
	ctlab_t_set_option( 'ctlab_settings', get_option( 'ctlab_settings', array() ) );
	$ctlab_admin = ctlab_t_admin_id();

	echo "\n== Scheduling\n";
	CTLab_Settings::update( array( 'auto_remove_days' => 0 ) );
	ctlab_t_check( '"Never" (0): no job', 0 === ctlab_ar_jobs() );
	CTLab_Settings::update( array( 'auto_remove_days' => 1 ) );
	ctlab_t_check( '1 day: one job scheduled (group ctlab, daily)', 1 === ctlab_ar_jobs() );
	CTLab_Settings::update( array( 'auto_remove_days' => 1 ) );
	CTLab_Settings::update( array( 'auto_remove_days' => 7 ) );
	ctlab_t_check( 'saving again and changing to 7 days keeps exactly one job', 1 === ctlab_ar_jobs() );
	CTLab_Settings::update( array( 'auto_remove_days' => 0 ) );
	ctlab_t_check( 'back to "Never": job removed', 0 === ctlab_ar_jobs() );

	echo "\n== Page loads never create the job\n";
	CTLab_Settings::update( array( 'auto_remove_days' => 1 ) );
	as_unschedule_all_actions( 'ctlab_cleanup_old_tests', array(), 'ctlab' );
	$ctlab_login = ctlab_t_login( $ctlab_admin );
	$ctlab_codes = array();
	foreach ( array( home_url( '/' ), admin_url( 'admin.php?page=ctlab' ), admin_url( 'index.php' ) ) as $ctlab_url ) {
		$ctlab_codes[] = wp_remote_retrieve_response_code( ctlab_t_http( 'GET', $ctlab_url, $ctlab_login ) );
	}
	$ctlab_codes[] = wp_remote_retrieve_response_code( ctlab_t_http( 'GET', rest_url( 'ctlab/v1/orders' ), $ctlab_login, array( 'headers' => array( 'X-WP-Nonce' => $ctlab_login['nonces']['wp_rest'] ) ) ) );
	ctlab_t_check( 'home page, Test Lab screen, Dashboard and a REST call (' . implode( ', ', $ctlab_codes ) . ') did not create the job', 0 === ctlab_ar_jobs() );

	echo "\n== Running the job\n";
	CTLab_Settings::update( array( 'auto_remove_days' => 0 ) );
	CTLab_Settings::update( array( 'auto_remove_days' => 1 ) );
	$ctlab_old_date = time() - 3 * DAY_IN_SECONDS;
	$ctlab_old      = array();
	$ctlab_new      = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$o = ctlab_t_order( $ctlab_admin, true );
		$o->set_date_created( $ctlab_old_date );
		$o->save();
		$ctlab_old[] = $o->get_id();
		$ctlab_new[] = ctlab_t_order( $ctlab_admin, true )->get_id();
	}
	$ctlab_real_old = ctlab_t_order( $ctlab_admin, false );
	$ctlab_real_old->set_date_created( $ctlab_old_date );
	$ctlab_real_old->save();
	echo '      old flagged ' . implode( ', ', $ctlab_old ) . ' | new flagged ' . implode( ', ', $ctlab_new ) . ' | old real ' . $ctlab_real_old->get_id() . "\n";

	$ctlab_ids = as_get_scheduled_actions(
		array(
			'hook'     => 'ctlab_cleanup_old_tests',
			'group'    => 'ctlab',
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		),
		'ids'
	);
	$ctlab_action = (int) reset( $ctlab_ids );
	// The same call WooCommerce > Status > Scheduled Actions > "Run" makes.
	ActionScheduler::runner()->process_action( $ctlab_action, 'ctlab-test' );
	ctlab_t_check( 'action #' . $ctlab_action . ' ran (status ' . ActionScheduler::store()->get_status( $ctlab_action ) . ')', 'complete' === ActionScheduler::store()->get_status( $ctlab_action ) );
	$ctlab_gone = array_filter(
		$ctlab_old,
		function ( $id ) {
			return ! wc_get_order( $id );
		}
	);
	$ctlab_kept = array_filter(
		$ctlab_new,
		function ( $id ) {
			return (bool) wc_get_order( $id );
		}
	);
	ctlab_t_check( 'old flagged orders removed (' . count( $ctlab_gone ) . ' of 3)', 3 === count( $ctlab_gone ) );
	ctlab_t_check( 'newer flagged orders kept (' . count( $ctlab_kept ) . ' of 3)', 3 === count( $ctlab_kept ) );
	ctlab_t_check( 'old real order kept', (bool) wc_get_order( $ctlab_real_old->get_id() ) );
	ctlab_t_check( 'the recurring job is scheduled again for tomorrow', 1 === ctlab_ar_jobs() );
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
