<?php
/**
 * Checkout check: twelve read-only checks of store settings that can stop customers paying.
 *
 * Option reads and cheap WooCommerce calls only. No requests to the site itself,
 * no remote requests, no scans of all products.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the checks, builds the verdict and remembers the last run.
 */
class CTLab_Store_Check {

	const OPTION = 'ctlab_last_check';

	/**
	 * Run all checks, compare with the last run, save, and return the REST response.
	 *
	 * @return array { verdict, status, checked_at, checked_at_text, checks[], changed[] }
	 */
	public static function run() {
		$checks   = self::checks();
		$verdict  = self::verdict( $checks );
		$previous = get_option( self::OPTION, array() );
		$changed  = self::changed( $checks, is_array( $previous ) && isset( $previous['results'] ) && is_array( $previous['results'] ) ? $previous['results'] : array() );
		$now      = time();

		$results = array();
		foreach ( $checks as $check ) {
			$results[ $check['code'] ] = $check['status'];
		}
		update_option(
			self::OPTION,
			array(
				'time'    => $now,
				'results' => $results,
				'verdict' => $verdict['sentence'],
				'status'  => $verdict['status'],
			),
			false
		);

		return array(
			'verdict'         => $verdict['sentence'],
			'status'          => $verdict['status'],
			'checked_at'      => $now,
			'checked_at_text' => self::format_time( $now ),
			'checks'          => $checks,
			'changed'         => $changed,
		);
	}

	/**
	 * All twelve checks in order.
	 *
	 * @return array[]
	 */
	public static function checks() {
		return array(
			self::check_checkout_page(),
			self::check_cart_page(),
			self::check_payment_enabled(),
			self::check_gateway_test_mode(),
			self::check_shipping_coverage(),
			self::check_zone_methods(),
			self::check_guest_checkout(),
			self::check_store_basics(),
			self::check_tax_rates(),
			self::check_purchasable_product(),
			self::check_https(),
			self::check_cache_plugin(),
		);
	}

	/**
	 * Verdict sentence and overall status.
	 *
	 * @param array[] $checks Check results.
	 * @return array { sentence, status, fails, warns }
	 */
	public static function verdict( array $checks ) {
		$fails = 0;
		$warns = 0;
		foreach ( $checks as $check ) {
			if ( 'fail' === $check['status'] ) {
				++$fails;
			} elseif ( 'warn' === $check['status'] ) {
				++$warns;
			}
		}

		if ( $fails > 0 ) {
			/* translators: %d: number of problems. */
			$sentence = sprintf( _n( '%d thing could stop customers paying.', '%d things could stop customers paying.', $fails, 'qasim-checkout-test-lab-for-woocommerce' ), $fails );
			$status   = 'fail';
		} elseif ( $warns > 0 ) {
			/* translators: %d: number of warnings. */
			$sentence = sprintf( _n( 'Your checkout works, but %d thing deserves a look.', 'Your checkout works, but %d things deserve a look.', $warns, 'qasim-checkout-test-lab-for-woocommerce' ), $warns );
			$status   = 'warn';
		} else {
			$sentence = __( 'Your checkout looks ready.', 'qasim-checkout-test-lab-for-woocommerce' );
			$status   = 'pass';
		}

		return array(
			'sentence' => $sentence,
			'status'   => $status,
			'fails'    => $fails,
			'warns'    => $warns,
		);
	}

	/**
	 * Checks whose status differs from the previous run.
	 *
	 * @param array[] $checks   Current results.
	 * @param array   $previous Previous results: code => status.
	 * @return string[]
	 */
	public static function changed( array $checks, array $previous ) {
		$changed = array();
		foreach ( $checks as $check ) {
			if ( isset( $previous[ $check['code'] ] ) && $previous[ $check['code'] ] !== $check['status'] ) {
				$changed[] = sprintf(
					/* translators: 1: check title, 2: new status, 3: old status. */
					__( '%1$s is now %2$s (was %3$s)', 'qasim-checkout-test-lab-for-woocommerce' ),
					$check['title'],
					self::status_label( $check['status'] ),
					self::status_label( (string) $previous[ $check['code'] ] )
				);
			}
		}
		return $changed;
	}

