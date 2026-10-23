<?php
/**
 * Batched deletion of test orders and the auto-remove job.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deletes flagged test orders only.
 */
class CTLab_Cleanup {

	const HOOK  = 'ctlab_cleanup_old_tests';
	const GROUP = 'ctlab';

	/**
	 * Register the scheduled-action handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_scheduled' ) );
	}

	/**
	 * Delete the next batch of flagged test orders.
	 *
	 * Always fetches from the start of the set (never an offset), because the set
	 * shrinks as orders are deleted. Each order is re-checked before deletion.
	 *
	 * @param int $limit  Orders per batch.
	 * @param int $before Only orders created before this Unix time; 0 for all.
	 * @return array { deleted: int, remaining: int }
	 * @throws Exception Re-thrown after rolling back the batch if WooCommerce fails to delete an order.
	 */
	public static function delete_batch( $limit = 25, $before = 0 ) {
		$args = CTLab_Orders::query_args(
			array(
				'limit'   => max( 1, (int) $limit ),
				'return'  => 'ids',
				'orderby' => 'date',
				'order'   => 'ASC',
			),
			$before
		);

		$deleted = 0;
		$ids     = (array) wc_get_orders( $args );

		// One transaction per batch (WooCommerce's own helper). Each order delete runs about
		// 200 queries; committing them together is many times faster on disk-bound databases.
		wc_transaction_query( 'start' );
		try {
			foreach ( $ids as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( CTLab_Orders::is_flagged( $order ) && $order->delete( true ) ) {
					++$deleted;
				}
			}
		} catch ( Exception $e ) {
			wc_transaction_query( 'rollback' );
			throw $e;
		}
		wc_transaction_query( 'commit' );

		return array(
			'deleted'   => $deleted,
			'remaining' => CTLab_Orders::count( $before ),
		);
	}

	/**
	 * Scheduled job: delete flagged orders older than the chosen number of days,
	 * up to 10 batches per run.
	 *
	 * @return void
	 */
	public static function run_scheduled() {
		$days = (int) CTLab_Settings::get()['auto_remove_days'];
		if ( $days <= 0 ) {
			self::sync_schedule( 0 );
			return;
		}

		$before = time() - $days * DAY_IN_SECONDS;
		for ( $i = 0; $i < 10; $i++ ) {
			$result = self::delete_batch( 25, $before );
			if ( 0 === $result['deleted'] || 0 === $result['remaining'] ) {
				break;
			}
		}
	}

	/**
	 * Create or remove the daily job to match the setting. Called only when settings are saved.
	 *
	 * @param int $days Auto-remove days; 0 means never.
	 * @return void
	 */
	public static function sync_schedule( $days ) {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		if ( (int) $days > 0 ) {
			if ( ! as_has_scheduled_action( self::HOOK, null, self::GROUP ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), self::GROUP );
			}
			return;
		}
		as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
	}
}
