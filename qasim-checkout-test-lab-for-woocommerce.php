<?php
/**
 * Plugin Name:          Qasim Checkout Test Lab – Test Orders for WooCommerce
 * Description:          Place WooCommerce test orders with a built-in test payment method. Check order statuses, emails, and checkout or shipping problems.
 * Version:              1.0.1
 * Requires at least:    6.5
 * Requires PHP:         8.0
 * Requires Plugins:     woocommerce
 * Author:               Muhammad Qasim
 * Author URI:           https://profiles.wordpress.org/qasimwp/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          qasim-checkout-test-lab-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:      11.1.2
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

define( 'CTLAB_VERSION', '1.0.1' );
define( 'CTLAB_FILE', __FILE__ );
define( 'CTLAB_DIR', plugin_dir_path( __FILE__ ) );
define( 'CTLAB_URL', plugin_dir_url( __FILE__ ) );

require_once CTLAB_DIR . 'includes/class-ctlab-plugin.php';

add_action( 'plugins_loaded', array( 'CTLab_Plugin', 'init' ), 20 );
