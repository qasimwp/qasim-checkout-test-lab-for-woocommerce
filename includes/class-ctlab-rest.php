<?php
/**
 * REST routes under ctlab/v1.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles the plugin's REST routes.
 */
class CTLab_Rest {

	const NS = 'ctlab/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Every route: the user must be able to manage WooCommerce.
	 *
	 * @return true|WP_Error
	 */
	public static function permission() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new WP_Error(
			'ctlab_forbidden',
			__( 'Only store managers can use Checkout Test Lab.', 'qasim-checkout-test-lab-for-woocommerce' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_products' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_search' ),
						'validate_callback' => array( __CLASS__, 'validate_short_string' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/session',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_session' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					// Not marked required: WordPress validates required args before permission_callback,
					// which would answer 400 instead of 401/403 to users without the capability.
					'items'       => array(
						'type'              => 'array',
						'validate_callback' => array( __CLASS__, 'validate_items' ),
						'sanitize_callback' => array( __CLASS__, 'sanitize_items' ),
					),
					'coupon'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_coupon' ),
						'validate_callback' => array( __CLASS__, 'validate_short_string' ),
					),
					'customer'    => array(
						'type'              => 'object',
						'default'           => array(),
						'validate_callback' => array( __CLASS__, 'validate_customer' ),
						'sanitize_callback' => array( __CLASS__, 'sanitize_customer' ),
					),
					'result'      => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => array( __CLASS__, 'validate_result' ),
					),
					'keep_stock'  => array(
						'type'              => 'boolean',
						'default'           => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'send_emails' => array(
						'type'              => 'boolean',
						'default'           => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/session/end',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'end_session' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_settings' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'result'            => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => array( __CLASS__, 'validate_result' ),
					),
					'keep_stock'        => array(
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'send_emails'       => array(
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'auto_remove_days'  => array(
						'type'              => 'integer',
						'enum'              => CTLab_Settings::AUTO_REMOVE_CHOICES,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'show_help_link'    => array(
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
					// Per-user: hide the first-run panel on the Test Lab screen.
					'dismiss_first_run' => array(
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_orders' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'page' => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/cleanup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'cleanup' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(),
			)
		);

		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					// Not marked required, for the same reason as /session.
					'items'   => array(
						'type'              => 'array',
						'validate_callback' => array( __CLASS__, 'validate_items' ),
						'sanitize_callback' => array( __CLASS__, 'sanitize_items' ),
					),
					'coupon'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_coupon' ),
						'validate_callback' => array( __CLASS__, 'validate_short_string' ),
					),
					'address' => array(
						'type'              => 'object',
						'validate_callback' => array( __CLASS__, 'validate_customer' ),
						'sanitize_callback' => array( __CLASS__, 'sanitize_customer' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'store_check' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(),
			)
		);
	}

	/* ---------- Callbacks ---------- */

	/**
	 * GET /products: up to 10 purchasable simple products and variations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_products( WP_REST_Request $request ) {
		$search = (string) $request->get_param( 'search' );

		if ( '' === $search ) {
			$ids = wc_get_products(
				array(
					'status'  => 'publish',
					'type'    => array( 'simple' ),
					'limit'   => 30,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				)
			);
		} else {
			$data_store = WC_Data_Store::load( 'product' );
			$ids        = $data_store->search_products( $search, '', true, false, 30 );
		}

		$items = array();
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! self::is_listable_product( $product ) ) {
				continue;
			}
			// Products that cannot be bought are listed too, greyed out with the reason.
			$reason  = self::unavailable_reason( $product );
			$items[] = array_merge(
				self::product_to_array( $product ),
				array(
					'available' => '' === $reason,
					'reason'    => $reason,
				)
			);
			if ( count( $items ) >= 10 ) {
				break;
			}
		}

		return rest_ensure_response( $items );
	}

	/**
	 * Whether a product may appear in the search list: a published simple product or variation.
	 *
	 * @param WC_Product|null|false $product Product.
	 * @return bool
	 */
	private static function is_listable_product( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			return false;
		}
		$status_product = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		return $status_product && 'publish' === $status_product->get_status();
	}

	/**
	 * Why a listed product cannot be picked, or '' when it can.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function unavailable_reason( WC_Product $product ) {
		if ( ! $product->is_in_stock() ) {
			return __( 'Out of stock', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		if ( '' === $product->get_price() ) {
			return __( 'No price set', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		if ( ! $product->is_purchasable() ) {
			return __( 'Cannot be bought', 'qasim-checkout-test-lab-for-woocommerce' );
		}
		return '';
	}

	/**
	 * POST /session: validate the choices, create a session and return a start link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_session( WP_REST_Request $request ) {
		$items = $request->get_param( 'items' );
		if ( empty( $items ) || null === $request->get_param( 'result' ) ) {
			return new WP_Error(
				'ctlab_missing_choices',
				__( 'Choose at least one product and what the payment should do, then try again.', 'qasim-checkout-test-lab-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}
		foreach ( $items as $item ) {
			$check_id = $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
			$product  = wc_get_product( $check_id );
			if ( ! self::is_testable_product( $product ) || ( $item['variation_id'] && $product->get_parent_id() !== $item['product_id'] ) ) {
				return new WP_Error(
					'ctlab_bad_product',
					__( 'One of the products cannot be bought right now. Pick a product that is in stock and has a price.', 'qasim-checkout-test-lab-for-woocommerce' ),
					array( 'status' => 400 )
				);
			}
		}

		$customer = array_filter( (array) $request->get_param( 'customer' ), 'strlen' );
		$me       = CTLab_Settings::get_me();
		if ( isset( $customer['country'] ) && $customer['country'] !== $me['country'] ) {
			// A different country: the saved state, postcode and address no longer apply.
			$me['state']     = '';
			$me['postcode']  = '';
			$me['city']      = '';
			$me['address_1'] = '';
		}
		$customer = array_merge( $me, $customer );

		$data = array(
			'result'      => (string) $request->get_param( 'result' ),
			'keep_stock'  => (bool) $request->get_param( 'keep_stock' ),
			'send_emails' => (bool) $request->get_param( 'send_emails' ),
			'items'       => $items,
			'coupon'      => (string) $request->get_param( 'coupon' ),
			'customer'    => $customer,
		);

		$created = CTLab_Session::create( $data );

		// Saving the test choices also makes sure the default auto-remove job exists.
		CTLab_Cleanup::sync_schedule( CTLab_Settings::get()['auto_remove_days'] );

		CTLab_Settings::update(
			array(
				'result'      => $data['result'],
				'keep_stock'  => $data['keep_stock'],
				'send_emails' => $data['send_emails'],
				'last_preset' => 'me',
				'last_run'    => array(
					'items'    => $items,
					'coupon'   => $data['coupon'],
					'country'  => $customer['country'],
					'state'    => $customer['state'],
					'postcode' => $customer['postcode'],
				),
			)
		);

		return rest_ensure_response(
			array(
				'start_url' => esc_url_raw( CTLab_Start::start_url( $created['token'] ) ),
				'expires'   => (int) $created['session']['expires'],
			)
		);
	}

	/**
	 * POST /session/end.
	 *
	 * @return WP_REST_Response
	 */
	public static function end_session() {
		CTLab_Session::end( 'manual' );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * POST /settings: save defaults.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$changes = array();
		foreach ( array( 'result', 'keep_stock', 'send_emails', 'auto_remove_days', 'show_help_link' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}
		if ( true === $request->get_param( 'dismiss_first_run' ) ) {
			CTLab_Settings::dismiss( 'first_run' );
		}
		$saved = empty( $changes ) ? CTLab_Settings::get() : CTLab_Settings::update( $changes );
		return rest_ensure_response( self::public_settings( $saved ) );
	}

	/**
	 * GET /orders: one page of flagged test orders, newest first.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_orders( WP_REST_Request $request ) {
		$per_page = 20;
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$result   = wc_get_orders(
			CTLab_Orders::query_args(
				array(
					'limit'    => $per_page,
					'page'     => $page,
					'paginate' => true,
					'orderby'  => 'date',
					'order'    => 'DESC',
				)
			)
		);

		$items = array();
		foreach ( $result->orders as $order ) {
			if ( ! CTLab_Orders::is_flagged( $order ) ) {
				continue;
			}
			$opts     = CTLab_Orders::get_opts( $order );
			$created  = $order->get_date_created();
			$shipping = $order->get_shipping_method();
			$items[]  = array(
				'id'            => $order->get_id(),
				'number'        => (string) $order->get_order_number(),
				'date'          => $created ? wc_format_datetime( $created, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '',
				'result'        => '' !== $opts['result'] ? CTLab_Results::label( $opts['result'] ) : '',
				'status'        => wc_get_order_status_name( $order->get_status() ),
				'total_text'    => trim( html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ) ),
				'shipping_text' => '' !== $shipping ? html_entity_decode( wp_strip_all_tags( $shipping ), ENT_QUOTES, 'UTF-8' ) : '',
				'edit_url'      => esc_url_raw( $order->get_edit_order_url() ),
			);
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => (int) $result->total,
				'pages' => (int) $result->max_num_pages,
			)
		);
	}

	/**
	 * POST /cleanup: delete the next batch of 25 flagged test orders.
	 *
	 * @return WP_REST_Response
	 */
	public static function cleanup() {
		return rest_ensure_response( CTLab_Cleanup::delete_batch( 25 ) );
	}

	/**
	 * POST /preview: what a customer would see for these items and this address. Places no order
	 * and never reads or changes the cart, customer or WooCommerce session.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$items   = $request->get_param( 'items' );
		$address = (array) $request->get_param( 'address' );
		if ( empty( $items ) || empty( $address['country'] ) ) {
			return new WP_Error(
				'ctlab_missing_choices',
				__( 'Choose at least one product and a country, then try again.', 'qasim-checkout-test-lab-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			if ( ! self::is_testable_product( $product ) || ( $item['variation_id'] && $product->get_parent_id() !== $item['product_id'] ) ) {
				return new WP_Error(
					'ctlab_bad_product',
					__( 'One of the products cannot be bought right now. Pick a product that is in stock and has a price.', 'qasim-checkout-test-lab-for-woocommerce' ),
					array( 'status' => 400 )
				);
			}
		}

		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-fix-links.php';
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-filter-attributor.php';
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-shipping-explainer.php';
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-payment-explainer.php';
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-preview.php';

		$address = array(
			'country'  => (string) $address['country'],
			'state'    => isset( $address['state'] ) ? (string) $address['state'] : '',
			'postcode' => isset( $address['postcode'] ) ? (string) $address['postcode'] : '',
			'city'     => isset( $address['city'] ) ? (string) $address['city'] : '',
		);

		return rest_ensure_response( CTLab_Preview::run( $items, (string) $request->get_param( 'coupon' ), $address ) );
	}

	/**
	 * POST /check: run the twelve store checks. The diagnose classes load only here.
	 *
	 * @return WP_REST_Response
	 */
	public static function store_check() {
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-fix-links.php';
		require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-store-check.php';
		return rest_ensure_response( CTLab_Store_Check::run() );
	}

	/* ---------- Helpers ---------- */

	/**
	 * Settings safe to send to the browser.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function public_settings( array $settings ) {
		return array(
			'result'           => $settings['result'],
			'keep_stock'       => $settings['keep_stock'],
			'send_emails'      => $settings['send_emails'],
			'auto_remove_days' => $settings['auto_remove_days'],
			'show_help_link'   => $settings['show_help_link'],
			'last_run'         => $settings['last_run'],
		);
	}

	/**
	 * Whether a product can be used in a test: published simple product or variation, purchasable, in stock.
	 *
	 * @param WC_Product|null|false $product Product.
	 * @return bool
	 */
	public static function is_testable_product( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			return false;
		}
		$status_product = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $status_product || 'publish' !== $status_product->get_status() ) {
			return false;
		}
		return $product->is_purchasable() && $product->is_in_stock();
	}

