<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Public helper functions for WP FastLayer.
 *
 * Thin wrappers over existing class methods, each `function_exists`-guarded
 * so they can be used in mu-plugins or theme code without depending on the
 * class autoloader.  Loaded from `wp-fastlayer.php` (not via the namespace
 * autoloader) to keep the plugin's public API surface stable.
 *
 * @package FastLayer
 */

if ( ! function_exists( 'fastlayer_clean_domain' ) ) {
	/**
	 * Purges the whole page cache.
	 *
	 * @return bool True when the domain cache purge was initiated.
	 */
	function fastlayer_clean_domain() {
		if ( ! class_exists( 'FastLayer\\Page_Cache' ) ) {
			return false;
		}
		$instance = \FastLayer\Page_Cache::get_instance();
		if ( ! $instance instanceof \FastLayer\Page_Cache ) {
			return false;
		}
		// Delegates to Page_Cache::clear_all_cache().
		// Returns boolean: true when the operation succeeds.
		$instance->clear_all_cache();
		return true;
	}
}

if ( ! function_exists( 'fastlayer_get_option' ) ) {
	/**
	 * Gets a FastLayer option value.
	 *
	 * Retrieves an option from the FastLayer options table, with an optional
	 * fallback value if the option does not exist.
	 *
	 * @param string $key       Option key.
	 * @param mixed  $fallback  Fallback value when option is not set. Default null.
	 * @return mixed Option value or fallback.
	 */
	function fastlayer_get_option( $key, $fallback = null ) {
		$options = get_option( 'fastlayer_options', array() );
		if ( ! isset( $options[ $key ] ) ) {
			return $fallback;
		}
		return $options[ $key ];
	}
}

if ( ! function_exists( 'fastlayer_is_cacheable' ) ) {
	/**
	 * Whether the current request is cacheable according to FastLayer's rules.
	 *
	 * Delegates to the public `Page_Cache::is_request_cacheable()` method when
	 * the class is available. In standalone mode (no WP bootstrap) returns
	 * `false`. The decision reuses existing private checks: cache enabled,
	 * `REQUEST_METHOD` GET/HEAD only, not logged in, excluded URL/cookie/UA,
	 * unservable query args, DONOTCACHEPAGE + override filter.
	 *
	 * @return bool True when the current request is cacheable, false otherwise.
	 */
	function fastlayer_is_cacheable() {
		$class = 'FastLayer\\Page_Cache';
		if ( class_exists( $class ) ) {
			$instance = $class::get_instance();
			if ( method_exists( $instance, 'is_request_cacheable' ) ) {
				return $instance->is_request_cacheable();
			}
		}
		// Fallback: not cacheable when class is missing.
		return false;
	}
}

if ( ! function_exists( 'fastlayer_is_optimization_disabled' ) ) {
	/**
	 * Whether FastLayer optimization is disabled for the current request.
	 *
	 * Thin wrapper around the shared public static check.
	 *
	 * @return bool True when optimization is disabled.
	 */
	function fastlayer_is_optimization_disabled() {
		if ( ! class_exists( 'FastLayer\\Optimizer' ) ) {
			return false;
		}
		return \FastLayer\Optimizer::is_optimization_disabled();
	}
}

if ( ! function_exists( 'fastlayer_clean_post' ) ) {
	/**
	 * Cleans/prepares a post for FastLayer operations.
	 *
	 * Resolves the post ID, checks its existence, and triggers the same purge
	 * as the internal `clear_cache_on_post_update` flow. Does not fire hooks
	 * itself; the D2 hooks fire inside Page_Cache.
	 *
	 * @param int $post_id Post ID to clean.
	 * @return bool True when the post was cleaned successfully.
	 */
	function fastlayer_clean_post( $post_id ) {
		if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
			return false;
		}
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		// Delegates to the internal purge mechanism; hooks fire inside Page_Cache.
		// We do not fire hooks here to avoid recursion (F4.1).
		\FastLayer\Page_Cache::get_instance()->clear_cache_on_post_update( $post_id, $post );
		return true;
	}
}

if ( ! function_exists( 'fastlayer_clean_url' ) ) {
	/**
	 * Cleans a URL string and triggers cache clearance.
	 *
	 * Normalizes the URL, then delegates to `clear_cache_by_url()` to purge
	 * any matching cached file.
	 *
	 * @param string $url URL to clean.
	 * @return bool True when the URL was cleaned successfully.
	 */
	function fastlayer_clean_url( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}
		$url = esc_url_raw( $url );
		$url = trailingslashit( untrailingslashit( $url ) );
		if ( ! class_exists( 'FastLayer\\Page_Cache' ) ) {
			return false;
		}
		$instance = \FastLayer\Page_Cache::get_instance();
		if ( ! $instance instanceof \FastLayer\Page_Cache ) {
			return false;
		}
		// Delegates to Page_Cache::clear_cache_by_url().
		$instance->clear_cache_by_url( $url );
		return true;
	}
}
