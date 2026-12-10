<?php
/**
 * Preview: what a customer would see for a cart and an address, without placing an order.
 *
 * Never reads or changes WC()->cart, WC()->customer or WC()->session. The shipping package
 * is built here from the chosen products, the same way WC_Cart::get_shipping_packages()
 * builds it, and priced with WooCommerce's own tax and discount classes.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the preview context and the REST response.
 */
class CTLab_Preview {

	/**
	 * Run a preview.
	 *
	 * @param array  $items   Validated items: product_id, variation_id, qty.
	 * @param string $coupon  Coupon code ('' for none).
	 * @param array  $address Validated address: country, state, postcode, city.
	 * @return array REST response body.
	 */
	public static function run( array $items, $coupon, array $address ) {
		$context  = self::build_context( $items, (string) $coupon, $address );
		$shipping = CTLab_Shipping_Explainer::explain( $context );
		$payment  = CTLab_Payment_Explainer::explain( $context, $shipping );

		$notes = $context['notes'];
		foreach ( $shipping['notes'] as $note ) {
			$notes[] = $note;
		}

		return array(
			'ok'          => true,
			'mode'        => 'limited',
			'summary'     => self::summary( $context, $shipping ),
			'shipping'    => array(
				'zone'           => $shipping['zone'],
				'needs_shipping' => $context['needs_shipping'],
				'reason_code'    => $shipping['reason_code'],
				'reason'         => $shipping['reason'],
				'fix_label'      => $shipping['fix_label'],
				'fix_url'        => $shipping['fix_url'],
				'methods'        => $shipping['methods'],
			),
			'payment'     => array(
				'methods' => $payment,
			),
			'attribution' => $shipping['attribution'],
			'notes'       => $notes,
		);
	}

