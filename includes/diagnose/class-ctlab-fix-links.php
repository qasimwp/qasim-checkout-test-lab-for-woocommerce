<?php
/**
 * Fix links: a fixed allow-list of WooCommerce admin URLs.
 *
 * URLs are never built from request data. IDs are cast to int and gateway IDs
 * must belong to a registered payment method.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds admin URLs for "Fix" links.
 */
class CTLab_Fix_Links {

	/**
	 * Fixed targets: key => admin path.
	 *
	 * @return array
	 */
	private static function targets() {
		return array(
			'advanced'       => 'admin.php?page=wc-settings&tab=advanced',
			'payments'       => 'admin.php?page=wc-settings&tab=checkout',
			'shipping_zones' => 'admin.php?page=wc-settings&tab=shipping',
			'accounts'       => 'admin.php?page=wc-settings&tab=account',
			'general'        => 'admin.php?page=wc-settings&tab=general',
			'tax'            => 'admin.php?page=wc-settings&tab=tax',
			'add_product'    => 'post-new.php?post_type=product',
		);
	}

	/**
	 * URL of a fixed target, or '' for an unknown key.
	 *
	 * @param string $key Target key.
	 * @return string
	 */
	public static function url( $key ) {
		$targets = self::targets();
		return isset( $targets[ $key ] ) ? admin_url( $targets[ $key ] ) : '';
	}

	/**
	 * Edit screen of one shipping zone (0 is "Locations not covered by your other zones").
	 *
	 * @param int $zone_id Zone ID.
	 * @return string
	 */
	public static function zone( $zone_id ) {
		return admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . absint( $zone_id ) );
	}

	/**
	 * Settings screen of one payment method, only if it is registered with WooCommerce.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function gateway( $gateway_id ) {
		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( ! is_string( $gateway_id ) || ! isset( $gateways[ $gateway_id ] ) ) {
			return self::url( 'payments' );
		}
		return admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . rawurlencode( strtolower( $gateway_id ) ) );
	}

	/**
	 * Edit screen of one product.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function product( $product_id ) {
		return admin_url( 'post.php?post=' . absint( $product_id ) . '&action=edit' );
	}
}
