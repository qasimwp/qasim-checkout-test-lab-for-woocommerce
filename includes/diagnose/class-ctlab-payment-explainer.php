<?php
/**
 * Payment preview in limited mode.
 *
 * Payment methods are not simulated (that needs a throwaway cart and session, planned
 * for version 1.1). Each payment method is listed with whether it is switched on, whether
 * it supports the block checkout when the checkout page uses blocks, and a reason only
 * when the reason can be read with certainty from settings.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists payment methods with certain reasons only.
 */
class CTLab_Payment_Explainer {

	/**
	 * Explain payment methods.
	 *
	 * @param array $context  Preview context.
	 * @param array $shipping Shipping result.
	 * @return array[] Method objects.
	 */
	public static function explain( array $context, array $shipping ) {
		$methods        = array();
		$block          = self::checkout_uses_blocks();
		$registered     = $block ? self::block_registered_names() : array();
		$zero_total     = $context['items_total'] + self::first_shipping_cost( $shipping ) <= 0;
		$shown_rate_ids = self::shown_rate_ids( $shipping );

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'ctlab_test' === $id ) {
				continue;
			}
			$row = array(
				'id'          => (string) $id,
				'instance_id' => 0,
				'title'       => CTLab_Preview::plain( '' !== $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title() ),
				'status'      => 'shown',
				'reason_code' => '',
				'reason'      => '',
				'rate_text'   => '',
				'fix_label'   => '',
				'fix_url'     => '',
			);

			if ( 'yes' !== $gateway->enabled ) {
				$methods[] = self::hidden( $row, 'gateway_disabled', __( 'Switched off.', 'qasim-checkout-test-lab-for-woocommerce' ), __( 'Open payment settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::url( 'payments' ) );
				continue;
			}
			if ( $block && ! isset( $registered[ $id ] ) ) {
				// Support is certain only when a block integration is registered under this ID. A plugin could
				// register under another name, so a missing match is reported as unconfirmed, not as "not supported".
				$row['reason_code'] = 'block_support_unconfirmed';
				$row['reason']      = __( 'We could not confirm block checkout support. If it does not show at checkout, ask the plugin\'s developer, or switch to the classic checkout.', 'qasim-checkout-test-lab-for-woocommerce' );
				$row['fix_label']   = __( 'Open payment settings', 'qasim-checkout-test-lab-for-woocommerce' );
				$row['fix_url']     = esc_url_raw( CTLab_Fix_Links::url( 'payments' ) );
				$methods[]          = $row;
				continue;
			}
			if ( $zero_total ) {
				$methods[] = self::hidden( $row, 'no_payment_needed', __( 'The cart total is zero, so no payment step is needed.', 'qasim-checkout-test-lab-for-woocommerce' ), '', '' );
				continue;
			}
			if ( 'cod' === $id ) {
				$cod = self::cod_reason( $gateway, $context, $shown_rate_ids );
				if ( null !== $cod ) {
					$methods[] = self::hidden( $row, $cod[0], $cod[1], __( 'Open its settings', 'qasim-checkout-test-lab-for-woocommerce' ), CTLab_Fix_Links::gateway( 'cod' ) );
					continue;
				}
			}
			if ( 'bacs' === $id && ! self::bacs_has_accounts() ) {
				// Bank transfer still shows at checkout without account details; this is a warning, not a hiding reason.
				$row['reason_code'] = 'bacs_no_accounts';
				$row['reason']      = __( 'Shows, but no bank account details are set, so customers will not know where to send money.', 'qasim-checkout-test-lab-for-woocommerce' );
				$row['fix_label']   = __( 'Open its settings', 'qasim-checkout-test-lab-for-woocommerce' );
				$row['fix_url']     = esc_url_raw( CTLab_Fix_Links::gateway( 'bacs' ) );
			}
			$methods[] = $row;
		}
		return $methods;
	}

