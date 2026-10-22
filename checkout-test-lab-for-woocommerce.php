<?php
/**
 * Plugin Name:          Checkout Test Lab for WooCommerce
 * Plugin URI:           https://qasim-wordpress-developer.com/checkout-test-lab-for-woocommerce/
 * Description:          Test your WooCommerce checkout in one click, and find out why a shipping or payment method is missing, before a customer does.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         8.0
 * Requires Plugins:     woocommerce
 * Author:               Muhammad Qasim
 * Author URI:           https://qasim-wordpress-developer.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          checkout-test-lab-for-woocommerce
 * WC requires at least: 9.0
 * WC tested up to:      11.1.2
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

define( 'CTLAB_VERSION', '1.0.0' );
define( 'CTLAB_FILE', __FILE__ );
define( 'CTLAB_DIR', plugin_dir_path( __FILE__ ) );
define( 'CTLAB_URL', plugin_dir_url( __FILE__ ) );
define( 'CTLAB_SLUG', 'checkout-test-lab-for-woocommerce' );

require_once CTLAB_DIR . 'includes/class-ctlab-plugin.php';

add_action( 'plugins_loaded', array( 'CTLab_Plugin', 'init' ), 20 );
