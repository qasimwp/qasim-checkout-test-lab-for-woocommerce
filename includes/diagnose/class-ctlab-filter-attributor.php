<?php
/**
 * Read-only list of the plugins and themes that have code on a WordPress filter.
 *
 * Callbacks are never run here. Reflection reads file names only, and only the
 * plugin or theme folder name is returned, never a server path.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Names the plugins and themes hooked to a filter.
 */
class CTLab_Filter_Attributor {

	/**
	 * Plugin or theme folder names with callbacks on a filter, in order, without duplicates.
	 * Closures and files outside plugins and themes are reported as "unknown code".
	 *
	 * @param string $hook Filter name.
	 * @return string[]
	 */
	public static function sources( $hook ) {
		global $wp_filter;
		if ( ! isset( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) || ! isset( $wp_filter[ $hook ]->callbacks ) ) {
			return array();
		}
		$names = array();
		foreach ( (array) $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( (array) $callbacks as $callback ) {
				$name           = self::source_of( isset( $callback['function'] ) ? $callback['function'] : null );
				$names[ $name ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * Folder name of the plugin or theme that defines a callback.
	 *
	 * @param mixed $callback Callback.
	 * @return string
	 */
	private static function source_of( $callback ) {
		$unknown = __( 'unknown code', 'qasim-checkout-test-lab-for-woocommerce' );
		try {
			if ( $callback instanceof Closure ) {
				return $unknown;
			}
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_string( $callback ) && function_exists( $callback ) ) {
				$reflection = new ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return $unknown;
			}
			$file = $reflection->getFileName();
			return is_string( $file ) ? self::folder_name( $file, $unknown ) : $unknown;
		} catch ( Throwable $e ) {
			return $unknown;
		}
	}

	/**
	 * Turn a file path into a plugin or theme folder name.
	 *
	 * @param string $file    Absolute file path.
	 * @param string $unknown Text for anything else.
	 * @return string
	 */
	private static function folder_name( $file, $unknown ) {
		$file  = wp_normalize_path( $file );
		$roots = array(
			wp_normalize_path( WP_PLUGIN_DIR ),
			wp_normalize_path( WPMU_PLUGIN_DIR ),
			wp_normalize_path( get_theme_root() ),
		);
		foreach ( $roots as $root ) {
			$root = trailingslashit( $root );
			if ( 0 === strpos( $file, $root ) ) {
				$parts = explode( '/', substr( $file, strlen( $root ) ) );
				return sanitize_file_name( $parts[0] );
			}
		}
		if ( 0 === strpos( $file, wp_normalize_path( ABSPATH . WPINC ) ) ) {
			return 'WordPress';
		}
		return $unknown;
	}
}
