<?php
/**
 * Add-ons & proxy integrations: Cloudflare API purge, Varnish HTTP PURGE,
 * and Speculation Rules API (R15, R17).
 *
 * Security rule (AGENTS.md §4): Cloudflare API tokens are NEVER stored in the
 * database; they are read exclusively from the FASTLAYER_CF_API_TOKEN constant
 * defined in wp-config.php.
 *
 * @package FastLayer
 */

namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Addons {
	private static $instance = null;

	/**
	 * Cloudflare allows up to 30 URLs per purge_cache API call (R17).
	 */
	const CLOUDFLARE_URL_BATCH_SIZE = 30;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'fastlayer_after_purge_cache', array( $this, 'on_after_purge_cache' ), 10, 1 );
		add_filter( 'wp_speculation_rules_configuration', array( $this, 'filter_core_speculation_config' ), 20, 1 );
		add_filter( 'wp_speculation_rules_href_exclude_paths', array( $this, 'filter_core_speculation_exclusions' ), 20, 2 );
		add_action( 'wp_footer', array( $this, 'print_speculation_rules' ), 99 );
	}

	/**
	 * Reads the Cloudflare API token strictly from wp-config.php constant (never DB).
	 *
	 * @return string
	 */
	public static function get_cloudflare_token() {
		if ( ! defined( 'FASTLAYER_CF_API_TOKEN' ) ) {
			return '';
		}

		$token = constant( 'FASTLAYER_CF_API_TOKEN' );
		return is_string( $token ) ? trim( $token ) : '';
	}

	/**
	 * Whether FASTLAYER_CF_API_TOKEN is defined and non-empty.
	 *
	 * @return bool
	 */
	public static function is_cloudflare_token_defined() {
		return '' !== self::get_cloudflare_token();
	}

	/**
	 * Validates a 32-character hexadecimal Cloudflare Zone ID.
	 *
	 * @param mixed $raw Raw Zone ID input.
	 * @return string Valid lowercase 32-char hex string, or ''.
	 */
	public static function sanitize_zone_id( $raw ) {
		$zone = strtolower( trim( (string) $raw ) );
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $zone ) ? $zone : '';
	}

	/**
	 * Validates a Varnish host/IP (optional :port), defaulting to 127.0.0.1.
	 *
	 * @param mixed $raw Raw Varnish host input.
	 * @return string
	 */
	public static function sanitize_varnish_host( $raw ) {
		$host = strtolower( trim( (string) $raw ) );
		$host = preg_replace( '#^https?://#i', '', $host );
		$host = rtrim( (string) $host, '/' );

		if ( '' === $host ) {
			return '127.0.0.1';
		}

		if ( 1 === preg_match( '/^[a-z0-9._-]+(?::([0-9]{1,5}))?$/', $host, $m ) ) {
			if ( isset( $m[1] ) && '' !== $m[1] ) {
				$port = (int) $m[1];
				if ( $port < 1 || $port > 65535 ) {
					return '127.0.0.1';
				}
			}
			return $host;
		}

		return '127.0.0.1';
	}

	/**
	 * Triggered by Page_Cache::purge_third_party_host_caches() on full or URL purge.
	 *
	 * @param string $url Specific URL purged, or '' for a full cache purge.
	 * @return void
	 */
	public function on_after_purge_cache( $url = '' ) {
		$options = $this->get_options();
		$url     = is_string( $url ) ? trim( $url ) : '';

		if ( $this->flag( $options, 'enable_cloudflare_addon' ) ) {
			if ( '' === $url ) {
				$this->purge_cloudflare_all();
			} else {
				$this->purge_cloudflare_urls( array( $url ) );
			}
		}

		if ( $this->flag( $options, 'enable_varnish_addon' ) ) {
			$this->purge_varnish( $url );
		}
	}

	/**
	 * Sends a non-blocking Cloudflare purge_everything request (R17).
	 *
	 * @return bool True if dispatched, false if skipped or errored.
	 */
	public function purge_cloudflare_all() {
		$token   = self::get_cloudflare_token();
		$options = $this->get_options();
		$zone_id = self::sanitize_zone_id( $options['cloudflare_zone_id'] ?? '' );

		if ( '' === $token || '' === $zone_id ) {
			return false;
		}

		$endpoint = 'https://api.cloudflare.com/client/v4/zones/' . $zone_id . '/purge_cache';
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'     => wp_json_encode( array( 'purge_everything' => true ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->record_addon_failure( 'Cloudflare', $response->get_error_message() );
			return false;
		}

		return true;
	}

	/**
	 * Sends non-blocking Cloudflare URL purge requests in batches of 30 (R17).
	 *
	 * @param array<int,string> $urls URLs to purge.
	 * @return int Number of API batches dispatched.
	 */
	public function purge_cloudflare_urls( $urls ) {
		if ( ! is_array( $urls ) || empty( $urls ) ) {
			return 0;
		}

		$token   = self::get_cloudflare_token();
		$options = $this->get_options();
		$zone_id = self::sanitize_zone_id( $options['cloudflare_zone_id'] ?? '' );

		if ( '' === $token || '' === $zone_id ) {
			return 0;
		}

		$clean_urls = array();
		foreach ( $urls as $u ) {
			if ( ! is_string( $u ) ) {
				continue;
			}
			$candidate = trim( $u );
			if ( '' === $candidate ) {
				continue;
			}
			$parsed = wp_parse_url( $candidate );
			if ( ! is_array( $parsed ) || empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
				continue;
			}
			if ( ! in_array( strtolower( (string) $parsed['scheme'] ), array( 'http', 'https' ), true ) ) {
				continue;
			}
			$clean_urls[] = $candidate;
		}
		$clean_urls = array_values( array_unique( $clean_urls ) );
		if ( empty( $clean_urls ) ) {
			return 0;
		}

		$endpoint   = 'https://api.cloudflare.com/client/v4/zones/' . $zone_id . '/purge_cache';
		$dispatched = 0;

		foreach ( array_chunk( $clean_urls, self::CLOUDFLARE_URL_BATCH_SIZE ) as $batch ) {
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout'  => 3,
					'blocking' => false,
					'headers'  => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'     => wp_json_encode( array( 'files' => $batch ) ),
				)
			);

			if ( is_wp_error( $response ) ) {
				$this->record_addon_failure( 'Cloudflare', $response->get_error_message() );
				continue;
			}
			++$dispatched;
		}

		return $dispatched;
	}

	/**
	 * Toggles Cloudflare Development Mode (3-hour bypass) via admin action.
	 *
	 * @param bool $enable True for 'on', false for 'off'.
	 * @return array{success:bool,message:string}
	 */
	public function toggle_cloudflare_dev_mode( $enable ) {
		$token   = self::get_cloudflare_token();
		$options = $this->get_options();
		$zone_id = self::sanitize_zone_id( $options['cloudflare_zone_id'] ?? '' );

		if ( '' === $token || '' === $zone_id ) {
			return array(
				'success' => false,
				'message' => __( 'Cloudflare Zone ID or FASTLAYER_CF_API_TOKEN constant is not configured.', 'fastlayer' ),
			);
		}

		$endpoint = 'https://api.cloudflare.com/client/v4/zones/' . $zone_id . '/settings/development_mode';
		$response = wp_remote_request(
			$endpoint,
			array(
				'method'   => 'PATCH',
				'timeout'  => 5,
				'blocking' => true,
				'headers'  => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'     => wp_json_encode( array( 'value' => $enable ? 'on' : 'off' ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->record_addon_failure( 'Cloudflare', $response->get_error_message() );
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'success' => true,
				'message' => $enable
					? __( 'Cloudflare Development Mode enabled for 3 hours.', 'fastlayer' )
					: __( 'Cloudflare Development Mode disabled.', 'fastlayer' ),
			);
		}

		return array(
			'success' => false,
			'message' => sprintf(
				/* translators: %d: HTTP status code returned by Cloudflare API. */
				__( 'Cloudflare API returned HTTP %d.', 'fastlayer' ),
				$code
			),
		);
	}

	/**
	 * Verifies Cloudflare Zone ID and FASTLAYER_CF_API_TOKEN against the Cloudflare API.
	 *
	 * @return array{success:bool,message:string}
	 */
	public function test_cloudflare_connection() {
		$token   = self::get_cloudflare_token();
		$options = $this->get_options();
		$zone_id = self::sanitize_zone_id( $options['cloudflare_zone_id'] ?? '' );

		if ( '' === $token || '' === $zone_id ) {
			return array(
				'success' => false,
				'message' => __( 'Cloudflare Zone ID or FASTLAYER_CF_API_TOKEN constant is not configured.', 'fastlayer' ),
			);
		}

		$endpoint = 'https://api.cloudflare.com/client/v4/zones/' . $zone_id;
		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 6,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->record_addon_failure( 'Cloudflare', $response->get_error_message() );
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 200 && $code < 300 && is_array( $body ) && ! empty( $body['success'] ) ) {
			$zone_name = isset( $body['result']['name'] ) ? (string) $body['result']['name'] : $zone_id;
			$status    = isset( $body['result']['status'] ) ? (string) $body['result']['status'] : 'active';
			$this->record_addon_sync_status( 'cloudflare', true, $zone_name );
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: 1: Cloudflare zone name, 2: zone status. */
					__( 'Connected to Cloudflare zone %1$s (%2$s).', 'fastlayer' ),
					$zone_name,
					$status
				),
			);
		}

		$err_msg = isset( $body['errors'][0]['message'] ) ? (string) $body['errors'][0]['message'] : sprintf(
			/* translators: %d: HTTP status code returned by Cloudflare API. */
			__( 'Cloudflare API returned HTTP %d.', 'fastlayer' ),
			$code
		);
		$this->record_addon_sync_status( 'cloudflare', false, $err_msg );
		return array(
			'success' => false,
			'message' => $err_msg,
		);
	}

	/**
	 * Tests connectivity to the configured Varnish proxy using an HTTP PURGE probe.
	 *
	 * @return array{success:bool,message:string}
	 */
	public function test_varnish_connection() {
		$options      = $this->get_options();
		$varnish_host = self::sanitize_varnish_host( $options['varnish_host'] ?? '127.0.0.1' );
		$site_host    = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		if ( '' === $site_host ) {
			return array(
				'success' => false,
				'message' => __( 'Could not resolve site hostname for Varnish probe.', 'fastlayer' ),
			);
		}

		$response = wp_remote_request(
			'http://' . $varnish_host . '/fastlayer-healthcheck',
			array(
				'method'   => 'PURGE',
				'timeout'  => 3,
				'blocking' => true,
				'headers'  => array(
					'Host' => $site_host,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$msg = $response->get_error_message();
			$this->record_addon_sync_status( 'varnish', false, $msg );
			return array(
				'success' => false,
				'message' => $msg,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$ok   = in_array( $code, array( 200, 204, 404, 405 ), true );
		$msg  = sprintf(
			/* translators: 1: Varnish host, 2: HTTP status code. */
			__( 'Varnish proxy at %1$s responded with HTTP %2$d.', 'fastlayer' ),
			$varnish_host,
			$code
		);
		$this->record_addon_sync_status( 'varnish', $ok, $msg );
		return array(
			'success' => $ok,
			'message' => $msg,
		);
	}

	/**
	 * Returns last recorded sync/probe status per add-on provider.
	 *
	 * @return array<string,array{ok:bool,detail:string,checked_at:int}>
	 */
	public static function get_addon_sync_statuses() {
		$statuses = get_transient( 'fastlayer_addon_sync_status' );
		return is_array( $statuses ) ? $statuses : array();
	}

	/**
	 * Stores the latest sync/probe status for a provider.
	 *
	 * @param string $provider Provider key ('cloudflare' or 'varnish').
	 * @param bool   $ok       Whether the operation succeeded.
	 * @param string $detail   Short summary string.
	 * @return void
	 */
	private function record_addon_sync_status( $provider, $ok, $detail ) {
		$statuses              = self::get_addon_sync_statuses();
		$statuses[ $provider ] = array(
			'ok'         => (bool) $ok,
			'detail'     => sanitize_text_field( (string) $detail ),
			'checked_at' => time(),
		);
		set_transient( 'fastlayer_addon_sync_status', $statuses, DAY_IN_SECONDS );
	}

	/**
	 * Sends a non-blocking HTTP PURGE request to a local Varnish reverse proxy (R17).
	 *
	 * @param string $url Specific URL to purge, or '' for full regex purge.
	 * @return bool
	 */
	public function purge_varnish( $url = '' ) {
		$options      = $this->get_options();
		$varnish_host = self::sanitize_varnish_host( $options['varnish_host'] ?? '127.0.0.1' );
		$site_host    = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		if ( '' === $site_host ) {
			return false;
		}

		$headers = array(
			'Host' => $site_host,
		);

		if ( '' === $url ) {
			$target                    = 'http://' . $varnish_host . '/.*';
			$headers['X-Purge-Method'] = 'regex';
		} else {
			$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			if ( '' === $path ) {
				$path = '/';
			}
			$target = 'http://' . $varnish_host . $path . ( '' !== $query ? '?' . $query : '' );
		}

		$response = wp_remote_request(
			$target,
			array(
				'method'   => 'PURGE',
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->record_addon_failure( 'Varnish', $response->get_error_message() );
			return false;
		}

		return true;
	}

	/**
	 * Whether browser Speculation Rules (WP 6.8+ core or FastLayer) are active.
	 *
	 * Used by Optimizer::enqueue_instant_click_scripts() to step aside and prevent
	 * duplicate prefetching (R15).
	 *
	 * @return bool
	 */
	public function is_speculation_rules_active() {
		if ( function_exists( 'wp_get_speculation_rules_configuration' ) ) {
			$core_cfg = wp_get_speculation_rules_configuration();
			if ( is_array( $core_cfg ) && ! empty( $core_cfg ) ) {
				return true;
			}
		}

		$options = $this->get_options();
		return $this->flag( $options, 'enable_speculation_rules' );
	}

	/**
	 * Filters WordPress 6.8+ core Speculation Rules configuration (R15).
	 *
	 * @param array|null $config Core speculation rules config.
	 * @return array|null
	 */
	public function filter_core_speculation_config( $config ) {
		$options = $this->get_options();
		if ( ! $this->flag( $options, 'enable_speculation_rules' ) ) {
			return $config;
		}

		$mode = isset( $options['speculation_mode'] ) && 'prerender' === (string) $options['speculation_mode'] ? 'prerender' : 'prefetch';

		return array(
			'mode'      => $mode,
			'eagerness' => 'conservative',
		);
	}

	/**
	 * Adds FastLayer e-commerce and custom URL exclusions to WP 6.8+ core speculation rules.
	 *
	 * @param array<int,string> $exclude_paths Existing exclusion paths.
	 * @param string            $mode          Speculation mode.
	 * @return array<int,string>
	 */
	public function filter_core_speculation_exclusions( $exclude_paths, $mode = '' ) {
		$exclude_paths = is_array( $exclude_paths ) ? $exclude_paths : array();
		$merged        = array_merge( $exclude_paths, $this->get_speculation_exclude_paths() );
		return array_values( array_unique( $merged ) );
	}

	/**
	 * Prints a Speculation Rules JSON script tag on WordPress < 6.8 when enabled (R15).
	 *
	 * On WP 6.8+ core renders its own tag (configured via filter_core_speculation_config),
	 * so this method returns early to avoid duplicate speculation rules.
	 *
	 * @return void
	 */
	public function print_speculation_rules() {
		if ( Optimizer::is_optimization_disabled() ) {
			return;
		}

		if ( is_admin() || is_user_logged_in() ) {
			return;
		}

		if ( function_exists( 'wp_get_speculation_rules_configuration' ) ) {
			return;
		}

		$options = $this->get_options();
		if ( ! $this->flag( $options, 'enable_speculation_rules' ) ) {
			return;
		}

		$mode  = isset( $options['speculation_mode'] ) && 'prerender' === (string) $options['speculation_mode'] ? 'prerender' : 'prefetch';
		$rules = array(
			$mode => array(
				array(
					'source'    => 'document',
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ),
							array( 'not' => array( 'href_matches' => $this->get_speculation_exclude_paths() ) ),
							array( 'not' => array( 'selector_matches' => '[rel~="nofollow"], [data-no-instant]' ) ),
						),
					),
					'eagerness' => 'conservative',
				),
			),
		);

		/**
		 * Filters the Speculation Rules JSON payload printed on WordPress < 6.8.
		 *
		 * @param array  $rules Speculation rules array.
		 * @param string $mode  Either 'prefetch' or 'prerender'.
		 */
		$rules = (array) apply_filters( 'fastlayer_speculation_rules', $rules, $mode );
		$json  = wp_json_encode( $rules, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG );
		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}

		echo '<script type="speculationrules">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() produces safe JSON for speculationrules script.
	}

	/**
	 * Builds the list of href_matches exclusion patterns for Speculation Rules.
	 *
	 * @return array<int,string>
	 */
	private function get_speculation_exclude_paths() {
		$paths = array(
			'/wp-admin/*',
			'/wp-login.php*',
			'/cart/*',
			'/checkout/*',
			'/my-account/*',
			'/*add-to-cart=*',
			'/*action=logout*',
		);

		$options = $this->get_options();
		$raw     = isset( $options['exclude_urls'] ) && is_string( $options['exclude_urls'] ) ? $options['exclude_urls'] : '';
		if ( '' !== trim( $raw ) ) {
			foreach ( (array) preg_split( '/\r?\n/', trim( $raw ) ) as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line ) {
					continue;
				}
				if ( 0 !== strpos( $line, '/' ) ) {
					$parsed_path = (string) wp_parse_url( $line, PHP_URL_PATH );
					$line        = '' !== $parsed_path ? $parsed_path : '/' . ltrim( $line, '/' );
				}
				if ( '*' !== substr( $line, -1 ) ) {
					$line = rtrim( $line, '/' ) . '/*';
				}
				$paths[] = $line;
			}
		}

		return array_values( array_unique( $paths ) );
	}

	private function record_addon_failure( $context, $message ) {
		if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) && method_exists( __NAMESPACE__ . '\\Bootstrap', 'record_write_failure' ) ) {
			Bootstrap::record_write_failure( $context, $message );
		} else {
			\fastlayer_debug_log( 'WP FastLayer ' . $context . ': ' . $message );
		}
	}

	private function get_options() {
		$options = get_option( 'fastlayer_options', array() );
		return is_array( $options ) ? $options : array();
	}

	private function flag( $options, $key ) {
		return isset( $options[ $key ] ) && '1' === (string) $options[ $key ];
	}
}