	/**
	 * Build the lines, totals and shipping package.
	 *
	 * @param array  $items   Items.
	 * @param string $coupon  Coupon code.
	 * @param array  $address Address.
	 * @return array
	 */
	private static function build_context( array $items, $coupon, array $address ) {
		$destination = array(
			'country'   => $address['country'],
			'state'     => $address['state'],
			'postcode'  => $address['postcode'],
			'city'      => $address['city'],
			'address'   => '',
			'address_1' => '',
			'address_2' => '',
		);
		$notes       = array();

		// Lines, priced the way the cart prices them.
		$lines = array();
		foreach ( $items as $index => $item ) {
			$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$key           = 'ctlab' . $index;
			$lines[ $key ] = array(
				'key'      => $key,
				'product'  => $product,
				'item'     => $item,
				'quantity' => (int) $item['qty'],
				'price'    => (float) $product->get_price() * (int) $item['qty'],
			);
		}

		// Coupon: WooCommerce's own discount maths on these lines (no cart, no order).
		$coupon_object = null;
		$discounts     = array();
		if ( '' !== $coupon ) {
			$coupon_object = new WC_Coupon( $coupon );
			$problem       = self::coupon_problem( $coupon_object, array_sum( wp_list_pluck( $lines, 'price' ) ) );
			if ( '' !== $problem ) {
				/* translators: 1: coupon code, 2: reason. */
				$notes[]       = sprintf( __( 'Coupon "%1$s" was not used: %2$s', 'qasim-checkout-test-lab-for-woocommerce' ), $coupon, $problem );
				$coupon_object = null;
			} else {
				$calculator = new WC_Discounts();
				$calculator->set_items( self::discount_items( $lines ) );
				$applied = $calculator->apply_coupon( $coupon_object, false );
				if ( is_wp_error( $applied ) ) {
					/* translators: 1: coupon code, 2: reason. */
					$notes[]       = sprintf( __( 'Coupon "%1$s" was not used: %2$s', 'qasim-checkout-test-lab-for-woocommerce' ), $coupon, wp_strip_all_tags( $applied->get_error_message() ) );
					$coupon_object = null;
				} else {
					$discounts = $calculator->get_discounts_by_item();
				}
			}
		}

		// Tax per line: prices without tax, discounts, and tax at the customer's address.
		$tax_location   = self::tax_location( $destination );
		$subtotal       = 0.0;
		$subtotal_tax   = 0.0;
		$discount_total = 0.0;
		$discount_tax   = 0.0;
		$total_ex       = 0.0;
		$total_tax      = 0.0;
		$needs_shipping = false;
		$contents       = array();

		foreach ( $lines as $key => $line ) {
			$product  = $line['product'];
			$discount = isset( $discounts[ $key ] ) ? (float) $discounts[ $key ] : 0.0;
			$taxable  = wc_tax_enabled() && $product->is_taxable();
			$rates    = $taxable ? WC_Tax::find_rates( array_merge( $tax_location, array( 'tax_class' => $product->get_tax_class() ) ) ) : array();

			$line_subtotal  = self::price_without_tax( $line['price'], $product );
			$line_total     = self::price_without_tax( max( 0, $line['price'] - $discount ), $product );
			$line_sub_tax   = $taxable ? array_sum( WC_Tax::calc_tax( $line_subtotal, $rates, false ) ) : 0.0;
			$line_total_tax = $taxable ? array_sum( WC_Tax::calc_tax( $line_total, $rates, false ) ) : 0.0;

			$subtotal       += $line_subtotal;
			$subtotal_tax   += $line_sub_tax;
			$total_ex       += $line_total;
			$total_tax      += $line_total_tax;
			$discount_total += $line_subtotal - $line_total;
			$discount_tax   += $line_sub_tax - $line_total_tax;

			if ( $product->needs_shipping() ) {
				$needs_shipping   = true;
				$contents[ $key ] = array(
					'key'               => $key,
					'product_id'        => (int) $line['item']['product_id'],
					'variation_id'      => (int) $line['item']['variation_id'],
					'variation'         => $line['item']['variation_id'] ? wc_get_product_variation_attributes( $line['item']['variation_id'] ) : array(),
					'quantity'          => $line['quantity'],
					'data'              => $product,
					'line_subtotal'     => $line_subtotal,
					'line_subtotal_tax' => $line_sub_tax,
					'line_total'        => $line_total,
					'line_tax'          => $line_total_tax,
				);
			}
		}

		$display_incl = 'incl' === get_option( 'woocommerce_tax_display_cart' );

		$package = array(
			'contents'        => $contents,
			'contents_cost'   => array_sum( wp_list_pluck( $contents, 'line_total' ) ),
			'applied_coupons' => $coupon_object ? array( $coupon_object->get_code() ) : array(),
			'user'            => array( 'ID' => get_current_user_id() ),
			'destination'     => $destination,
			'cart_subtotal'   => $display_incl ? $subtotal + $subtotal_tax : $subtotal,
		);

		return array(
			'lines'          => $lines,
			'destination'    => $destination,
			'package'        => $package,
			'needs_shipping' => $needs_shipping,
			'coupon'         => $coupon_object,
			'display_incl'   => $display_incl,
			'subtotal'       => $subtotal,
			'subtotal_tax'   => $subtotal_tax,
			'discount_total' => $discount_total,
			'discount_tax'   => $discount_tax,
			'items_total'    => $total_ex,
			'items_tax'      => $total_tax,
			'notes'          => $notes,
		);
	}

	/**
	 * Items in the shape WC_Discounts::set_items() expects (prices in cents, like the cart).
	 *
	 * @param array $lines Lines.
	 * @return array
	 */
	private static function discount_items( array $lines ) {
		$items = array();
		foreach ( $lines as $key => $line ) {
			$item           = new stdClass();
			$item->key      = $key;
			$item->object   = null;
			$item->product  = $line['product'];
			$item->quantity = $line['quantity'];
			$item->price    = wc_add_number_precision_deep( $line['price'] );
			$items[ $key ]  = $item;
		}
		return $items;
	}

