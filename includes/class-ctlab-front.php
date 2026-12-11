<?php
/**
 * Test-mode signals for the tester: admin bar node, checkout notice and result card.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output. Hooks are added only for users who can manage WooCommerce,
 * so customers and visitors get no extra work.
 */
class CTLab_Front {

	/**
	 * What has already been printed in this request. The order-confirmation Status block
	 * runs woocommerce_before_thankyou itself, so several hooks can ask for the same output.
	 *
	 * @var array
	 */
	private static $printed = array(
		'card'   => false,
		'notice' => false,
	);

	/**
	 * Register the late hook that decides whether this user is a tester.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_for_testers' ) );
	}

	/**
	 * Add the output hooks for testers only.
	 *
	 * @return void
	 */
	public static function register_for_testers() {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'classic_checkout_notice' ), 5 );
		add_action( 'woocommerce_before_thankyou', array( __CLASS__, 'classic_result_card' ), 5 );
		add_filter( 'render_block', array( __CLASS__, 'render_block' ), 10, 2 );
	}

	/**
	 * Minutes left in the live session, at least 1.
	 *
	 * @param array $session Live session.
	 * @return int
	 */
	private static function minutes_left( array $session ) {
		return max( 1, (int) ceil( ( (int) $session['expires'] - time() ) / MINUTE_IN_SECONDS ) );
	}

	/**
	 * Admin bar node while a test is live.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public static function admin_bar( $bar ) {
		$session = CTLab_Session::get();
		if ( null === $session ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'ctlab-test-mode',
				'title' => esc_html(
					sprintf(
						/* translators: %d: minutes left in the test. */
						__( 'Test mode on, ends in %d min', 'qasim-checkout-test-lab-for-woocommerce' ),
						self::minutes_left( $session )
					)
				),
				'href'  => CTLab_Start::lab_url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'ctlab-test-mode',
				'id'     => 'ctlab-open',
				'title'  => esc_html__( 'Open Test Checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
				'href'   => CTLab_Start::lab_url(),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'ctlab-test-mode',
				'id'     => 'ctlab-end',
				'title'  => esc_html__( 'End test', 'qasim-checkout-test-lab-for-woocommerce' ),
				'href'   => CTLab_Start::end_url(),
			)
		);
	}

	/**
	 * Enqueue front.css only when a test is live or a test order is being shown.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( CTLab_Session::is_live() || null !== self::received_test_order() ) {
			wp_enqueue_style( 'ctlab-front', CTLAB_URL . 'assets/front.css', array(), CTLab_Plugin::asset_version( 'assets/front.css' ) );
		}
	}

	/**
	 * Classic checkout notice.
	 *
	 * @return void
	 */
	public static function classic_checkout_notice() {
		echo self::notice_once(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
	}

	/**
	 * Order-received result card. woocommerce_before_thankyou fires on the classic
	 * thank-you template and inside the block Order Confirmation Status block.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function classic_result_card( $order_id ) {
		echo self::card_once( wc_get_order( $order_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
	}

	/**
	 * Block checkout notice, and a fallback card for block confirmations that do not
	 * run woocommerce_before_thankyou. Both go through the once-per-request guards.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function render_block( $content, $block ) {
		$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

		if ( 'woocommerce/checkout' === $name && ! is_order_received_page() ) {
			return self::notice_once( self::align_class( $content ) ) . $content;
		}

		if ( 'woocommerce/order-confirmation-status' === $name ) {
			return self::card_once( self::received_test_order() ) . $content;
		}

		return $content;
	}

	/**
	 * The wide or full alignment class of a block's wrapper, or ''. A theme's constrained layout
	 * sizes the notice like the block next to it only when both have the same alignment class.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	private static function align_class( $content ) {
		$tags = new WP_HTML_Tag_Processor( $content );
		if ( $tags->next_tag() ) {
			foreach ( array( 'alignwide', 'alignfull' ) as $class ) {
				if ( $tags->has_class( $class ) ) {
					return $class;
				}
			}
		}
		return '';
	}

	/**
	 * The checkout notice HTML the first time it is asked for in a request, then ''.
	 *
	 * @param string $align_class Alignment class of the checkout block, or ''.
	 * @return string
	 */
	private static function notice_once( $align_class = '' ) {
		if ( self::$printed['notice'] ) {
			return '';
		}
		$html = self::checkout_notice_html( $align_class );
		if ( '' !== $html ) {
			self::$printed['notice'] = true;
		}
		return $html;
	}

	/**
	 * The result card HTML for a flagged order the first time it is asked for in a request, then ''.
	 *
	 * @param WC_Order|false|null $order Order.
	 * @return string
	 */
	private static function card_once( $order ) {
		if ( self::$printed['card'] || ! CTLab_Orders::is_flagged( $order ) ) {
			return '';
		}
		self::$printed['card'] = true;
		return self::result_card_html( $order );
	}

	/**
	 * Forget what was printed. For the dev regression test only.
	 *
	 * @return void
	 */
	public static function reset_printed() {
		self::$printed = array(
			'card'   => false,
			'notice' => false,
		);
	}

	/**
	 * The flagged order shown on the current order-received page, if any.
	 *
	 * @return WC_Order|null
	 */
	private static function received_test_order() {
		if ( ! is_order_received_page() ) {
			return null;
		}
		$order_id = absint( get_query_var( 'order-received' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		return CTLab_Orders::is_flagged( $order ) ? $order : null;
	}

	/**
	 * Checkout notice HTML, empty when no test is live.
	 *
	 * @param string $align_class Alignment class of the checkout block, or ''.
	 * @return string
	 */
	private static function checkout_notice_html( $align_class = '' ) {
		$session = CTLab_Session::get();
		if ( null === $session ) {
			return '';
		}
		$detail = sprintf(
			/* translators: %s: result name, for example "Processing". */
			__( 'Result: %s', 'qasim-checkout-test-lab-for-woocommerce' ),
			CTLab_Results::label( (string) $session['result'] )
		);
		// A lab flask. Static markup, hidden from screen readers.
		$icon = '<svg class="ctlab-notice__icon" aria-hidden="true" focusable="false" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 3v6.2L4.7 18.3A1.8 1.8 0 0 0 6.3 21h11.4a1.8 1.8 0 0 0 1.6-2.7L14 9.2V3"/><path d="M7.2 15h9.6"/></svg>';
		return sprintf(
			'<div class="%1$s" role="status">%2$s<div class="ctlab-notice__body"><span class="ctlab-notice__pill">%3$s</span> <span class="ctlab-notice__main">%4$s</span> <span class="ctlab-notice__detail">%5$s</span></div> <a class="ctlab-notice__end" href="%6$s">%7$s</a></div>',
			esc_attr( trim( 'ctlab-notice ' . $align_class ) ),
			$icon,
			esc_html__( 'TEST MODE', 'qasim-checkout-test-lab-for-woocommerce' ),
			esc_html__( 'No real payment will be taken.', 'qasim-checkout-test-lab-for-woocommerce' ),
			esc_html( $detail ),
			esc_url( CTLab_Start::end_url() ),
			esc_html__( 'End test', 'qasim-checkout-test-lab-for-woocommerce' )
		);
	}

	/**
	 * Result card HTML for a flagged order.
	 *
	 * @param WC_Order $order Flagged order.
	 * @return string
	 */
	private static function result_card_html( WC_Order $order ) {
		$opts = CTLab_Orders::get_opts( $order );

		$title = sprintf(
			/* translators: 1: order number, 2: order status name. */
			__( 'Test order #%1$s: %2$s', 'qasim-checkout-test-lab-for-woocommerce' ),
			$order->get_order_number(),
			wc_get_order_status_name( $order->get_status() )
		);

		$stock = $opts['keep_stock']
			? __( 'Stock: unchanged', 'qasim-checkout-test-lab-for-woocommerce' )
			: __( 'Stock: reduced', 'qasim-checkout-test-lab-for-woocommerce' );

		$emails = $opts['send_emails']
			/* translators: %s: email address the test emails go to. */
			? sprintf( __( 'Emails: sent (to %s)', 'qasim-checkout-test-lab-for-woocommerce' ), $order->get_billing_email() )
			: __( 'Emails: not sent', 'qasim-checkout-test-lab-for-woocommerce' );

		$notes = array();
		if ( 0.0 === (float) $order->get_total() ) {
			$notes[] = __( 'The order total was zero, so there was no payment step.', 'qasim-checkout-test-lab-for-woocommerce' );
		} elseif ( 'processing' === $opts['result'] && $order->has_status( 'completed' ) ) {
			$notes[] = __( 'WooCommerce marked this order Completed because it only has downloads. That is normal.', 'qasim-checkout-test-lab-for-woocommerce' );
		}

		$links = array(
			array( $order->get_edit_order_url(), __( 'View order', 'qasim-checkout-test-lab-for-woocommerce' ) ),
			array( CTLab_Start::lab_url( '', 'run' ), __( 'Run again', 'qasim-checkout-test-lab-for-woocommerce' ) ),
			array( CTLab_Start::delete_order_url( $order->get_id() ), __( 'Delete this test order', 'qasim-checkout-test-lab-for-woocommerce' ) ),
			array( CTLab_Start::lab_url(), __( 'Go back to Test Checkout', 'qasim-checkout-test-lab-for-woocommerce' ) ),
		);

		$html  = '<div class="ctlab-card" role="status">';
		$html .= '<p class="ctlab-card__title">' . esc_html( $title ) . '</p>';
		$html .= '<p class="ctlab-card__meta"><span>' . esc_html( $stock ) . '</span> <span>' . esc_html( $emails ) . '</span></p>';
		foreach ( $notes as $note ) {
			$html .= '<p class="ctlab-card__note">' . esc_html( $note ) . '</p>';
		}
		$html .= '<p class="ctlab-card__links">';
		foreach ( $links as $link ) {
			$html .= '<a class="ctlab-card__link" href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a> ';
		}
		$html .= '</p></div>';

		return $html;
	}
}
