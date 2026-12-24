<?php
/**
 * WP-CLI commands.
 *
 * Registered only when WP-CLI is running, so a normal web request never loads
 * or executes any of this.
 *
 * @package FastLayer
 */

namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `wp fastlayer …` command group.
 */
class CLI {

	/**
	 * Registers the commands.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( '\WP_CLI' ) ) {
			return;
		}

		// An instance, not the class name: WP-CLI accepts either, but an object
		// is an ordinary callable, which keeps the registration testable outside
		// WP-CLI.
		\WP_CLI::add_command( 'fastlayer', new self() );
		\WP_CLI::add_command( 'fastlayer cache flush', array( __CLASS__, 'cache_flush' ) );
		\WP_CLI::add_command( 'fastlayer cache preload', array( __CLASS__, 'cache_preload' ) );
		\WP_CLI::add_command( 'fastlayer cache purge-url', array( __CLASS__, 'cache_purge_url' ) );
		\WP_CLI::add_command( 'fastlayer cache stats', array( __CLASS__, 'cache_stats' ) );
		\WP_CLI::add_command( 'fastlayer rucss clear', array( __CLASS__, 'rucss_clear' ) );
		\WP_CLI::add_command( 'fastlayer ccss regenerate', array( __CLASS__, 'ccss_regenerate' ) );
		\WP_CLI::add_command( 'fastlayer settings get', array( __CLASS__, 'settings_get' ) );
		\WP_CLI::add_command( 'fastlayer settings set', array( __CLASS__, 'settings_set' ) );
		\WP_CLI::add_command( 'fastlayer settings export', array( __CLASS__, 'settings_export' ) );
		\WP_CLI::add_command( 'fastlayer settings import', array( __CLASS__, 'settings_import' ) );
		\WP_CLI::add_command( 'fastlayer webp convert', array( __CLASS__, 'webp_convert' ) );
	}

	/**
	 * Returns the plugin option array.
	 *
	 * @return array
	 */
	private static function options() {
		$options = get_option( 'fastlayer_options', array() );

		return is_array( $options ) ? $options : array();
	}

	/**
	 * Whether a boolean-ish option is on.
	 *
	 * @param array  $options Option array.
	 * @param string $key     Option key.
	 * @return bool
	 */
	private static function enabled( $options, $key ) {
		return isset( $options[ $key ] ) && '1' === (string) $options[ $key ];
	}

