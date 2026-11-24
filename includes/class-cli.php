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

		$dir = defined( 'FASTLAYER_CACHE_DIR' ) ? FASTLAYER_CACHE_DIR : '';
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
