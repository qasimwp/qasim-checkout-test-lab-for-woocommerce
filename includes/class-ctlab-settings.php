<?php
/**
 * Settings and the "Me" test customer.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitises and saves the ctlab_settings option.
 */
class CTLab_Settings {

	const OPTION = 'ctlab_settings';

	/**
	 * Allowed values for auto_remove_days.
	 *
	 * @var int[]
	 */
	const AUTO_REMOVE_CHOICES = array( 0, 1, 7, 30 );

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'result'           => 'processing',
			'keep_stock'       => true,
			'send_emails'      => true,
			'auto_remove_days' => 1,
			'last_preset'      => 'me',
			'show_help_link'   => true,
			'rated_dismissed'  => false,
			'success_count'    => 0,
			'last_run'         => array(),
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Merge changes into the saved settings and store them (not autoloaded).
	 *
	 * @param array $changes Keys to change.
	 * @return array The saved settings.
	 */
	public static function update( array $changes ) {
		$settings = self::sanitize( array_merge( self::get(), $changes ) );
		update_option( self::OPTION, $settings, false );
		if ( array_key_exists( 'auto_remove_days', $changes ) ) {
			// The auto-remove job is created or removed only when this setting is saved.
			CTLab_Cleanup::sync_schedule( $settings['auto_remove_days'] );
		}
		return $settings;
	}

	/**
	 * Whether the current user dismissed a one-time message ('plugins_notice' or 'first_run').
	 *
	 * @param string $which Message key.
	 * @return bool
	 */
	public static function is_dismissed( $which ) {
		return (bool) get_user_option( 'ctlab_dismissed_' . sanitize_key( $which ) );
	}

	/**
	 * Remember that the current user dismissed a one-time message.
	 *
	 * @param string $which Message key.
	 * @return void
	 */
	public static function dismiss( $which ) {
		$user_id = get_current_user_id();
		if ( $user_id ) {
			update_user_option( $user_id, 'ctlab_dismissed_' . sanitize_key( $which ), 1 );
		}
	}

	/**
	 * Sanitise a settings array. Unknown keys are dropped.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$out = self::defaults();

		if ( isset( $input['result'] ) && CTLab_Results::exists( (string) $input['result'] ) ) {
			$out['result'] = (string) $input['result'];
		}
		foreach ( array( 'keep_stock', 'send_emails', 'show_help_link', 'rated_dismissed' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = (bool) $input[ $key ];
			}
		}
		if ( isset( $input['auto_remove_days'] ) && in_array( (int) $input['auto_remove_days'], self::AUTO_REMOVE_CHOICES, true ) ) {
			$out['auto_remove_days'] = (int) $input['auto_remove_days'];
		}
		if ( isset( $input['last_preset'] ) ) {
			$out['last_preset'] = sanitize_key( $input['last_preset'] );
		}
		if ( isset( $input['success_count'] ) ) {
			$out['success_count'] = max( 0, (int) $input['success_count'] );
		}
		if ( isset( $input['last_run'] ) && is_array( $input['last_run'] ) ) {
			$out['last_run'] = self::sanitize_last_run( $input['last_run'] );
		}

		return $out;
	}

	/**
	 * Sanitise the remembered choices used by "Run again".
	 *
	 * @param array $run Raw last-run data.
	 * @return array
	 */
	private static function sanitize_last_run( array $run ) {
		$items = array();
		if ( isset( $run['items'] ) && is_array( $run['items'] ) ) {
			foreach ( array_slice( $run['items'], 0, 20 ) as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$items[] = array(
					'product_id'   => absint( $item['product_id'] ?? 0 ),
					'variation_id' => absint( $item['variation_id'] ?? 0 ),
					'qty'          => max( 1, min( 99, absint( $item['qty'] ?? 1 ) ) ),
				);
			}
		}
		return array(
			'items'    => $items,
			'coupon'   => isset( $run['coupon'] ) ? wc_format_coupon_code( (string) $run['coupon'] ) : '',
			'country'  => isset( $run['country'] ) ? strtoupper( sanitize_text_field( (string) $run['country'] ) ) : '',
			'state'    => isset( $run['state'] ) ? strtoupper( sanitize_text_field( (string) $run['state'] ) ) : '',
			'postcode' => isset( $run['postcode'] ) ? substr( sanitize_text_field( (string) $run['postcode'] ), 0, 100 ) : '',
		);
	}

	/**
	 * Build the "Me" test customer from the current user's billing details.
	 * Not stored; built on demand.
	 *
	 * @return array
	 */
	public static function get_me() {
		$user_id  = get_current_user_id();
		$user     = wp_get_current_user();
		$customer = new WC_Customer( $user_id );

		$country = $customer->get_billing_country();
		$state   = $customer->get_billing_state();
		if ( '' === $country ) {
			$country = WC()->countries->get_base_country();
			$state   = WC()->countries->get_base_state();
		}

		$email = $customer->get_billing_email();
		if ( '' === $email || ! is_email( $email ) ) {
			$email = $user->user_email;
		}

		$first = $customer->get_billing_first_name();
		$last  = $customer->get_billing_last_name();
		if ( '' === $first && '' === $last ) {
			$first = $user->first_name;
			$last  = $user->last_name;
		}

		return array(
			'first_name' => $first,
			'last_name'  => $last,
			'email'      => $email,
			'phone'      => $customer->get_billing_phone(),
			'address_1'  => $customer->get_billing_address_1(),
			'city'       => $customer->get_billing_city(),
			'state'      => $state,
			'postcode'   => $customer->get_billing_postcode(),
			'country'    => $country,
		);
	}
}