	/**
	 * Sanitizes and validates a settings map using the Admin settings sanitizer.
	 *
	 * @param array $input Settings to validate.
	 * @return array|false Sanitized settings, or false after reporting an error.
	 */
	private static function sanitize_settings( $input ) {
		$defaults = Bootstrap::get_default_options();
		unset( $defaults['_version'] );
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! array_key_exists( $key, $defaults ) ) {
				\WP_CLI::error( sprintf( 'Unknown FastLayer setting: %s', (string) $key ) );
				return false;
			}
			if ( ! is_scalar( $value ) ) {
				\WP_CLI::error( sprintf( 'Invalid value for setting "%s"; provide a scalar value.', $key ) );
				return false;
			}
			if ( ! self::is_valid_setting_value( $key, $value, $defaults[ $key ] ) ) {
				\WP_CLI::error( sprintf( 'Invalid value for FastLayer setting "%s".', $key ) );
				return false;
			}
		}

		return Admin::get_instance()->sanitize_options( $input );
	}

	/**
	 * Rejects values outside the setting's boolean, numeric or enum domain.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $value   Requested value.
	 * @param mixed  $default_value Default value.
	 * @return bool
	 */
	private static function is_valid_setting_value( $key, $value, $default_value ) {
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}

		if ( in_array( (string) $default_value, array( '0', '1' ), true ) ) {
			return in_array( (string) $value, array( '0', '1' ), true );
		}

		$allowed_values = array(
			'heartbeat_control'           => array( 'modify', 'disable', 'default' ),
			'heartbeat_frontend_behavior' => array( 'disable', 'modify', 'default' ),
			'lazyload_mode'               => array( 'native', 'js' ),
			'speculation_mode'            => array( 'prefetch', 'prerender' ),
			'db_cleanup_schedule'         => array( 'disabled', 'daily', 'weekly', 'monthly' ),
			'imagekit_origin_path_mode'   => array( 'full_uploads_path', 'uploads_relative_path' ),
			'imagekit_auto_format_mode'   => array( 'f-auto', 'fm-auto' ),
		);
		if ( isset( $allowed_values[ $key ] ) ) {
			return is_string( $value ) && in_array( $value, $allowed_values[ $key ], true );
		}

		if ( 'cloudflare_zone_id' === $key ) {
			$zone_id = strtolower( trim( (string) $value ) );
			return '' === $zone_id || 1 === preg_match( '/^[a-f0-9]{32}$/', $zone_id );
		}

		if ( 'cdn_cname' === $key || 'imagekit_endpoint' === $key ) {
			if ( '' === trim( (string) $value ) ) {
				return true;
			}
			$url    = esc_url_raw( trim( (string) $value ) );
			$scheme = is_string( $url ) ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
			$host   = is_string( $url ) ? wp_parse_url( $url, PHP_URL_HOST ) : '';
			return in_array( $scheme, array( 'http', 'https' ), true ) && is_string( $host ) && '' !== $host;
		}

		if ( 'varnish_host' === $key ) {
			$host = strtolower( trim( (string) $value ) );
			$host = preg_replace( '#^https?://#i', '', $host );
			$host = rtrim( (string) $host, '/' );
			if ( '' === $host ) {
				return true;
			}
			if ( 1 !== preg_match( '/^[a-z0-9._-]+(?::([0-9]{1,5}))?$/', $host, $matches ) ) {
				return false;
			}
			if ( isset( $matches[1] ) && '' !== $matches[1] ) {
				$port = (int) $matches[1];
				return $port >= 1 && $port <= 65535;
			}
			return true;
		}

		$numeric_ranges = array(
			'cache_expiration'            => array( 1, PHP_INT_MAX ),
			'lazyload_skip_first'         => array( 0, 10 ),
			'smart_js_delay_timeout'      => array( 1000, 15000 ),
			'imagekit_max_oversize_ratio' => array( 1.0, 3.0 ),
			'webp_quality'                => array( 50, 100 ),
			'lqip_quality'                => array( 1, 50 ),
			'lqip_width'                  => array( 20, 80 ),
			'lqip_blur_intensity'         => array( 0, 50 ),
			'lqip_fade_duration'          => array( 0, 1000 ),
			'heartbeat_frequency'         => array( 0, PHP_INT_MAX ),
		);
		if ( isset( $numeric_ranges[ $key ] ) ) {
			if ( ! is_numeric( $value ) ) {
				return false;
			}
			$number = (float) $value;
			return is_finite( $number )
				&& $number >= $numeric_ranges[ $key ][0]
				&& $number <= $numeric_ranges[ $key ][1]
				&& ( 'imagekit_max_oversize_ratio' === $key || floor( $number ) === $number );
		}

		return is_string( $value ) || is_numeric( $value );
	}

	/**
	 * Saves already-sanitized settings and reports a database update failure.
	 *
	 * @param array $settings Sanitized settings.
	 * @return bool Whether the stored options match the requested settings.
	 */
	private static function save_settings( $settings ) {
		$current = self::options();
		if ( $current === $settings ) {
			return true;
		}

		if ( ! update_option( 'fastlayer_options', $settings ) ) {
			\WP_CLI::error( 'FastLayer settings could not be saved.' );
			return false;
		}

		return true;
	}

	/**
	 * Counts and totals the page-cache files (.html and .html.gz).
	 *
	 * @return array{files:int,gzip_files:int,bytes:int}
	 */
	private static function cache_totals() {
		$totals = array(
			'files'      => 0,
			'gzip_files' => 0,
			'bytes'      => 0,
		);

		$dir = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return $totals;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$ext = strtolower( $file->getExtension() );
			if ( 'html' === $ext ) {
				++$totals['files'];
				$totals['bytes'] += (int) $file->getSize();
			} elseif ( 'gz' === $ext ) {
				++$totals['gzip_files'];
				$totals['bytes'] += (int) $file->getSize();
			}
		}

		return $totals;
	}

	/**
	 * Reports whether FastLayer is actually serving cached pages.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$options = self::options();
		$totals  = self::cache_totals();
		$webp    = class_exists( 'FastLayer\Webp' ) ? Webp::get_instance() : null;
		$state   = class_exists( 'FastLayer\Page_Cache' ) ? Page_Cache::get_instance()->get_preload_state() : array();

		$rows = array(
			array(
				'setting' => 'Page cache',
				'value'   => self::enabled( $options, 'enable_cache' ) ? 'enabled' : 'disabled',
			),
			array(
				'setting' => 'Cached pages',
				'value'   => (string) $totals['files'],
			),
			array(
				'setting' => 'Cache size',
				'value'   => size_format( $totals['bytes'] ),
			),
			array(
				'setting' => 'Cache lifetime',
				'value'   => ( isset( $options['cache_expiration'] ) ? (int) $options['cache_expiration'] : 10 ) . ' hours',
			),
			array(
				'setting' => 'Preload',
				'value'   => self::enabled( $options, 'enable_preload' ) ? 'enabled' : 'disabled',
			),
			array(
				'setting' => 'Preload state',
				'value'   => isset( $state['status'] ) ? (string) $state['status'] : 'idle',
			),
			array(
				'setting' => 'WebP support',
				'value'   => ( $webp && $webp->is_webp_supported() ) ? 'yes' : 'no',
			),
			array(
				'setting' => 'WebP conversion',
				'value'   => self::enabled( $options, 'enable_webp' ) ? 'enabled' : 'disabled',
			),
			array(
				'setting' => 'HTML minify',
				'value'   => self::enabled( $options, 'enable_minify' ) ? 'enabled' : 'disabled',
			),
			array(
				'setting' => 'CDN',
				'value'   => self::enabled( $options, 'enable_cdn' ) ? 'enabled' : 'disabled',
			),
		);

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'setting', 'value' ) );

		if ( ! self::enabled( $options, 'enable_cache' ) ) {
			\WP_CLI::warning( 'Page caching is disabled, so no pages are being served from the cache.' );
		}
	}

	/**
	 * Deletes every cached page, the minified assets and the preload queue.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer cache flush
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function cache_flush( $args, $assoc_args ) {
		$before = self::cache_totals();

		Page_Cache::get_instance()->clear_all_cache();

		$upload_dir = wp_upload_dir();
		$base       = trailingslashit( $upload_dir['basedir'] );
		$extra      = 0;
		foreach ( array( 'wp-fastlayer-min/', 'wp-fastlayer-preload/' ) as $suffix ) {
			$result = Page_Cache::delete_directory_tree( $base . $suffix );
			$extra += $result['files_deleted'];
		}

		delete_transient( 'fastlayer_cache_debug_trace' );

		$after = self::cache_totals();

		\WP_CLI::success(
			sprintf(
				'Deleted %d cached page(s) (%s) and %d generated asset(s). %d page(s) remain.',
				max( 0, $before['files'] - $after['files'] ),
				size_format( max( 0, $before['bytes'] - $after['bytes'] ) ),
				$extra,
				$after['files']
			)
		);
	}

	/**
	 * Queues the cache preload job.
	 *
	 * The job runs in the background on real requests, so this returns as soon
	 * as the queue is accepted — it does not wait for every URL to be warmed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer cache preload
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function cache_preload( $args, $assoc_args ) {
		$result = Page_Cache::get_instance()->preload_cache( 'cli' );

		if ( 'disabled' === $result ) {
			\WP_CLI::warning( 'Preloading is disabled in the FastLayer settings.' );
			return;
		}

		if ( 'busy' === $result ) {
			\WP_CLI::warning( 'A preload job is already running.' );
			return;
		}

		\WP_CLI::success( 'Preload queued. It continues in the background on the next requests.' );
	}

	/**
	 * Purges all cached variants (.html/.html.gz, desktop/mobile, Accept) for one URL.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Full URL (or relative path) to purge.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer cache purge-url https://example.com/about/
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function cache_purge_url( $args, $assoc_args ) {
		$raw_url = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
		if ( '' === $raw_url ) {
			\WP_CLI::error( 'Please provide a URL to purge.' );
		}

		if ( '/' === substr( $raw_url, 0, 1 ) ) {
			$raw_url = home_url( $raw_url );
		}

		$url = esc_url_raw( $raw_url );
		if ( '' === $url ) {
			\WP_CLI::error( 'Invalid URL.' );
		}

		Page_Cache::get_instance()->clear_cache_by_url( $url );
		\WP_CLI::success( sprintf( 'Purged cached variants for %s.', $url ) );
	}

	/**
	 * Displays page-cache file counts, gzip artifacts, total size and active cache modes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer cache stats
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function cache_stats( $args, $assoc_args ) {
		$options = self::options();
		$totals  = self::cache_totals();

		$rows = array(
			array(
				'metric' => 'Cached pages (.html)',
				'value'  => (string) $totals['files'],
			),
			array(
				'metric' => 'Pre-compressed files (.html.gz)',
				'value'  => (string) $totals['gzip_files'],
			),
			array(
				'metric' => 'Total cache size',
				'value'  => size_format( $totals['bytes'] ),
			),
			array(
				'metric' => 'Pre-compressed Gzip',
				'value'  => self::enabled( $options, 'enable_cache_gzip' ) ? 'enabled' : 'disabled',
			),
			array(
				'metric' => 'Separate Mobile Cache',
				'value'  => ( self::enabled( $options, 'enable_mobile_cache' ) || self::enabled( $options, 'enable_imagekit_cdn' ) ) ? 'enabled' : 'disabled',
			),
			array(
				'metric' => 'Browser Cache (.htaccess)',
				'value'  => self::enabled( $options, 'enable_browser_cache' ) ? 'enabled' : 'disabled',
			),
			array(
				'metric' => 'Server Gzip/Brotli (.htaccess)',
				'value'  => self::enabled( $options, 'enable_htaccess_gzip' ) ? 'enabled' : 'disabled',
			),
		);

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'metric', 'value' ) );
	}

	/**
	 * Clears generated Remove Unused CSS files.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer rucss clear
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function rucss_clear( $args, $assoc_args ) {
		$deleted = Optimizer::clear_rucss_cache();
		\WP_CLI::success( sprintf( 'Cleared %d generated RUCSS file(s).', $deleted ) );
	}

	/**
	 * Deletes generated Critical CSS and generation-lock transients.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer ccss regenerate
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function ccss_regenerate( $args, $assoc_args ) {
		$deleted = 0;
		foreach ( Optimizer::get_critical_css_transient_keys() as $key ) {
			if ( delete_transient( $key ) ) {
				++$deleted;
			}
		}

		\WP_CLI::success( sprintf( 'Cleared %d Critical CSS transient(s); they will be regenerated when needed.', $deleted ) );
	}

	/**
	 * Displays one stored FastLayer setting as JSON.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Setting key to read.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer settings get enable_cache
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function settings_get( $args, $assoc_args ) {
		$key      = isset( $args[0] ) ? (string) $args[0] : '';
		$defaults = Bootstrap::get_default_options();
		unset( $defaults['_version'] );
		if ( '' === $key || ! array_key_exists( $key, $defaults ) ) {
			\WP_CLI::error( sprintf( 'Unknown FastLayer setting: %s', $key ) );
			return;
		}

		$options = self::options();
		$value   = array_key_exists( $key, $options ) ? $options[ $key ] : $defaults[ $key ];
		$json    = wp_json_encode( $value );
		if ( ! is_string( $json ) ) {
			\WP_CLI::error( sprintf( 'FastLayer setting "%s" could not be encoded as JSON.', $key ) );
			return;
		}

		\WP_CLI::line( $json );
	}

	/**
	 * Validates, sanitizes and saves one FastLayer setting.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Setting key to update.
	 *
	 * <value>
	 * : New setting value. Boolean settings accept 1 or 0.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer settings set enable_cache 1
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function settings_set( $args, $assoc_args ) {
		$key      = isset( $args[0] ) ? (string) $args[0] : '';
		$defaults = Bootstrap::get_default_options();
		unset( $defaults['_version'] );
		if ( '' === $key || ! array_key_exists( $key, $defaults ) ) {
			\WP_CLI::error( sprintf( 'Unknown FastLayer setting: %s', $key ) );
			return;
		}
		if ( ! isset( $args[1] ) || ! is_scalar( $args[1] ) ) {
			\WP_CLI::error( sprintf( 'A scalar value is required for FastLayer setting "%s".', $key ) );
			return;
		}

		$settings = self::sanitize_settings( array( $key => $args[1] ) );
		if ( false === $settings || ! self::save_settings( $settings ) ) {
			return;
		}

		\WP_CLI::success( sprintf( 'Updated FastLayer setting "%s".', $key ) );
	}

	/**
	 * Prints all stored FastLayer settings as JSON.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer settings export
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function settings_export( $args, $assoc_args ) {
		$defaults = Bootstrap::get_default_options();
		unset( $defaults['_version'] );
		$settings = array_intersect_key( wp_parse_args( self::options(), $defaults ), $defaults );
		$json     = wp_json_encode( $settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			\WP_CLI::error( 'FastLayer settings could not be encoded as JSON.' );
			return;
		}

		\WP_CLI::line( $json );
	}

	/**
	 * Imports settings from a JSON file after validating and sanitizing every key.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to a FastLayer settings JSON file.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer settings import ./fastlayer-settings.json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function settings_import( $args, $assoc_args ) {
		$file = isset( $args[0] ) ? (string) $args[0] : '';
		if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) ) {
			\WP_CLI::error( 'Please provide a readable settings JSON file.' );
			return;
		}
		// Read one byte beyond the limit so a changing file cannot bypass the cap.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WP-CLI imports a user-selected local file, not a remote URL.
		$content = file_get_contents( $file, false, null, 0, 2 * MB_IN_BYTES + 1 );
		if ( ! is_string( $content ) ) {
			\WP_CLI::error( 'The settings JSON file could not be read.' );
			return;
		}
		if ( strlen( $content ) > 2 * MB_IN_BYTES ) {
			\WP_CLI::error( 'The settings JSON file exceeds the 2 MB limit.' );
			return;
		}

		$decoded = json_decode( $content, true, 16 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			\WP_CLI::error( 'The settings file does not contain valid JSON.' );
			return;
		}

		$settings = isset( $decoded['settings'] ) && is_array( $decoded['settings'] ) ? $decoded['settings'] : $decoded;
		if ( isset( $decoded['plugin'] ) && 'fastlayer' !== $decoded['plugin'] ) {
			\WP_CLI::error( 'The JSON file is not a FastLayer settings export.' );
			return;
		}
		if ( isset( $decoded['checksum'] ) ) {
			$settings_json = wp_json_encode( $settings );
			$expected      = is_string( $settings_json ) ? hash( 'sha256', 'fastlayer-export-v1|' . $settings_json ) : '';
			if ( ! is_string( $decoded['checksum'] ) || '' === $expected || ! hash_equals( $expected, $decoded['checksum'] ) ) {
				\WP_CLI::error( 'The FastLayer settings export checksum is invalid.' );
				return;
			}
		}
		if ( empty( $settings ) || ! is_array( $settings ) ) {
			\WP_CLI::error( 'The settings JSON must contain a non-empty settings object.' );
			return;
		}
		if ( isset( $decoded['plugin'] ) && 'fastlayer' === $decoded['plugin'] ) {
			unset( $settings['_version'] );
		}

		$sanitized = self::sanitize_settings( $settings );
		if ( false === $sanitized || ! self::save_settings( $sanitized ) ) {
			return;
		}

		\WP_CLI::success( sprintf( 'Imported %d FastLayer setting(s).', count( $settings ) ) );
	}

	/**
	 * Converts existing attachments to WebP in batches.
	 *
	 * ## OPTIONS
	 *
	 * [--batch-size=<number>]
	 * : Attachments per batch. Default 20.
	 *
	 * [--limit=<number>]
	 * : Stop after this many attachments. Default 0 (no limit).
	 *
	 * ## EXAMPLES
	 *
	 *     wp fastlayer webp convert --limit=100
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public static function webp_convert( $args, $assoc_args ) {
		$options = self::options();

		if ( ! self::enabled( $options, 'enable_webp' ) ) {
			\WP_CLI::error( 'WebP conversion is disabled in the FastLayer settings.' );
		}

		$webp       = Webp::get_instance();
		$batch_size = isset( $assoc_args['batch-size'] ) ? max( 1, (int) $assoc_args['batch-size'] ) : 20;
		$limit      = isset( $assoc_args['limit'] ) ? max( 0, (int) $assoc_args['limit'] ) : 0;
		$page       = 1;
		$converted  = 0;
		$failed     = 0;
		$seen       = 0;

		do {
			$batch = $webp->bulk_generate_webp_batch( $page, $batch_size );

			if ( empty( $batch['processed'] ) && empty( $batch['converted'] ) && empty( $batch['has_more'] ) ) {
				break;
			}

			$converted += isset( $batch['converted'] ) ? (int) $batch['converted'] : 0;
			$failed    += isset( $batch['failed'] ) ? (int) $batch['failed'] : 0;
			$seen      += isset( $batch['processed'] ) ? (int) $batch['processed'] : 0;

			\WP_CLI::log(
				sprintf(
					'Batch %d: %d processed, %d converted, %d failed (%d remaining).',
					$page,
					(int) ( $batch['processed'] ?? 0 ),
					(int) ( $batch['converted'] ?? 0 ),
					(int) ( $batch['failed'] ?? 0 ),
					(int) ( $batch['remaining'] ?? 0 )
				)
			);

			if ( $limit > 0 && $seen >= $limit ) {
				break;
			}

			++$page;
		} while ( ! empty( $batch['has_more'] ) );

		\WP_CLI::success( sprintf( 'Done: %d processed, %d converted, %d failed.', $seen, $converted, $failed ) );
	}
}
