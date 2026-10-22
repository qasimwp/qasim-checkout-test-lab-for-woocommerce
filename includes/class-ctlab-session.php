<?php
/**
 * The test session: one per user, stored in user meta.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates, reads and ends test sessions.
 */
class CTLab_Session {

	const META_KEY = '_ctlab_session';

	/**
	 * Profile meta keys that WooCommerce may write after a checkout.
	 * The block checkout (Store API) saves the order address to the account with no filter,
	 * so these values are saved when a test starts and put back afterwards.
	 */
	const PROFILE_PATTERN = '#^(billing_|shipping_|_wc_billing/|_wc_shipping/)#';

	/**
	 * Per-request cache of live sessions, keyed by user ID. False means "no live session".
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Session lifetime in seconds.
	 *
	 * @return int
	 */
	public static function lifetime() {
		/**
		 * Filters how long a test session lasts, in seconds. Default 1800 (30 minutes).
		 * Used by manual test T17 to shorten sessions.
		 *
		 * @param int $seconds Lifetime in seconds.
		 */
		return max( 60, (int) apply_filters( 'ctlab_session_lifetime', 30 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Start-link token lifetime in seconds.
	 *
	 * @return int
	 */
	public static function token_lifetime() {
		/**
		 * Filters how long a start link stays valid, in seconds. Default 300 (5 minutes).
		 *
		 * @param int $seconds Lifetime in seconds.
		 */
		return max( 10, (int) apply_filters( 'ctlab_token_lifetime', 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Get the current user's live session.
	 *
	 * A session is live only if the user is logged in, can manage WooCommerce,
	 * and the session has not expired. An expired session is cleaned up here.
	 *
	 * @return array|null
	 */
	public static function get() {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! current_user_can( 'manage_woocommerce' ) ) {
			return null;
		}
		if ( isset( self::$cache[ $user_id ] ) ) {
			return false === self::$cache[ $user_id ] ? null : self::$cache[ $user_id ];
		}

		$session = get_user_meta( $user_id, self::META_KEY, true );
		if ( ! is_array( $session ) || empty( $session['id'] ) ) {
			self::$cache[ $user_id ] = false;
			return null;
		}

		if ( (int) $session['expires'] <= time() ) {
			self::cleanup( $user_id, $session );
			return null;
		}

		self::$cache[ $user_id ] = $session;
		return $session;
	}

	/**
	 * Whether the current user has a live session.
	 *
	 * @return bool
	 */
	public static function is_live() {
		return null !== self::get();
	}

	/**
	 * Create a session for the current user, replacing any existing one.
	 *
	 * @param array $data Validated data: result, keep_stock, send_emails, items, coupon, customer.
	 * @return array { session: array, token: string } The plain token is returned once and never stored.
	 */
	public static function create( array $data ) {
		$user_id = get_current_user_id();

		// End any previous session first so its profile snapshot is restored.
		$old = get_user_meta( $user_id, self::META_KEY, true );
		if ( is_array( $old ) && ! empty( $old['id'] ) ) {
			self::cleanup( $user_id, $old );
		}

		$now     = time();
		$token   = bin2hex( random_bytes( 32 ) );
		$session = array(
			'id'            => bin2hex( random_bytes( 8 ) ),
			'created'       => $now,
			'expires'       => $now + self::lifetime(),
			'token_hash'    => self::hash_token( $token ),
			'token_expires' => $now + self::token_lifetime(),
			'token_used'    => false,
			'result'        => (string) $data['result'],
			'keep_stock'    => (bool) $data['keep_stock'],
			'send_emails'   => (bool) $data['send_emails'],
			'items'         => $data['items'],
			'coupon'        => (string) $data['coupon'],
			'customer'      => $data['customer'],
			'order_id'      => 0,
			'profile'       => self::snapshot_profile( $user_id ),
		);

		update_user_meta( $user_id, self::META_KEY, $session );
		self::$cache[ $user_id ] = $session;

		return array(
			'session' => $session,
			'token'   => $token,
		);
	}

	/**
	 * Check a start-link token against the live session.
	 *
	 * @param string $token Plain token from the URL.
	 * @return string 'ok', 'no_session', 'used', 'expired' or 'invalid'.
	 */
	public static function check_token( $token ) {
		$session = self::get();
		if ( null === $session ) {
			return 'no_session';
		}
		if ( ! hash_equals( (string) $session['token_hash'], self::hash_token( (string) $token ) ) ) {
			return 'invalid';
		}
		if ( ! empty( $session['token_used'] ) ) {
			return 'used';
		}
		if ( (int) $session['token_expires'] <= time() ) {
			return 'expired';
		}
		return 'ok';
	}

	/**
	 * Mark the start-link token as used.
	 *
	 * @return void
	 */
	public static function mark_token_used() {
		self::patch( array( 'token_used' => true ) );
	}

	/**
	 * Remember the order created by this session.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function set_order_id( $order_id ) {
		self::patch( array( 'order_id' => (int) $order_id ) );
	}

	/**
	 * End the current user's session and restore the profile snapshot.
	 *
	 * @param string $reason Why the session ended: 'order', 'manual', 'replaced' or 'expired'. Kept for hooks.
	 * @return void
	 */
	public static function end( $reason ) {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}
		$session = get_user_meta( $user_id, self::META_KEY, true );
		if ( is_array( $session ) && ! empty( $session['id'] ) ) {
			self::cleanup( $user_id, $session );

			/**
			 * Fires after a test session ends.
			 *
			 * @param string $reason  Why the session ended.
			 * @param int    $user_id User ID.
			 */
			do_action( 'ctlab_session_ended', (string) $reason, $user_id );
		}
	}

	/**
	 * Put back the saved billing and shipping profile of the current session.
	 * Used after a block checkout order, which writes the order address to the account.
	 *
	 * @return void
	 */
	public static function restore_profile() {
		$session = self::get();
		if ( null !== $session ) {
			self::apply_profile( get_current_user_id(), $session['profile'] ?? array() );
		}
	}

	/**
	 * Restore the profile snapshot and delete the session meta.
	 *
	 * @param int   $user_id User ID.
	 * @param array $session Stored session.
	 * @return void
	 */
	private static function cleanup( $user_id, array $session ) {
		if ( isset( $session['profile'] ) && is_array( $session['profile'] ) ) {
			self::apply_profile( $user_id, $session['profile'] );
		}
		delete_user_meta( $user_id, self::META_KEY );
		self::$cache[ $user_id ] = false;
	}

	/**
	 * Merge changes into the stored session.
	 *
	 * @param array $changes Keys to change.
	 * @return void
	 */
	private static function patch( array $changes ) {
		$session = self::get();
		if ( null === $session ) {
			return;
		}
		$user_id = get_current_user_id();
		$session = array_merge( $session, $changes );
		update_user_meta( $user_id, self::META_KEY, $session );
		self::$cache[ $user_id ] = $session;
	}

	/**
	 * HMAC of a start-link token.
	 *
	 * @param string $token Plain token.
	 * @return string
	 */
	private static function hash_token( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Read the user's billing and shipping profile meta.
	 *
	 * @param int $user_id User ID.
	 * @return array Meta key => raw stored value.
	 */
	private static function snapshot_profile( $user_id ) {
		$snapshot = array();
		foreach ( (array) get_user_meta( $user_id ) as $key => $values ) {
			if ( preg_match( self::PROFILE_PATTERN, (string) $key ) && isset( $values[0] ) ) {
				$snapshot[ $key ] = maybe_unserialize( $values[0] );
			}
		}
		return $snapshot;
	}

	/**
	 * Make the user's profile meta equal to a snapshot.
	 *
	 * @param int   $user_id  User ID.
	 * @param array $snapshot Meta key => value.
	 * @return void
	 */
	private static function apply_profile( $user_id, array $snapshot ) {
		$current = self::snapshot_profile( $user_id );
		foreach ( $current as $key => $value ) {
			if ( ! array_key_exists( $key, $snapshot ) ) {
				delete_user_meta( $user_id, $key );
			}
		}
		foreach ( $snapshot as $key => $value ) {
			if ( ! preg_match( self::PROFILE_PATTERN, (string) $key ) ) {
				continue;
			}
			if ( ! array_key_exists( $key, $current ) || $current[ $key ] !== $value ) {
				update_user_meta( $user_id, $key, $value );
			}
		}
	}
}