	/**
	 * Product as plain data for the browser.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function product_to_array( WC_Product $product ) {
		return array(
			'id'           => $product->get_id(),
			'product_id'   => $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(),
			'variation_id' => $product->is_type( 'variation' ) ? $product->get_id() : 0,
			'name'         => wp_strip_all_tags( html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ) ),
			'price_text'   => self::plain_price( (float) wc_get_price_to_display( $product ) ),
			'in_stock'     => $product->is_in_stock(),
			'type'         => $product->get_type(),
		);
	}

	/**
	 * A price as plain text (no HTML, entities decoded).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function plain_price( $amount ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/* ---------- Validation and sanitising ---------- */

	/**
	 * Strings up to 50 characters (search, coupon).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function validate_short_string( $value ) {
		return is_string( $value ) && strlen( $value ) <= 50;
	}

	/**
	 * Search term.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_search( $value ) {
		return substr( sanitize_text_field( (string) $value ), 0, 50 );
	}

	/**
	 * Coupon code.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_coupon( $value ) {
		return wc_format_coupon_code( sanitize_text_field( (string) $value ) );
	}

	/**
	 * Result slug must be one of the seven.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function validate_result( $value ) {
		return is_string( $value ) && CTLab_Results::exists( sanitize_key( $value ) );
	}

	/**
	 * Items: 1 to 20 lines of { product_id, variation_id?, qty } with positive integers, qty 1 to 99.
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_items( $value ) {
		$error = new WP_Error( 'ctlab_bad_items', __( 'Choose 1 to 20 products, each with a quantity from 1 to 99.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
		if ( ! is_array( $value ) || count( $value ) < 1 || count( $value ) > 20 ) {
			return $error;
		}
		foreach ( $value as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['product_id'] ) ) {
				return $error;
			}
			$product_id   = filter_var( $item['product_id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			$variation_id = isset( $item['variation_id'] ) ? filter_var( $item['variation_id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : 0;
			$qty          = isset( $item['qty'] ) ? filter_var(
				$item['qty'],
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 1,
						'max_range' => 99,
					),
				)
			) : 1;
			if ( false === $product_id || false === $variation_id || false === $qty ) {
				return $error;
			}
		}
		return true;
	}

	/**
	 * Items to clean integers.
	 *
	 * @param array $value Validated items.
	 * @return array
	 */
	public static function sanitize_items( $value ) {
		$items = array();
		foreach ( (array) $value as $item ) {
			$items[] = array(
				'product_id'   => absint( $item['product_id'] ),
				'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
				'qty'          => isset( $item['qty'] ) ? max( 1, min( 99, absint( $item['qty'] ) ) ) : 1,
			);
		}
		return $items;
	}

