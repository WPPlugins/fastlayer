<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Page_Cache {
	const LOGGED_IN_CACHE_GUARD = '<?php exit; __halt_compiler(); ?>';

	/** @var array Cookie associated with the response being buffered. */
	private $logged_in_cache_cookie = array();
	private static $instance        = null;
	private $cache_dir;
	private $buffer_started          = false;
	private $buffer_level            = 0;
	private $captured_buffer_content = '';
	private $debug_trace             = array(
		'cache_init'         => false,
		'template_redirect'  => false,
		'buffer_started'     => false,
		'shutdown_triggered' => false,
		'save_cache_started' => false,
		'cache_file'         => '',
		'cache_dir'          => '',
		'skip_reason'        => '',
		'save_result'        => '',
		'last_url'           => '',
		'last_hook'          => '',
	);
	private $is_running              = false;

	/**
	 * Hard cap on the number of pages a single preload job may warm. A sitemap
	 * on a large site lists far more URLs than one background run should ever
	 * chase, so the queue is truncated instead of growing without bound.
	 */
	const PRELOAD_MAX_URLS = 200;

	/** Hard cap on how many sitemap documents (index plus children) are read. */
	const PRELOAD_MAX_SITEMAPS = 10;

	/**
	 * Number of pages warmed per background batch.
	 *
	 * Warming is deliberately tiny. A warm request is a loopback request: the
	 * batch that fires it already holds one PHP worker, and the site needs a
	 * second worker to render the page being warmed. On a pool of two that is
	 * every worker, so even a short batch leaves nothing for a visitor who
	 * arrives while it runs. Warming a couple of URLs per batch and then
	 * handing control back to WP-Cron keeps the exposure window as small as the
	 * pool allows.
	 */
	const PRELOAD_BATCH_SIZE = 2;

	/**
	 * Wall clock budget for one batch, in seconds. It bounds a batch even when
	 * every page in it responds just under the per request timeout, so a run
	 * always returns to WP-Cron instead of holding a PHP worker.
	 */
	const PRELOAD_BATCH_TIME_BUDGET = 20;

	/**
	 * Total per request timeout in seconds. A page that cannot answer within
	 * this is recorded as a failure and skipped, so one slow URL cannot hold up
	 * the rest of the queue.
	 *
	 * This is also the time the batch's own PHP worker is held, because the
	 * worker waits on the loopback response. A visitor arriving during that
	 * wait can only be served once a worker frees up, so this value is the
	 * upper bound on how long preload can delay a real request.
	 */
	const PRELOAD_URL_TIMEOUT = 10;

	/**
	 * Connection timeout in seconds, tracked separately from the total timeout.
	 *
	 * A warm request goes to this same server, so a connection that has not been
	 * accepted almost always means the worker pool is already exhausted. Failing
	 * fast on the connection and treating that as "the site is busy" lets the
	 * batch yield immediately instead of spending the whole total timeout
	 * waiting for a connection that will not be granted.
	 */
	const PRELOAD_URL_CONNECT_TIMEOUT = 2;

	/**
	 * A warm request slower than this, in seconds, is treated as a sign that the
	 * worker pool is contended rather than that the page is merely heavy.
	 *
	 * Preload measures the loopbacks it makes anyway, so this costs nothing to
	 * evaluate. When it trips, the batch stops warming and hands its worker
	 * straight back instead of continuing to compete with the visitors that the
	 * slow response was caused by. Measured from an idle site a page render is
	 * well under a second, so this only fires under real pressure.
	 */
	const PRELOAD_URL_SLOW_SECONDS = 5;

	/**
	 * Extra seconds to wait before the next batch runs after a contended warm.
	 *
	 * A contended pool needs time to drain. Waiting before coming back costs the
	 * job very little, because a job is spread over many batches anyway, and it
	 * stops preload from immediately re-entering the pool it just found busy.
	 */
	const PRELOAD_CONTENDED_DELAY = 60;

	/**
	 * Wall clock budget for the whole job, in seconds, across every batch.
	 *
	 * A batch budget bounds one batch, but a long queue chained across many
	 * batches would otherwise keep preloading all day. Once the job has been
	 * running this long it stops on purpose, leaving the remaining pages queued,
	 * so preload is never an indefinite background load competing with the site.
	 */
	const PRELOAD_JOB_TIME_BUDGET = 300;

	/**
	 * Pause between two warm requests inside one batch, in microseconds.
	 *
	 * It costs almost nothing and it gives a request that is already queued
	 * behind the previous warm a worker to run in, instead of making it wait for
	 * the whole batch.
	 */
	const PRELOAD_URL_PAUSE_MICROSECONDS = 250000;

	/**
	 * Wall clock budget for discovering pages from the sitemaps, in seconds.
	 */
	const PRELOAD_SITEMAP_TIME_BUDGET = 20;

	/** Job lock older than this is treated as abandoned and replaced. */
	const PRELOAD_LOCK_TTL = 900;

	/** A batch in progress older than this is treated as a dead worker. */
	const PRELOAD_BATCH_LOCK_TTL = 60;

	/** Maximum number of per URL errors kept for the status report. */
	const PRELOAD_MAX_RECORDED_ERRORS = 20;

	/** Cron hook that warms one batch. Public so deactivation can clear it. */
	const PRELOAD_BATCH_HOOK = 'fastlayer_preload_batch';

	/** Option names holding the job state and the two locks. */
	const PRELOAD_STATE_OPTION      = 'fastlayer_preload_state';
	const PRELOAD_LOCK_OPTION       = 'fastlayer_preload_lock';
	const PRELOAD_BATCH_LOCK_OPTION = 'fastlayer_preload_batch_lock';
	const CACHE_FILE_EXTENSIONS     = array( 'html', 'gz' );
	const PURGE_AGGREGATOR_MAX_URLS = 100;
	const PURGE_PAGINATION_DEPTH    = 3;
	const PRELOAD_MOBILE_USER_AGENT = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36 WP FastLayer Preloader';

	private $preload_state_option      = self::PRELOAD_STATE_OPTION;
	private $preload_lock_option       = self::PRELOAD_LOCK_OPTION;
	private $preload_batch_lock_option = self::PRELOAD_BATCH_LOCK_OPTION;
	private $preload_batch_hook        = self::PRELOAD_BATCH_HOOK;

	/**
	 * Pending URLs queued for partial purge during the current request (R6).
	 *
	 * @var array<string,bool>
	 */
	private $pending_purge_urls = array();

	/**
	 * Whether a full-site purge was requested or triggered by URL overflow.
	 *
	 * @var bool
	 */
	private $pending_full_purge = false;

	/**
	 * Post IDs already processed by purge hooks during the current request.
	 *
	 * @var array<int,bool>
	 */
	private $processed_post_ids = array();

	/**
	 * The batch lock value claimed by this process, so the batch running now can
	 * tell its own lock apart from one held by a different batch.
	 *
	 * @var int
	 */
	private $preload_batch_lock_owned_at = 0;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->cache_dir                 = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		$this->debug_trace['cache_init'] = true;
		$this->debug_trace['cache_dir']  = \wp_normalize_path( $this->cache_dir );

		\fastlayer_debug_log( 'WP FastLayer: Page_Cache constructor initializing.' );
		\fastlayer_debug_log( 'WP FastLayer: Cache directory is ' . \wp_normalize_path( $this->cache_dir ) );

		\add_action( 'template_redirect', array( $this, 'maybe_serve_cache' ), 1 );
		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_debug_script' ), 9999 );
		\add_action( 'shutdown', array( $this, 'flush_output_buffer' ), 5 );
		\add_action( 'shutdown', array( $this, 'flush_pending_purges' ), 998 );
		\add_action( 'shutdown', array( $this, 'save_cache' ), 999 );
		\add_action( 'wp_logout', array( $this, 'purge_logged_in_user_cache' ) );
		\add_action( 'after_password_reset', array( $this, 'purge_logged_in_user_cache' ) );
		\add_action( 'profile_update', array( $this, 'purge_logged_in_user_cache' ) );
		\add_action( 'clear_auth_cookie', array( $this, 'purge_current_logged_in_cache' ) );
		\add_action( 'updated_user_meta', array( $this, 'purge_logged_in_session_cache' ), 10, 3 );
		\add_action( 'deleted_user_meta', array( $this, 'purge_logged_in_session_cache' ), 10, 3 );

		\add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 10, 3 );
		\add_action( 'save_post', array( $this, 'clear_cache_on_post_update' ), 10, 2 );
		\add_action( 'before_delete_post', array( $this, 'clear_cache_on_post_delete' ) );
		\add_action( 'deleted_post', array( $this, 'clear_cache_on_post_delete' ) );
		\add_action( 'edit_post', array( $this, 'clear_cache_on_post_update' ), 10, 2 );
		\add_action( 'wp_trash_post', array( $this, 'clear_cache_on_post_delete' ) );

		\add_action( 'comment_post', array( $this, 'clear_cache_on_comment' ), 10, 3 );
		\add_action( 'edit_comment', array( $this, 'clear_cache_on_comment' ), 10, 2 );
		\add_action( 'transition_comment_status', array( $this, 'on_transition_comment_status' ), 10, 3 );
		\add_action( 'delete_comment', array( $this, 'clear_cache_on_comment' ), 10, 1 );
		\add_action( 'trash_comment', array( $this, 'clear_cache_on_comment' ), 10, 1 );
		\add_action( 'spam_comment', array( $this, 'clear_cache_on_comment' ), 10, 1 );

		\add_action( 'switch_theme', array( $this, 'queue_full_purge' ) );
		\add_action( 'wp_update_nav_menu', array( $this, 'queue_full_purge' ) );
		\add_action( 'customize_save_after', array( $this, 'queue_full_purge' ) );
		\add_action( 'update_option_sidebars_widgets', array( $this, 'queue_full_purge' ) );
		\add_action( 'create_term', array( $this, 'queue_full_purge' ), 10, 3 );
		\add_action( 'edit_term', array( $this, 'queue_full_purge' ), 10, 3 );
		\add_action( 'delete_term', array( $this, 'queue_full_purge' ), 10, 3 );

		// WooCommerce stock & product updates (zero-cost when WooCommerce is inactive).
		\add_action( 'woocommerce_product_set_stock', array( $this, 'on_woocommerce_product_change' ), 10, 1 );
		\add_action( 'woocommerce_variation_set_stock', array( $this, 'on_woocommerce_product_change' ), 10, 1 );
		\add_action( 'woocommerce_update_product', array( $this, 'on_woocommerce_product_change' ), 10, 1 );

		// Page builder editor saves & CSS cache regeneration (zero-cost when inactive).
		\add_action( 'elementor/editor/after_save', array( $this, 'on_elementor_after_save' ), 10, 1 );
		\add_action( 'elementor/core/files/clear_cache', array( $this, 'on_elementor_clear_cache' ) );
		\add_action( 'fl_builder_after_save_layout', array( $this, 'on_builder_post_saved' ), 10, 1 );
		\add_action( 'fl_builder_cache_cleared', array( $this, 'queue_full_purge' ) );
		\add_action( 'brizy_post_saved', array( $this, 'on_builder_post_saved' ), 10, 1 );
		\add_action( 'et_core_page_resource_auto_clear', array( $this, 'queue_full_purge' ) );
		\add_action( 'bricks/settings/save', array( $this, 'queue_full_purge' ) );
		\add_action( 'uagb_delete_page_assets', array( $this, 'queue_full_purge' ) );
		\add_action( 'kadence_blocks_clear_cache', array( $this, 'queue_full_purge' ) );

		\add_action( 'fastlayer_preload_cache', array( $this, 'preload_cache' ) );
		\add_action( $this->preload_batch_hook, array( $this, 'process_preload_batch' ) );
		\add_action( 'admin_init', array( Preload_Queue::class, 'upgrade' ) );

		\add_filter( 'fastlayer_post_purge_urls', array( $this, 'add_always_purge_urls' ), 10, 2 );

		\fastlayer_debug_log( 'WP FastLayer: Page_Cache hooks registered.' );
	}

	public function maybe_serve_cache() {
		$url                                    = $this->get_current_url();
		$this->debug_trace['last_url']          = $url;
		$this->debug_trace['last_hook']         = 'maybe_serve_cache';
		$this->debug_trace['template_redirect'] = true;
		$this->debug_trace['cache_file']        = '';
		$this->debug_trace['save_result']       = '';

		\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache started for URL: ' . $url );
		$skip_reasons = array();

		if ( ! $this->is_cache_enabled() ) {
			$skip_reasons[] = 'cache_disabled';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition cache_disabled.' );
		}
		$logged_in_cookie = $this->get_logged_in_cache_cookie();
		if ( \is_user_logged_in() && ! $logged_in_cookie ) {
			$skip_reasons[] = 'user_logged_in';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition user_logged_in.' );
		}
		if ( \wp_doing_ajax() ) {
			$skip_reasons[] = 'ajax';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition ajax.' );
		}
		if ( \wp_doing_cron() ) {
			$skip_reasons[] = 'cron';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition cron.' );
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$skip_reasons[] = 'rest_request';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition rest_request.' );
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			$skip_reasons[] = 'xmlrpc';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition xmlrpc.' );
		}
		$request_method = $this->get_request_method();
		if ( in_array( $request_method, array( 'POST', 'HEAD' ), true ) ) {
			$skip_reasons[] = 'method_' . $request_method;
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition method_' . $request_method . '.' );
		}
		if ( \is_admin() ) {
			$skip_reasons[] = 'is_admin';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition is_admin.' );
		}
		if ( ! $this->is_request_host_trusted() ) {
			$skip_reasons[] = 'untrusted_host';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition untrusted_host.' );
		}
		if ( $this->should_skip_cache() ) {
			$skip_reasons[] = 'should_skip_cache';
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skip condition should_skip_cache.' );
		}

		if ( ! empty( $skip_reasons ) ) {
			$this->debug_trace['skip_reason'] = implode( ', ', $skip_reasons );
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache skipping cache for URL: ' . $url . ' ; reasons: ' . implode( ', ', $skip_reasons ) );
			return;
		}

		if ( $logged_in_cookie ) {
			$directory = dirname( $this->get_logged_in_cache_file( $logged_in_cookie ) );
			if ( 'GET' === $request_method && ! $this->buffer_started && $this->prepare_logged_in_cache_directory( $directory ) ) {
				$this->logged_in_cache_cookie = $logged_in_cookie;
				\ob_start( array( $this, 'capture_output_buffer' ) );
				$this->buffer_level   = \ob_get_level();
				$this->buffer_started = true;
			}
			return;
		}

		$this->send_accept_vary_header();

		$cache_file                      = $this->get_cache_file();
		$this->debug_trace['cache_file'] = \wp_normalize_path( $cache_file );
		$this->debug_trace['cache_dir']  = \wp_normalize_path( $this->cache_dir );
		\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache cache candidate path: ' . \wp_normalize_path( $cache_file ) );

		if ( file_exists( $cache_file ) ) {
			if ( $this->is_cache_expired( $cache_file ) ) {
				wp_delete_file( $cache_file );
				$gz_file = $cache_file . '.gz';
				if ( file_exists( $gz_file ) ) {
					wp_delete_file( $gz_file );
				}
				$this->debug_trace['save_result'] = 'expired_removed';
				$this->maybe_persist_debug_trace();
				\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache expired cache removed: ' . \wp_normalize_path( $cache_file ) );
			} else {
				$this->debug_trace['save_result'] = 'serving_cache';
				$this->maybe_persist_debug_trace();
				\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache serving cache file: ' . \wp_normalize_path( $cache_file ) );
				$this->serve_cache( $cache_file );
				return;
			}
		}

		if ( ! $this->buffer_started ) {
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache starting output buffer for URL: ' . $url );
			\ob_start( array( $this, 'capture_output_buffer' ) );
			$this->buffer_level                  = \ob_get_level();
			$this->buffer_started                = true;
			$this->debug_trace['buffer_started'] = true;
			$this->maybe_persist_debug_trace();
		} else {
			\fastlayer_debug_log( 'WP FastLayer: maybe_serve_cache output buffer already active.' );
		}
	}

	/**
	 * Returns the cookie after WordPress verifies this exact session and user.
	 *
	 * @return array Cookie identity, or an empty array when ineligible.
	 */
	private function get_logged_in_cache_cookie() {
		$options = \get_option( 'fastlayer_options', array() );
		// A nonce_life filter can shorten individual actions below the drop-in's TTL.
		if ( empty( $options['enable_logged_in_cache'] ) || '1' !== (string) $options['enable_logged_in_cache'] ||
			! defined( 'LOGGED_IN_COOKIE' ) || '' === self::logged_in_cache_secret() || ! \is_user_logged_in() ||
			\has_filter( 'nonce_life' ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate exact unslashed bytes against the WordPress session.
		$cookies = isset( $_COOKIE ) && is_array( $_COOKIE ) ? \wp_unslash( $_COOKIE ) : array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw header is only used to reject repeated cookie names.
		$header = isset( $_SERVER['HTTP_COOKIE'] ) && is_string( $_SERVER['HTTP_COOKIE'] ) ? \wp_unslash( $_SERVER['HTTP_COOKIE'] ) : '';
		$cookie = self::parse_logged_in_cache_cookie( $cookies, $header, time() );
		if ( ! $cookie || LOGGED_IN_COOKIE !== $cookie['name'] ||
			\get_current_user_id() !== \wp_validate_auth_cookie( $cookie['value'], 'logged_in' ) ) {
			return array();
		}

		/**
		 * Filters capabilities that exclude a user from the logged-in cache.
		 *
		 * @since 2.2.0
		 * @param string[] $capabilities Capabilities that bypass the cache.
		 */
		$capabilities = \apply_filters( 'fastlayer_logged_in_cache_excluded_caps', array( 'edit_posts' ) );
		if ( ! is_array( $capabilities ) ) {
			$capabilities = array( 'edit_posts' );
		}
		foreach ( $capabilities as $capability ) {
			if ( is_string( $capability ) && '' !== $capability && \current_user_can( $capability ) ) {
				return array();
			}
		}
		return $cookie;
	}

	/**
	 * Builds the guarded file path for a validated cookie and request.
	 *
	 * @param array $cookie Validated cookie identity.
	 * @return string
	 */
	private function get_logged_in_cache_file( $cookie ) {
		$secret = self::logged_in_cache_secret();
		$dir    = self::logged_in_cache_user_hash( $cookie['username'], $secret );
		$file   = self::logged_in_cache_file_hash( $cookie['value'], $this->generate_cache_key( $this->get_current_url() ), $secret );
		return $this->get_logged_in_cache_root() . '/' . $dir . '/' . $file . '.php';
	}

	private function get_logged_in_cache_root() {
		return \untrailingslashit( $this->cache_dir ) . '/logged-in';
	}

	private function is_safe_logged_in_cache_path( $file ) {
		return ! is_link( $this->get_logged_in_cache_root() ) && ! is_link( dirname( $file ) ) && ! is_link( $file ) && $this->is_safe_path( $file );
	}

	/**
	 * Creates the guarded store and its direct-access protection files.
	 *
	 * @param string $directory User cache directory.
	 * @return bool
	 */
	private function prepare_logged_in_cache_directory( $directory ) {
		$root = $this->get_logged_in_cache_root();
		if ( is_link( $root ) || is_link( $directory ) || ! \wp_mkdir_p( $directory ) || ! $this->is_safe_path( $directory ) ) {
			Bootstrap::record_write_failure( 'logged-in cache', 'could not create a safe cache directory' );
			return false;
		}

		$protection = array(
			'index.php' => '<?php exit;',
			'.htaccess' => "Require all denied\n",
		);
		foreach ( $protection as $name => $content ) {
			$path = $root . '/' . $name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Check only the plugin's own protection file, which a concurrent purge can remove.
			if ( ! is_link( $path ) && is_file( $path ) && @file_get_contents( $path ) === $content ) {
				continue;
			}
			if ( is_link( $path ) || false === $this->write_cache_file( $path, $content, true ) ) {
				Bootstrap::record_write_failure( 'logged-in cache', 'could not write directory protection' );
				return false;
			}
		}
		return true;
	}

	/**
	 * Compares the sent Cache-Control value to the current core directives.
	 *
	 * @param string $value Sent header value.
	 * @return bool
	 */
	private function is_core_logged_in_cache_control( $value ) {
		$core_headers = \wp_get_nocache_headers();
		$core_value   = $core_headers['Cache-Control'] ?? '';
		if ( ! is_string( $core_value ) || '' === $core_value ) {
			return false;
		}

		$actual   = array_map( 'trim', explode( ',', strtolower( $value ) ) );
		$expected = array_map( 'trim', explode( ',', strtolower( $core_value ) ) );
		sort( $actual );
		sort( $expected );
		return $actual === $expected;
	}

	/**
	 * Purges the private cache when a session is cleared or a user changes.
	 *
	 * @param int|\WP_User $user User ID or user object.
	 */
	public function purge_logged_in_user_cache( $user ) {
		$root   = $this->get_logged_in_cache_root();
		$secret = self::logged_in_cache_secret();
		if ( ! is_dir( $root ) || '' === $secret ) {
			return;
		}
		$user = $user instanceof \WP_User ? $user : \get_userdata( $user );
		if ( $user instanceof \WP_User ) {
			$this->purge_logged_in_cache_directory( $root . '/' . self::logged_in_cache_user_hash( $user->user_login, $secret ) );
		}
	}

	/** Purges the current user's cache when WordPress clears auth cookies. */
	public function purge_current_logged_in_cache() {
		$user_id = \get_current_user_id();
		if ( $user_id ) {
			$this->purge_logged_in_user_cache( $user_id );
		}
	}

	/**
	 * Handles session revocation, including clearing other sessions.
	 *
	 * @param int|int[] $meta_ids Metadata IDs.
	 * @param int       $user_id  User ID.
	 * @param string    $meta_key Metadata key.
	 */
	public function purge_logged_in_session_cache( $meta_ids, $user_id, $meta_key ) {
		if ( 'session_tokens' !== $meta_key ) {
			return;
		}
		if ( $user_id ) {
			$this->purge_logged_in_user_cache( $user_id );
		} else {
			// Bulk session revocation uses a zero object ID.
			$this->purge_logged_in_cache_directory( $this->get_logged_in_cache_root() );
		}
	}

	private function purge_logged_in_cache_directory( $directory ) {
		if ( is_dir( $directory ) && ! is_link( $directory ) && ! is_link( $this->get_logged_in_cache_root() ) && $this->is_safe_path( $directory ) ) {
			self::delete_directory_tree( $directory );
			Bootstrap::delete_empty_directory( $directory );
		}
	}

	private static function logged_in_cache_secret() {
		if ( ! defined( 'LOGGED_IN_KEY' ) || ! defined( 'LOGGED_IN_SALT' ) || ! is_string( LOGGED_IN_KEY ) || ! is_string( LOGGED_IN_SALT ) || '' === LOGGED_IN_KEY || '' === LOGGED_IN_SALT ) {
			return '';
		}
		return LOGGED_IN_KEY . LOGGED_IN_SALT;
	}

	private static function parse_logged_in_cache_cookie( $cookies, $http_cookie, $now ) {
		$cookie = array();
		foreach ( $cookies as $name => $value ) {
			if ( 0 !== strpos( (string) $name, 'wordpress_logged_in_' ) ) {
				continue;
			}
			if ( $cookie || ! is_string( $value ) ) {
				return array();
			}
			$cookie = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		// PHP collapses repeated names in the Cookie header into one array entry.
		if ( ! $cookie || ( '' !== $http_cookie && 1 !== preg_match_all( '/(?:^|;)[ \t]*wordpress_logged_in_[^=;]*=/', $http_cookie ) ) ) {
			return array();
		}
		$parts = explode( '|', $cookie['value'] );
		if ( 4 !== count( $parts ) || '' === $parts[0] || ! preg_match( '/^[0-9]+$/D', $parts[1] ) || (int) $parts[1] <= $now ||
			! preg_match( '/^[A-Za-z0-9]{43}$/D', $parts[2] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $parts[3] ) ) {
			return array();
		}
		$cookie['username'] = $parts[0];
		return $cookie;
	}

	private static function logged_in_cache_user_hash( $username, $secret ) {
		return hash_hmac( 'sha256', 'user|' . $username, $secret );
	}

	private static function logged_in_cache_file_hash( $cookie_value, $cache_key, $secret ) {
		return hash_hmac( 'sha256', $cookie_value . '|' . $cache_key, $secret );
	}

	private function is_cache_enabled() {
		$options = \get_option( 'fastlayer_options', array() );
		return isset( $options['enable_cache'] ) && '1' === (string) $options['enable_cache'];
	}

	private function should_skip_cache() {
		if ( ! empty( $_SERVER['HTTP_X_FASTLAYER_PRELOAD'] ) && is_scalar( $_SERVER['HTTP_X_FASTLAYER_PRELOAD'] ) ) {
			return true;
		}

		if ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) {
			return true;
		}

		if ( function_exists( '\is_preview' ) && \is_preview() ) {
			return true;
		}

		if ( function_exists( '\is_customize_preview' ) && \is_customize_preview() ) {
			return true;
		}

		if ( function_exists( '\is_404' ) && \is_404() ) {
			return true;
		}

		if ( function_exists( '\is_search' ) && \is_search() ) {
			return true;
		}

		$skip_paths = array(
			'/wp-admin/',
			'/wp-login.php',
			'/wp-register.php',
			'/cart/',
			'/checkout/',
			'/my-account/',
			'/order-received/',
			'/wc-api/',
			'wc-ajax=',
			'/edd-checkout/',
			'/feed/',
		);

		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? \esc_url_raw( \wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		foreach ( $skip_paths as $path ) {
			if ( false !== strpos( $request_uri, $path ) ) {
				return true;
			}
		}

		$request_path = \wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( is_string( $request_path ) ) {
			foreach ( self::get_woocommerce_page_paths() as $path ) {
				if ( self::is_excluded_route_path( $request_path, $path ) ) {
					return true;
				}
			}
		}

		// A query string the plugin does not understand is not cached. Every
		// distinct value would otherwise create its own permanent cache file,
		// so a crawler appending ?x=1, ?x=2, ... could fill the disk. This
		// mirrors advanced-cache.php exactly; see tracking_arg_names().
		if ( $this->has_unservable_query_args( $request_uri ) ) {
			return true;
		}

		if ( $this->is_excluded_url( $request_uri ) ) {
			return true;
		}

		if ( $this->has_excluded_cookie() ) {
			return true;
		}

		if ( $this->is_excluded_user_agent() ) {
			return true;
		}

		return false;
	}

	private function get_cache_file() {
		$url        = $this->get_current_url();
		$cache_key  = $this->generate_cache_key( $url );
		$cache_file = \trailingslashit( \wp_normalize_path( $this->cache_dir ) ) . $cache_key . '.html';

		\fastlayer_debug_log( 'WP FastLayer: get_cache_file generated file path: ' . \wp_normalize_path( $cache_file ) );
		return $cache_file;
	}

	private function get_cache_expiration() {
		$options = \get_option( 'fastlayer_options', array() );
		$hours   = isset( $options['cache_expiration'] ) ? \absint( $options['cache_expiration'] ) : 10;
		return max( 1, $hours ) * HOUR_IN_SECONDS;
	}

	private function is_excluded_url( $request_uri ) {
		$options  = \get_option( 'fastlayer_options', array() );
		$patterns = isset( $options['exclude_urls'] ) ? \preg_split( '/\r?\n/', trim( $options['exclude_urls'] ) ) : array();
		return $this->is_excluded_by_patterns( $request_uri, $patterns );
	}

	/**
	 * Reads one newline-separated textarea option as an array of lines.
	 *
	 * Mirrors fastlayer_get_option_lines() in advanced-cache.php. Only used for
	 * options that are also written to config.json, so the drop-in sees the
	 * same list this class does.
	 *
	 * @param string $key Option key inside fastlayer_options.
	 * @return array<int,string>
	 */
	private function get_option_lines( $key ) {
		$options = \get_option( 'fastlayer_options', array() );
		if ( ! isset( $options[ $key ] ) || ! is_string( $options[ $key ] ) ) {
			return array();
		}
		return \preg_split( '/\r?\n/', trim( $options[ $key ] ) );
	}

	private function has_excluded_cookie() {
		$options  = \get_option( 'fastlayer_options', array() );
		$patterns = isset( $options['exclude_cookies'] ) ? \preg_split( '/\r?\n/', trim( $options['exclude_cookies'] ) ) : array();

		// Built-in ecommerce & session cookies
		$ecommerce_cookies = array(
			'woocommerce_items_in_cart',
			'woocommerce_cart_hash',
			'wp_woocommerce_session_',
			'edd_items_in_cart',
		);

		foreach ( $_COOKIE as $name => $value ) {
			$c_name = (string) $name;
			foreach ( $ecommerce_cookies as $ec_cookie ) {
				if ( false !== stripos( $c_name, $ec_cookie ) ) {
					return true;
				}
			}
			foreach ( $patterns as $pattern ) {
				$pattern = trim( $pattern );
				if ( '' !== $pattern && false !== stripos( $c_name, $pattern ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Validates the client-supplied HTTP_HOST against the site host.
	 *
	 * HTTP_HOST comes from the client and must never be trusted in a cache key
	 * on its own. The advanced-cache.php drop-in applies the same rule using the
	 * hosts stored in the static config, so both cache paths agree.
	 */
	private function is_request_host_trusted() {
		$raw_host = ( isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ) ? \strtolower( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
		if ( '' === $raw_host ) {
			return false;
		}

		if ( '[' === \substr( $raw_host, 0, 1 ) ) {
			$end = \strpos( $raw_host, ']' );
			if ( false === $end ) {
				return false;
			}
			$literal = \substr( $raw_host, 1, $end - 1 );
			if ( '' === $literal || ! \filter_var( $literal, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
				return false;
			}
			$remainder = \substr( $raw_host, $end + 1 );
			if ( '' !== $remainder ) {
				if ( ':' !== \substr( $remainder, 0, 1 ) ) {
					return false;
				}
				$port = \substr( $remainder, 1 );
				if ( ! \preg_match( '/^[0-9]{1,5}$/', $port ) || (int) $port < 1 || (int) $port > 65535 ) {
					return false;
				}
			}
			$host = '[' . $literal . ']';
		} elseif ( \filter_var( $raw_host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$host = '[' . $raw_host . ']';
		} else {
			$colon = \strpos( $raw_host, ':' );
			if ( false !== $colon ) {
				$port = \substr( $raw_host, $colon + 1 );
				if ( ! \preg_match( '/^[0-9]{1,5}$/', $port ) || (int) $port < 1 || (int) $port > 65535 ) {
					return false;
				}
				$raw_host = \substr( $raw_host, 0, $colon );
			}
			$host = \rtrim( $raw_host, '.' );
			if ( ! \preg_match( '/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/', $host ) ) {
				return false;
			}
		}

		if ( '' === $host ) {
			return false;
		}

		$expected = array();
		foreach ( array( \home_url( '/' ), \site_url( '/' ) ) as $candidate ) {
			$expected_host = \wp_parse_url( $candidate, PHP_URL_HOST );
			if ( \is_string( $expected_host ) && '' !== $expected_host ) {
				$expected[] = \strtolower( $expected_host );
			}
		}
		$expected = \array_values( \array_unique( $expected ) );

		// home_url() is always available here, so an empty list means the value
		// could not be determined. Allow the request rather than silently
		// disabling the page cache for the whole site.
		if ( empty( $expected ) ) {
			return true;
		}

		return \in_array( $host, $expected, true );
	}

	private function is_excluded_user_agent() {
		$options    = \get_option( 'fastlayer_options', array() );
		$patterns   = isset( $options['exclude_user_agents'] ) ? \preg_split( '/\r?\n/', trim( $options['exclude_user_agents'] ) ) : array();
		$user_agent = ( isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return $this->is_excluded_by_patterns( $user_agent, $patterns );
	}

	private function is_excluded_by_patterns( $value, $patterns ) {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( $pattern );
			if ( '' === $pattern ) {
				continue;
			}

			if ( false !== strpos( $pattern, '*' ) || false !== strpos( $pattern, '(.*)' ) ) {
				$regex = '#^' . str_replace( array( '\*', '(.*)' ), array( '.*', '.*' ), preg_quote( $pattern, '#' ) ) . '$#i';
				if ( preg_match( $regex, $value ) || preg_match( $regex, $this->strip_url_domain( $value ) ) ) {
					return true;
				}
				continue;
			}

			$value_compare   = $this->strip_url_domain( $value );
			$pattern_compare = $this->strip_url_domain( $pattern );

			if ( stripos( $value_compare, $pattern_compare ) !== false || stripos( $value, $pattern ) !== false ) {
				return true;
			}
		}

		return false;
	}

	private function strip_url_domain( $url ) {
		$parsed = \wp_parse_url( $url );
		if ( empty( $parsed['path'] ) ) {
			return $url;
		}

		$path = $parsed['path'];
		if ( isset( $parsed['query'] ) ) {
			$path .= '?' . $parsed['query'];
		}

		return $path;
	}

	private function get_current_url() {
		$protocol    = \is_ssl() ? 'https' : 'http';
		$host        = ( isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? \esc_url_raw( \wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return $protocol . '://' . $host . $request_uri;
	}

	private function generate_cache_key( $url, $variant = null, $device = null ) {
		if ( null === $variant ) {
			$variant = $this->get_accept_cache_variant();
		}

		if ( null === $device ) {
			$device = ( $this->is_mobile_cache_enabled() && $this->is_mobile_request() ) ? 'mobile' : 'desktop';
		}

		if ( 'mobile' === $device ) {
			$variant .= '|mobile';
		}

		// Campaign parameters do not change the rendered page, so they are
		// dropped before hashing: the same page requested with and without
		// utm_* shares one cache entry instead of creating a new file per link.
		return md5( $this->strip_tracking_args( $url ) . '|' . $variant );
	}

	/**
	 * Whether a User-Agent / Sec-CH-UA-Mobile pair represents a mobile device.
	 *
	 * Mirrors WordPress core wp_is_mobile() and MUST stay identical to
	 * fastlayer_is_mobile_user_agent() in advanced-cache.php.
	 *
	 * @param string $user_agent       HTTP User-Agent string.
	 * @param string $sec_ch_ua_mobile HTTP Sec-CH-UA-Mobile header value.
	 * @return bool
	 */
	private function is_mobile_user_agent( $user_agent, $sec_ch_ua_mobile = '' ) {
		if ( is_string( $sec_ch_ua_mobile ) && '' !== $sec_ch_ua_mobile ) {
			return '?1' === $sec_ch_ua_mobile;
		}

		if ( ! is_string( $user_agent ) || '' === $user_agent ) {
			return false;
		}

		return (
			false !== strpos( $user_agent, 'Mobile' )
			|| false !== strpos( $user_agent, 'Android' )
			|| false !== strpos( $user_agent, 'Silk/' )
			|| false !== strpos( $user_agent, 'Kindle' )
			|| false !== strpos( $user_agent, 'BlackBerry' )
			|| false !== strpos( $user_agent, 'Opera Mini' )
			|| false !== strpos( $user_agent, 'Opera Mobi' )
		);
	}

	/**
	 * Whether separate mobile cache keys are active for the given options array.
	 *
	 * ImageKit CDN computes device-dependent widths via wp_is_mobile(), so mobile
	 * key splitting activates automatically whenever ImageKit CDN is enabled.
	 * MUST stay identical to fastlayer_mobile_cache_enabled_for_options() in
	 * advanced-cache.php.
	 *
	 * @param array $options Plugin options array.
	 * @return bool
	 */
	private function mobile_cache_enabled_for_options( $options ) {
		if ( ! is_array( $options ) ) {
			return false;
		}

		if ( isset( $options['enable_mobile_cache'] ) && '1' === (string) $options['enable_mobile_cache'] ) {
			return true;
		}

		if ( isset( $options['enable_imagekit_cdn'] ) && '1' === (string) $options['enable_imagekit_cdn'] ) {
			return true;
		}

		return false;
	}

	private function is_mobile_cache_enabled() {
		$options = \get_option( 'fastlayer_options', array() );
		return $this->mobile_cache_enabled_for_options( $options );
	}

	private function is_cache_gzip_enabled() {
		$options = \get_option( 'fastlayer_options', array() );
		return isset( $options['enable_cache_gzip'] ) && '1' === (string) $options['enable_cache_gzip'];
	}

	private function is_mobile_request() {
		$sec_ch = ( isset( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) && is_string( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) ) : '';
		$ua     = ( isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return $this->is_mobile_user_agent( $ua, $sec_ch );
	}

	private function can_serve_gzip( $html_file ) {
		if ( ! $this->is_cache_gzip_enabled() ) {
			return false;
		}

		$accept_encoding = ( isset( $_SERVER['HTTP_ACCEPT_ENCODING'] ) && is_string( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ) : '';
		if ( '' === $accept_encoding || false === stripos( $accept_encoding, 'gzip' ) ) {
			return false;
		}

		$zlib = ini_get( 'zlib.output_compression' );
		if ( ! empty( $zlib ) && 'off' !== strtolower( (string) $zlib ) && '0' !== (string) $zlib ) {
			return false;
		}

		if ( function_exists( 'ob_list_handlers' ) && in_array( 'ob_gzhandler', ob_list_handlers(), true ) ) {
			return false;
		}

		$gz_file = $html_file . '.gz';
		if ( ! file_exists( $gz_file ) || ! $this->is_safe_path( $gz_file ) ) {
			return false;
		}

		$html_mtime = @filemtime( $html_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- concurrent purge may remove the file between existence check and stat.
		$gz_mtime   = @filemtime( $gz_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- concurrent purge may remove the file between existence check and stat.
		if ( false === $html_mtime || false === $gz_mtime || $gz_mtime < $html_mtime ) {
			return false;
		}

		return true;
	}

	private function get_vary_header_value() {
		$parts = array( 'Accept' );
		if ( $this->is_cache_gzip_enabled() ) {
			$parts[] = 'Accept-Encoding';
		}
		if ( $this->is_mobile_cache_enabled() ) {
			$parts[] = 'User-Agent';
		}

		return implode( ', ', $parts );
	}

	private function get_cache_control_header_value( $expiration ) {
		$expiration = max( 0, (int) $expiration );
		$s_maxage   = $this->is_mobile_cache_enabled() ? 0 : $expiration;

		return 'public, max-age=' . $expiration . ', s-maxage=' . $s_maxage;
	}

	/**
	 * Query arguments that never change page content.
	 *
	 * MUST stay byte-for-byte identical to fastlayer_tracking_arg_names() in
	 * advanced-cache.php: the drop-in and this class have to build the same
	 * cache key, or the cache silently stops hitting.
	 *
	 * @return array<int,string>
	 */
	private function tracking_arg_names() {
		return array(
			'fbclid',
			'gclid',
			'gbraid',
			'wbraid',
			'dclid',
			'msclkid',
			'yclid',
			'twclid',
			'ttclid',
			'igshid',
			'srsltid',
			'mkt_tok',
			'mc_cid',
			'mc_eid',
			'oly_enc_id',
			'oly_anon_id',
			'vero_id',
			'wickedid',
			'_ga',
			'_gl',
		);
	}

	/**
	 * Whether a query argument is a campaign/tracking parameter.
	 *
	 * @param string $name Lowercased, URL-decoded argument name.
	 * @return bool
	 */
	private function is_tracking_arg( $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return false;
		}

		if ( 0 === strpos( $name, 'utm_' ) ) {
			return true;
		}

		return in_array( $name, $this->tracking_arg_names(), true );
	}

	/**
	 * Removes campaign/tracking arguments from a URL's query string.
	 *
	 * @param string $url Full URL.
	 * @return string URL with tracking arguments removed.
	 */
	private function strip_tracking_args( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		$question = strpos( $url, '?' );
		if ( false === $question ) {
			return $url;
		}

		$base     = substr( $url, 0, $question );
		$query    = substr( $url, $question + 1 );
		$fragment = '';

		$hash = strpos( $query, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $query, $hash );
			$query    = substr( $query, 0, $hash );
		}

		if ( '' === $query ) {
			return $url;
		}

		$kept = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$equals = strpos( $pair, '=' );
			$name   = ( false === $equals ) ? $pair : substr( $pair, 0, $equals );

			if ( $this->is_tracking_arg( strtolower( rawurldecode( $name ) ) ) ) {
				continue;
			}

			$kept[] = $pair;
		}

		if ( empty( $kept ) ) {
			return $base . $fragment;
		}

		return $base . '?' . implode( '&', $kept ) . $fragment;
	}

	/**
	 * WordPress query arguments that are safe to include in a cache key.
	 *
	 * Anything else is treated as an unknown parameter and the request is not
	 * cached. MUST stay identical to fastlayer_cacheable_query_arg_names() in
	 * advanced-cache.php.
	 *
	 * @return array<int,string>
	 */
	private function cacheable_query_arg_names() {
		$names = array(
			'page',
			'paged',
			'p',
			'page_id',
			'post',
			'post_id',
			'post_type',
			'name',
			'pagename',
			'cat',
			'category_name',
			'tag',
			'tag_id',
			'author',
			'author_name',
			'm',
			'year',
			'monthnum',
			'day',
			'hour',
			'minute',
			'second',
			'order',
			'orderby',
			'post_status',
			'attachment',
			'attachment_id',
			'cpage',
			'lang',
		);

		foreach ( $this->get_option_lines( 'cache_query_strings' ) as $configured ) {
			$name = strtolower( trim( $configured ) );
			if ( '' !== $name && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Whether the request carries a query argument FastLayer does not know.
	 *
	 * @param string $request_uri Raw request URI.
	 * @return bool True when the request must not be cached.
	 */
	private function has_unservable_query_args( $request_uri ) {
		if ( ! is_string( $request_uri ) || '' === $request_uri ) {
			return false;
		}

		$question = strpos( $request_uri, '?' );
		if ( false === $question ) {
			return false;
		}

		$query = substr( $request_uri, $question + 1 );
		$hash  = strpos( $query, '#' );
		if ( false !== $hash ) {
			$query = substr( $query, 0, $hash );
		}

		if ( '' === $query ) {
			return false;
		}

		$allowed = $this->cacheable_query_arg_names();

		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$equals = strpos( $pair, '=' );
			$name   = ( false === $equals ) ? $pair : substr( $pair, 0, $equals );
			$name   = strtolower( rawurldecode( $name ) );

			if ( '' === $name || $this->is_tracking_arg( $name ) ) {
				continue;
			}

			if ( ! in_array( $name, $allowed, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if an active, unexpired static cache file exists on disk for a given URL.
	 *
	 * @param string $url    Full canonical URL to test.
	 * @param string $device Optional device bucket ('desktop' or 'mobile'). Default 'desktop'.
	 * @return bool True if cached file exists and has not expired.
	 */
	public function is_url_cached( $url, $device = 'desktop' ) {
		if ( empty( $url ) || ! is_string( $url ) ) {
			return false;
		}

		$cache_dir = \trailingslashit( \wp_normalize_path( $this->cache_dir ) );
		$variants  = $this->get_accept_cache_variants();

		foreach ( $variants as $variant ) {
			$key  = $this->generate_cache_key( $url, $variant, $device );
			$file = $cache_dir . $key . '.html';
			clearstatcache( true, $file );
			if ( file_exists( $file ) && ! $this->is_cache_expired( $file ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_cache_expired( $file ) {
		return ( time() - filemtime( $file ) ) > $this->get_cache_expiration();
	}

	private function serve_cache( $file ) {
		$serve_file = $file;
		$serve_gzip = $this->can_serve_gzip( $file );
		if ( $serve_gzip ) {
			$serve_file = $file . '.gz';
		}

		if ( ! headers_sent() ) {
			$expiration = $this->get_cache_expiration();
			$this->send_accept_vary_header();
			header( 'X-Cache-Status: HIT' );
			header( 'Cache-Control: ' . $this->get_cache_control_header_value( $expiration ) );
			header( 'X-Cache-Generated: yes' );
			if ( $serve_gzip ) {
				header( 'Content-Encoding: gzip' );
				$gz_size = @filesize( $serve_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort Content-Length on verified cache file.
				if ( false !== $gz_size ) {
					header( 'Content-Length: ' . $gz_size );
				}
			}
			$options = get_option( 'fastlayer_options', array() );
			if ( ! isset( $options['enable_security_headers'] ) || '1' === (string) $options['enable_security_headers'] ) {
				header( 'X-Content-Type-Options: nosniff' );
				header( 'X-Frame-Options: SAMEORIGIN' );
				header( 'Referrer-Policy: strict-origin-when-cross-origin' );
				if ( ! isset( $options['enable_permissions_policy_header'] ) || '1' === (string) $options['enable_permissions_policy_header'] ) {
					header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
				}
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- WP_Filesystem cannot stream; get_contents() would load the whole cached page into memory. readfile() streams the verified cache file and the request ends here.
		readfile( $serve_file );
		exit;
	}

	public function save_cache() {
		$url                                     = $this->get_current_url();
		$this->debug_trace['last_url']           = $url;
		$this->debug_trace['last_hook']          = 'save_cache';
		$this->debug_trace['shutdown_triggered'] = true;
		$this->debug_trace['save_cache_started'] = true;

		\fastlayer_debug_log( 'WP FastLayer: save_cache started for URL: ' . $url );
		$skip_reasons = array();

		if ( ! $this->is_cache_enabled() ) {
			$skip_reasons[] = 'cache_disabled';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition cache_disabled.' );
		}
		if ( ! $this->buffer_started ) {
			$skip_reasons[] = 'buffer_not_started';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition buffer_not_started.' );
		}
		$private_response = ! empty( $this->logged_in_cache_cookie );
		if ( ( $private_response && $this->logged_in_cache_cookie !== $this->get_logged_in_cache_cookie() ) ||
			( ! $private_response && \is_user_logged_in() ) ) {
			$skip_reasons[] = 'user_logged_in';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition user_logged_in.' );
		}
		if ( \wp_doing_ajax() ) {
			$skip_reasons[] = 'ajax';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition ajax.' );
		}
		if ( \wp_doing_cron() ) {
			$skip_reasons[] = 'cron';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition cron.' );
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$skip_reasons[] = 'rest_request';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition rest_request.' );
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			$skip_reasons[] = 'xmlrpc';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition xmlrpc.' );
		}
		$request_method = $this->get_request_method();
		if ( in_array( $request_method, array( 'POST', 'HEAD' ), true ) ) {
			$skip_reasons[] = 'method_' . $request_method;
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition method_' . $request_method . '.' );
		}
		if ( \is_admin() ) {
			$skip_reasons[] = 'is_admin';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition is_admin.' );
		}
		if ( ! $this->is_request_host_trusted() ) {
			$skip_reasons[] = 'untrusted_host';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition untrusted_host.' );
		}
		if ( $this->should_skip_cache() ) {
			$skip_reasons[] = 'should_skip_cache';
			\fastlayer_debug_log( 'WP FastLayer: save_cache skip condition should_skip_cache.' );
		}

		if ( ! empty( $skip_reasons ) ) {
			$this->debug_trace['skip_reason'] = implode( ', ', $skip_reasons );
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache skipping save for URL: ' . $url . ' ; reasons: ' . implode( ', ', $skip_reasons ) );
			return;
		}

		if ( \is_404() || \is_search() ) {
			$this->debug_trace['skip_reason'] = \is_404() ? '404' : 'search';
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache skipping save for 404/search URL: ' . $url );
			return;
		}

		// Only a fully successful, shared response may become a cache entry.
		// Without these three checks a themed 500/503 page, a response that
		// issues a per-visitor cookie, or a response another plugin marked
		// private/no-store was stored and then replayed to every later visitor
		// by the drop-in, which always answers 200.
		$block_reason = $this->get_unstoreable_response_reason( $private_response );
		if ( '' !== $block_reason ) {
			$this->debug_trace['skip_reason'] = $block_reason;
			$this->maybe_persist_debug_trace();
			$this->record_cache_block_notice( $block_reason, $url );
			\fastlayer_debug_log( 'WP FastLayer: save_cache skipping save, response not storable: ' . $block_reason );
			return;
		}

		if ( $private_response ) {
			$content = $this->get_cache_buffer_content();
			if ( $content && 'GET' === $request_method ) {
				$file = $this->get_logged_in_cache_file( $this->logged_in_cache_cookie );
				// A purge during rendering removes the directory. Do not recreate it here.
				if ( $this->is_safe_logged_in_cache_path( $file ) && false === $this->write_cache_file( $file, self::LOGGED_IN_CACHE_GUARD . $content, true ) ) {
					Bootstrap::record_write_failure( 'logged-in cache', 'could not write a verified cache entry' );
				}
			}
			return;
		}

		$cache_file                      = $this->get_cache_file();
		$this->debug_trace['cache_file'] = \wp_normalize_path( $cache_file );
		$this->debug_trace['cache_dir']  = \wp_normalize_path( $this->cache_dir );
		\fastlayer_debug_log( 'WP FastLayer: save_cache attempting to save cache file: ' . \wp_normalize_path( $cache_file ) );

		if ( ! \is_dir( $this->cache_dir ) ) {
			$mkdir_result = \wp_mkdir_p( $this->cache_dir );
			\fastlayer_debug_log( 'WP FastLayer: save_cache cache directory creation result: ' . ( $mkdir_result ? 'success' : 'failure' ) . ' ; dir: ' . \wp_normalize_path( $this->cache_dir ) );
		}

		if ( ! is_dir( $this->cache_dir ) || ! wp_is_writable( $this->cache_dir ) ) {
			$this->debug_trace['save_result'] = 'cache_dir_unavailable';
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache cache directory unavailable or not writable: ' . \wp_normalize_path( $this->cache_dir ) );
			return;
		}

		if ( ! $this->is_safe_path( $cache_file ) ) {
			$this->debug_trace['save_result'] = 'unsafe_path';
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache unsafe cache path prevented write: ' . \wp_normalize_path( $cache_file ) );
			return;
		}

		// The cache must store the same HTML that is sent to the visitor. The
		// authoritative copy is the one our own output-buffer callback
		// (capture_output_buffer) stored: our buffer is the outermost of the
		// FastLayer buffers, so its callback runs only after every inner
		// buffer -- including the optimizer's minify_html -- has flushed its
		// transformed output into ours. ob_get_contents() must never be the
		// primary source: it returns the innermost *open* buffer, which is
		// pre-transformation at best and another plugin's partial output at
		// worst. It is used only when our own buffer is still the innermost
		// one, i.e. provably ours and already fully transformed.
		$content = $this->get_cache_buffer_content();
		if ( ! $content ) {
			$this->debug_trace['save_result'] = 'empty_buffer';
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache no buffer content available for URL: ' . $url );
			return;
		}

		$written = $this->write_cache_entry( $cache_file, $content );
		if ( false === $written ) {
			$error                            = error_get_last();
			$this->debug_trace['save_result'] = 'write_failure';
			$this->maybe_persist_debug_trace();
			\fastlayer_debug_log( 'WP FastLayer: save_cache failed to write cache file: ' . \wp_normalize_path( $cache_file ) . ' ; error: ' . ( $error['message'] ?? 'unknown' ) );
			return;
		}

		if ( false !== \get_transient( 'fastlayer_cache_block_notice' ) ) {
			\delete_transient( 'fastlayer_cache_block_notice' );
		}

		$exists                           = \file_exists( $cache_file ) ? 'yes' : 'no';
		$this->debug_trace['save_result'] = 'wrote_cache';
		$this->debug_trace['cache_file']  = \wp_normalize_path( $cache_file );
		$this->maybe_persist_debug_trace();
		\fastlayer_debug_log( 'WP FastLayer: save_cache wrote cache file: ' . \wp_normalize_path( $cache_file ) . ' (' . \size_format( $written ) . ') ; exists: ' . $exists );
	}

	/**
	 * Gets the response content from FastLayer's own output buffer.
	 *
	 * @return string|false
	 */
	private function get_cache_buffer_content() {
		if ( ! empty( $this->captured_buffer_content ) ) {
			$content = $this->captured_buffer_content;
		} elseif ( $this->buffer_started && \ob_get_level() === $this->buffer_level ) {
			$content = \ob_get_contents();
		} else {
			return '';
		}
		$filtered = \apply_filters( 'fastlayer_buffer', $content );
		return \is_string( $filtered ) && '' !== $filtered ? $filtered : $content;
	}

	/**
	 * Writes the .html cache entry and, when pre-compression is enabled, its
	 * sibling .html.gz artifact atomically.
	 *
	 * The .html file is renamed into place first and the .html.gz file second so
	 * that filemtime( .html.gz ) >= filemtime( .html ) always holds for a fresh
	 * gzip pair. If gzip creation is disabled or fails, any stale .html.gz is
	 * deleted so the drop-in always serves fresh HTML.
	 *
	 * @param string $cache_file Final .html cache file path.
	 * @param string $content    HTML to store.
	 * @return int|false Bytes written to the .html file, or false on failure.
	 */
	private function write_cache_entry( $cache_file, $content ) {
		$written = $this->write_cache_file( $cache_file, $content );
		if ( false === $written ) {
			return false;
		}

		$gz_file = $cache_file . '.gz';
		if ( $this->is_cache_gzip_enabled() && function_exists( 'gzencode' ) ) {
			$compressed = gzencode( $content, 6 );
			if ( is_string( $compressed ) && '' !== $compressed ) {
				$gz_written = $this->write_cache_file( $gz_file, $compressed );
				if ( false === $gz_written && file_exists( $gz_file ) ) {
					\wp_delete_file( $gz_file );
				}
			} elseif ( file_exists( $gz_file ) ) {
				\wp_delete_file( $gz_file );
			}
		} elseif ( file_exists( $gz_file ) ) {
			\wp_delete_file( $gz_file );
		}

		return $written;
	}

	/**
	 * Writes a cache entry atomically.
	 *
	 * The content is staged in a sibling temporary file and moved into place
	 * with rename(), which is atomic within one directory. Writing the final
	 * path directly (even with LOCK_EX) left a window in which the drop-in --
	 * which does file_exists() and then readfile() without taking any lock --
	 * could serve a half-written page.
	 *
	 * @param string $cache_file   Final cache file path.
	 * @param string $content      Content to store.
	 * @param bool   $stage_as_php Verify sensitive bytes and give the staged file a PHP extension.
	 * @return int|false Bytes written, or false on failure.
	 */
	private function write_cache_file( $cache_file, $content, $stage_as_php = false ) {
		$temp_file = $cache_file . '.' . \wp_generate_password( 8, false ) . ( $stage_as_php ? '.tmp.php' : '.tmp' );

		if ( ! $this->is_safe_path( $temp_file ) ) {
			$this->debug_trace['save_result'] = 'unsafe_path';
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- the staged file is in the plugin-owned cache directory and is verified byte-for-byte before it is renamed into place.
		$written = @file_put_contents( $temp_file, $content, LOCK_EX );
		if ( false === $written || strlen( $content ) !== $written ) {
			\wp_delete_file( $temp_file );
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Verify the staged file in the plugin-owned directory.
		if ( $stage_as_php && @file_get_contents( $temp_file ) !== $content ) {
			\wp_delete_file( $temp_file );
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- must stay atomic; WP_Filesystem::move() may fall back to a non-atomic copy+delete, which is exactly the torn read this prevents.
		if ( ! @rename( $temp_file, $cache_file ) ) {
			\wp_delete_file( $temp_file );
			return false;
		}

		return $written;
	}

	/**
	 * Returns a reason when the current response must not be cached, else ''.
	 *
	 * Three separate rules, deliberately kept narrow:
	 *
	 *  - a non-200 status: the drop-in always answers 200, so a cached error page
	 *    would be replayed as a successful one;
	 *  - a `private` / `no-store` Cache-Control, which is how WordPress core and
	 *    other plugins mark a per-visitor response (nocache_headers() sends
	 *    both);
	 *  - a *session* cookie, which means the response is bound to one visitor;
	 *  - a truthy `DONOTCACHEPAGE`, which plugins such as WooCommerce define for
	 *    cart, checkout and other per-visitor pages, unless the
	 *    `fastlayer_override_donotcachepage` filter returns true.
	 *
	 * An arbitrary Set-Cookie is not enough to skip the page: WooCommerce sets
	 * `woocommerce_recently_viewed` from PHP on every product view, and treating
	 * that as uncacheable would silently disable caching for the whole shop.
	 * The cookie-based exclusions that matter (cart, session, login) are already
	 * enforced on the request side by has_excluded_cookie().
	 *
	 * @return string
	 */
	private function is_php_session_cache_block_ignored() {
		$options = \get_option( 'fastlayer_options', array() );
		return isset( $options['ignore_php_session_cache_block'] ) && '1' === (string) $options['ignore_php_session_cache_block'];
	}

	/**
	 * Whether the current request is cacheable according to FastLayer's rules.
	 *
	 * Reuses the existing private checks: cache enabled, GET/HEAD method only,
	 * not logged in, excluded URL/cookie/UA, unservable query args,
	 * DONOTCACHEPAGE + override filter.
	 *
	 * @return bool True when the current request is cacheable, false otherwise.
	 */
	public function is_request_cacheable() {
		if ( ! $this->is_cache_enabled() ) {
			return false;
		}

		// If user is logged in, not cacheable.
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return false;
		}
		// Only GET and HEAD methods are cacheable.
		$method = $this->get_request_method();
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}
		// Excluded URLs.
		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? \esc_url_raw( \wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( $this->is_excluded_url( $request_uri ) ) {
			return false;
		}
		// Excluded cookies.
		if ( $this->has_excluded_cookie() ) {
			return false;
		}
		// Excluded user agents.
		if ( $this->is_excluded_user_agent() ) {
			return false;
		}
		// Unservable query args.
		if ( $this->has_unservable_query_args( $request_uri ) ) {
			return false;
		}
		// DONOTCACHEPAGE + override filter.
		if ( defined( 'DONOTCACHEPAGE' ) && \DONOTCACHEPAGE ) {
			$override = \function_exists( 'apply_filters' ) ? \apply_filters( 'fastlayer_override_donotcachepage', false ) : false;
			if ( ! $override ) {
				return false;
			}
		}
		// All checks passed: cacheable.
		return true;
	}

	private function get_unstoreable_response_reason( $private_response = false ) {
		if ( defined( 'DONOTCACHEPAGE' ) && \DONOTCACHEPAGE ) {
			$override = \function_exists( 'apply_filters' ) ? \apply_filters( 'fastlayer_override_donotcachepage', false ) : false;
			if ( ! $override ) {
				return 'donotcachepage';
			}
		}

		$status = (int) \http_response_code();
		if ( $status > 0 && 200 !== $status ) {
			return 'status_' . $status;
		}

		if ( ! \function_exists( 'headers_list' ) ) {
			return '';
		}

		$ignore_php_session = $this->is_php_session_cache_block_ignored();

		// Filter: fastlayer_cache_reject_uri
		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? \esc_url_raw( \wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$reject_uri  = \function_exists( 'apply_filters' ) ? \apply_filters( 'fastlayer_cache_reject_uri', false, $request_uri ) : false;
		if ( $reject_uri ) {
			return 'filter_reject_uri';
		}

		// Filter: fastlayer_cache_reject_cookies
		$cookie_names   = array_keys( isset( $_COOKIE ) && is_array( $_COOKIE ) ? $_COOKIE : array() );
		$cookie_names   = array_values( array_filter( $cookie_names, 'is_string' ) );
		$reject_cookies = \function_exists( 'apply_filters' ) ? \apply_filters( 'fastlayer_cache_reject_cookies', false, $cookie_names ) : false;
		if ( $reject_cookies ) {
			return 'filter_reject_cookies';
		}

		foreach ( (array) \headers_list() as $header ) {
			if ( ! \is_string( $header ) ) {
				continue;
			}

			$lower = \strtolower( $header );

			if ( 0 === \strpos( $lower, 'cache-control:' ) ) {
				if ( $private_response ) {
					if ( ( false !== strpos( $lower, 'private' ) || false !== strpos( $lower, 'no-store' ) ) &&
						! $this->is_core_logged_in_cache_control( substr( $lower, strlen( 'cache-control:' ) ) ) ) {
						return 'cache_control';
					}
					continue;
				}
				if ( false !== \strpos( $lower, 'private' ) ) {
					return 'cache_control';
				}
				if ( false !== \strpos( $lower, 'no-store' ) && ! $ignore_php_session ) {
					return 'cache_control';
				}

				continue;
			}

			if ( 0 !== \strpos( $lower, 'set-cookie:' ) ) {
				continue;
			}

			$cookie = trim( \substr( $header, 11 ) );
			$equals = \strpos( $cookie, '=' );
			$name   = strtolower( ( false === $equals ) ? $cookie : \substr( $cookie, 0, $equals ) );
			$name   = \trim( $name );

			if ( $ignore_php_session && 'phpsessid' === $name ) {
				continue;
			}

			foreach ( $this->session_cookie_prefixes() as $prefix ) {
				if ( '' !== $name && 0 === \strpos( $name, $prefix ) ) {
					return 'session_cookie';
				}
			}
		}

		return '';
	}

	/**
	 * Cookie name prefixes that make a response visitor-specific.
	 *
	 * @return array<int,string>
	 */
	private function session_cookie_prefixes() {
		return array(
			'wordpress_logged_in_',
			'wordpress_sec_',
			'wp_woocommerce_session_',
			'woocommerce_items_in_cart',
			'woocommerce_cart_hash',
			'comment_author_',
			'wp-postpass_',
			'phpsessid',
			'laravel_session',
			'ci_session',
		);
	}

	/**
	 * Records a short-lived admin-visible notice when an otherwise cacheable
	 * guest response is blocked from being cached by response headers.
	 *
	 * @param string $block_reason Reason returned by get_unstoreable_response_reason().
	 * @param string $url          Current request URL.
	 * @return void
	 */
	private function record_cache_block_notice( $block_reason, $url ) {
		if ( \is_user_logged_in() || ! \in_array( $block_reason, array( 'cache_control', 'session_cookie' ), true ) ) {
			return;
		}

		$details = array();
		if ( \function_exists( 'headers_list' ) ) {
			foreach ( (array) \headers_list() as $header ) {
				if ( ! \is_string( $header ) ) {
					continue;
				}
				$lower = \strtolower( $header );
				if ( 0 === \strpos( $lower, 'cache-control:' ) && ( false !== \strpos( $lower, 'no-store' ) || false !== \strpos( $lower, 'private' ) ) ) {
					$details[] = \sanitize_text_field( \trim( $header ) );
				} elseif ( 0 === \strpos( $lower, 'set-cookie:' ) ) {
					$cookie = \trim( \substr( $header, 11 ) );
					$equals = \strpos( $cookie, '=' );
					$name   = \trim( ( false === $equals ) ? $cookie : \substr( $cookie, 0, $equals ) );
					$lname  = \strtolower( $name );
					foreach ( $this->session_cookie_prefixes() as $prefix ) {
						if ( '' !== $lname && 0 === \strpos( $lname, $prefix ) ) {
							$details[] = 'Set-Cookie: ' . \sanitize_text_field( $name );
							break;
						}
					}
				}
			}
		}

		$detail   = \substr( \implode( '; ', \array_unique( $details ) ), 0, 220 );
		$existing = \get_transient( 'fastlayer_cache_block_notice' );
		if ( \is_array( $existing ) && isset( $existing['reason'], $existing['detail'] ) && $existing['reason'] === $block_reason && $existing['detail'] === $detail ) {
			return;
		}

		\set_transient(
			'fastlayer_cache_block_notice',
			array(
				'reason' => $block_reason,
				'detail' => $detail,
				'url'    => \esc_url_raw( (string) $url ),
				'time'   => \time(),
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Stores the latest request trace in the admin-visible transient.
	 *
	 * The value is read back by the admin debug panel through get_transient()
	 * and is left to expire after 300 seconds so it always reflects the most
	 * recent request.
	 *
	 * This method always writes. Callers on the front-end request path must go
	 * through maybe_persist_debug_trace() instead, so a production site with
	 * tracing switched off never pays for an options-table write per page view.
	 */
	private function persist_debug_trace() {
		$trace               = $this->debug_trace;
		$trace['updated_at'] = \time();

		\set_transient( 'fastlayer_cache_debug_trace', $trace, 300 );
	}

	/**
	 * Writes the debug trace only when tracing is switched on.
	 *
	 * The trace used to be persisted on every front-end request, which added a
	 * wp_options write (and an options-cache invalidation) to every uncached
	 * page view on sites without a persistent object cache. Tracing is a
	 * diagnostic aid, so it now costs nothing until it is enabled.
	 */
	private function maybe_persist_debug_trace() {
		if ( ! $this->is_debug_trace_enabled() ) {
			return;
		}

		$this->persist_debug_trace();
	}

	/**
	 * Whether cache decision tracing should be recorded.
	 *
	 * Enabled by WP_DEBUG (development) or by the plugin's own Debug logging
	 * option, which is what the Dashboard debug panel points the user at.
	 *
	 * @return bool
	 */
	private function is_debug_trace_enabled() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			return true;
		}

		$options = \get_option( 'fastlayer_options', array() );
		return isset( $options['debug_mode'] ) && '1' === (string) $options['debug_mode'];
	}

	/**
	 * Flushes FastLayer's page-cache output buffer at shutdown.
	 *
	 * Runs at priority 5, after the optimizer's inner buffer (priority 1) has
	 * already flushed its minified output into this one and before save_cache()
	 * (priority 999) reads the captured content. The level guard means only a
	 * buffer FastLayer opened itself is closed; if another plugin has opened a
	 * buffer on top, or the buffer was already closed, nothing is touched.
	 * Flushing runs capture_output_buffer so the full page is retained for the
	 * cache write. The stored level is cleared afterwards, so a foreign buffer
	 * opened later at the same numeric level is never mistaken for ours. The
	 * buffer_started flag is deliberately left set: save_cache() relies on it to
	 * know this request was cacheable.
	 */
	public function flush_output_buffer() {
		if ( $this->buffer_started && $this->buffer_level > 0 && \ob_get_level() === $this->buffer_level ) {
			\ob_end_flush();
			$this->buffer_level = 0;
		}
	}

	public function capture_output_buffer( $buffer ) {
		if ( is_string( $buffer ) && '' !== $buffer ) {
			$this->captured_buffer_content = $buffer;
		}

		return $buffer;
	}

	private function get_accept_cache_variants() {
		return array( 'accept-avif', 'accept-webp', 'accept-legacy' );
	}

	private function get_accept_cache_variant() {
		$accept = ( isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] ) ) ? strtolower( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ) : '';

		if ( false !== strpos( $accept, 'image/avif' ) ) {
			return 'accept-avif';
		}

		if ( false !== strpos( $accept, 'image/webp' ) ) {
			return 'accept-webp';
		}

		return 'accept-legacy';
	}

	/**
	 * Returns the current HTTP request method, upper-cased.
	 *
	 * WordPress runs magic quotes over $_SERVER (wp_magic_quotes()), so the raw
	 * value is slashed; it is unslashed and sanitized here, matching the plugin
	 * input-handling rule and the equivalent read in Webp::send_webp_file().
	 * The value is only compared against POST/HEAD and written into the
	 * admin-visible debug trace, so normalizing it does not change behavior.
	 *
	 * @return string Upper-cased method, or an empty string when unavailable.
	 */
	private function get_request_method() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return '';
		}

		return strtoupper( \sanitize_text_field( \wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	private function send_accept_vary_header() {
		if ( headers_sent() ) {
			return;
		}

		header( 'Vary: ' . $this->get_vary_header_value() );
	}

	public function enqueue_frontend_debug_script() {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		if ( \is_admin() || \wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$script_data = array(
			'cache_enabled'  => $this->is_cache_enabled(),
			'buffer_started' => $this->buffer_started,
			'cache_dir'      => \wp_normalize_path( $this->cache_dir ),
			'cache_file'     => $this->debug_trace['cache_file'] ?? '',
			'skip_reason'    => $this->debug_trace['skip_reason'] ?? '',
			'save_result'    => $this->debug_trace['save_result'] ?? '',
			'last_hook'      => $this->debug_trace['last_hook'] ?? '',
		);

		\fastlayer_debug_log( 'WP FastLayer: enqueue_frontend_debug_script registering browser console debug.' );

		// Every trace value above is populated by maybe_serve_cache() on
		// template_redirect, which runs before wp_enqueue_scripts, so the payload
		// is identical to the previous wp_footer output.
		$lines = 'console.group("WP FastLayer Debug");';
		foreach ( $script_data as $key => $value ) {
			$lines .= 'console.log(' . \wp_json_encode( $key . ': ' ) . ', ' . \wp_json_encode( $value ) . ');';
		}
		$lines .= 'console.groupEnd();';

		\wp_register_script( 'fastlayer-cache-debug', false, array(), FASTLAYER_VERSION, array( 'in_footer' => true ) );
		\wp_enqueue_script( 'fastlayer-cache-debug' );
		\wp_add_inline_script( 'fastlayer-cache-debug', $lines );
	}

	private function is_safe_path( $path ) {
		$directory = is_dir( $path ) ? $path : dirname( $path );
		$realpath  = realpath( $directory );
		if ( false === $realpath ) {
			return false;
		}

		$cache_realpath = realpath( $this->cache_dir );
		if ( false === $cache_realpath ) {
			return false;
		}

		// The trailing separator is what stops a sibling directory such as
		// wp-content/cache/wp-fastlayer-x/ from matching a plain prefix test.
		return $this->path_is_inside( $realpath, $cache_realpath );
	}

	/**
	 * Whether a resolved path is the base directory itself or inside it.
	 *
	 * @param string $realpath  Resolved candidate path.
	 * @param string $base      Resolved base directory.
	 * @return bool
	 */
	private function path_is_inside( $realpath, $base ) {
		$base = rtrim( $base, '/\\' );
		if ( '' === $base ) {
			return false;
		}

		if ( $realpath === $base ) {
			return true;
		}

		return 0 === strpos( $realpath, $base . DIRECTORY_SEPARATOR )
			|| 0 === strpos( $realpath, $base . '/' );
	}

	/**
	 * Handles post status transitions (publish, unpublish, trash, private).
	 *
	 * Draft-to-draft edits do not touch the front-end cache. Any transition
	 * involving 'publish' (entering, staying in, or leaving 'publish') queues a
	 * smart partial purge of the post and its archives.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       Post object.
	 * @return void
	 */
	public function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}

		if ( in_array( $post->post_type, array( 'nav_menu_item', 'custom_css' ), true ) ) {
			$this->queue_full_purge();
			return;
		}

		if ( in_array( $post->post_type, array( 'revision', 'customize_changeset', 'oembed_cache' ), true ) ) {
			return;
		}

		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}

		$this->queue_post_for_purge( $post->ID, true );
	}

	public function clear_cache_on_post_update( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			$post = get_post( $post_id );
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( in_array( $post->post_type, array( 'nav_menu_item', 'custom_css' ), true ) ) {
			$this->queue_full_purge();
			return;
		}

		// Fire D2 action: before clean post.
		\do_action( 'fastlayer_before_clean_post', $post_id );

		$purged_urls = array();
		if ( $this->is_cacheable_post( $post ) ) {
			$purged_urls = $this->get_urls_for_post_purge( $post );
			$this->queue_post_for_purge( $post->ID, false, $purged_urls );
		}

		// Fire D2 action: after clean post.
		\do_action( 'fastlayer_after_clean_post', $post_id, $purged_urls );
	}

	public function clear_cache_on_post_delete( $post_id ) {
		$this->queue_post_for_purge( $post_id, true );
	}

	public function clear_cache_on_comment( $comment_id ) {
		$comment = get_comment( $comment_id );
		if ( $comment && ! empty( $comment->comment_post_ID ) ) {
			$this->queue_post_for_purge( $comment->comment_post_ID, false );
			return;
		}

		$this->queue_full_purge();
	}

	/**
	 * Purges the parent post when a comment is approved, unapproved, trashed or spammed.
	 *
	 * @param string      $new_status New comment status.
	 * @param string      $old_status Previous comment status.
	 * @param \WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_transition_comment_status( $new_status, $old_status, $comment ) {
		if ( $new_status === $old_status ) {
			return;
		}

		if ( is_object( $comment ) && ! empty( $comment->comment_post_ID ) ) {
			$this->queue_post_for_purge( (int) $comment->comment_post_ID, false );
		}
	}

	/**
	 * Purges affected product, shop and category URLs on WooCommerce stock/product updates.
	 *
	 * @param mixed $product WC_Product instance or product ID.
	 * @return void
	 */
	public function on_woocommerce_product_change( $product ) {
		$product_id = 0;
		if ( is_numeric( $product ) ) {
			$product_id = (int) $product;
		} elseif ( is_object( $product ) ) {
			if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) && method_exists( $product, 'get_parent_id' ) ) {
				$product_id = (int) $product->get_parent_id();
			} elseif ( method_exists( $product, 'get_id' ) ) {
				$product_id = (int) $product->get_id();
			}
		}

		if ( $product_id > 0 ) {
			$this->queue_post_for_purge( $product_id, true );
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			$shop_id = (int) \wc_get_page_id( 'shop' );
			if ( $shop_id > 0 ) {
				$shop_url = get_permalink( $shop_id );
				if ( is_string( $shop_url ) && '' !== $shop_url ) {
					$this->queue_url_for_purge( $shop_url );
					foreach ( $this->get_paginated_urls( $shop_url ) as $paged_url ) {
						$this->queue_url_for_purge( $paged_url );
					}
				}
			}
		}
	}

	/**
	 * Purges cached pages when Elementor saves a document or global template/kit.
	 *
	 * @param int $post_id Saved Elementor document post ID.
	 * @return void
	 */
	public function on_elementor_after_save( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}

		$post_type = get_post_type( $post_id );
		if ( 'elementor_library' === $post_type ) {
			// Global Header, Footer, Kit, or Theme Builder template affects the whole site.
			$this->queue_full_purge();
			return;
		}

		$this->queue_post_for_purge( $post_id, true );
	}

	/**
	 * Queues a full cache purge when Elementor regenerates its CSS & data cache.
	 *
	 * @return void
	 */
	public function on_elementor_clear_cache() {
		$this->queue_full_purge();
	}

	/**
	 * Purges a page when Beaver Builder, Brizy, or another visual builder saves a layout.
	 *
	 * @param mixed $post_or_id Saved post ID or WP_Post object.
	 * @return void
	 */
	public function on_builder_post_saved( $post_or_id ) {
		$post_id = 0;
		if ( is_numeric( $post_or_id ) ) {
			$post_id = (int) $post_or_id;
		} elseif ( is_object( $post_or_id ) && isset( $post_or_id->ID ) ) {
			$post_id = (int) $post_or_id->ID;
		}

		if ( $post_id > 0 ) {
			$this->queue_post_for_purge( $post_id, true );
		} else {
			$this->queue_full_purge();
		}
	}

	private function is_cacheable_post( $post ) {
		if ( ! $post instanceof \WP_Post ) {
			$post = get_post( $post );
		}

		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}

		return ! in_array( $post->post_type, array( 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache' ), true );
	}

	/**
	 * Builds paginated URL variants (/page/2/ .. /page/N/) for an archive or index URL.
	 *
	 * @param string $base_url Base archive URL.
	 * @return array<int,string>
	 */
	private function get_paginated_urls( $base_url ) {
		$base_url = trim( (string) $base_url );
		if ( '' === $base_url || false !== strpos( $base_url, '?' ) ) {
			return array();
		}

		$urls    = array();
		$trimmed = \trailingslashit( $base_url );
		for ( $page = 2; $page <= self::PURGE_PAGINATION_DEPTH; $page++ ) {
			$urls[] = $trimmed . 'page/' . $page . '/';
		}

		return $urls;
	}

	/**
	 * Computes the full set of URLs affected by a change to a post.
	 *
	 * Includes: post permalink, home page (+ pages 2-3), posts page (+ pages 2-3),
	 * post type archive (+ pages 2-3), every public taxonomy term archive assigned
	 * to the post (+ pages 2-3), and the author archive (+ pages 2-3).
	 *
	 * @param \WP_Post|int $post              Post object or ID.
	 * @param bool         $allow_non_publish Whether trashed/unpublished posts are eligible.
	 * @return array<int,string>
	 */
	private function get_urls_for_post_purge( $post, $allow_non_publish = false ) {
		if ( ! $post instanceof \WP_Post ) {
			$post = get_post( $post );
		}

		if ( ! $post instanceof \WP_Post ) {
			return array();
		}

		if ( in_array( $post->post_type, array( 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache' ), true ) ) {
			return array();
		}

		if ( ! $allow_non_publish && 'publish' !== $post->post_status ) {
			return array();
		}

		$urls = array();

		$permalink = get_permalink( $post );
		if ( is_string( $permalink ) && '' !== $permalink ) {
			$urls[] = $permalink;
		}

		$home_url = home_url( '/' );
		if ( is_string( $home_url ) && '' !== $home_url ) {
			$urls[] = $home_url;
			$urls   = array_merge( $urls, $this->get_paginated_urls( $home_url ) );
		}

		$posts_page_id = (int) \get_option( 'page_for_posts', 0 );
		if ( $posts_page_id > 0 ) {
			$posts_page_url = get_permalink( $posts_page_id );
			if ( is_string( $posts_page_url ) && '' !== $posts_page_url ) {
				$urls[] = $posts_page_url;
				$urls   = array_merge( $urls, $this->get_paginated_urls( $posts_page_url ) );
			}
		}

		if ( function_exists( 'get_post_type_archive_link' ) ) {
			$archive_url = get_post_type_archive_link( $post->post_type );
			if ( is_string( $archive_url ) && '' !== $archive_url ) {
				$urls[] = $archive_url;
				$urls   = array_merge( $urls, $this->get_paginated_urls( $archive_url ) );
			}
		}

		if ( function_exists( 'get_object_taxonomies' ) && function_exists( 'wp_get_post_terms' ) && function_exists( 'get_term_link' ) ) {
			$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );
			if ( is_array( $taxonomies ) ) {
				foreach ( $taxonomies as $tax_name => $tax_obj ) {
					if ( is_object( $tax_obj ) && empty( $tax_obj->public ) && empty( $tax_obj->publicly_queryable ) ) {
						continue;
					}
					$terms = wp_get_post_terms( $post->ID, $tax_name );
					if ( is_array( $terms ) && ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$term_link = get_term_link( $term );
							if ( is_string( $term_link ) && '' !== $term_link && ! is_wp_error( $term_link ) ) {
								$urls[] = $term_link;
								$urls   = array_merge( $urls, $this->get_paginated_urls( $term_link ) );
							}
						}
					}
				}
			}
		}

		if ( ! empty( $post->post_author ) && function_exists( 'get_author_posts_url' ) ) {
			$author_url = get_author_posts_url( (int) $post->post_author );
			if ( is_string( $author_url ) && '' !== $author_url ) {
				$urls[] = $author_url;
				$urls   = array_merge( $urls, $this->get_paginated_urls( $author_url ) );
			}
		}

		/**
		 * Filters the list of URLs queued for partial purge when a post changes.
		 *
		 * @param array<int,string> $urls Candidate URLs to purge.
		 * @param \WP_Post          $post Post object.
		 */
		$urls = \apply_filters( 'fastlayer_post_purge_urls', $urls, $post );

		$deduped = array();
		if ( is_array( $urls ) ) {
			foreach ( $urls as $candidate ) {
				if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
					$deduped[ trim( $candidate ) ] = true;
				}
			}
		}

		return array_keys( $deduped );
	}

	/**
	 * Adds the configured always-purge URLs to a post-change purge.
	 *
	 * Runs on `fastlayer_post_purge_urls`, after the post's own permalink,
	 * archives and taxonomy URLs have been collected. Literal entries are queued
	 * as-is; wildcard entries are expanded against those candidates plus a
	 * bounded catalogue of known site URLs, because cache files are named by
	 * hash and cannot be reverse-matched to a pattern.
	 *
	 * @param array<int,string> $urls Candidate URLs to purge.
	 * @param \WP_Post|null     $post Post that triggered the purge.
	 * @return array<int,string>
	 */
	public function add_always_purge_urls( $urls, $post = null ) {
		if ( ! is_array( $urls ) ) {
			$urls = array();
		}

		$configured = $this->get_option_lines( 'always_purge_urls' );
		if ( empty( $configured ) ) {
			return $urls;
		}

		$candidates = $urls;
		if ( $post instanceof \WP_Post ) {
			$permalink = \get_permalink( $post );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$candidates[] = $permalink;
			}
		}

		$extra         = array();
		$has_wildcards = false;
		foreach ( $configured as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( false !== strpos( $line, '*' ) || false !== strpos( $line, '(.*)' ) ) {
				$has_wildcards = true;
				continue;
			}

			$extra[] = $line;
		}

		if ( $has_wildcards ) {
			$candidates = array_merge( $candidates, $this->get_default_urls() );
			foreach ( $configured as $line ) {
				$line = trim( $line );
				if ( '' === $line || ( false === strpos( $line, '*' ) && false === strpos( $line, '(.*)' ) ) ) {
					continue;
				}
				$extra = array_merge( $extra, $this->expand_purge_pattern( $line, $candidates ) );
			}
		}

		return array_merge( $urls, $extra );
	}

	/**
	 * Fires before a domain is cleaned. Allows plugins/themes to modify the
	 * domain cleaning behavior.
	 *
	 * @param string $domain Domain being cleaned.
	 * @return string Possibly modified domain.
	 */
	public function do_before_clean_domain( $domain ) {
		$output = $this->do_action_deprecated( 'fastlayer_before_clean_domain', $domain );
		if ( is_string( $output ) ) {
			return $output;
		}
		return $domain;
	}

	/**
	 * Fires after a domain has been cleaned.
	 *
	 * @param string $domain Cleaned domain.
	 * @return string Cleaned domain.
	 */
	/**
	 * Expands one wildcard always-purge pattern against a list of candidate URLs.
	 *
	 * @param string            $pattern    Wildcard pattern.
	 * @param array<int,string> $candidates Candidate URLs.
	 * @return array<int,string>
	 */
	private function expand_purge_pattern( $pattern, $candidates ) {
		$matched = array();
		foreach ( $candidates as $candidate ) {
			if ( ! is_string( $candidate ) || '' === $candidate ) {
				continue;
			}
			if ( $this->is_excluded_by_patterns( $candidate, array( $pattern ) ) ) {
				$matched[] = $candidate;
			}
		}
		return $matched;
	}

	/**
	 * Queues all URLs affected by a post change into the request-level aggregator.
	 *
	 * @param int  $post_id           Post ID.
	 * @param bool $allow_non_publish Whether trashed/deleted posts are included.
	 * @param array|null $urls              Precomputed URLs to queue.
	 * @return void
	 */
	private function queue_post_for_purge( $post_id, $allow_non_publish = false, $urls = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || $this->pending_full_purge ) {
			return;
		}

		if ( isset( $this->processed_post_ids[ $post_id ] ) ) {
			return;
		}
		$this->processed_post_ids[ $post_id ] = true;

		if ( ! is_array( $urls ) ) {
			$urls = $this->get_urls_for_post_purge( $post_id, $allow_non_publish );
		}
		foreach ( $urls as $url ) {
			$this->queue_url_for_purge( $url );
		}
	}

	/**
	 * Adds one URL to the request-level purge set; collapses to full purge above the cap.
	 *
	 * @param string $url URL to purge at shutdown.
	 * @return void
	 */
	public function queue_url_for_purge( $url ) {
		if ( $this->pending_full_purge || ! is_string( $url ) ) {
			return;
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return;
		}

		$this->pending_purge_urls[ $url ] = true;

		if ( count( $this->pending_purge_urls ) > self::PURGE_AGGREGATOR_MAX_URLS ) {
			$this->queue_full_purge();
		}
	}

	/**
	 * Marks the current request for a single full-site cache purge at shutdown.
	 *
	 * @return void
	 */
	public function queue_full_purge() {
		$this->pending_full_purge = true;
		$this->pending_purge_urls = array();
	}

	/**
	 * Executes all aggregated purges once at shutdown (or when invoked explicitly).
	 *
	 * @return string One of: 'noop', 'partial', 'full'.
	 */
	public function flush_pending_purges() {
		if ( $this->pending_full_purge ) {
			$this->pending_full_purge = false;
			$this->pending_purge_urls = array();
			$this->processed_post_ids = array();
			$this->clear_all_cache();
			return 'full';
		}

		if ( empty( $this->pending_purge_urls ) ) {
			return 'noop';
		}

		$urls                     = array_keys( $this->pending_purge_urls );
		$this->pending_purge_urls = array();
		$this->processed_post_ids = array();

		foreach ( $urls as $url ) {
			$this->clear_cache_by_url( $url );
		}

		if ( $this->is_preload_enabled() ) {
			$this->preload_urls( $urls, 'partial_purge' );
		}

		return 'partial';
	}

	private function clear_cache_by_post( $post_id ) {
		$this->purge_logged_in_cache_directory( $this->get_logged_in_cache_root() );
		$urls = $this->get_urls_for_post_purge( $post_id, true );
		foreach ( $urls as $url ) {
			$this->clear_cache_by_url( $url );
		}
	}

	/**
	 * Deletes every file inside a directory, keeping the directory itself.
	 *
	 * Shared by the admin cache-clear screen and the WP-CLI commands so both
	 * paths delete exactly the same set of files.
	 *
	 * @param string $directory Absolute directory path.
	 * @return array{files_deleted:int,bytes_deleted:int}
	 */
	public static function delete_directory_tree( $directory ) {
		$stats = array(
			'files_deleted' => 0,
			'bytes_deleted' => 0,
		);

		if ( ! is_dir( $directory ) ) {
			return $stats;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $item ) {
			if ( $item->isFile() ) {
				$stats['bytes_deleted'] += (int) $item->getSize();
				++$stats['files_deleted'];
				wp_delete_file( $item->getPathname() );
				continue;
			}

			if ( $item->isDir() ) {
				Bootstrap::delete_empty_directory( $item->getPathname() );
			}
		}

		return $stats;
	}

	public function clear_all_cache( $schedule_preload = true ) {
		$this->purge_logged_in_cache_directory( $this->get_logged_in_cache_root() );
		if ( class_exists( 'FastLayer\\Bootstrap' ) ) {
			Bootstrap::flush_all_minified_assets();
		}

		// Fire D2 action: before clean domain.
		$home = trailingslashit( home_url( '/' ) );
		\do_action( 'fastlayer_before_clean_domain', $home );

		if ( ! is_dir( $this->cache_dir ) ) {
			$this->purge_third_party_host_caches();
			delete_transient( 'fastlayer_auto_critical_css' );
			if ( $schedule_preload && $this->is_cache_enabled() && $this->is_preload_enabled() ) {
				$this->release_preload_lock();
				$this->release_preload_batch_lock();
				$this->preload_cache( 'clear_all_cache' );
			}
			return;
		}

		$files = $this->get_cache_files();
		foreach ( $files as $file ) {
			if ( $this->is_safe_to_delete( $file ) ) {
				wp_delete_file( $file );
			}
		}

		$this->purge_third_party_host_caches();
		if ( class_exists( 'FastLayer\\Optimizer' ) ) {
			foreach ( Optimizer::get_critical_css_transient_keys() as $ccss_key ) {
				delete_transient( $ccss_key );
			}
		} else {
			delete_transient( 'fastlayer_auto_critical_css' );
		}

		// Fire D2 action: after clean domain.
		\do_action( 'fastlayer_after_clean_domain', trailingslashit( home_url( '/' ) ) );

		if ( $schedule_preload && $this->is_cache_enabled() && $this->is_preload_enabled() ) {
			$this->release_preload_lock();
			$this->release_preload_batch_lock();
			$this->preload_cache( 'clear_all_cache' );
		}
	}

	private function get_cache_files() {
		$files = array();
		if ( is_dir( $this->cache_dir ) ) {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $this->cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				// Only cached pages (.html and .html.gz) are purgeable. config.json,
				// sites.json, sites/*.json, .htaccess and index.php must survive a
				// clear: the drop-in depends on them and rewriting config after a
				// purge is not guaranteed on every code path.
				if ( ! in_array( strtolower( $file->getExtension() ), self::CACHE_FILE_EXTENSIONS, true ) ) {
					continue;
				}

				$files[] = $file->getPathname();
			}
		}
		return $files;
	}

	private function is_safe_to_delete( $file ) {
		$realpath = realpath( $file );
		if ( false === $realpath ) {
			return false;
		}

		$cache_realpath = realpath( $this->cache_dir );
		if ( false === $cache_realpath ) {
			return false;
		}

		return $this->path_is_inside( $realpath, $cache_realpath );
	}

	public function clear_cache_by_url( $url ) {
		$this->purge_logged_in_cache_directory( $this->get_logged_in_cache_root() );
		// Fire D2 action: before clean URL.
		\do_action( 'fastlayer_before_clean_url', $url );

		$cache_dir = \trailingslashit( \wp_normalize_path( $this->cache_dir ) );
		foreach ( $this->get_accept_cache_variants() as $variant ) {
			foreach ( array( 'desktop', 'mobile' ) as $device ) {
				$cache_key = $this->generate_cache_key( $url, $variant, $device );
				foreach ( array( '.html', '.html.gz' ) as $suffix ) {
					$cache_file = $cache_dir . $cache_key . $suffix;
					if ( file_exists( $cache_file ) ) {
						wp_delete_file( $cache_file );
					}
				}
			}
		}

		// Fire D2 action: after clean URL.
		\do_action( 'fastlayer_after_clean_url', $url );

		$this->purge_third_party_host_caches( $url );
	}

	/**
	 * Purges third-party host and reverse-proxy caches when FastLayer cache clears.
	 *
	 * Supports SiteGround CachePress (Nginx dynamic cache), LiteSpeed Cache,
	 * WP Engine Varnish/Memcached, Kinsta cache, and Cloudflare.
	 *
	 * @param string $url Optional specific URL to purge. If empty, purges all.
	 */
	public function purge_third_party_host_caches( $url = '' ) {
		// 1. SiteGround CachePress (SiteGround Nginx proxy cache).
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			if ( ! empty( $url ) ) {
				\sg_cachepress_purge_cache( $url );
			} else {
				\sg_cachepress_purge_cache();
			}
		}

		// 2. LiteSpeed Cache.
		if ( ! empty( $url ) ) {
			\do_action( 'litespeed_purge_url', $url );
		} else {
			\do_action( 'litespeed_purge_all' );
		}

		// 3. WP Engine.
		if ( class_exists( 'WpeCommon' ) ) {
			if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
				\WpeCommon::purge_memcached();
			}
			if ( method_exists( 'WpeCommon', 'clear_maxcdn_cache' ) ) {
				\WpeCommon::clear_maxcdn_cache();
			}
			if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				\WpeCommon::purge_varnish_cache();
			}
		}

		// 4. Kinsta Cache.
		global $kinsta_cache;
		if ( isset( $kinsta_cache ) && is_object( $kinsta_cache ) && isset( $kinsta_cache->kinsta_cache_purge ) ) {
			if ( ! empty( $url ) && method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_url' ) ) {
				$kinsta_cache->kinsta_cache_purge->purge_url( $url );
			} elseif ( method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) {
				$kinsta_cache->kinsta_cache_purge->purge_complete_caches();
			}
		}

		// 5. Cloudflare Plugin.
		\do_action( 'cloudflare_purge_cache' );

		// 6. Sucuri Cloudproxy / Sucuri Security plugin.
		\do_action( 'sucuri_clear_cache' );
		\do_action( 'sucuri_purge_all' );
		if ( class_exists( '\\SucuriScan' ) && method_exists( '\\SucuriScan', 'purgeCache' ) ) {
			\SucuriScan::purgeCache();
		}
		if ( class_exists( '\\SucuriScanAPI' ) && method_exists( '\\SucuriScanAPI', 'clearCache' ) ) {
			\SucuriScanAPI::clearCache();
		}
		if ( function_exists( 'sucuri_purge_cache' ) ) {
			sucuri_purge_cache();
		}

		// 7. Nginx Cache (Nginx Helper plugin by rtCamp).
		\do_action( 'rt_nginx_helper_purge_all' );

		// 8. Cache Enabler plugin.
		\do_action( 'ce_clear_cache' );

		// 9. Breeze cache plugin.
		\do_action( 'breeze_clear_all_cache' );

		// 10. SpinupWP.
		\do_action( 'spinupwp_purge_site' );

		// 11. Generic extensible action for custom hosts/proxies.
		\do_action( 'fastlayer_after_purge_cache', $url );
	}

	/**
	 * Starts a preload job.
	 *
	 * This used to walk the whole URL list with blocking HTTP requests inside
	 * the request that triggered it, which held a PHP worker for as long as the
	 * slowest page took and could starve the site of workers entirely. It now
	 * only records a job, hands it to WP-Cron and returns straight away, so the
	 * triggering request finishes immediately no matter how large the queue is.
	 *
	 * @param string $source Either 'manual' or 'scheduled', for reporting only.
	 * @return string One of: started, disabled, busy, error.
	 */
	public function preload_cache( $source = 'manual' ) {
		if ( ! $this->is_cache_enabled() || ! $this->is_preload_enabled() ) {
			return 'disabled';
		}
		if ( ! Preload_Queue::upgrade() ) {
			return 'error';
		}

		$state = $this->get_preload_state();
		if ( $this->is_preload_job_active( $state ) ) {
			return 'busy';
		}

		if ( ! $this->acquire_preload_batch_lock() ) {
			return 'busy';
		}
		if ( ! $this->acquire_preload_lock( $source ) ) {
			$this->release_preload_batch_lock();
			return 'busy';
		}
		if ( ! Preload_Queue::replace_pending( array(), true ) ) {
			$this->release_preload_lock();
			$this->release_preload_batch_lock();
			return 'error';
		}

		// The queue is deliberately not built here. Discovering it means
		// reading the sitemap documents over HTTP, and doing that inside the
		// request that started the job is exactly the stall this rewrite
		// removes. The queue is built by the first background batch instead, so
		// this request performs no network work and returns immediately.
		$this->save_preload_state(
			array(
				'status'      => 'queued',
				'queue_built' => false,
				'total'       => 0,
				'processed'   => 0,
				'succeeded'   => 0,
				'failed'      => 0,
				'errors'      => array(),
				'source'      => $source,
				'message'     => __( 'The preload job is queued and will run in the background.', 'fastlayer' ),
				'started_at'  => time(),
				'updated_at'  => time(),
				'finished_at' => 0,
			)
		);

		$this->schedule_preload_batch();
		$this->release_preload_batch_lock();

		// A job started from WP-Cron is already inside a background worker, so
		// the first batch runs here instead of waiting for the next spawn. A
		// job started from an admin request does not, so it stays queued: firing
		// a loopback request immediately would compete for the same limited
		// pool of PHP workers that the current request is holding.
		if ( \wp_doing_cron() ) {
			$this->process_preload_batch();
		}

		return 'started';
	}

	/**
	 * Queues a targeted set of purged URLs for background re-warming without
	 * re-crawling the entire sitemap.
	 *
	 * If a preload job is already active, the URLs are merged at the front of its
	 * queue (deduplicated and capped at PRELOAD_MAX_URLS). Otherwise a lightweight
	 * preload job is started with queue_built = true.
	 *
	 * @param array<int,string> $urls   URLs to warm.
	 * @param string            $source Job source label for diagnostics.
	 * @return string One of: started, merged, disabled, noop, busy.
	 */
	public function preload_urls( $urls, $source = 'partial_purge' ) {
		if ( ! $this->is_cache_enabled() || ! $this->is_preload_enabled() ) {
			return 'disabled';
		}

		if ( ! is_array( $urls ) || empty( $urls ) ) {
			return 'noop';
		}

		$warmable = array();
		$seen     = array();
		foreach ( $urls as $url ) {
			if ( ! is_string( $url ) ) {
				continue;
			}
			$url = \esc_url_raw( trim( $url ) );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			if ( ! $this->is_preloadable_url( $url ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$warmable[]   = $url;
			if ( count( $warmable ) >= self::PRELOAD_MAX_URLS ) {
				break;
			}
		}

		if ( empty( $warmable ) ) {
			return 'noop';
		}
		if ( ! Preload_Queue::upgrade() || ! $this->acquire_preload_batch_lock() ) {
			return 'busy';
		}

		try {
			return $this->enqueue_targeted_preload( $warmable, $source );
		} finally {
			$this->release_preload_batch_lock();
		}
	}

	/**
	 * Adds targeted URLs while holding the batch lock.
	 *
	 * @param string[] $warmable URLs to enqueue.
	 * @param string   $source   Job source.
	 * @return string Job status.
	 */
	private function enqueue_targeted_preload( $warmable, $source ) {
		$state = \get_option( $this->preload_state_option, array() );
		if ( $this->is_preload_job_active( $state ) ) {
			$existing_queue = Preload_Queue::pending();
			if ( null === $existing_queue ) {
				return 'busy';
			}
			$merged = array_values( array_unique( array_merge( $warmable, $existing_queue ) ) );
			if ( count( $merged ) > self::PRELOAD_MAX_URLS ) {
				$merged = array_slice( $merged, 0, self::PRELOAD_MAX_URLS );
			}
			if ( ! Preload_Queue::replace_pending( $merged ) ) {
				return 'busy';
			}
			$added_count         = max( 0, count( $merged ) - count( $existing_queue ) );
			$state['total']      = ( isset( $state['total'] ) ? (int) $state['total'] : 0 ) + $added_count;
			$state['updated_at'] = time();
			$this->save_preload_state( $state );
			$this->schedule_preload_batch();
			return 'merged';
		}

		if ( ! $this->acquire_preload_lock( $source ) ) {
			return 'busy';
		}
		if ( ! Preload_Queue::replace_pending( $warmable, true ) ) {
			$this->release_preload_lock();
			return 'busy';
		}

		$this->save_preload_state(
			array(
				'status'      => 'queued',
				'queue_built' => true,
				'total'       => count( $warmable ),
				'processed'   => 0,
				'succeeded'   => 0,
				'failed'      => 0,
				'errors'      => array(),
				'source'      => $source,
				'message'     => __( 'Targeted cache warming queued for recently updated pages.', 'fastlayer' ),
				'started_at'  => time(),
				'updated_at'  => time(),
				'finished_at' => 0,
			)
		);

		$this->schedule_preload_batch();

		return 'started';
	}

	/**
	 * Warms one bounded batch of the queued pages.
	 *
	 * The batch stops on whichever limit is reached first, the page count or the
	 * time budget, so a batch always returns control to WP-Cron promptly and no
	 * single page can monopolise a worker.
	 */
	public function process_preload_batch() {
		if ( ! Preload_Queue::upgrade() ) {
			$state = \get_option( $this->preload_state_option, array() );
			if ( is_array( $state ) && $this->is_preload_job_active( $state ) ) {
				$this->schedule_preload_batch();
			}
			return;
		}
		$state = \get_option( $this->preload_state_option, array() );

		if ( ! is_array( $state ) || ! $this->is_preload_job_active( $state ) ) {
			return;
		}

		if ( ! $this->acquire_preload_batch_lock() ) {
			$this->schedule_preload_batch();
			return;
		}

		// Another batch may have moved or finished the job between the read above and the lock.
		\wp_cache_delete( $this->preload_state_option, 'options' );
		$state = \get_option( $this->preload_state_option, array() );
		if ( ! is_array( $state ) || ! $this->is_preload_job_active( $state ) ) {
			$this->release_preload_batch_lock();
			return;
		}

		if ( ! $this->is_cache_enabled() || ! $this->is_preload_enabled() ) {
			$this->stop_preload_job( $state, __( 'Warming stopped because page caching or automatic warming was turned off.', 'fastlayer' ) );
			return;
		}

		// Fire D2 hook: preload started.
		\do_action( 'fastlayer_preload_started', $state['source'] ?? 'manual' );

		// Claimed by an earlier batch, so the timeout is counted from there.
		$this->refresh_preload_lock();

		// The whole job gets a wall clock budget of its own, on top of the per
		// batch one. A batch budget bounds a single batch, but a long queue
		// chained across many batches would otherwise keep warming all day.
		//
		// This is checked before any warming, not after, so a job that has
		// already run its course stops without taking one more page off the
		// queue. What is left stays recorded and the next run picks it up.
		$job_started = isset( $state['started_at'] ) ? (int) $state['started_at'] : 0;

		if ( $job_started > 0 && ( time() - $job_started ) >= self::PRELOAD_JOB_TIME_BUDGET ) {
			$this->stop_preload_job( $state );
			return;
		}

		$errors = isset( $state['errors'] ) && is_array( $state['errors'] ) ? $state['errors'] : array();

		// The queue is built on the first batch, in the background, because
		// reading the sitemap documents is remote work. Discovery gets its own
		// budget instead of sharing the warming one: it is usually the slowest
		// part of a batch, and charging it to the same deadline would let it
		// consume the whole budget and leave the batch with nothing warmed.
		if ( empty( $state['queue_built'] ) ) {
			$pending = Preload_Queue::pending();
			if ( null === $pending ) {
				$this->release_preload_batch_lock();
				$this->schedule_preload_batch();
				return;
			}
			$queue = array_values( array_unique( array_merge( $pending, $this->build_preload_queue() ) ) );
			$queue = array_slice( $queue, 0, self::PRELOAD_MAX_URLS );

			// Discovery is slow enough for a cache clear to start a new job meanwhile.
			if ( ! $this->owns_preload_batch_lock() ) {
				return;
			}

			if ( empty( $queue ) ) {
				$this->release_preload_batch_lock();
				$this->save_preload_state(
					array_merge(
						$state,
						array(
							'status'      => 'failed',
							'queue_built' => true,
							'total'       => 0,
							'processed'   => 0,
							'succeeded'   => 0,
							'failed'      => 0,
							'message'     => __( 'No warmable pages were found, so the preload job stopped without doing anything.', 'fastlayer' ),
							'updated_at'  => time(),
							'finished_at' => time(),
						)
					)
				);
				$this->release_preload_lock();
				return;
			}

			if ( ! Preload_Queue::replace_pending( $queue ) ) {
				$this->release_preload_batch_lock();
				$this->schedule_preload_batch();
				return;
			}
			$state['total']       = count( $queue );
			$state['queue_built'] = true;
			$this->save_preload_state( $state );
		}

		$batch_size = $this->get_preload_batch_size();
		$queue      = Preload_Queue::pending( $batch_size + 1 );
		if ( null === $queue ) {
			$this->release_preload_batch_lock();
			$this->schedule_preload_batch();
			return;
		}
		$deadline = microtime( true ) + self::PRELOAD_BATCH_TIME_BUDGET;

		// The counters carried in from earlier batches are the authoritative
		// record of what has actually finished. The batch adds to them only
		// after a URL has returned, and the reported progress is derived from
		// them at the end, so "processed" can never claim work that is still in
		// flight and can never drift away from succeeded plus failed.
		$succeeded_total = isset( $state['succeeded'] ) ? (int) $state['succeeded'] : 0;
		$failed_total    = isset( $state['failed'] ) ? (int) $state['failed'] : 0;

		// Counts every attempt, not just the successful ones, so the batch bound
		// cannot be side stepped by a run of failing URLs.
		$attempted_this_batch = 0;
		$yield_reason         = '';

		while ( ! empty( $queue ) && $attempted_this_batch < $batch_size ) {
			$remaining = $deadline - microtime( true );

			if ( $this->is_memory_budget_exceeded() ) {
				$yield_reason = 'memory';
				break;
			}

			// A request is only started when there is still time left to wait for
			// it. Abandoning a page halfway through does not cancel the render
			// already running on the server, so a request that is cut off would
			// keep occupying a worker after this batch returned. On a small pool
			// those orphaned renders are what makes the rest of the site look
			// slow, so the page is left queued for a later batch.
			if ( $remaining < self::PRELOAD_URL_TIMEOUT ) {
				$yield_reason = 'budget';
				break;
			}

			// Another preload batch is still warming. This one adds nothing, so
			// it returns its worker immediately rather than competing.
			if ( $this->is_another_preload_batch_live() ) {
				$yield_reason = 'contended';
				break;
			}

			$url     = reset( $queue );
			$started = microtime( true );
			$result  = $this->preload_url( $url );
			$elapsed = microtime( true ) - $started;

			++$attempted_this_batch;
			if ( ! Preload_Queue::finish( $url, true === $result ) ) {
				break;
			}
			array_shift( $queue );

			// The URL has finished, so only now is it counted.
			if ( true === $result ) {
				++$succeeded_total;
			} else {
				++$failed_total;
				$errors = $this->record_preload_error( $errors, $url, $result );
			}

			$state['processed'] = $succeeded_total + $failed_total;

			// A slow warm means the pool was already contended. The batch gives
			// its worker back now and comes back later, rather than continuing
			// to compete with the visitors the slow response was caused by.
			//
			// This ends the batch only. It never ends the job: a page that is
			// slow or unresponsive must not be able to strand the pages queued
			// behind it, so the remaining queue is carried into the next batch.
			$slow_threshold = self::PRELOAD_URL_SLOW_SECONDS * ( $this->is_mobile_cache_enabled() ? 2 : 1 );
			if ( $elapsed >= $slow_threshold ) {
				$yield_reason = 'contended';
				break;
			}

			// Hand a worker back between warms so a request already queued
			// behind the previous one gets to run.
			if ( ! empty( $queue ) && $attempted_this_batch < $batch_size ) {
				\usleep( self::PRELOAD_URL_PAUSE_MICROSECONDS );
			}
		}

		// Clearing the cache drops this lock and starts a new job. Saving the old
		// job's state now would end the new one before it warmed anything.
		if ( ! $this->owns_preload_batch_lock() ) {
			return;
		}

		// The queue rows are the record: a batch the host killed part way has
		// marked its URLs there but never saved its counters.
		$counts = array_count_values( Preload_Queue::statuses() );
		if ( $counts ) {
			$succeeded_total = $counts['done'] ?? 0;
			$failed_total    = $counts['failed'] ?? 0;
			$state['total']  = array_sum( $counts );
		}

		// Derived, never accumulated separately, so processed always equals
		// completed plus failed and can never exceed the discovered total.
		$processed  = $succeeded_total + $failed_total;
		$total      = isset( $state['total'] ) ? (int) $state['total'] : 0;
		$total_done = $processed;

		if ( $total > 0 && $total_done > $total ) {
			$total_done = $total;
		}

		$state = array_merge(
			$state,
			array(
				'status'     => 'running',
				'errors'     => $errors,
				'processed'  => $total_done,
				'succeeded'  => $succeeded_total,
				'failed'     => $failed_total,
				'updated_at' => time(),
			)
		);

		if ( empty( $queue ) ) {
			// Fire D2 hook: preload completed.
			\do_action( 'fastlayer_preload_completed', $state['source'] ?? 'manual', $succeeded_total );
			$state = $this->finalize_preload_state( $state );
			$this->save_preload_state( $state );
			$this->release_preload_lock();
			$this->release_preload_batch_lock();
			return;
		}

		$state['message'] = ( 'contended' === $yield_reason )
			? sprintf(
				/* translators: 1: processed pages, 2: total pages. */
				__( 'Warmed %1$d of %2$d pages so far, then paused because the site is busy serving visitors. Continuing shortly.', 'fastlayer' ),
				$total_done,
				$total
			)
			: sprintf(
				/* translators: 1: processed pages, 2: total pages. */
				__( 'Warmed %1$d of %2$d pages so far. Continuing in the background.', 'fastlayer' ),
				$total_done,
				$total
			);

		$this->save_preload_state( $state );
		$this->release_preload_batch_lock();

		// A long job is made of several short batches, each scheduled on its own.
		// After a contended batch the next one waits, so preload does not walk
		// straight back into a pool that has just said it has no spare capacity.
		$this->schedule_preload_batch( 'contended' === $yield_reason ? self::PRELOAD_CONTENDED_DELAY : 10 );
	}

	public function manual_preload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		check_admin_referer( 'fastlayer_preload_nonce' );

		$status = $this->preload_cache( 'manual' );

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&preload=' . rawurlencode( $status ) ) );
		exit;
	}

	/**
	 * Reads the current job state for status reporting. Safe to call from any
	 * request, including one that only wants to display progress.
	 */
	public function get_preload_state() {
		$state = \get_option( $this->preload_state_option, array() );
		if ( ! is_array( $state ) || empty( $state ) ) {
			return array();
		}
		if ( ! isset( $state['queue'] ) && (int) \get_option( Preload_Queue::VERSION_OPTION ) === Preload_Queue::DB_VERSION ) {
			$state['queue'] = Preload_Queue::pending() ?? array();
		}
		return $state;
	}

	/**
	 * Returns the filtered number of URLs a batch may attempt.
	 *
	 * @return int
	 */
	private function get_preload_batch_size() {
		$size = \apply_filters( 'fastlayer_preload_batch_size', self::PRELOAD_BATCH_SIZE );
		return is_int( $size ) && $size >= 1 && $size <= 20 ? $size : self::PRELOAD_BATCH_SIZE;
	}

	private function is_preload_enabled() {
		$options = \get_option( 'fastlayer_options', array() );
		return isset( $options['enable_preload'] ) && '1' === (string) $options['enable_preload'];
	}

	private function save_preload_state( $state ) {
		unset( $state['queue'] );
		\update_option( $this->preload_state_option, $state, false );
	}

	/**
	 * A job counts as active while it still holds a live job lock. The lock is
	 * what prevents two jobs from running at once, so it, and not the recorded
	 * status alone, is the authority on whether work is in flight.
	 *
	 * @param array|null $state Optional preload state array.
	 * @return bool
	 */
	public function is_preload_job_active( $state = null ) {
		if ( ! is_array( $state ) ) {
			$state = $this->get_preload_state();
		}
		if ( empty( $state['status'] ) ) {
			return false;
		}

		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			return false;
		}

		if ( ! $this->is_preload_lock_live() ) {
			return false;
		}

		// If the job has not made any update within 2x the batch lock TTL and no
		// batch lock or scheduled cron event is live, treat it as abandoned so
		// users are not stuck unable to restart preload for 15 minutes.
		$updated_at = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
		if ( $updated_at > 0 && ( time() - $updated_at ) > ( self::PRELOAD_BATCH_LOCK_TTL * 2 ) && ! $this->is_another_preload_batch_live() && ! \wp_next_scheduled( $this->preload_batch_hook ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Transitions an abandoned queued/running preload state to stopped when its lock
	 * has expired or gone stale so admin UI polling can stop cleanly.
	 *
	 * @return array
	 */
	public function sync_stale_preload_state() {
		$state = $this->get_preload_state();
		if ( ! empty( $state['status'] ) && in_array( $state['status'], array( 'queued', 'running' ), true ) && ! $this->is_preload_job_active( $state ) ) {
			$processed            = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
			$total                = isset( $state['total'] ) ? (int) $state['total'] : 0;
			$state['status']      = 'stopped';
			$state['finished_at'] = time();
			$state['updated_at']  = time();
			if ( $total <= 0 ) {
				$state['message'] = __( 'Cache warming stopped before it started because WP-Cron did not run. Click Warm cache to try again.', 'fastlayer' );
			} else {
				$state['message'] = sprintf(
					/* translators: 1: processed URLs, 2: total URLs */
					__( 'Cache warming paused after %1$d of %2$d URLs because WP-Cron stopped. Click Warm cache to resume.', 'fastlayer' ),
					$processed,
					$total
				);
			}
			$this->save_preload_state( $state );
			$this->release_preload_batch_lock();
			$this->release_preload_lock();
		}

		return $state;
	}

	private function is_preload_lock_live() {
		$locked_at = (int) \get_option( $this->preload_lock_option, 0 );
		if ( $locked_at <= 0 ) {
			return false;
		}

		return ( time() - $locked_at ) < self::PRELOAD_LOCK_TTL;
	}

	/**
	 * Claims the single job slot. add_option() is used because it only succeeds
	 * when the row does not exist yet, which makes it an atomic claim even when
	 * two requests race each other.
	 */
	private function acquire_preload_lock( $source ) {
		$locked_at = (int) \get_option( $this->preload_lock_option, 0 );

		if ( $locked_at > 0 ) {
			$state = $this->get_preload_state();
			if ( ( time() - $locked_at ) < self::PRELOAD_LOCK_TTL && $this->is_preload_job_active( $state ) ) {
				return false;
			}

			// The previous job never finished or went stale, most likely because
			// the worker handling it stopped. Recover rather than staying blocked.
			\delete_option( $this->preload_lock_option );
		}

		if ( ! \add_option( $this->preload_lock_option, time(), '', false ) ) {
			return false;
		}

		$state = $this->get_preload_state();
		if ( ! empty( $state['status'] ) && in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			$state['status']      = 'failed';
			$state['message']     = __( 'A previous preload job stopped before it finished and was replaced by a new one.', 'fastlayer' );
			$state['finished_at'] = time();
			$state['updated_at']  = time();
			$this->save_preload_state( $state );
		}

		return true;
	}

	/**
	 * Extends the job lock while the job is still making progress.
	 *
	 * The lock has to expire on its own so a job whose process was killed does
	 * not block the site forever. But a healthy job made of many batches can
	 * outlive that TTL, and letting it lapse would let a second job start
	 * alongside the first. Each batch therefore pushes the expiry forward, so
	 * the lock only ever expires after a batch stops running.
	 */
	private function refresh_preload_lock() {
		\update_option( $this->preload_lock_option, time(), false );
	}

	private function release_preload_lock() {
		\delete_option( $this->preload_lock_option );
	}

	/**
	 * Claims the single batch slot. This is separate from the job lock so a
	 * second batch cannot start while another one is still warming pages.
	 */
	private function acquire_preload_batch_lock() {
		$locked_at = (int) \get_option( $this->preload_batch_lock_option, 0 );

		if ( $locked_at > 0 ) {
			if ( ( time() - $locked_at ) < self::PRELOAD_BATCH_LOCK_TTL ) {
				return false;
			}

			\delete_option( $this->preload_batch_lock_option );
		}

		if ( ! \add_option( $this->preload_batch_lock_option, time(), '', false ) ) {
			return false;
		}

		$this->preload_batch_lock_owned_at = (int) \get_option( $this->preload_batch_lock_option, 0 );

		return true;
	}

	/**
	 * Whether this process still holds the batch lock, read past the request's option cache.
	 *
	 * @return bool
	 */
	private function owns_preload_batch_lock() {
		\wp_cache_delete( $this->preload_batch_lock_option, 'options' );
		$locked_at = (int) \get_option( $this->preload_batch_lock_option, 0 );
		return $locked_at > 0 && $locked_at === $this->preload_batch_lock_owned_at;
	}

	private function release_preload_batch_lock() {
		\delete_option( $this->preload_batch_lock_option );
		$this->preload_batch_lock_owned_at = 0;
	}

	/**
	 * Queues the next batch. The existing schedule check keeps a single pending
	 * event on the cron array, so repeated triggers cannot pile up duplicates.
	 *
	 * @param int $delay Seconds to wait before the next batch runs.
	 */
	private function schedule_preload_batch( $delay = 10 ) {
		if ( \wp_next_scheduled( $this->preload_batch_hook ) ) {
			return;
		}

		\wp_schedule_single_event( time() + max( 1, (int) $delay ), $this->preload_batch_hook );
	}

	/**
	 * Asynchronous preload worker trigger (kept for backward compatibility).
	 *
	 * Background preloading is handled safely via WP-Cron and user-driven
	 * dashboard polling to prevent recursive PHP-FPM worker exhaustion and 504
	 * Gateway Timeouts on shared hosting environments.
	 *
	 * @return bool Always false to prevent unthrottled loopback deadlocks.
	 */
	public function spawn_async_preload_worker() {
		return false;
	}

	/**
	 * AJAX endpoint handler for autonomous preload batch worker.
	 */
	public function handle_async_preload_batch() {
		if ( ! isset( $_POST['nonce'] ) || ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['nonce'] ) ), 'fastlayer_preload_async' ) ) {
			\wp_die();
		}

		\wp_die();
	}

	/**
	 * Builds the bounded list of pages to warm.
	 *
	 * Core, Yoast and AIOSEO all publish a sitemap index that points at one or
	 * more child sitemaps holding the actual <url> entries. Reading only the
	 * index therefore finds no pages at all, which is why the previous
	 * implementation always fell back to a partial list of recent posts.
	 */
	private function build_preload_queue() {
		$sitemap_urls = $this->get_urls_from_sitemap();
		$default_urls = $this->get_default_urls();

		$combined = array_merge( $sitemap_urls, $default_urls );
		$urls     = $this->filter_preloadable_urls( $combined );

		if ( count( $urls ) > self::PRELOAD_MAX_URLS ) {
			$urls = array_slice( $urls, 0, self::PRELOAD_MAX_URLS );
		}

		return array_values( array_unique( $urls ) );
	}

	private function get_urls_from_sitemap() {
		$urls       = array();
		$visited    = array();
		$sitemaps   = 0;
		$candidates = array(
			\esc_url_raw( \home_url( '/sitemap.xml' ) ),
			\esc_url_raw( \home_url( '/wp-sitemap.xml' ) ),
		);

		// Reading the sitemap documents is remote work, so the crawl is bounded
		// by the same kind of budget as a warming batch. A site that serves a
		// slow or hanging sitemap must not be able to hold a worker for the
		// combined timeout of every child document.
		$deadline = microtime( true ) + self::PRELOAD_SITEMAP_TIME_BUDGET;

		while ( ! empty( $candidates ) && $sitemaps < self::PRELOAD_MAX_SITEMAPS ) {
			if ( count( $urls ) >= self::PRELOAD_MAX_URLS ) {
				break;
			}

			if ( microtime( true ) >= $deadline ) {
				break;
			}

			$sitemap_url = \esc_url_raw( array_shift( $candidates ) );

			if ( '' === $sitemap_url || isset( $visited[ $sitemap_url ] ) ) {
				continue;
			}

			if ( ! $this->is_trusted_site_url( $sitemap_url ) ) {
				continue;
			}

			$visited[ $sitemap_url ] = true;
			++$sitemaps;

			$body = $this->fetch_sitemap_body( $sitemap_url );
			if ( '' === $body ) {
				continue;
			}

			$parsed = $this->parse_sitemap_document( $body );
			if ( empty( $parsed ) ) {
				continue;
			}

			foreach ( $parsed['pages'] as $page_url ) {
				$urls[] = $page_url;
				if ( count( $urls ) >= self::PRELOAD_MAX_URLS ) {
					break 2;
				}
			}

			foreach ( $parsed['children'] as $child_url ) {
				if ( ! isset( $visited[ $child_url ] ) ) {
					$candidates[] = $child_url;
				}
			}
		}

		return $urls;
	}

	private function fetch_sitemap_body( $sitemap_url ) {
		$response = \wp_remote_get(
			$sitemap_url,
			array(
				'timeout'     => 10,
				'sslverify'   => true,
				'redirection' => 3,
				'user-agent'  => 'WP FastLayer Preloader',
				// Marks this as a preload discovery request so the cache drop-in
				// stores the XML response nowhere. Reading a sitemap must not leave
				// a cacheable file behind.
				'headers'     => array(
					'Accept'              => 'application/xml, text/xml;q=0.9, */*;q=0.1',
					'X-FastLayer-Preload' => 'discovery',
				),
			)
		);

		if ( \is_wp_error( $response ) ) {
			return '';
		}

		if ( 200 !== (int) \wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		return (string) \wp_remote_retrieve_body( $response );
	}

	/**
	 * Reads a sitemap document and returns its child sitemaps and its pages.
	 *
	 * Entries are read through children( $ns ) rather than through $xml->url so
	 * that the default sitemap namespace does not hide them, and the traversal
	 * only descends while the document is an index, so a urlset is never walked
	 * as if it contained more sitemaps.
	 */
	private function parse_sitemap_document( $body ) {
		$previous = libxml_use_internal_errors( true );
		// LIBXML_NONET stops external entity resolution while reading a file
		// that ultimately comes from a remote, plugin generated document.
		$xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( false === $xml ) {
			return array();
		}

		$namespaces = $xml->getNamespaces( true );
		$ns         = '';
		if ( isset( $namespaces[''] ) && is_string( $namespaces[''] ) ) {
			$ns = $namespaces[''];
		} elseif ( isset( $namespaces['sm'] ) && is_string( $namespaces['sm'] ) ) {
			$ns = $namespaces['sm'];
		}

		$children = '' === $ns ? $xml : $xml->children( $ns );

		$pages   = array();
		$sitemap = array();

		foreach ( $children as $entry ) {
			$entry_children = '' === $ns ? $entry : $entry->children( $ns );

			if ( ! isset( $entry_children->loc ) ) {
				continue;
			}

			$loc = \esc_url_raw( trim( (string) $entry_children->loc ) );
			if ( '' === $loc ) {
				continue;
			}

			if ( 'sitemap' === $entry->getName() ) {
				$sitemap[] = $loc;
				continue;
			}

			$pages[] = $loc;
		}

		return array(
			'pages'    => $pages,
			'children' => $sitemap,
		);
	}

	private function get_default_urls() {
		$urls = array( \trailingslashit( \home_url( '/' ) ) );

		$posts = \get_posts(
			array(
				'post_type'   => array( 'post', 'page' ),
				'post_status' => 'publish',
				'numberposts' => 100,
				'fields'      => 'ids',
			)
		);

		foreach ( $posts as $post_id ) {
			$permalink = \get_permalink( $post_id );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		$categories = \get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'number'     => 50,
			)
		);

		if ( ! \is_wp_error( $categories ) && ! empty( $categories ) ) {
			foreach ( $categories as $cat ) {
				$cat_url = \get_term_link( $cat );
				if ( ! \is_wp_error( $cat_url ) && $cat_url ) {
					$urls[] = $cat_url;
				}
			}
		}

		if ( \post_type_exists( 'product' ) ) {
			$products = \get_posts(
				array(
					'post_type'   => 'product',
					'post_status' => 'publish',
					'numberposts' => 50,
					'fields'      => 'ids',
				)
			);
			foreach ( $products as $prod_id ) {
				$permalink = \get_permalink( $prod_id );
				if ( $permalink ) {
					$urls[] = $permalink;
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Drops anything that is not a warmable page: untrusted hosts, non HTTP
	 * schemes, fragments, excluded paths, and URLs that point at a file such as
	 * an image, stylesheet or sitemap rather than at a page.
	 */
	private function filter_preloadable_urls( $urls ) {
		$filtered = array();

		foreach ( (array) $urls as $url ) {
			$url = \esc_url_raw( trim( (string) $url ) );

			if ( '' === $url ) {
				continue;
			}

			$url = strtok( $url, '#' );
			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}

			if ( ! $this->is_preloadable_url( $url ) ) {
				continue;
			}

			$filtered[] = $url;
		}

		return array_values( array_unique( $filtered ) );
	}

	private function is_preloadable_url( $url ) {
		if ( false === \filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		if ( ! $this->is_trusted_site_url( $url ) ) {
			return false;
		}

		$path = \wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return false;
		}

		if ( $this->is_preload_path_excluded( $url ) ) {
			return false;
		}

		$extension = strtolower( (string) \pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( '' !== $extension && in_array( $extension, $this->get_non_preloadable_extensions(), true ) ) {
			return false;
		}

		// Mirrors should_skip_cache(): a URL the page cache will refuse to store
		// must not be queued for warming, otherwise the job reports success
		// while the cache stays empty.
		$query = \wp_parse_url( $url, PHP_URL_QUERY );
		if ( is_string( $query ) && '' !== $query && $this->has_unservable_query_args( '?' . $query ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Confirms a URL points at this site over HTTP(S). The old check only asked
	 * whether the URL started with the home URL text, which also accepted hosts
	 * such as the site name followed by an attacker controlled domain.
	 */
	private function is_trusted_site_url( $url ) {
		$host = \wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$scheme = \strtolower( (string) \wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$trusted = array();
		foreach ( array( \home_url( '/' ), \site_url( '/' ) ) as $candidate ) {
			$candidate_host = \wp_parse_url( $candidate, PHP_URL_HOST );
			if ( is_string( $candidate_host ) && '' !== $candidate_host ) {
				$trusted[] = \strtolower( $candidate_host );
			}
		}

		if ( empty( $trusted ) ) {
			return false;
		}

		return in_array( \strtolower( $host ), array_values( array_unique( $trusted ) ), true );
	}

	/**
	 * Checks a URL against the shared list of paths that are never preloaded.
	 *
	 * @param string $url URL to inspect.
	 * @return bool
	 */
	public function is_preload_path_excluded( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$path = \wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return false;
		}

		foreach ( $this->get_excluded_preload_paths() as $excluded ) {
			if ( self::is_excluded_route_path( $path, $excluded ) ) {
				return true;
			}
		}

		return false;
	}

	private function get_excluded_preload_paths() {
		$paths = array(
			'/wp-admin/',
			'/wp-login.php',
			'/wp-register.php',
			'/wp-json/',
			'/wp-cron.php',
			'/xmlrpc.php',
			'/cart/',
			'/checkout/',
			'/my-account/',
			'/feed/',
		);
		$paths = array_merge( $paths, self::get_woocommerce_page_paths() );

		$options = \get_option( 'fastlayer_options', array() );
		if ( ! isset( $options['enable_block_user_enumeration'] ) || '1' === (string) $options['enable_block_user_enumeration'] ) {
			$author_base = 'author';
			global $wp_rewrite;
			if ( ! empty( $wp_rewrite->author_base ) ) {
				$author_base = trim( (string) $wp_rewrite->author_base, '/' );
			}
			$paths[] = '/' . $author_base . '/';
		}

		return $paths;
	}

	/**
	 * Resolves the current WooCommerce cart, checkout and account URL paths.
	 *
	 * @return array<int,string>
	 */
	public static function get_woocommerce_page_paths() {
		if ( ! function_exists( '\wc_get_page_permalink' ) ) {
			return array();
		}

		$paths = array();
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$permalink = \wc_get_page_permalink( $page );
			if ( ! is_string( $permalink ) || '' === $permalink ) {
				continue;
			}

			$path = \wp_parse_url( $permalink, PHP_URL_PATH );
			if ( ! is_string( $path ) || '' === $path || '/' === $path ) {
				continue;
			}

			$paths[] = '/' . trim( $path, '/' ) . '/';
		}

		return array_values( array_unique( $paths ) );
	}

	/**
	 * Matches an excluded route and its nested endpoints without matching siblings.
	 *
	 * @param string $request_path   Request path without a query string.
	 * @param string $excluded_path  Excluded route.
	 * @return bool
	 */
	private static function is_excluded_route_path( $request_path, $excluded_path ) {
		$excluded_path = '/' . trim( $excluded_path, '/' );
		if ( '/' === $excluded_path ) {
			return false;
		}

		if ( 0 !== stripos( $request_path, $excluded_path ) ) {
			return false;
		}

		$next_character = substr( $request_path, strlen( $excluded_path ), 1 );
		return '' === $next_character || '/' === $next_character;
	}

	private function get_non_preloadable_extensions() {
		return array(
			'xml',
			'xsl',
			'rss',
			'atom',
			'css',
			'js',
			'mjs',
			'map',
			'json',
			'jpg',
			'jpeg',
			'png',
			'gif',
			'webp',
			'avif',
			'svg',
			'ico',
			'bmp',
			'tiff',
			'pdf',
			'doc',
			'docx',
			'xls',
			'xlsx',
			'ppt',
			'pptx',
			'csv',
			'txt',
			'zip',
			'gz',
			'tar',
			'rar',
			'7z',
			'mp3',
			'mp4',
			'm4a',
			'm4v',
			'avi',
			'mov',
			'wav',
			'webm',
			'ogg',
			'woff',
			'woff2',
			'ttf',
			'otf',
			'eot',
		);
	}

	/**
	 * Requests one page and reports whether it was actually warmed.
	 *
	 * The cache drop-in stores whatever a URL returns, so a page that answers
	 * with something other than HTML, such as a sitemap, would leave a file that
	 * later requests could be served. Such a response is rejected here and the
	 * file it produced is removed.
	 *
	 * @return true|string True on success, otherwise a failure reason.
	 */
	private function preload_url( $url ) {
		$url = \esc_url_raw( $url );

		if ( ! $this->is_preloadable_url( $url ) ) {
			return 'not_warmable';
		}

		$mobile_enabled = $this->is_mobile_cache_enabled();
		$desktop_warm   = $this->is_url_cached( $url, 'desktop' );
		$mobile_warm    = ! $mobile_enabled || $this->is_url_cached( $url, 'mobile' );

		// Fast-path: If every active device variant already exists on disk, it is warm.
		if ( $desktop_warm && $mobile_warm ) {
			return true;
		}

		if ( ! $desktop_warm ) {
			$desktop_result = $this->fetch_preload_variant( $url, 'WP FastLayer Preloader' );
			if ( true !== $desktop_result ) {
				return $desktop_result;
			}
		}

		if ( $mobile_enabled && ! $mobile_warm ) {
			$mobile_result = $this->fetch_preload_variant( $url, self::PRELOAD_MOBILE_USER_AGENT );
			if ( true !== $mobile_result ) {
				return $mobile_result;
			}
		}

		return true;
	}

	/**
	 * Performs one bounded HTTP GET to warm a single device variant of a URL.
	 *
	 * @param string $url        URL to warm.
	 * @param string $user_agent User-Agent string (desktop or mobile).
	 * @return true|string True on success, otherwise a failure reason.
	 */
	private function fetch_preload_variant( $url, $user_agent ) {
		$response = \wp_remote_get(
			$url,
			array(
				'timeout'         => self::PRELOAD_URL_TIMEOUT,
				'connect_timeout' => self::PRELOAD_URL_CONNECT_TIMEOUT,
				'sslverify'       => \apply_filters( 'fastlayer_preload_sslverify', ! function_exists( 'wp_get_environment_type' ) || 'local' !== \wp_get_environment_type() ),
				'redirection'     => 3,
				'user-agent'      => $user_agent,
				// Warming must be counted by the page cache exactly like a visitor
				// request would be, so this request is deliberately NOT marked as
				// preload discovery. The marker is reserved for the sitemap reads,
				// which must leave nothing behind in the cache.
				'headers'         => array( 'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8' ),
			)
		);

		if ( \is_wp_error( $response ) ) {
			return $response->get_error_message();
		}

		$code = (int) \wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code > 299 ) {
			return 'http_' . $code;
		}

		if ( ! $this->is_html_response( $response ) ) {
			$this->clear_cache_by_url( $url );
			return 'not_html';
		}

		$variant = ( self::PRELOAD_MOBILE_USER_AGENT === $user_agent ) ? 'mobile' : 'desktop';
		if ( ! $this->is_url_cached( $url, $variant ) ) {
			$cache_control = strtolower( (string) \wp_remote_retrieve_header( $response, 'cache-control' ) );
			$set_cookie    = \wp_remote_retrieve_header( $response, 'set-cookie' );
			$cookie_text   = is_array( $set_cookie ) ? strtolower( implode( '; ', $set_cookie ) ) : strtolower( (string) $set_cookie );

			if ( false !== strpos( $cookie_text, 'phpsessid=' ) ) {
				return 'cache_blocked_php_session';
			}
			if ( false !== strpos( $cache_control, 'no-store' ) || false !== strpos( $cache_control, 'private' ) ) {
				return 'cache_blocked_no_store';
			}

			return 'not_cached';
		}

		return true;
	}

	/**
	 * Decides whether a warmed response is really an HTML page.
	 *
	 * The URL list is built from the sitemap, so a queued entry is normally a
	 * page, but a redirect, a plugin or a theme can still answer with XML, JSON
	 * or a binary asset. Those must never be reported as warmed, because a
	 * successful-looking result would hide a wrong cache file being created.
	 *
	 * The header is authoritative when the server sends one. A missing
	 * Content-Type is not treated as success on its own: some servers omit it
	 * entirely, so the body is sniffed instead and the URL only counts as warmed
	 * when it really does look like a document.
	 */
	private function is_html_response( $response ) {
		$content_type = (string) \wp_remote_retrieve_header( $response, 'content-type' );

		if ( '' !== $content_type ) {
			return false !== stripos( $content_type, 'text/html' ) || false !== stripos( $content_type, 'application/xhtml+xml' );
		}

		$body = (string) \wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return false;
		}

		$head = strtolower( substr( ltrim( $body ), 0, 512 ) );

		return 0 === strpos( $head, '<!doctype html' ) || false !== strpos( $head, '<html' );
	}

	private function record_preload_error( $errors, $url, $reason ) {
		$errors[] = array(
			'url'    => (string) $url,
			'reason' => is_string( $reason ) && '' !== $reason ? $reason : 'unknown',
		);

		if ( count( $errors ) > self::PRELOAD_MAX_RECORDED_ERRORS ) {
			$errors = array_slice( $errors, -self::PRELOAD_MAX_RECORDED_ERRORS );
		}

		return $errors;
	}

	/**
	 * Ends a job that has run as long as it is allowed to.
	 *
	 * The job stops rather than pausing, and the pages that are left stay in the
	 * queue so a later run can finish them. Nothing is rescheduled and both
	 * locks are released, so a stopped job never blocks a new one and never
	 * leaves a batch event behind to fire into a queue nobody is waiting for.
	 *
	 * @param array  $state Current job state.
	 * @param string $message Reason when the job stopped before its time limit.
	 */
	private function stop_preload_job( $state, $message = '' ) {
		$processed = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
		$total     = isset( $state['total'] ) ? (int) $state['total'] : 0;

		$state['status']      = 'stopped';
		$state['finished_at'] = time();
		$state['updated_at']  = time();
		$state['message']     = '' !== $message ? $message : sprintf(
			/* translators: 1: processed pages, 2: total pages, 3: minutes the job ran. */
			__( 'Preload stopped after running for %3$d minutes, having warmed %1$d of %2$d pages. The pages that are left stay queued for the next preload run.', 'fastlayer' ),
			$processed,
			$total,
			(int) round( self::PRELOAD_JOB_TIME_BUDGET / 60 )
		);

		$this->save_preload_state( $state );
		$this->release_preload_batch_lock();
		$this->release_preload_lock();

		// A stopped job must not leave a pending batch behind.
		\wp_clear_scheduled_hook( $this->preload_batch_hook );
	}

	private function finalize_preload_state( $state ) {
		$total     = isset( $state['total'] ) ? (int) $state['total'] : 0;
		$succeeded = isset( $state['succeeded'] ) ? (int) $state['succeeded'] : 0;
		$failed    = isset( $state['failed'] ) ? (int) $state['failed'] : 0;

		// Counters are clamped before the terminal status is decided. A job that
		// was interrupted, restored from an older plugin version, or overlapped
		// by a second runner can carry counts that are negative or larger than
		// the discovered total. Reporting those as-is would claim more progress
		// than the job ever had, so the numbers are first pulled back into the
		// range the job could actually have produced, keeping processed equal to
		// succeeded plus failed.
		$succeeded = max( 0, $succeeded );
		$failed    = max( 0, $failed );

		if ( $total <= 0 ) {
			// Nothing was discovered, so nothing can have been warmed.
			$succeeded = 0;
			$failed    = 0;
		} elseif ( ( $succeeded + $failed ) > $total ) {
			$overflow  = ( $succeeded + $failed ) - $total;
			$succeeded = max( 0, $succeeded - $overflow );
			$failed    = max( 0, $failed - $overflow );
		}

		$processed = $succeeded + $failed;

		if ( $failed > 0 && $succeeded > 0 ) {
			$status  = 'completed_with_errors';
			$message = sprintf(
				/* translators: 1: number of warmed pages, 2: number of failed pages. */
				__( 'Preload finished. %1$d pages were warmed and %2$d could not be warmed.', 'fastlayer' ),
				$succeeded,
				$failed
			);
		} elseif ( $failed > 0 ) {
			$status  = 'failed';
			$message = __( 'Preload finished without warming any pages. See the errors below.', 'fastlayer' );
		} else {
			$status  = 'completed';
			$message = sprintf(
				/* translators: %d: number of warmed pages. */
				__( 'Preload finished. %d pages were warmed.', 'fastlayer' ),
				$succeeded
			);
		}

		$state['status']      = $status;
		$state['message']     = $message;
		$state['queue']       = array();
		$state['processed']   = $processed;
		$state['succeeded']   = $succeeded;
		$state['failed']      = $failed;
		$state['updated_at']  = time();
		$state['finished_at'] = time();

		return $state;
	}

	/**
		 * Stops a batch early when it has taken a large share of the
		 * request is allowed, so a heavy page cannot push the worker over its limit.
		 */
	private function is_memory_budget_exceeded() {
		$limit = \wp_convert_hr_to_bytes( (string) \ini_get( 'memory_limit' ) );

		if ( $limit <= 0 ) {
			return false;
		}

		return \memory_get_usage( true ) > (int) ( $limit * 0.8 );
	}

	/**
	 * Reports a batch lock held by a batch other than this one.
	 *
	 * The lock this batch is running under is remembered when it is claimed. If
	 * the option still holds that same value the lock is ours, so it says nothing
	 * about contention; a different value means another batch has taken over, and
	 * this batch should stay out of the way rather than add a second warm.
	 */
	private function is_another_preload_batch_live() {
		$locked_at = (int) \get_option( $this->preload_batch_lock_option, 0 );
		if ( $locked_at <= 0 || $locked_at === $this->preload_batch_lock_owned_at ) {
			return false;
		}

		return ( time() - $locked_at ) < self::PRELOAD_BATCH_LOCK_TTL;
	}
}
