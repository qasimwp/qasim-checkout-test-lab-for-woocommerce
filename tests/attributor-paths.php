<?php
/**
 * DEV ONLY (not shipped in the ZIP). Checks that the filter attributor shows folder names only,
 * never a server path, for every kind of callback. Read-only: it adds callbacks to a made-up
 * hook in this process and changes nothing in the database.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\attributor-paths.php
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';
require_once CTLAB_DIR . 'includes/diagnose/class-ctlab-filter-attributor.php';

/**
 * Invokable object defined in this plugin folder.
 */
class CTLab_T_Invokable {
	/**
	 * Filter callback.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public function __invoke( $value ) {
		return $value;
	}
}

$ctlab_hook  = 'ctlab_t_attributor_hook';
$ctlab_cases = array(
	'closure'                                    => array( static function ( $value ) {
		return $value;
	}, 'unknown code' ),
	'plugin function (wc_get_order)'             => array( 'wc_get_order', 'woocommerce' ),
	'plugin static method string (WC_Tax::find_rates)' => array( 'WC_Tax::find_rates', 'woocommerce' ),
	'plugin static method array'                 => array( array( 'WC_Shipping_Zones', 'get_zones' ), 'woocommerce' ),
	'plugin object method (WC()->init)'=> array( array( WC(), 'init' ), 'woocommerce' ),
	'invokable object in this plugin'            => array( new CTLab_T_Invokable(), 'checkout-test-lab-for-woocommerce' ),
	'WordPress core function'                    => array( 'wp_kses_post', 'WordPress' ),
	'missing function'                           => array( 'ctlab_t_no_such_function', 'unknown code' ),
);
if ( function_exists( 'twentytwentyfive_post_format_setup' ) ) {
	$ctlab_cases['theme function (twentytwentyfive)'] = array( 'twentytwentyfive_post_format_setup', 'twentytwentyfive' );
}

$ctlab_all = array();
foreach ( $ctlab_cases as $ctlab_label => $ctlab_case ) {
	remove_all_filters( $ctlab_hook );
	add_filter( $ctlab_hook, $ctlab_case[0] );
	$ctlab_got   = CTLab_Filter_Attributor::sources( $ctlab_hook );
	$ctlab_all   = array_merge( $ctlab_all, $ctlab_got );
	ctlab_t_check( "{$ctlab_label}: shows \"" . implode( ', ', $ctlab_got ) . '"', array( $ctlab_case[1] ) === $ctlab_got );
}
remove_all_filters( $ctlab_hook );

$ctlab_bad = array();
foreach ( $ctlab_all as $ctlab_name ) {
	if ( preg_match( '#[/\\\\:]#', $ctlab_name ) || false !== stripos( $ctlab_name, 'xampp' ) || false !== stripos( $ctlab_name, 'htdocs' ) ) {
		$ctlab_bad[] = $ctlab_name;
	}
}
ctlab_t_check( 'no name contains a path, a drive letter or a folder above the plugin or theme', array() === $ctlab_bad, implode( ', ', $ctlab_bad ) );

ctlab_t_total();
exit( $GLOBALS['ctlab_t']['fail'] ? 1 : 0 );