	/**
	 * Word for a status.
	 *
	 * @param string $status pass, warn, fail or info.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pass' => __( 'OK', 'qasim-checkout-test-lab-for-woocommerce' ),
			'warn' => __( 'Warning', 'qasim-checkout-test-lab-for-woocommerce' ),
			'fail' => __( 'Fail', 'qasim-checkout-test-lab-for-woocommerce' ),
			'info' => __( 'Info', 'qasim-checkout-test-lab-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/* ---------- The twelve checks ---------- */

	/**
	 * 1. Checkout page is set, published and contains a checkout.
	 *
	 * @return array
	 */
	private static function check_checkout_page() {
		$fix  = array( __( 'Open page settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'advanced' ) );
		$id   = (int) wc_get_page_id( 'checkout' );
		$page = $id > 0 ? get_post( $id ) : null;

		if ( ! $page ) {
			return self::result(
				'checkout_page',
				'fail',
				__( 'No checkout page is set', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'WooCommerce does not know which page is the checkout, so customers cannot pay.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Choose your checkout page in WooCommerce > Settings > Advanced.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		if ( 'publish' !== $page->post_status ) {
			return self::result(
				'checkout_page',
				'fail',
				__( 'The checkout page is not published', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Customers cannot open the checkout page, so they cannot pay.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Publish the checkout page in Pages, or choose another page in WooCommerce > Settings > Advanced.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		if ( has_block( 'woocommerce/checkout', $page ) ) {
			return self::result(
				'checkout_page',
				'pass',
				__( 'Checkout page: Block checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Your checkout page is live and uses the Checkout block.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}
		$content    = (string) $page->post_content;
		$is_classic = has_shortcode( $content, 'woocommerce_checkout' );
		if ( ! $is_classic && class_exists( '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils' ) ) {
			// The "Classic Checkout" block stores the shortcode name as a block attribute.
			$is_classic = \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::has_block_variation( 'woocommerce/classic-shortcode', 'shortcode', 'checkout', $content );
		}
		if ( $is_classic ) {
			return self::result(
				'checkout_page',
				'pass',
				__( 'Checkout page: Classic checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Your checkout page is live and uses the classic checkout.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}
		if ( 1 === preg_match( '/\[et_pb_wc_checkout_payment_info(?:\s|\]|\/)/', $content ) ) {
			return self::result(
				'checkout_page',
				'pass',
				__( 'Checkout page: Divi checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Your checkout page is live and uses the Divi checkout payment module.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}
		if ( self::elementor_has_checkout_widget( (int) $page->ID ) ) {
			return self::result(
				'checkout_page',
				'pass',
				__( 'Checkout page: Elementor checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Your checkout page is live and uses the Elementor checkout widget.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}
		if ( self::checkout_page_may_be_builder_or_template( $page, $content ) ) {
			return self::result(
				'checkout_page',
				'warn',
				__( 'Checkout form could not be confirmed', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'We could not confirm the checkout form because this page may be built by a page builder, template or checkout plugin.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Place a test order to check that payment works.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		return self::result(
			'checkout_page',
			'fail',
			__( 'The checkout page has no checkout form', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Your checkout page has no checkout form, so customers see no way to pay.', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Add the Checkout block to that page, or choose the right page in WooCommerce > Settings > Advanced.', 'qasim-checkout-test-lab-for-woocommerce' ),
			$fix
		);
	}

	/**
	 * 2. Cart page is set and published.
	 *
	 * @return array
	 */
	private static function check_cart_page() {
		$fix  = array( __( 'Open page settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'advanced' ) );
		$id   = (int) wc_get_page_id( 'cart' );
		$page = $id > 0 ? get_post( $id ) : null;

		if ( ! $page || 'publish' !== $page->post_status ) {
			return self::result(
				'cart_page',
				'fail',
				$page ? __( 'The cart page is not published', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'No cart page is set', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Customers who open their cart see an error and may not reach the checkout.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Choose a published cart page in WooCommerce > Settings > Advanced.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		return self::result(
			'cart_page',
			'pass',
			__( 'Cart page is set and published', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Customers can open their cart.', 'qasim-checkout-test-lab-for-woocommerce' ),
			'',
			$fix
		);
	}

	/**
	 * 3. At least one payment method other than ours is switched on.
	 *
	 * @return array
	 */
	private static function check_payment_enabled() {
		$fix     = array( __( 'Open payment settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'payments' ) );
		$enabled = self::enabled_gateways();

		if ( empty( $enabled ) ) {
			return self::result(
				'payment_enabled',
				'fail',
				__( 'No payment method is switched on', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Customers have no way to pay, so they cannot place an order.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Switch on at least one payment method in WooCommerce > Settings > Payments.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		$count = count( $enabled );
		return self::result(
			'payment_enabled',
			'pass',
			/* translators: %d: number of payment methods. */
			sprintf( _n( '%d payment method is switched on', '%d payment methods are switched on', $count, 'qasim-checkout-test-lab-for-woocommerce' ), $count ),
			implode( ', ', wp_list_pluck( $enabled, 'title' ) ),
			'',
			$fix
		);
	}

	/**
	 * 4. On a live production site, a switched-on payment method may be in test mode.
	 *
	 * @return array
	 */
	private static function check_gateway_test_mode() {
		$fix = array( __( 'Open payment settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'payments' ) );

		if ( 'production' !== wp_get_environment_type() || self::is_local_host() ) {
			return self::result(
				'gateway_test_mode',
				'info',
				__( 'Payment test mode: skipped on this local site', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Payment plugins such as Stripe or PayPal have a test mode that uses fake cards. On a local or test site that is normal, so we did not check it.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'On your live store, press Recheck. If a payment method is still in test mode, real customers cannot pay, and we will warn you.', 'qasim-checkout-test-lab-for-woocommerce' ),
				array( '', '' )
			);
		}

		$suspect = array();
		foreach ( self::enabled_gateways() as $gateway ) {
			$settings = get_option( 'woocommerce_' . $gateway['id'] . '_settings', array() );
			if ( ! is_array( $settings ) ) {
				continue;
			}
			foreach ( array( 'testmode', 'test_mode', 'sandbox', 'test' ) as $key ) {
				if ( isset( $settings[ $key ] ) && 'yes' === $settings[ $key ] ) {
					$suspect[] = $gateway;
					break;
				}
			}
		}

		if ( empty( $suspect ) ) {
			return self::result(
				'gateway_test_mode',
				'pass',
				__( 'No payment method seems to be in test mode', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'None of your payment methods has a test setting switched on.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}

		$names = implode( ', ', wp_list_pluck( $suspect, 'title' ) );
		if ( 1 === count( $suspect ) ) {
			$fix = array( __( 'Open its settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::gateway( $suspect[0]['id'] ) );
		}
		return self::result(
			'gateway_test_mode',
			'warn',
			/* translators: %s: payment method names. */
			sprintf( __( 'A payment method may be in test mode: %s', 'qasim-checkout-test-lab-for-woocommerce' ), $names ),
			__( 'Customers may not be able to pay with real cards.', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Open the payment method\'s settings and switch off test mode (sometimes called sandbox).', 'qasim-checkout-test-lab-for-woocommerce' ),
			$fix
		);
	}

	/**
	 * 5. Every country the store sells and ships to is covered by a shipping zone.
	 *
	 * @return array
	 */
	private static function check_shipping_coverage() {
		$fix = array( __( 'Open shipping zones', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'shipping_zones' ) );

		if ( ! wc_shipping_enabled() ) {
			return self::result(
				'shipping_coverage',
				'pass',
				__( 'Shipping is switched off', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'You do not ship anything, so no shipping zones are needed.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}
		if ( ! self::shippable_product_exists() ) {
			return self::result(
				'shipping_coverage',
				'pass',
				__( 'No product needs shipping', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'All your products are downloads or services, so no shipping zone is needed.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}

		$rest_of_world = new WC_Shipping_Zone( 0 );
		if ( ! empty( $rest_of_world->get_shipping_methods( true ) ) ) {
			return self::result(
				'shipping_coverage',
				'pass',
				__( 'Every country you sell to has shipping', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Countries without their own zone use your "Locations not covered by your other zones" shipping.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}

		$names     = WC()->countries->get_countries();
		$countries = array_intersect_key( WC()->countries->get_allowed_countries(), WC()->countries->get_shipping_countries() );
		$partial   = self::countries_with_state_zones();
		$uncovered = array();
		foreach ( array_keys( $countries ) as $code ) {
			if ( isset( $partial[ $code ] ) ) {
				continue; // A zone covers part of this country (by state); the rest is not checked here.
			}
			$zone = WC_Shipping_Zones::get_zone_matching_package(
				array(
					'destination' => array(
						'country'  => $code,
						'state'    => '',
						'postcode' => '',
					),
				)
			);
			if ( 0 === (int) $zone->get_id() ) {
				$uncovered[] = isset( $names[ $code ] ) ? html_entity_decode( wp_strip_all_tags( $names[ $code ] ), ENT_QUOTES, 'UTF-8' ) : $code;
			}
		}

		if ( empty( $uncovered ) ) {
			return self::result(
				'shipping_coverage',
				'pass',
				__( 'Every country you sell to has shipping', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Each country you sell to matches one of your shipping zones.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}

		$total = count( $uncovered );
		$list  = implode( ', ', array_slice( $uncovered, 0, 5 ) );
		if ( $total > 5 ) {
			/* translators: 1: up to five country names, 2: number of other countries. */
			$list = sprintf( __( '%1$s and %2$d more', 'qasim-checkout-test-lab-for-woocommerce' ), $list, $total - 5 );
		}
		return self::result(
			'shipping_coverage',
			'fail',
			/* translators: %d: number of countries. */
			sprintf( _n( '%d country you sell to has no shipping', '%d countries you sell to have no shipping', $total, 'qasim-checkout-test-lab-for-woocommerce' ), $total ),
			/* translators: %s: list of country names. */
			sprintf( __( 'Customers in %s get no shipping method, so they cannot order products that need shipping.', 'qasim-checkout-test-lab-for-woocommerce' ), $list ),
			__( 'Add these countries to a shipping zone, or add a shipping method to "Locations not covered by your other zones".', 'qasim-checkout-test-lab-for-woocommerce' ),
			$fix
		);
	}

	/**
	 * 6. Every zone that has locations has at least one switched-on method.
	 *
	 * @return array
	 */
	private static function check_zone_methods() {
		$empty = array();
		foreach ( WC_Shipping_Zones::get_zones() as $data ) {
			if ( empty( $data['zone_locations'] ) ) {
				continue;
			}
			$zone = new WC_Shipping_Zone( (int) $data['zone_id'] );
			if ( empty( $zone->get_shipping_methods( true ) ) ) {
				$empty[] = array(
					'id'   => (int) $data['zone_id'],
					'name' => wp_strip_all_tags( $zone->get_zone_name() ),
				);
			}
		}

		if ( empty( $empty ) ) {
			return self::result(
				'zone_methods',
				'pass',
				__( 'Every shipping zone has a shipping method', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Each zone has at least one shipping method switched on.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				array( __( 'Open shipping zones', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'shipping_zones' ) )
			);
		}

		$names = implode( ', ', wp_list_pluck( $empty, 'name' ) );
		return self::result(
			'zone_methods',
			'warn',
			/* translators: %s: shipping zone names. */
			sprintf( __( 'Shipping zone with no shipping method: %s', 'qasim-checkout-test-lab-for-woocommerce' ), $names ),
			__( 'Customers in this zone cannot choose shipping, so they cannot order products that need shipping.', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Add or switch on a shipping method in this zone.', 'qasim-checkout-test-lab-for-woocommerce' ),
			array( __( 'Open this zone', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::zone( $empty[0]['id'] ) )
		);
	}

	/**
	 * 7. Guest checkout or account creation at checkout is allowed.
	 *
	 * @return array
	 */
	private static function check_guest_checkout() {
		$fix    = array( __( 'Open account settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'accounts' ) );
		$guest  = 'yes' === get_option( 'woocommerce_enable_guest_checkout' );
		$signup = 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' );

		if ( ! $guest && ! $signup ) {
			return self::result(
				'guest_checkout',
				'fail',
				__( 'Only existing customers can check out', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Guest checkout and account creation at checkout are both off, so new customers cannot order.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'In WooCommerce > Settings > Accounts & Privacy, let customers order without an account.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		return self::result(
			'guest_checkout',
			'pass',
			__( 'New customers can check out', 'qasim-checkout-test-lab-for-woocommerce' ),
			$guest ? __( 'Guest checkout is on.', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'Customers can create an account at checkout.', 'qasim-checkout-test-lab-for-woocommerce' ),
			'',
			$fix
		);
	}

	/**
	 * 8. Store country and currency are set; store address is filled in.
	 *
	 * @return array
	 */
	private static function check_store_basics() {
		$fix      = array( __( 'Open general settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'general' ) );
		$country  = (string) get_option( 'woocommerce_default_country', '' );
		$currency = (string) get_option( 'woocommerce_currency', '' );

		if ( '' === $country || '' === $currency ) {
			return self::result(
				'store_basics',
				'fail',
				__( 'Store country or currency is missing', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'WooCommerce needs both to work out prices, tax and shipping.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Set the store country and currency in WooCommerce > Settings > General.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		if ( '' === trim( (string) get_option( 'woocommerce_store_address', '' ) ) ) {
			return self::result(
				'store_basics',
				'warn',
				__( 'Store address is empty', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Some payment, tax and shipping services need your store address.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Fill in the store address in WooCommerce > Settings > General.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		return self::result(
			'store_basics',
			'pass',
			__( 'Store country, currency and address are set', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'The basic store details are filled in.', 'qasim-checkout-test-lab-for-woocommerce' ),
			'',
			$fix
		);
	}

	/**
	 * 9. When taxes are on, a tax rate exists for the store's country.
	 *
	 * @return array
	 */
	private static function check_tax_rates() {
		$fix = array( __( 'Open tax settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'tax' ) );

		if ( ! wc_tax_enabled() ) {
			return self::result(
				'tax_rates',
				'pass',
				__( 'Taxes are switched off', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'No tax rates are needed.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				$fix
			);
		}

		$base = WC()->countries->get_base_country();
		foreach ( array_merge( array( '' ), WC_Tax::get_tax_class_slugs() ) as $class ) {
			foreach ( WC_Tax::get_rates_for_tax_class( $class ) as $rate ) {
				$rate_country = isset( $rate->tax_rate_country ) ? (string) $rate->tax_rate_country : '';
				if ( '' === $rate_country || $base === $rate_country ) {
					return self::result(
						'tax_rates',
						'pass',
						__( 'A tax rate matches your store country', 'qasim-checkout-test-lab-for-woocommerce' ),
						__( 'Taxes are on and at least one rate applies in your store country.', 'qasim-checkout-test-lab-for-woocommerce' ),
						'',
						$fix
					);
				}
			}
		}

		$names = WC()->countries->get_countries();
		$name  = isset( $names[ $base ] ) ? html_entity_decode( wp_strip_all_tags( $names[ $base ] ), ENT_QUOTES, 'UTF-8' ) : $base;
		return self::result(
			'tax_rates',
			'warn',
			/* translators: %s: country name. */
			sprintf( __( 'No tax rate for %s', 'qasim-checkout-test-lab-for-woocommerce' ), $name ),
			/* translators: %s: country name. */
			sprintf( __( 'Taxes are on, but no tax rate matches your store country (%s), so no tax is charged there.', 'qasim-checkout-test-lab-for-woocommerce' ), $name ),
			__( 'Add a tax rate in WooCommerce > Settings > Tax, or switch taxes off.', 'qasim-checkout-test-lab-for-woocommerce' ),
			$fix
		);
	}

	/**
	 * 10. At least one published, in-stock, purchasable product exists.
	 *
	 * @return array
	 */
	private static function check_purchasable_product() {
		$products = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'instock',
				'limit'        => 20,
				'return'       => 'objects',
			)
		);
		foreach ( (array) $products as $product ) {
			if ( $product instanceof WC_Product && $product->is_purchasable() ) {
				return self::result(
					'purchasable_product',
					'pass',
					__( 'You have products customers can buy', 'qasim-checkout-test-lab-for-woocommerce' ),
					/* translators: %s: product name. */
					sprintf( __( 'For example "%s" is live, in stock and has a price.', 'qasim-checkout-test-lab-for-woocommerce' ), wp_strip_all_tags( $product->get_name() ) ),
					'',
					array( '', '' )
				);
			}
		}
		return self::result(
			'purchasable_product',
			'fail',
			__( 'No product can be bought', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'No product is live, in stock and priced, so customers have nothing to buy.', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Publish a product with a price and stock.', 'qasim-checkout-test-lab-for-woocommerce' ),
			array( __( 'Add a product', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'add_product' ) )
		);
	}

	/**
	 * 11. On a non-local site, the checkout uses HTTPS.
	 *
	 * @return array
	 */
	private static function check_https() {
		$fix = array( __( 'Open general settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'general' ) );

		if ( self::is_local_host() ) {
			return self::result(
				'https',
				'info',
				__( 'HTTPS: skipped on this local site', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'HTTPS keeps customer details private. Local sites usually do not have it, so we did not check.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'On your live store, press Recheck. Your checkout should start with https://.', 'qasim-checkout-test-lab-for-woocommerce' ),
				array( '', '' )
			);
		}
		if ( 0 !== strpos( wc_get_checkout_url(), 'https://' ) ) {
			return self::result(
				'https',
				'warn',
				__( 'Checkout is not on HTTPS', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Browsers warn customers on pages without HTTPS, and many payment methods will not work.', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Ask your web host to switch on HTTPS, then use https:// in Settings > General.', 'qasim-checkout-test-lab-for-woocommerce' ),
				$fix
			);
		}
		return self::result(
			'https',
			'pass',
			__( 'Checkout uses HTTPS', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'The checkout address starts with https://.', 'qasim-checkout-test-lab-for-woocommerce' ),
			'',
			$fix
		);
	}

	/**
	 * 12. A known page-cache plugin or WP_CACHE is active. Constants and classes only.
	 *
	 * @return array
	 */
	private static function check_cache_plugin() {
		$found = self::detect_page_cache();
		if ( null === $found ) {
			return self::result(
				'cache_plugin',
				'pass',
				__( 'No page cache detected', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'No known page-cache plugin is active.', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				array( '', '' )
			);
		}
		return self::result(
			'cache_plugin',
			'info',
			/* translators: %s: cache plugin name or "WP_CACHE". */
			sprintf( __( 'Page cache detected: %s', 'qasim-checkout-test-lab-for-woocommerce' ), $found ),
			__( 'A cached cart or checkout page can show the wrong cart or old prices.', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Make sure Cart, Checkout and My account pages are excluded from caching.', 'qasim-checkout-test-lab-for-woocommerce' ),
			array( '', '' )
		);
	}

	/* ---------- Helpers ---------- */

	/**
	 * Build one check result.
	 *
	 * @param string $code    Check code.
	 * @param string $status  pass, warn, fail or info.
	 * @param string $title   Title.
	 * @param string $meaning What it means.
	 * @param string $action  What to do.
	 * @param array  $fix     [ label, url ] from CTLab_Fix_Links, or [ '', '' ].
	 * @return array
	 */
	private static function result( $code, $status, $title, $meaning, $action, array $fix ) {
		$show_fix = in_array( $status, array( 'fail', 'warn' ), true ) && '' !== $fix[1];
		return array(
			'code'      => $code,
			'status'    => $status,
			'title'     => $title,
			'meaning'   => $meaning,
			'action'    => $action,
			'fix_label' => $show_fix ? $fix[0] : '',
			'fix_url'   => $show_fix ? esc_url_raw( $fix[1] ) : '',
		);
	}

	/**
	 * Switched-on payment methods, not counting the test method.
	 *
	 * @return array[] Each: id, title.
	 */
	private static function enabled_gateways() {
		$out = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'ctlab_test' === $id || 'yes' !== $gateway->enabled ) {
				continue;
			}
			$title = $gateway->get_method_title();
			$out[] = array(
				'id'    => (string) $id,
				'title' => wp_strip_all_tags( '' !== $title ? $title : $gateway->get_title() ),
			);
		}
		return $out;
	}

	/**
	 * Whether the site's host is localhost or a loopback address.
	 *
	 * @return bool
	 */
	private static function is_local_host() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true ) || '.localhost' === substr( $host, -10 );
	}

	/**
	 * One capped query: is there any published product that is not virtual?
	 *
	 * @return bool
	 */
	private static function shippable_product_exists() {
		$ids = wc_get_products(
			array(
				'status'  => 'publish',
				'virtual' => false,
				'limit'   => 1,
				'return'  => 'ids',
			)
		);
		return ! empty( $ids );
	}

	/**
	 * Countries that appear in a zone only through a state location (such as "US:CA").
	 *
	 * @return array country code => true
	 */
	private static function countries_with_state_zones() {
		$out = array();
		foreach ( WC_Shipping_Zones::get_zones() as $data ) {
			foreach ( (array) $data['zone_locations'] as $location ) {
				if ( isset( $location->type, $location->code ) && 'state' === $location->type ) {
					$parts            = explode( ':', (string) $location->code );
					$out[ $parts[0] ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether an Elementor-built page contains the WooCommerce checkout widget.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	private static function elementor_has_checkout_widget( $page_id ) {
		if ( 'builder' !== get_post_meta( $page_id, '_elementor_edit_mode', true ) ) {
			return false;
		}
		$raw = get_post_meta( $page_id, '_elementor_data', true );
		if ( is_string( $raw ) ) {
			if ( '' === $raw || false === strpos( $raw, 'woocommerce-checkout-page' ) ) {
				return false;
			}
			$elements = json_decode( $raw, true );
		} elseif ( is_array( $raw ) ) {
			$elements = $raw;
		} else {
			return false;
		}
		if ( ! is_array( $elements ) ) {
			return false;
		}
		return self::elementor_elements_have_widget( $elements, 'woocommerce-checkout-page' );
	}

	/**
	 * Recursively search decoded Elementor elements for a widget type.
	 *
	 * @param array  $elements    Decoded Elementor elements array.
	 * @param string $widget_type Widget type to match.
	 * @param int    $depth       Current nesting depth.
	 * @return bool
	 */
	private static function elementor_elements_have_widget( array $elements, $widget_type, $depth = 0 ) {
		if ( $depth > 30 ) {
			return false;
		}
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['widgetType'] ) && $widget_type === $element['widgetType'] ) {
				return true;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) && self::elementor_elements_have_widget( $element['elements'], $widget_type, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the checkout page may be supplied by a page builder, template or checkout plugin.
	 *
	 * @param WP_Post $page    Checkout page object.
	 * @param string  $content Raw post content.
	 * @return bool
	 */
	private static function checkout_page_may_be_builder_or_template( WP_Post $page, $content ) {
		$page_id = (int) $page->ID;

		// Divi 4 shortcodes (including billing or other checkout modules without payment), Divi 5 blocks, or Divi builder meta.
		if (
			'on' === get_post_meta( $page_id, '_et_pb_use_builder', true ) ||
			false !== strpos( $content, '[et_pb_' ) ||
			false !== strpos( $content, '<!-- wp:divi/' )
		) {
			return true;
		}

		// Elementor, Beaver Builder, Bricks, Oxygen or Breakdance on this page.
		if (
			'builder' === get_post_meta( $page_id, '_elementor_edit_mode', true ) ||
			! empty( get_post_meta( $page_id, '_fl_builder_enabled', true ) ) ||
			'bricks' === get_post_meta( $page_id, '_bricks_editor_mode', true ) ||
			! empty( get_post_meta( $page_id, '_bricks_page_content_2', true ) ) ||
			! empty( get_post_meta( $page_id, 'ct_builder_shortcodes', true ) ) ||
			! empty( get_post_meta( $page_id, 'ct_builder_json', true ) ) ||
			! empty( get_post_meta( $page_id, '_ct_builder_shortcodes', true ) ) ||
			! empty( get_post_meta( $page_id, '_breakdance_data', true ) ) ||
			! empty( get_post_meta( $page_id, 'breakdance_data', true ) )
		) {
			return true;
		}

		// Custom page template assigned to the checkout page.
		if ( '' !== (string) get_page_template_slug( $page ) ) {
			return true;
		}

		// Divi Theme Builder template may supply the checkout layout.
		if ( post_type_exists( 'et_template' ) ) {
			$templates = get_posts(
				array(
					'post_type'      => 'et_template',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( ! empty( $templates ) ) {
				return true;
			}
		}

		return self::has_checkout_plugin();
	}

	/**
	 * Whether a known checkout-override plugin is active (constants and classes only).
	 *
	 * @return bool
	 */
	private static function has_checkout_plugin() {
		$constants = array(
			'CFW_VERSION',
			'FLUIDCHECKOUT_VERSION',
			'CARTFLOWS_VER',
			'WFACP_VERSION',
			'WFFN_VERSION',
		);
		foreach ( $constants as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}
		$classes = array(
			'Objectiv\Plugins\Checkout\Main',
			'FluidCheckout',
			'Cartflows_Loader',
			'WFACP_Core',
			'WFFN_Core',
		);
		foreach ( $classes as $class ) {
			if ( class_exists( $class, false ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Name of a detected page cache, or null.
	 *
	 * @return string|null
	 */
	private static function detect_page_cache() {
		$constants = array(
			'WP_ROCKET_VERSION'     => 'WP Rocket',
			'W3TC'                  => 'W3 Total Cache',
			'WPCACHEHOME'           => 'WP Super Cache',
			'LSCWP_V'               => 'LiteSpeed Cache',
			'CACHE_ENABLER_VERSION' => 'Cache Enabler',
			'BREEZE_VERSION'        => 'Breeze',
			'WPHB_VERSION'          => 'Hummingbird',
			'SWIFT_PERFORMANCE_VER' => 'Swift Performance',
			'COMET_CACHE_VERSION'   => 'Comet Cache',
			'WPO_VERSION'           => 'WP-Optimize',
		);
		foreach ( $constants as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		$classes = array(
			'WpFastestCache'                               => 'WP Fastest Cache',
			'SiteGround_Optimizer\Supercacher\Supercacher' => 'SiteGround Optimizer',
			'Cache_Enabler'                                => 'Cache Enabler',
		);
		foreach ( $classes as $class => $name ) {
			if ( class_exists( $class, false ) ) {
				return $name;
			}
		}
		if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
			return 'WP_CACHE';
		}
		return null;
	}

	/**
	 * Date and time in the site's format.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private static function format_time( $timestamp ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