	/**
	 * Basic coupon checks that do not need a cart. '' when the coupon can be used.
	 *
	 * @param WC_Coupon $coupon   Coupon.
	 * @param float     $subtotal Cart subtotal.
	 * @return string
	 */
	private static function coupon_problem( WC_Coupon $coupon, $subtotal ) {
		if ( ! $coupon->get_id() || 'publish' !== $coupon->get_status() ) {
			return __( 'it does not exist.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		$expires = $coupon->get_date_expires();
		if ( $expires && $expires->getTimestamp() < time() ) {
			return __( 'it has expired.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		if ( $coupon->get_usage_limit() > 0 && $coupon->get_usage_count() >= $coupon->get_usage_limit() ) {
			return __( 'it has been used up.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		if ( (float) $coupon->get_minimum_amount() > 0 && $subtotal < (float) $coupon->get_minimum_amount() ) {
			return __( 'the cart is below its minimum spend.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		if ( (float) $coupon->get_maximum_amount() > 0 && $subtotal > (float) $coupon->get_maximum_amount() ) {
			return __( 'the cart is above its maximum spend.', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		return '';
	}

	/**
	 * Remove base-country tax from a price when prices are entered with tax, like the cart does.
	 *
	 * @param float      $price   Price as entered.
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function price_without_tax( $price, WC_Product $product ) {
		if ( ! wc_prices_include_tax() || ! wc_tax_enabled() || ! $product->is_taxable() ) {
			return (float) $price;
		}
		$base_rates = WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
		return (float) $price - array_sum( WC_Tax::calc_tax( $price, $base_rates, true ) );
	}

	/**
	 * Address used for tax: the customer's, or the shop's when tax is based on the shop address.
	 *
	 * @param array $destination Destination.
	 * @return array country, state, postcode, city
	 */
	private static function tax_location( array $destination ) {
		if ( 'base' === get_option( 'woocommerce_tax_based_on' ) ) {
			return array(
				'country'  => WC()->countries->get_base_country(),
				'state'    => WC()->countries->get_base_state(),
				'postcode' => WC()->countries->get_base_postcode(),
				'city'     => WC()->countries->get_base_city(),
			);
		}
		return array(
			'country'  => $destination['country'],
			'state'    => $destination['state'],
			'postcode' => $destination['postcode'],
			'city'     => $destination['city'],
		);
	}

	/**
	 * Plain-text summary line and totals.
	 *
	 * @param array $context  Context.
	 * @param array $shipping Shipping result.
	 * @return array
	 */
	private static function summary( array $context, array $shipping ) {
		$countries = WC()->countries->get_countries();
		$states    = WC()->countries->get_states( $context['destination']['country'] );
		$country   = $context['destination']['country'];
		$state     = $context['destination']['state'];

		$item_texts = array();
		foreach ( $context['lines'] as $line ) {
			/* translators: 1: product name, 2: quantity. */
			$item_texts[] = sprintf( __( '%1$s × %2$d', 'qasim-checkout-test-lab-for-woocommerce' ), wp_strip_all_tags( $line['product']->get_name() ), $line['quantity'] );
		}

		$shipping_cost = 0.0;
		foreach ( $shipping['methods'] as $method ) {
			if ( 'shown' === $method['status'] ) {
				$shipping_cost = (float) $method['cost'];
				break;
			}
		}

		$items = $context['items_total'];
		$tax   = $context['items_tax'];

		return array(
			'country_text'    => isset( $countries[ $country ] ) ? self::plain( $countries[ $country ] ) : $country,
			'state_text'      => is_array( $states ) && isset( $states[ $state ] ) ? self::plain( $states[ $state ] ) : $state,
			'items_text'      => implode( ', ', $item_texts ),
			'items_amount'    => self::money( $items ),
			'shipping_amount' => self::money( $shipping_cost ),
			'tax_amount'      => self::money( $tax ),
			'total_amount'    => self::money( $items + $shipping_cost + $tax ),
			'total_value'     => $items + $shipping_cost + $tax,
			'taxes_on'        => wc_tax_enabled(),
		);
	}

	/**
	 * Money as plain text.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Plain text from a label that may contain entities or tags.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}
}
