<?php
/**
 * Shipping preview and reasons for a built package.
 *
 * Uses WooCommerce's own zone matching and method classes on the package, never the
 * global cart or WC()->shipping() packages. Free shipping reads the global cart in its
 * own is_available(), so its rule is worked out here from its saved settings with the
 * same formula (WC_Shipping_Free_Shipping::is_available() in WooCommerce 11.1.2).
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Explains which shipping methods show and why others are hidden.
 */
class CTLab_Shipping_Explainer {

	/**
	 * Explain shipping for the preview context.
	 *
	 * @param array $context Preview context.
	 * @return array { zone, reason_code, reason, fix_label, fix_url, methods[], attribution[], notes[] }
	 */
	public static function explain( array $context ) {
		$out = array(
			'zone'        => null,
			'reason_code' => '',
			'reason'      => '',
			'fix_label'   => '',
			'fix_url'     => '',
			'methods'     => array(),
			'attribution' => array(),
			'notes'       => array(),
		);

		$package = $context['package'];
		$country = $package['destination']['country'];

		if ( ! wc_shipping_enabled() || ! $context['needs_shipping'] ) {
			return self::with_reason(
				$out,
				'no_shipping_needed',
				__( 'Nothing in the cart needs shipping (all items are downloads or services, or shipping is switched off).', 'qasim-checkout-test-lab-for-woocommerce' ),
				'',
				''
			);
		}

		if ( ! array_key_exists( $country, WC()->countries->get_shipping_countries() ) ) {
			return self::with_reason(
				$out,
				'country_not_allowed',
				__( 'Your store does not ship to this country (WooCommerce > Settings > General > Shipping location(s)).', 'qasim-checkout-test-lab-for-woocommerce' ),
				__( 'Open general settings', 'qasim-checkout-test-lab-for-woocommerce' ),
				CTLab_Fix_Links::url( 'general' )
			);
		}

		$zone        = WC_Shipping_Zones::get_zone_matching_package( $package );
		$zone_id     = (int) $zone->get_id();
		$all_methods = $zone->get_shipping_methods( false );
		$out['zone'] = self::zone_info( $zone );

		if ( empty( $all_methods ) ) {
			if ( 0 === $zone_id ) {
				$out = self::with_reason(
					$out,
					'zone_none',
					__( 'No shipping zone matches this address, so no shipping method can show.', 'qasim-checkout-test-lab-for-woocommerce' ),
					__( 'Open shipping zones', 'qasim-checkout-test-lab-for-woocommerce' ),
					CTLab_Fix_Links::url( 'shipping_zones' )
				);
			} else {
				$out = self::with_reason(
					$out,
					'zone_no_methods',
					/* translators: %s: shipping zone name. */
					sprintf( __( 'The matched zone ("%s") has no shipping methods.', 'qasim-checkout-test-lab-for-woocommerce' ), $out['zone']['name'] ),
					__( 'Open this zone', 'qasim-checkout-test-lab-for-woocommerce' ),
					CTLab_Fix_Links::zone( $zone_id )
				);
			}
			if ( 0 === $zone_id && self::address_incomplete( $package['destination'] ) ) {
				$out['notes'][] = __( 'A shipping zone for this country needs a postcode or state, and none was entered.', 'qasim-checkout-test-lab-for-woocommerce' );
			}
			return $out;
		}

		// Rates from each switched-on method, before code on woocommerce_package_rates runs.
		$before   = array();
		$by_rate  = array();
		$failures = 0;
		foreach ( $all_methods as $method ) {
			$row = self::method_row( $method, $zone_id );
			if ( 'yes' !== $method->enabled ) {
				$row['reason_code'] = 'method_disabled';
				$row['reason']      = __( 'Switched off in this zone.', 'qasim-checkout-test-lab-for-woocommerce' );
				$out['methods'][]   = self::with_fix( $row, $zone_id );
				continue;
			}

			$verdict = self::method_rates( $method, $context, $package );
			if ( null === $verdict['rates'] ) {
				++$failures;
			}
			if ( empty( $verdict['rates'] ) ) {
				$row['reason_code'] = $verdict['reason_code'] ? $verdict['reason_code'] : 'unavailable_unknown';
				$row['reason']      = $verdict['reason'] ? $verdict['reason'] : __( 'The shipping method said it is not available and gave no reason.', 'qasim-checkout-test-lab-for-woocommerce' );
				$out['methods'][]   = self::with_fix( $row, $zone_id );
				continue;
			}
			foreach ( $verdict['rates'] as $rate_id => $rate ) {
				$before[ $rate_id ]  = $rate;
				$by_rate[ $rate_id ] = $row;
			}
		}

		// Apply woocommerce_package_rates ourselves, as WC_Shipping::calculate_shipping_for_package() does.
		$after   = $before;
		$sources = CTLab_Filter_Attributor::sources( 'woocommerce_package_rates' );
		if ( ! empty( $sources ) ) {
			try {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied on purpose so Preview shows what checkout shows (spec F8).
				$filtered = apply_filters( 'woocommerce_package_rates', $before, $package );
				$after    = is_array( $filtered ) ? $filtered : $before;
			} catch ( Throwable $e ) {
				$after          = $before;
				$out['notes'][] = __( 'Some code that changes shipping methods could not run in Preview, so checkout may show a different list.', 'qasim-checkout-test-lab-for-woocommerce' );
			}
			$out['attribution'][] = array(
				'area'    => 'shipping',
				'sources' => $sources,
			);
		}

		foreach ( $before as $rate_id => $rate ) {
			$row = $by_rate[ $rate_id ];
			if ( ! isset( $after[ $rate_id ] ) ) {
				$row['reason_code'] = 'filter_removed';
				$row['reason']      = sprintf(
					/* translators: %s: list of plugin or theme folder names. */
					__( 'Hidden by code, not by a setting. Code from these plugins or themes changes shipping methods: %s.', 'qasim-checkout-test-lab-for-woocommerce' ),
					implode( ', ', $sources )
				);
				$out['methods'][] = $row;
				continue;
			}
			$out['methods'][] = self::shown_row( $row, $after[ $rate_id ] );
		}

		// Rates that code added.
		foreach ( $after as $rate_id => $rate ) {
			if ( isset( $before[ $rate_id ] ) || ! $rate instanceof WC_Shipping_Rate ) {
				continue;
			}
			$row                = self::method_row( null, $zone_id );
			$row['id']          = $rate->get_method_id();
			$row['instance_id'] = (int) $rate->get_instance_id();
			$row['title']       = CTLab_Preview::plain( $rate->get_label() );
			$out['methods'][]   = self::shown_row( $row, $rate );
		}

		if ( $failures > 0 ) {
			$out['notes'][] = __( 'Preview could not work out one shipping method, so it is shown without a reason.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * Rates one switched-on method offers for the package, with a reason when it offers none.
	 *
	 * @param WC_Shipping_Method $method  Method (zone instance).
	 * @param array              $context Preview context.
	 * @param array              $package Package.
	 * @return array { rates: array|null (null when it could not be worked out), reason_code, reason }
	 */
	private static function method_rates( $method, array $context, array $package ) {
		// A copy, so changes never reach an instance WooCommerce might reuse.
		$method = clone $method;
		// Prices before tax: tax on shipping needs the customer and cart, which Preview never uses.
		$method->tax_status = 'none';
		$method->rates      = array();

		try {
			if ( 'free_shipping' === $method->id ) {
				$rule = self::free_shipping_rule( $method, $context, $package );
				if ( ! $rule['available'] ) {
					return array(
						'rates'       => array(),
						'reason_code' => $rule['reason_code'],
						'reason'      => $rule['reason'],
					);
				}
				$method->calculate_shipping( $package );
				return array(
					'rates'       => $method->rates,
					'reason_code' => '',
					'reason'      => '',
				);
			}
			return array(
				'rates'       => $method->get_rates_for_package( $package ),
				'reason_code' => '',
				'reason'      => '',
			);
		} catch ( Throwable $e ) {
			return array(
				'rates'       => null,
				'reason_code' => 'unavailable_unknown',
				'reason'      => __( 'Preview could not work out this shipping method.', 'qasim-checkout-test-lab-for-woocommerce' ),
			);
		}
	}

	/**
	 * Free shipping rule, worked out the way WC_Shipping_Free_Shipping::is_available() does,
	 * but from this package instead of the global cart.
	 *
	 * @param WC_Shipping_Free_Shipping $method  Method.
	 * @param array                     $context Preview context.
	 * @param array                     $package Package.
	 * @return array { available, reason_code, reason }
	 */
	private static function free_shipping_rule( $method, array $context, array $package ) {
		$requires   = (string) $method->requires;
		$min_amount = (float) $method->min_amount;

		$has_coupon = $context['coupon'] instanceof WC_Coupon && $context['coupon']->get_free_shipping();

		$total = $context['display_incl'] ? $context['subtotal'] + $context['subtotal_tax'] : $context['subtotal'];
		if ( 'no' === $method->ignore_discounts ) {
			$total -= $context['discount_total'];
			if ( $context['display_incl'] ) {
				$total -= $context['discount_tax'];
			}
		}
		$total          = round( $total, wc_get_price_decimals() );
		$has_min_amount = $total >= $min_amount;

		switch ( $requires ) {
			case 'min_amount':
				$available = $has_min_amount;
				break;
			case 'coupon':
				$available = $has_coupon;
				break;
			case 'both':
				$available = $has_min_amount && $has_coupon;
				break;
			case 'either':
				$available = $has_min_amount || $has_coupon;
				break;
			default:
				$available = true;
				break;
		}

		// WooCommerce's own filter for this rule. Code here may expect a cart, so it is guarded.
		$filtered = $available;
		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter (WC_Shipping_Free_Shipping::is_available), applied on purpose.
			$filtered = (bool) apply_filters( 'woocommerce_shipping_' . $method->id . '_is_available', $available, $package, $method );
		} catch ( Throwable $e ) {
			$filtered = $available;
		}

		if ( $filtered ) {
			return array(
				'available'   => true,
				'reason_code' => '',
				'reason'      => '',
			);
		}
		if ( $available ) {
			return array(
				'available'   => false,
				'reason_code' => 'filter_removed',
				'reason'      => sprintf(
					/* translators: %s: list of plugin or theme folder names. */
					__( 'Hidden by code, not by a setting. Code from these plugins or themes changes this shipping method: %s.', 'qasim-checkout-test-lab-for-woocommerce' ),
					implode( ', ', CTLab_Filter_Attributor::sources( 'woocommerce_shipping_' . $method->id . '_is_available' ) )
				),
			);
		}

		$min_missing    = in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) && ! $has_min_amount;
		$coupon_missing = in_array( $requires, array( 'coupon', 'either', 'both' ), true ) && ! $has_coupon;

		if ( $min_missing && ( 'min_amount' === $requires || 'either' === $requires || ! $coupon_missing ) ) {
			$reason = sprintf(
				/* translators: 1: minimum amount, 2: cart amount, 3: amount still needed. */
				__( 'Needs a %1$s minimum. Your cart is %2$s. Add %3$s.', 'qasim-checkout-test-lab-for-woocommerce' ),
				CTLab_Preview::money( $min_amount ),
				CTLab_Preview::money( $total ),
				CTLab_Preview::money( $min_amount - $total )
			);
			if ( 'either' === $requires ) {
				$reason .= ' ' . __( 'A free-shipping coupon also works.', 'qasim-checkout-test-lab-for-woocommerce' );
			}
			return array(
				'available'   => false,
				'reason_code' => 'free_min_not_met',
				'reason'      => $reason,
			);
		}
		if ( $coupon_missing ) {
			return array(
				'available'   => false,
				'reason_code' => 'free_needs_coupon',
				'reason'      => __( 'Free shipping needs a valid free-shipping coupon.', 'qasim-checkout-test-lab-for-woocommerce' ),
			);
		}
		return array(
			'available'   => false,
			'reason_code' => 'unavailable_unknown',
			'reason'      => '',
		);
	}

	/**
	 * Whether a zone for this country limits by state or postcode and the address lacks it.
	 *
	 * @param array $destination Destination.
	 * @return bool
	 */
	private static function address_incomplete( array $destination ) {
		foreach ( WC_Shipping_Zones::get_zones() as $data ) {
			$has_country_part = false;
			$has_postcode     = false;
			foreach ( (array) $data['zone_locations'] as $location ) {
				if ( ! isset( $location->type, $location->code ) ) {
					continue;
				}
				if ( 'state' === $location->type && 0 === strpos( (string) $location->code, $destination['country'] . ':' ) ) {
					if ( '' === $destination['state'] ) {
						return true;
					}
					$has_country_part = true;
				}
				if ( 'country' === $location->type && $location->code === $destination['country'] ) {
					$has_country_part = true;
				}
				if ( 'postcode' === $location->type ) {
					$has_postcode = true;
				}
			}
			if ( $has_country_part && $has_postcode && '' === $destination['postcode'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Zone name and position for display.
	 *
	 * @param WC_Shipping_Zone $zone Zone.
	 * @return array { id, name, position }
	 */
	private static function zone_info( $zone ) {
		$zone_id  = (int) $zone->get_id();
		$position = 0;
		if ( $zone_id > 0 ) {
			$index = 0;
			foreach ( WC_Shipping_Zones::get_zones() as $data ) {
				++$index;
				if ( (int) $data['zone_id'] === $zone_id ) {
					$position = $index;
					break;
				}
			}
		}
		return array(
			'id'       => $zone_id,
			'name'     => 0 === $zone_id ? __( 'Locations not covered by your other zones', 'qasim-checkout-test-lab-for-woocommerce' ) : CTLab_Preview::plain( $zone->get_zone_name() ),
			'position' => $position,
		);
	}

	/**
	 * Empty method row in the shape of the REST method object.
	 *
	 * @param WC_Shipping_Method|null $method  Method.
	 * @param int                     $zone_id Zone ID.
	 * @return array
	 */
	private static function method_row( $method, $zone_id ) {
		return array(
			'id'          => $method ? (string) $method->id : '',
			'instance_id' => $method ? (int) $method->instance_id : 0,
			'zone_id'     => (int) $zone_id,
			'title'       => $method ? CTLab_Preview::plain( $method->get_title() ) : '',
			'status'      => 'hidden',
			'reason_code' => '',
			'reason'      => '',
			'rate_text'   => '',
			'cost'        => 0,
			'fix_label'   => '',
			'fix_url'     => '',
		);
	}

	/**
	 * A row for a rate that shows.
	 *
	 * @param array            $row  Method row.
	 * @param WC_Shipping_Rate $rate Rate.
	 * @return array
	 */
	private static function shown_row( array $row, $rate ) {
		$cost               = $rate instanceof WC_Shipping_Rate ? (float) $rate->get_cost() : 0.0;
		$row['status']      = 'shown';
		$row['title']       = $rate instanceof WC_Shipping_Rate ? CTLab_Preview::plain( $rate->get_label() ) : $row['title'];
		$row['cost']        = $cost;
		$row['rate_text']   = $cost > 0 ? CTLab_Preview::money( $cost ) : __( 'Free', 'qasim-checkout-test-lab-for-woocommerce' );
		$row['reason_code'] = '';
		$row['reason']      = '';
		return $row;
	}

	/**
	 * Add the zone Fix link to a hidden method row.
	 *
	 * @param array $row     Row.
	 * @param int   $zone_id Zone ID.
	 * @return array
	 */
	private static function with_fix( array $row, $zone_id ) {
		$row['fix_label'] = __( 'Open this zone', 'qasim-checkout-test-lab-for-woocommerce' );
		$row['fix_url']   = esc_url_raw( CTLab_Fix_Links::zone( $zone_id ) );
		return $row;
	}

	/**
	 * Set the overall shipping reason.
	 *
	 * @param array  $out    Result.
	 * @param string $code   Reason code.
	 * @param string $reason Sentence.
	 * @param string $label  Fix label.
	 * @param string $url    Fix URL.
	 * @return array
	 */
	private static function with_reason( array $out, $code, $reason, $label, $url ) {
		$out['reason_code'] = $code;
		$out['reason']      = $reason;
		$out['fix_label']   = $label;
		$out['fix_url']     = '' !== $url ? esc_url_raw( $url ) : '';
		return $out;
	}
}
