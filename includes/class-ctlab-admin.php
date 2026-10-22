<?php
/**
 * Test Lab admin screen: submenu, assets and the screen shell.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen.
 */
class CTLab_Admin {

	const SUPPORT_URL = 'https://qasim-wordpress-developer.com/';

	/**
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Add WooCommerce > Test Lab.
	 *
	 * @return void
	 */
	public static function menu() {
		$suffix = add_submenu_page(
			'woocommerce',
			__( 'Test Lab', 'checkout-test-lab-for-woocommerce' ),
			__( 'Test Lab', 'checkout-test-lab-for-woocommerce' ),
			'manage_woocommerce',
			'ctlab',
			array( __CLASS__, 'render' )
		);
		self::$hook_suffix = is_string( $suffix ) ? $suffix : '';
	}

	/**
	 * Print the screen shell. The JavaScript builds the rest.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="wrap ctlab" id="ctlab-app">';
		echo '<h1>' . esc_html__( 'Test Lab', 'checkout-test-lab-for-woocommerce' ) . '</h1>';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'Test Lab needs JavaScript. Turn it on in your browser and reload this page.', 'checkout-test-lab-for-woocommerce' ) . '</p></div></noscript>';
		echo '</div>';
	}

	/**
	 * Enqueue admin assets on our screen only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		if ( '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'ctlab-admin', CTLAB_URL . 'assets/admin.css', array(), CTLAB_VERSION );
		wp_enqueue_script( 'ctlab-admin', CTLAB_URL . 'assets/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), CTLAB_VERSION, true );
		wp_set_script_translations( 'ctlab-admin', 'checkout-test-lab-for-woocommerce' );
		wp_add_inline_script( 'ctlab-admin', 'window.CTLAB = ' . wp_json_encode( self::script_data() ) . ';', 'before' );
	}

	/**
	 * Data object for admin.js.
	 *
	 * @return array
	 */
	private static function script_data() {
		$settings = CTLab_Settings::get();
		$me       = CTLab_Settings::get_me();
		$session  = CTLab_Session::get();
		$name     = trim( $me['first_name'] . ' ' . $me['last_name'] );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice code.
		$notice = isset( $_GET['ctlab_notice'] ) ? sanitize_key( wp_unslash( $_GET['ctlab_notice'] ) ) : '';

		return array(
			'settings'      => CTLab_Rest::public_settings( $settings ),
			'me'            => array(
				'label'    => '' !== $name ? $name : $me['email'],
				'country'  => $me['country'],
				'state'    => $me['state'],
				'postcode' => $me['postcode'],
			),
			'results'       => CTLab_Results::all(),
			'groups'        => CTLab_Results::groups(),
			'checkoutType'  => has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ? 'block' : 'classic',
			'currency'      => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'baseCountry'   => WC()->countries->get_base_country(),
			'showHelpLink'  => (bool) $settings['show_help_link'],
			'supportUrl'    => self::SUPPORT_URL,
			'items'         => self::initial_items( $settings ),
			'session'       => null === $session ? null : array(
				'expires' => (int) $session['expires'],
				'result'  => (string) $session['result'],
			),
			'now'           => time(),
			'notice'        => $notice,
			'newProductUrl' => admin_url( 'post-new.php?post_type=product' ),
		);
	}

	/**
	 * Items pre-selected on the form: the last run if its products still work, else the auto-pick.
	 *
	 * @param array $settings Settings.
	 * @return array { auto: bool, list: array }
	 */
	private static function initial_items( array $settings ) {
		$list = array();
		if ( ! empty( $settings['last_run']['items'] ) ) {
			foreach ( $settings['last_run']['items'] as $item ) {
				$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
				if ( CTLab_Rest::is_testable_product( $product ) ) {
					$list[] = array_merge( CTLab_Rest::product_to_array( $product ), array( 'qty' => (int) $item['qty'] ) );
				}
			}
		}
		if ( ! empty( $list ) ) {
			return array(
				'auto' => false,
				'list' => $list,
			);
		}

		$auto = self::auto_pick();
		return array(
			'auto' => true,
			'list' => null === $auto ? array() : array( array_merge( $auto, array( 'qty' => 1 ) ) ),
		);
	}

	/**
	 * The first purchasable, in-stock, published simple product.
	 *
	 * @return array|null
	 */
	private static function auto_pick() {
		$ids = wc_get_products(
			array(
				'status'       => 'publish',
				'type'         => array( 'simple' ),
				'stock_status' => 'instock',
				'limit'        => 20,
				'orderby'      => 'ID',
				'order'        => 'ASC',
				'return'       => 'ids',
			)
		);
		foreach ( (array) $ids as $id ) {
			$product = wc_get_product( $id );
			if ( CTLab_Rest::is_testable_product( $product ) ) {
				return CTLab_Rest::product_to_array( $product );
			}
		}
		return null;
	}
}