	/**
	 * Cash on delivery rules from WC_Gateway_COD::is_available(), using the preview's shipping.
	 *
	 * @param WC_Payment_Gateway $gateway        Cash on delivery.
	 * @param array              $context        Preview context.
	 * @param string[]           $shown_rate_ids Shown shipping rate IDs as method_id:instance_id.
	 * @return array|null [ reason_code, sentence ] or null when it shows.
	 */
	private static function cod_reason( $gateway, array $context, array $shown_rate_ids ) {
		$is_virtual = ! $context['needs_shipping'];
		if ( $is_virtual && empty( $gateway->enable_for_virtual ) ) {
			return array( 'cod_virtual', __( 'Cash on delivery is not allowed for orders with only downloads or services.', 'qasim-checkout-test-lab-for-woocommerce' ) );
		}
		$allowed = array_filter( (array) $gateway->enable_for_methods );
		if ( $is_virtual || empty( $allowed ) || empty( $shown_rate_ids ) ) {
			return null;
		}
		foreach ( $shown_rate_ids as $rate_id ) {
			if ( in_array( $rate_id, $allowed, true ) || in_array( wc_get_string_before_colon( $rate_id ), $allowed, true ) ) {
				return null;
			}
		}
		return array( 'cod_shipping_restriction', __( 'Cash on delivery is limited to certain shipping methods, and none of the shown ones matches.', 'qasim-checkout-test-lab-for-woocommerce' ) );
	}

	/**
	 * Whether Bank transfer has at least one account number or IBAN set.
	 *
	 * @return bool
	 */
	private static function bacs_has_accounts() {
		foreach ( (array) get_option( 'woocommerce_bacs_accounts', array() ) as $account ) {
			if ( is_array( $account ) && ( ! empty( $account['account_number'] ) || ! empty( $account['iban'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the checkout page uses the Checkout block.
	 *
	 * @return bool
	 */
	private static function checkout_uses_blocks() {
		$page_id = (int) wc_get_page_id( 'checkout' );
		return $page_id > 0 && has_block( 'woocommerce/checkout', $page_id );
	}

	/**
	 * Names registered with the block checkout's payment method registry.
	 *
	 * @return array name => true
	 */
	private static function block_registered_names() {
		$names = array();
		try {
			$registry = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class );
			foreach ( array_keys( (array) $registry->get_all_registered() ) as $name ) {
				$names[ $name ] = true;
			}
		} catch ( Throwable $e ) {
			return array();
		}
		return $names;
	}

	/**
	 * Rate IDs of the shown shipping methods, as method_id:instance_id (what WooCommerce compares).
	 *
	 * @param array $shipping Shipping result.
	 * @return string[]
	 */
	private static function shown_rate_ids( array $shipping ) {
		$ids = array();
		foreach ( $shipping['methods'] as $method ) {
			if ( 'shown' === $method['status'] && '' !== $method['id'] ) {
				$ids[] = $method['id'] . ':' . (int) $method['instance_id'];
			}
		}
		return $ids;
	}

	/**
	 * Cost of the first shown shipping method (WooCommerce picks the first by default).
	 *
	 * @param array $shipping Shipping result.
	 * @return float
	 */
	private static function first_shipping_cost( array $shipping ) {
		foreach ( $shipping['methods'] as $method ) {
			if ( 'shown' === $method['status'] ) {
				return (float) $method['cost'];
			}
		}
		return 0.0;
	}

	/**
	 * Mark a row hidden with a reason and Fix link.
	 *
	 * @param array  $row    Row.
	 * @param string $code   Reason code.
	 * @param string $reason Sentence.
	 * @param string $label  Fix label.
	 * @param string $url    Fix URL.
	 * @return array
	 */
	private static function hidden( array $row, $code, $reason, $label, $url ) {
		$row['status']      = 'hidden';
		$row['reason_code'] = $code;
		$row['reason']      = $reason;
		$row['fix_label']   = '' !== $url ? $label : '';
		$row['fix_url']     = '' !== $url ? esc_url_raw( $url ) : '';
		return $row;
	}
}
