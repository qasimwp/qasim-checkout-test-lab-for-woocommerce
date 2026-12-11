<?php
/**
 * Test Lab admin screen: submenu, assets, screen shell, plugin-row link and Plugins-screen notice.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen.
 */
class CTLab_Admin {

	// Help tab links. Only shown as links; nothing is fetched from them.
	const DOCS_URL         = 'https://wordpress.org/plugins/qasim-checkout-test-lab-for-woocommerce/';
	const FORUM_URL        = 'https://wordpress.org/support/plugin/qasim-checkout-test-lab-for-woocommerce/';
	const DEVELOPER_URL    = 'https://profiles.wordpress.org/qasimwp/';
	const OTHER_PLUGIN_URL = 'https://wordpress.org/plugins/qasim-php-upgrade-check-guard/';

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
		add_filter( 'plugin_action_links_' . plugin_basename( CTLAB_FILE ), array( __CLASS__, 'plugin_row_link' ) );
		add_action( 'admin_notices', array( __CLASS__, 'plugins_screen_notice' ) );
		add_action( 'admin_post_ctlab_dismiss_notice', array( __CLASS__, 'handle_dismiss_notice' ) );
	}

	/**
	 * Add WooCommerce > Test Checkout.
	 *
	 * @return void
	 */
	public static function menu() {
		$suffix            = add_submenu_page(
			'woocommerce',
			__( 'Checkout Test Lab – Test Orders', 'qasim-checkout-test-lab-for-woocommerce' ), // Browser tab title.
			__( 'Test Checkout', 'qasim-checkout-test-lab-for-woocommerce' ),                   // Menu label: short on purpose.
			'manage_woocommerce',
			'ctlab',
			array( __CLASS__, 'render' )
		);
		self::$hook_suffix = is_string( $suffix ) ? $suffix : '';
	}

	/**
	 * "Open Test Checkout" link in the plugin's row on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function plugin_row_link( $links ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%1$s">%2$s</a>', esc_url( CTLab_Start::lab_url() ), esc_html__( 'Open Test Checkout', 'qasim-checkout-test-lab-for-woocommerce' ) )
			);
		}
		return $links;
	}

	/**
	 * One notice, on the Plugins screen only, until the user dismisses it or opens Test Checkout.
	 *
	 * @return void
	 */
	public static function plugins_screen_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_woocommerce' ) || CTLab_Settings::is_dismissed( 'plugins_notice' ) ) {
			return;
		}
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=ctlab_dismiss_notice' ), 'ctlab_dismiss_notice' );
		$message     = sprintf(
			/* translators: 1: opening link tag, 2: closing link tag. */
			esc_html__( 'Checkout Test Lab is ready. %1$sOpen Test Checkout%2$s to run your first test.', 'qasim-checkout-test-lab-for-woocommerce' ),
			'<a href="' . esc_url( CTLab_Start::lab_url() ) . '">',
			'</a>'
		);
		printf(
			'<div class="notice notice-info ctlab-plugins-notice"><p>%1$s</p><p><a href="%2$s">%3$s</a></p></div>',
			$message, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above; only our own link tags are added.
			esc_url( $dismiss_url ),
			esc_html__( 'Hide this message', 'qasim-checkout-test-lab-for-woocommerce' )
		);
	}

	/**
	 * Dismiss the Plugins-screen notice for this user (admin-post).
	 *
	 * @return void
	 */
	public static function handle_dismiss_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store managers can do this.', 'qasim-checkout-test-lab-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'ctlab_dismiss_notice' );
		CTLab_Settings::dismiss( 'plugins_notice' );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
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
		// Once the user has opened Test Checkout, the Plugins-screen notice has done its job.
		if ( ! CTLab_Settings::is_dismissed( 'plugins_notice' ) ) {
			CTLab_Settings::dismiss( 'plugins_notice' );
		}
		echo '<div class="wrap ctlab" id="ctlab-app">';
		echo '<h1>' . esc_html__( 'Checkout Test Lab – Test Orders', 'qasim-checkout-test-lab-for-woocommerce' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Place safe test orders without a real payment gateway, see why a shipping or payment method is missing, and check your store settings.', 'qasim-checkout-test-lab-for-woocommerce' ) . '</p>';
		// WordPress moves admin notices below this marker, so they sit under the line above.
		echo '<hr class="wp-header-end">';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'Checkout Test Lab needs JavaScript. Turn it on in your browser and reload this page.', 'qasim-checkout-test-lab-for-woocommerce' ) . '</p></div></noscript>';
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

		wp_enqueue_style( 'ctlab-admin', CTLAB_URL . 'assets/admin.css', array(), CTLab_Plugin::asset_version( 'assets/admin.css' ) );
		wp_enqueue_script( 'ctlab-admin', CTLAB_URL . 'assets/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), CTLab_Plugin::asset_version( 'assets/admin.js' ), true );
		wp_set_script_translations( 'ctlab-admin', 'qasim-checkout-test-lab-for-woocommerce' );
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
			'settings'       => CTLab_Rest::public_settings( $settings ),
			'me'             => array(
				'label'    => '' !== $name ? $name : $me['email'],
				'country'  => $me['country'],
				'state'    => $me['state'],
				'postcode' => $me['postcode'],
			),
			'results'        => CTLab_Results::all(),
			'groups'         => CTLab_Results::groups(),
			'autoRemove'     => array(
				array(
					'value' => 0,
					'label' => __( 'Never', 'qasim-checkout-test-lab-for-woocommerce' ),
				),
				array(
					'value' => 1,
					'label' => __( '1 day', 'qasim-checkout-test-lab-for-woocommerce' ),
				),
				array(
					'value' => 7,
					'label' => __( '7 days', 'qasim-checkout-test-lab-for-woocommerce' ),
				),
				array(
					'value' => 30,
					'label' => __( '30 days', 'qasim-checkout-test-lab-for-woocommerce' ),
				),
			),
			'countries'      => self::countries(),
			'states'         => self::states(),
			'checkoutType'   => has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ? 'block' : 'classic',
			'currency'       => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'baseCountry'    => WC()->countries->get_base_country(),
			'showHelpLink'   => (bool) $settings['show_help_link'],
			'docsUrl'        => self::DOCS_URL,
			'forumUrl'       => self::FORUM_URL,
			'developerUrl'   => self::DEVELOPER_URL,
			'otherPluginUrl' => self::OTHER_PLUGIN_URL,
			'version'        => CTLAB_VERSION,
			'items'          => self::initial_items( $settings ),
			'session'        => null === $session ? null : array(
				'expires' => (int) $session['expires'],
				'result'  => (string) $session['result'],
			),
			'firstRun'       => ! CTLab_Settings::is_dismissed( 'first_run' ),
			'lastCheck'      => self::last_check(),
			// Facts for "Copy report". No names, emails, addresses or paths.
			'env'            => array(
				'plugin'  => CTLAB_VERSION,
				'wp'      => get_bloginfo( 'version' ),
				'wc'      => WC()->version,
				'php'     => PHP_VERSION,
				'theme'   => wp_get_theme()->get( 'Name' ),
				'storage' => class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'legacy',
			),
			'now'            => time(),
			'notice'         => $notice,
			'newProductUrl'  => admin_url( 'post-new.php?post_type=product' ),
		);
	}

	/**
	 * Verdict of the last Checkout check for the Tab 1 status strip, or null before the first run.
	 * Reads the saved option only; the check classes are not loaded here.
	 *
	 * @return array|null
	 */
	private static function last_check() {
		$last = get_option( 'ctlab_last_check', array() );
		if ( ! is_array( $last ) || empty( $last['time'] ) || empty( $last['verdict'] ) ) {
			return null;
		}
		return array(
			'verdict'         => (string) $last['verdict'],
			'status'          => (string) $last['status'],
			'checked_at_text' => (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ),
		);
	}

	/**
	 * All countries as plain text, code => name.
	 *
	 * @return array
	 */
	private static function countries() {
		$out = array();
		foreach ( WC()->countries->get_countries() as $code => $name ) {
			$out[ $code ] = html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' );
		}
		return $out;
	}

	/**
	 * States for the countries the store sells or ships to, plus the base and "Me" countries.
	 * Other countries get a free-text state field in the browser.
	 *
	 * @return array country code => { state code => name }
	 */
	private static function states() {
		$codes = array_unique(
			array_merge(
				array_keys( WC()->countries->get_allowed_countries() ),
				array_keys( WC()->countries->get_shipping_countries() ),
				array( WC()->countries->get_base_country(), CTLab_Settings::get_me()['country'] )
			)
		);
		$out   = array();
		foreach ( $codes as $code ) {
			$states = WC()->countries->get_states( $code );
			if ( is_array( $states ) && ! empty( $states ) ) {
				foreach ( $states as $state_code => $state_name ) {
					$out[ $code ][ $state_code ] = html_entity_decode( wp_strip_all_tags( $state_name ), ENT_QUOTES, 'UTF-8' );
				}
			} elseif ( is_array( $states ) ) {
				// An empty array means the country has no states; the field is hidden.
				$out[ $code ] = array();
			}
		}
		return $out;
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