	/**
	 * Customer: known country, valid state for that country, valid email, short text fields.
	 *
	 * @param mixed $value Value.
	 * @return true|WP_Error
	 */
	public static function validate_customer( $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'ctlab_bad_customer', __( 'Check the customer details and try again.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
		}
		foreach ( $value as $key => $field ) {
			if ( ! is_string( $field ) || strlen( $field ) > 100 ) {
				return new WP_Error( 'ctlab_bad_customer', __( 'Customer details can be up to 100 characters each.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
			}
		}

		$country = isset( $value['country'] ) ? strtoupper( (string) $value['country'] ) : '';
		if ( '' !== $country ) {
			$countries = WC()->countries->get_countries();
			if ( ! isset( $countries[ $country ] ) ) {
				return new WP_Error( 'ctlab_bad_country', __( 'Choose a country from the list.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$state  = isset( $value['state'] ) ? strtoupper( (string) $value['state'] ) : '';
			$states = WC()->countries->get_states( $country );
			if ( '' !== $state && is_array( $states ) && ! empty( $states ) && ! isset( $states[ $state ] ) ) {
				return new WP_Error( 'ctlab_bad_state', __( 'Choose a state that belongs to the chosen country.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
			}
		}

		if ( isset( $value['email'] ) && '' !== $value['email'] && ! is_email( sanitize_email( $value['email'] ) ) ) {
			return new WP_Error( 'ctlab_bad_email', __( 'Enter a valid email address for the test customer.', 'qasim-checkout-test-lab-for-woocommerce' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Customer to known keys and clean values.
	 *
	 * @param mixed $value Validated customer.
	 * @return array
	 */
	public static function sanitize_customer( $value ) {
		$out = array();
		foreach ( array( 'first_name', 'last_name', 'phone', 'address_1', 'city', 'state', 'postcode', 'country' ) as $key ) {
			if ( isset( $value[ $key ] ) ) {
				$out[ $key ] = substr( sanitize_text_field( (string) $value[ $key ] ), 0, 100 );
			}
		}
		if ( isset( $out['country'] ) ) {
			$out['country'] = strtoupper( $out['country'] );
		}
		if ( isset( $out['state'] ) ) {
			$out['state'] = strtoupper( $out['state'] );
		}
		if ( isset( $value['email'] ) ) {
			$out['email'] = sanitize_email( (string) $value['email'] );
		}
		return $out;
	}
}
