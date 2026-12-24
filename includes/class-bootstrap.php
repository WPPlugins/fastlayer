<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bootstrap {
	private static $instance = null;
	private $is_debug_mode;
	private $singular_page_settings     = array();
	const ADVANCED_CACHE_DROPIN         = WP_CONTENT_DIR . '/advanced-cache.php';
	const ADVANCED_CACHE_DROPIN_MARKER  = 'wp-fastlayer:advanced-cache-dropin';
	const WP_CACHE_OWNER_MARKER         = 'wp-fastlayer:owned-wp-cache';
	const WRITE_FAILURE_TRANSIENT       = 'fastlayer_write_failures';
	const HTACCESS_BROWSER_CACHE_MARKER = 'FastLayer Browser Cache';
	const ACTIVATION_NOTICE_OPTION      = 'fastlayer_activation_notice';
	const CACHE_SELF_CHECK_OPTION       = 'fastlayer_cache_self_check';

	/** Option holding the plugin version whose drop-in is installed. */
	const DROPIN_VERSION_OPTION = 'fastlayer_dropin_version';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->is_debug_mode = $this->is_debug_enabled();

		add_action( 'init', array( $this, 'init' ) );
		register_activation_hook( FASTLAYER_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( FASTLAYER_FILE, array( $this, 'deactivate' ) );

		add_action( 'update_option_fastlayer_options', array( $this, 'sync_static_config' ), 10, 3 );
		add_action( 'add_option_fastlayer_options', array( $this, 'sync_static_config' ), 10, 2 );
		add_action( 'update_option_fastlayer_options', array( $this, 'sync_browser_cache_htaccess_on_option_change' ), 15, 3 );
		add_action( 'add_option_fastlayer_options', array( $this, 'sync_browser_cache_htaccess_on_option_change' ), 15, 2 );
		add_action( 'update_option_fastlayer_options', array( $this, 'maybe_auto_preload_on_cache_enable' ), 20, 3 );
		add_action( 'update_option_fastlayer_options', array( $this, 'maybe_mark_cache_self_check_pending' ), 30, 2 );
		add_action( 'update_option_fastlayer_options', array( __CLASS__, 'flush_all_minified_assets' ), 25 );

		// On multisite each site keeps its own config file. A site created after
		// activation must be added to the network index at creation time, or the
		// drop-in cannot resolve it until its first front-end request (and until
		// then the main site's entry would answer for it).
		add_action( 'wp_initialize_site', array( $this, 'on_initialize_site' ), 20, 1 );

		// The drop-in resolves a site by the home URL recorded in sites.json, so
		// a home URL change (Settings -> General, network admin, or a
		// domain-mapping plugin) must refresh the index immediately. Without
		// this the site stays unresolvable to the drop-in (cache disabled) and
		// the old home URL keeps answering for it until its settings are saved.
		add_action( 'update_option_home', array( $this, 'on_home_option_updated' ), 10, 3 );
		add_action( 'update_option_siteurl', array( $this, 'on_home_option_updated' ), 10, 3 );

		// Installs upgraded from the original wp_fastlayer_options naming keep
		// writing the legacy row until a settings save flips the plugins to
		// the new key. Mirror those writes so the two rows never diverge.
		add_action( 'update_option_wp_fastlayer_options', array( $this, 'mirror_legacy_options' ), 10, 3 );
		add_action( 'add_option_wp_fastlayer_options', array( $this, 'mirror_legacy_options' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'admin_init', array( __CLASS__, 'maybe_run_cache_self_check' ) );
			add_action( 'admin_post_fastlayer_dismiss_activation_notice', array( __CLASS__, 'dismiss_activation_notice' ) );
		}

		// WP-CLI is optional: the constant only exists when the site is driven
		// from the command line, so a web request never registers a command.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			add_action( 'cli_init', array( $this, 'register_cli' ) );
		}
	}

	/**
	 * Registers the `wp fastlayer` command group.
	 *
	 * @return void
	 */
	public function register_cli() {
		if ( class_exists( 'FastLayer\\CLI' ) ) {
			CLI::register();
		}
	}

	/**
	 * Records a file FastLayer could not write.
	 *
	 * Activation, deactivation and uninstall all run outside the admin screens,
	 * so the message is stored in a short-lived transient and rendered by
	 * admin_notices() on the next admin page load. The debug log is written as
	 * well, but it only reaches the log when WP_DEBUG is enabled, so it is not
	 * sufficient on its own.
	 *
	 * @param string $context File or area the failure belongs to, e.g. '.htaccess'.
	 * @param string $message Human readable reason.
	 */
	public static function record_write_failure( $context, $message ) {
		\fastlayer_debug_log( 'WP FastLayer: ' . $context . ' write failure: ' . $message );

		$failures   = get_transient( self::WRITE_FAILURE_TRANSIENT );
		$failures   = is_array( $failures ) ? $failures : array();
		$failures[] = $context . ': ' . $message;

		// Keep only the most recent entries so a repeatedly failing task cannot
		// grow the option row without bound.
		set_transient( self::WRITE_FAILURE_TRANSIENT, array_slice( $failures, -10 ), 300 );
	}

	public function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$activation_notice = get_option( self::ACTIVATION_NOTICE_OPTION, array() );
		if ( is_array( $activation_notice ) && ! empty( $activation_notice['message'] ) ) {
			?>
			<div class="notice notice-warning wpfastlayer-notice">
				<p><strong><?php esc_html_e( 'FastLayer:', 'fastlayer' ); ?></strong> <?php echo esc_html( $activation_notice['message'] ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_dismiss_activation_notice">
					<?php wp_nonce_field( 'fastlayer_dismiss_activation_notice' ); ?>
					<?php submit_button( __( 'Dismiss', 'fastlayer' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
			<?php
		}

		$failures = get_transient( self::WRITE_FAILURE_TRANSIENT );
		if ( is_array( $failures ) && $failures ) {
			echo '<div class="notice notice-error wpfastlayer-notice"><p><strong>FastLayer:</strong> The following files could not be updated:</p><ul style="list-style: disc; margin-left: 2em;">';
			foreach ( $failures as $failure ) {
				echo '<li>' . esc_html( $failure ) . '</li>';
			}
			echo '</ul></div>';
			delete_transient( self::WRITE_FAILURE_TRANSIENT );
		}

		if ( ! $this->is_cache_directory_writable() ) {
			echo '<div class="notice notice-error wpfastlayer-notice"><p><strong>FastLayer:</strong> Cache directory is not writable. Please check permissions for: ' . esc_html( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) ) . '</p></div>';
		}

		$resolved_cache_dir   = self::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		$normalized_requested = is_string( FASTLAYER_CACHE_DIR ) ? self::normalize_cache_path( FASTLAYER_CACHE_DIR ) : false;
		$requested_cache_dir  = false === $normalized_requested ? '' : trailingslashit( wp_normalize_path( $normalized_requested ) );
		$default_cache_dir    = self::default_cache_dir();
		$requested_realpath   = '' === $requested_cache_dir ? false : realpath( $requested_cache_dir );
		$requested_is_default = false !== $requested_realpath
			&& self::paths_match( trailingslashit( wp_normalize_path( $requested_realpath ) ), $default_cache_dir );
		$default_path_matches = '\\' === DIRECTORY_SEPARATOR
			? 0 === strcasecmp( $requested_cache_dir, $default_cache_dir )
			: $requested_cache_dir === $default_cache_dir;
		$cache_dir_rejected   = defined( 'FASTLAYER_CACHE_DIR' ) && (
			'' === $requested_cache_dir
			|| ( $resolved_cache_dir === $default_cache_dir && ! $default_path_matches && ! $requested_is_default )
		);
		if ( $cache_dir_rejected ) {
			echo '<div class="notice notice-error wpfastlayer-notice"><p><strong>FastLayer:</strong> '
				. esc_html__( 'The FASTLAYER_CACHE_DIR value was rejected because it is not a valid directory inside WP_CONTENT_DIR. Using the default cache directory:', 'fastlayer' )
				. ' '
				. esc_html( self::default_cache_dir() )
				. '</p></div>';
		}

		if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
			$dropin_installed = file_exists( self::ADVANCED_CACHE_DROPIN );
			if ( $dropin_installed && self::is_our_advanced_cache_dropin( self::ADVANCED_CACHE_DROPIN ) ) {
				self::add_wp_cache_constant();
			}
			if ( $dropin_installed ) {
				$config_file    = ABSPATH . 'wp-config.php';
				$config_content = self::read_wp_config( $config_file );
				if ( false === $config_content || ! preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,/', $config_content ) ) {
					echo '<div class="notice notice-warning wpfastlayer-notice is-dismissible"><p><strong>FastLayer:</strong> The page cache drop-in is installed but <code>WP_CACHE</code> is not set to <code>true</code> in <code>wp-config.php</code>. Add the following line above the "stop editing" comment: <code>define( \'WP_CACHE\', true );</code></p></div>';
				}
			}
		}

		$screen            = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_fastlayer_page = is_object( $screen ) && isset( $screen->id ) && false !== strpos( (string) $screen->id, 'wp-fastlayer' );
		if ( ! $on_fastlayer_page && class_exists( __NAMESPACE__ . '\\Admin' ) ) {
			$conflicts = Admin::get_detected_conflicts();
			if ( ! empty( $conflicts ) ) {
				echo '<div class="notice notice-warning wpfastlayer-notice is-dismissible"><p><strong>' . esc_html__( 'FastLayer Conflict Alert:', 'fastlayer' ) . '</strong> ' . esc_html__( 'Issues are limiting your site speed:', 'fastlayer' ) . '</p><ul style="list-style: disc; margin-left: 2em;">';
				foreach ( $conflicts as $conflict ) {
					echo '<li><strong>' . esc_html( $conflict['title'] ) . '</strong> &mdash; ' . esc_html( $conflict['message'] ) . '</li>';
				}
				echo '</ul><p><a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=wp-fastlayer' ) ) . '">' . esc_html__( 'Open FastLayer Dashboard', 'fastlayer' ) . '</a></p></div>';
			}
		}
	}

	/**
	 * Dismisses the activation safety notice for an administrator.
	 *
	 * @return void
	 */
	public static function dismiss_activation_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'fastlayer_dismiss_activation_notice' );
		delete_option( self::ACTIVATION_NOTICE_OPTION );

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=wp-fastlayer' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	private function is_cache_directory_writable() {
		$cache_dir = self::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		if ( ! file_exists( $cache_dir ) ) {
			return wp_mkdir_p( $cache_dir );
		}
		return wp_is_writable( $cache_dir );
	}

	private function is_debug_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['debug_mode'] ) && '1' === (string) $options['debug_mode'];
	}

	/**
	 * True when the current front-end request has `?fastlayer_bypass=1` set for
	 * side-by-side troubleshooting without FastLayer optimizations.
	 *
	 * @return bool
	 */
	public static function is_frontend_bypass_request() {
		if ( is_admin() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only front-end preview query flag; no state changes.
		return isset( $_GET['fastlayer_bypass'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['fastlayer_bypass'] ) );
	}

	/**
	 * True when the current front-end request has `?fastlayer_safe_preview=1`
	 * set to preview the page with Safe Mode optimizations on the fly.
	 *
	 * @return bool
	 */
	public static function is_frontend_safe_preview_request() {
		if ( is_admin() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only front-end preview query flag; no state changes.
		return isset( $_GET['fastlayer_safe_preview'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['fastlayer_safe_preview'] ) );
	}

	/**
	 * Determines whether the current request is inside a page builder editor, customizer preview,
	 * or interactive preview context where optimizations and caching must be bypassed.
	 *
	 * @return bool
	 */
	public static function is_builder_or_preview_request() {
		if ( is_admin() ) {
			return true;
		}

		if ( function_exists( 'is_preview' ) && is_preview() ) {
			return true;
		}

		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return true;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query classification; no state changes.
		$builder_query_flags = array(
			'elementor-preview',
			'et_fb',
			'et_pb_preview',
			'fl_builder',
			'fl_builder_ui',
			'fl_builder_preview',
			'bricks',
			'bricks_preview',
			'ct_builder',
			'oxygen_iframe',
			'breakdance',
			'breakdance_iframe',
			'brizy-edit',
			'brizy-edit-iframe',
			'is-editor-iframe',
			'vc_editable',
			'vc_action',
			'tve',
			'cornerstone_preview',
			'siteorigin_panels_live_editor',
		);
		foreach ( $builder_query_flags as $flag ) {
			if ( isset( $_GET[ $flag ] ) && '' !== $_GET[ $flag ] ) {
				return true;
			}
			// Beaver Builder (?fl_builder) and Brizy (?brizy-edit) often pass an empty-value query flag.
			if ( isset( $_GET[ $flag ] ) && in_array( $flag, array( 'fl_builder', 'fl_builder_ui', 'brizy-edit', 'brizy-edit-iframe', 'breakdance' ), true ) ) {
				return true;
			}
		}

		if ( isset( $_GET['action'] ) && in_array( sanitize_text_field( wp_unslash( $_GET['action'] ) ), array( 'elementor', 'elementor_ajax' ), true ) ) {
			return true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
			return true;
		}

		if ( function_exists( 'et_builder_is_active' ) && et_builder_is_active() ) {
			return true;
		}

		if ( class_exists( '\\FLBuilderModel' ) && method_exists( '\\FLBuilderModel', 'is_builder_active' ) && \FLBuilderModel::is_builder_active() ) {
			return true;
		}

		if ( function_exists( 'bricks_is_builder_main' ) && bricks_is_builder_main() ) {
			return true;
		}

		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->editor ) && method_exists( \Elementor\Plugin::$instance->editor, 'is_edit_mode' ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Overrides risky CSS/JS rewrite flags in memory during a `?fastlayer_safe_preview=1` request.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public function filter_safe_preview_options( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value['enable_cache']             = '0';
		$value['enable_css_combine']       = '0';
		$value['enable_css_remove_unused'] = '0';
		$value['enable_css_delivery']      = '0';
		$value['enable_rucss']             = '0';
		$value['enable_js_combine']        = '0';
		$value['enable_js_defer']          = '0';
		$value['enable_js_async']          = '0';
		$value['enable_js_smart_delay']    = '0';
		return $value;
	}

	/**
	 * Applies per-post/page optimization overrides stored in `_fastlayer_page_settings`
	 * at `template_redirect` priority 0 before Page_Cache and Optimizer start.
	 */
	public function apply_singular_page_overrides() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}

		$meta = get_post_meta( $post_id, '_fastlayer_page_settings', true );
		if ( ! is_array( $meta ) || empty( $meta ) ) {
			return;
		}

		$this->singular_page_settings = $meta;
		add_filter( 'option_fastlayer_options', array( $this, 'filter_singular_page_options' ), 25 );
	}

	/**
	 * Filters `fastlayer_options` in memory for the current singular post/page.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public function filter_singular_page_options( $value ) {
		if ( ! is_array( $value ) || ! is_array( $this->singular_page_settings ) ) {
			return $value;
		}

		if ( ! empty( $this->singular_page_settings['disable_cache'] ) && '1' === (string) $this->singular_page_settings['disable_cache'] ) {
			$value['enable_cache'] = '0';
		}

		if ( ! empty( $this->singular_page_settings['disable_lazyload'] ) && '1' === (string) $this->singular_page_settings['disable_lazyload'] ) {
			$value['enable_lazyload']         = '0';
			$value['enable_lazyload_iframes'] = '0';
			$value['enable_lazyload_videos']  = '0';
			$value['enable_lqip']             = '0';
		}

		if ( ! empty( $this->singular_page_settings['disable_vpi'] ) && '1' === (string) $this->singular_page_settings['disable_vpi'] ) {
			$value['enable_smart_lcp_optimization'] = '0';
		}

		if ( ! empty( $this->singular_page_settings['disable_js_defer'] ) && '1' === (string) $this->singular_page_settings['disable_js_defer'] ) {
			$value['enable_js_defer']       = '0';
			$value['enable_js_async']       = '0';
			$value['enable_js_smart_delay'] = '0';
		}

		return $value;
	}

	/**
	 * Parses a newline-separated list of viewport image URLs or relative paths.
	 *
	 * @param string $raw Raw newline-separated string.
	 * @return array<int,string>
	 */
	public static function parse_viewport_image_lines( $raw ) {
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}

		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return array();
		}

		$urls = array();
		foreach ( $lines as $line ) {
			$line = trim( wp_strip_all_tags( (string) $line ) );
			if ( '' === $line ) {
				continue;
			}

			if ( 0 === strpos( $line, '/' ) && 0 !== strpos( $line, '//' ) ) {
				$resolved = esc_url_raw( home_url( $line ) );
			} else {
				$resolved = esc_url_raw( $line );
			}

			if ( '' !== $resolved ) {
				$urls[] = $resolved;
			}

			if ( count( $urls ) >= 10 ) {
				break;
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Returns URL/path substrings configured in the current post's Viewport Images
	 * fields so Lazyload can keep those above-the-fold images eager.
	 *
	 * @return array<int,string>
	 */
	public function get_singular_viewport_image_patterns() {
		if ( ! is_array( $this->singular_page_settings ) || empty( $this->singular_page_settings ) ) {
			return array();
		}

		if ( ! empty( $this->singular_page_settings['disable_vpi'] ) && '1' === (string) $this->singular_page_settings['disable_vpi'] ) {
			return array();
		}

		$desktop = isset( $this->singular_page_settings['viewport_images'] ) ? (string) $this->singular_page_settings['viewport_images'] : '';
		$mobile  = isset( $this->singular_page_settings['viewport_images_mobile'] ) ? (string) $this->singular_page_settings['viewport_images_mobile'] : '';
		$urls    = array_merge( self::parse_viewport_image_lines( $desktop ), self::parse_viewport_image_lines( $mobile ) );

		$patterns = array();
		foreach ( $urls as $url ) {
			$patterns[] = $url;
			$path       = wp_parse_url( $url, PHP_URL_PATH );
			if ( is_string( $path ) && '' !== $path ) {
				$patterns[] = $path;
			}
		}

		return array_values( array_unique( $patterns ) );
	}

	/**
	 * Emits `<link rel="preload" as="image" fetchpriority="high">` tags in `wp_head`
	 * for per-page Viewport Images (Desktop & Mobile).
	 */
	public function print_singular_viewport_image_preloads() {
		if ( is_admin() || ! is_singular() || ! is_array( $this->singular_page_settings ) || empty( $this->singular_page_settings ) ) {
			return;
		}

		if ( ! empty( $this->singular_page_settings['disable_vpi'] ) && '1' === (string) $this->singular_page_settings['disable_vpi'] ) {
			return;
		}

		$desktop_raw  = isset( $this->singular_page_settings['viewport_images'] ) ? (string) $this->singular_page_settings['viewport_images'] : '';
		$mobile_raw   = isset( $this->singular_page_settings['viewport_images_mobile'] ) ? (string) $this->singular_page_settings['viewport_images_mobile'] : '';
		$desktop_urls = self::parse_viewport_image_lines( $desktop_raw );
		$mobile_urls  = self::parse_viewport_image_lines( $mobile_raw );

		if ( empty( $desktop_urls ) && empty( $mobile_urls ) ) {
			return;
		}

		$has_both = ! empty( $desktop_urls ) && ! empty( $mobile_urls );

		foreach ( $desktop_urls as $url ) {
			$safe_url = esc_url( $url );
			if ( '' === $safe_url ) {
				continue;
			}
			echo '<link rel="preload" as="image" href="' . esc_attr( $safe_url ) . '" fetchpriority="high"';
			if ( $has_both ) {
				echo ' media="(min-width: 768px)"';
			}
			echo ' data-wpfl-vpi="desktop" />' . "\n";
		}

		foreach ( $mobile_urls as $url ) {
			$safe_url = esc_url( $url );
			if ( '' === $safe_url ) {
				continue;
			}
			echo '<link rel="preload" as="image" href="' . esc_attr( $safe_url ) . '" fetchpriority="high" media="(max-width: 767px)" data-wpfl-vpi="mobile" />' . "\n";
		}
	}

	private function load_modules() {
		if ( ! self::is_frontend_bypass_request() ) {
			add_action( 'template_redirect', array( $this, 'apply_singular_page_overrides' ), 0 );
			add_action( 'wp_head', array( $this, 'print_singular_viewport_image_preloads' ), 1 );
		}
		if ( self::is_frontend_bypass_request() ) {
			$modules = array(
				'Database_Optimization',
				'Admin_Bar',
				'Addons',
			);
		} elseif ( self::is_frontend_safe_preview_request() ) {
			add_filter( 'option_fastlayer_options', array( $this, 'filter_safe_preview_options' ), 20 );
			$modules = array(
				'Optimizer',
				'Media_Optimizer',
				'Database_Optimization',
				'Admin_Bar',
				'Webp',
				'CDN',
				'Addons',
			);
		} else {
			$modules = array(
				'Page_Cache',
				'Optimizer',
				'Media_Optimizer',
				'Database_Optimization',
				'Admin_Bar',
				'Webp',
				'CDN',
				'Addons',
			);
		}

		foreach ( $modules as $module ) {
			$fqcn = 'FastLayer\\' . $module;
			if ( class_exists( $fqcn ) ) {
				try {
					$fqcn::get_instance();
				} catch ( \Throwable $e ) {
					\fastlayer_debug_log( 'WP FastLayer: failed to load module ' . $module . ' - ' . $e->getMessage() );
				}
			}
		}

		if ( ! class_exists( 'FastLayer\\Admin' ) ) {
			$admin_file = FASTLAYER_PATH . 'includes/class-admin.php';
			if ( file_exists( $admin_file ) ) {
				require_once $admin_file;
				\fastlayer_debug_log( 'WP FastLayer: required class-admin.php as fallback.' );
			}
		}

		if ( class_exists( 'FastLayer\\Admin' ) ) {
			\fastlayer_debug_log( 'WP FastLayer: Admin class exists before instantiation.' );
			try {
				Admin::get_instance();
				\fastlayer_debug_log( 'WP FastLayer: Admin class instantiated successfully.' );
			} catch ( \Throwable $e ) {
				\fastlayer_debug_log( 'WP FastLayer: failed to load Admin - ' . $e->getMessage() );
			}
		} else {
			\fastlayer_debug_log( 'WP FastLayer: Admin class does not exist at load_modules.' );
		}
	}

	public function init() {
		try {
			$this->handle_legacy_min_asset_fallback();
			$this->maybe_auto_flush_minified_assets();
			$this->create_cache_directory();
			$this->create_logs_directory();
			$this->migrate_legacy_state();
			$this->reset_options_if_needed();
			$this->ensure_static_config();
			$this->refresh_advanced_cache_dropin();
			$this->load_modules();
		} catch ( \Throwable $e ) {
			\fastlayer_debug_log( 'WP FastLayer init error: ' . $e->getMessage() );
		}
	}

	/**
	 * Handles graceful responses for missing or purged minified assets.
	 *
	 * When minified files are purged or regenerated, external CDNs, edge proxies
	 * (e.g. Sucuri, Cloudflare) or browser caches may still request the old URL.
	 * Rather than letting WordPress return a 404 HTML error page (which causes
	 * console errors and MIME-type syntax errors in browsers), return an empty
	 * 200 OK stylesheet/script with strict no-cache headers.
	 *
	 * @return void
	 */
	public function handle_legacy_min_asset_fallback() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request URI check for asset routing.
		$raw_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		if ( false === strpos( $raw_uri, 'wp-fastlayer-min/' ) ) {
			return;
		}

		$path = wp_parse_url( $raw_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || ! preg_match( '#/wp-fastlayer-min/([a-zA-Z0-9_\-]+)\.(css|js)$#', $path, $matches ) ) {
			return;
		}

		$filename  = basename( $path );
		$extension = strtolower( $matches[2] );

		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['basedir'] ) ) {
			return;
		}

		$min_dir  = trailingslashit( wp_normalize_path( (string) $upload_dir['basedir'] ) ) . 'wp-fastlayer-min/';
		$min_file = $min_dir . $filename;

		if ( is_file( $min_file ) ) {
			return;
		}

		// 1. Universal Self-Healing via Manifest:
		$manifest_file = $min_dir . 'manifest.json';
		if ( is_file( $manifest_file ) && is_readable( $manifest_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read local JSON manifest for asset resolution.
			$raw_manifest = file_get_contents( $manifest_file );
			if ( is_string( $raw_manifest ) && '' !== $raw_manifest ) {
				$manifest = json_decode( $raw_manifest, true );
				if ( is_array( $manifest ) && ! empty( $manifest[ $filename ] ) ) {
					$original_source = $manifest[ $filename ];

					if ( is_string( $original_source ) ) {
						$local_path = self::url_to_path( $original_source );
						if ( is_string( $local_path ) && is_file( $local_path ) && is_readable( $local_path ) ) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read local original asset file.
							$content = file_get_contents( $local_path );
							if ( false !== $content ) {
								if ( wp_is_writable( $min_dir ) ) {
									// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- write re-materialized bundle.
									file_put_contents( $min_file, $content, LOCK_EX );
								}
								$content_type = ( 'css' === $extension ) ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8';
								status_header( 200 );
								header( 'Content-Type: ' . $content_type );
								header( 'Cache-Control: public, max-age=3600' );
								echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								exit;
							}
						}

						$parsed_src = wp_parse_url( $original_source );
						if ( is_array( $parsed_src ) && ! empty( $parsed_src['scheme'] ) && in_array( strtolower( (string) $parsed_src['scheme'] ), array( 'http', 'https' ), true ) && ! empty( $parsed_src['host'] ) ) {
							// If local file could not be read directly, redirect browser/proxy to validated original URL.
							wp_safe_redirect( esc_url_raw( $original_source ), 302 );
							exit;
						}
					}
				}
			}
		}

		// 2. Universal Fallback: return empty 200 OK bundle with no-cache headers.
		$content_type = ( 'css' === $extension ) ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8';

		status_header( 200 );
		header( 'Content-Type: ' . $content_type );
		header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		header( 'X-FastLayer-Asset-Status: flushed' );

		echo "/* fastlayer: asset expired */\n";
		exit;
	}

	/**
	 * Auto-flushes minified assets once per build revision so that stale bundles
	 * never linger on disk after an update or when optimizations are refreshed.
	 *
	 * @return void
	 */
	private function maybe_auto_flush_minified_assets() {
		$target_rev = FASTLAYER_VERSION . '-20261116-v1';
		$saved_rev  = get_option( 'fastlayer_min_assets_build', '' );

		if ( $saved_rev !== $target_rev ) {
			self::flush_all_minified_assets();
			if ( class_exists( 'FastLayer\\Page_Cache' ) ) {
				Page_Cache::get_instance()->clear_all_cache();
			}
			update_option( 'fastlayer_min_assets_build', $target_rev, false );
		}
	}

	/**
	 * Purges generated CSS and JS files from the uploads/wp-fastlayer-min directory.
	 *
	 * When $force is false, retains recent files created within the last 24 hours
	 * so external CDN/proxy edge caches (Sucuri, Cloudflare, Akamai) or browser
	 * tabs holding recently cached HTML never suffer 404 broken layouts.
	 * When $force is true (e.g. manual full purge or reset), prunes all assets.
	 *
	 * Preserves directory security guards (.htaccess and index.php) and the manifest.
	 *
	 * @param bool $force Whether to force-delete all assets regardless of age.
	 * @return int Number of files deleted.
	 */
	public static function flush_all_minified_assets( $force = false ) {
		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['basedir'] ) ) {
			return 0;
		}

		$min_dir = trailingslashit( wp_normalize_path( (string) $upload_dir['basedir'] ) ) . 'wp-fastlayer-min/';
		if ( ! is_dir( $min_dir ) ) {
			return 0;
		}

		$deleted = 0;
		$cutoff  = time() - DAY_IN_SECONDS; // 24-hour retention grace period for edge CDN drains.
		$files   = glob( $min_dir . '*.*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				$basename = basename( $file );
				if ( is_file( $file ) && 'index.php' !== $basename && '.htaccess' !== $basename && 'manifest.json' !== $basename ) {
					if ( $force || filemtime( $file ) < $cutoff ) {
						wp_delete_file( $file );
						if ( ! file_exists( $file ) ) {
							++$deleted;
						}
					}
				}
			}
		}

		if ( class_exists( 'FastLayer\\Optimizer' ) ) {
			Optimizer::ensure_min_directory_protection( $min_dir );
		}

		if ( class_exists( 'FastLayer\\Optimizer' ) ) {
			foreach ( Optimizer::get_critical_css_transient_keys() as $ccss_key ) {
				delete_transient( $ccss_key );
			}
		} else {
			delete_transient( 'fastlayer_auto_critical_css' );
		}

		return $deleted;
	}

	/**
	 * Re-creates the static config when it is missing, invalid, or left in the
	 * legacy executable form.
	 *
	 * This makes the JSON migration self-healing: an install that upgraded but
	 * has not saved settings yet, a file damaged by a partial write, and a site
	 * whose home URL changed (the drop-in resolves sites by home URL) all end
	 * up with a valid file on the next request, so the drop-in never has to
	 * rely on the legacy file or on a stale index for long.
	 */
	private function ensure_static_config() {
		$cache_dir     = wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) );
		$legacy_file   = $cache_dir . 'config.php';
		$pointer_valid = self::cache_dir_pointer_is_valid( $cache_dir );

		if ( self::is_multisite_install() ) {
			$blog_id    = self::current_site_id();
			$site_file  = $cache_dir . 'sites/' . $blog_id . '.json';
			$index_file = $cache_dir . 'sites.json';

			// A missing, empty or malformed index, a site whose home URL
			// changed, and a missing or corrupt per-site file all leave the
			// drop-in unable to load this site's options. write_static_config()
			// repairs all of them: it rewrites the per-site file and, when the
			// index is unusable, update_site_index() rebuilds it from the sites
			// table so the other sites' entries are preserved.
			$index      = self::read_json_file( $index_file );
			$site_valid = is_array( self::read_json_file( $site_file ) );

			if ( ! self::index_maps_site( $index, $blog_id ) || ! $site_valid || ! $pointer_valid || file_exists( $legacy_file ) ) {
				self::write_static_config( get_option( 'fastlayer_options', array() ) );
			}
			return;
		}

		$json_file  = $cache_dir . 'config.json';
		$json_valid = is_array( self::read_json_file( $json_file ) );
		if ( ! $json_valid || ! $pointer_valid || file_exists( $legacy_file ) ) {
			self::write_static_config( get_option( 'fastlayer_options', array() ) );
		}
	}

	/**
	 * One-time upgrade path for installs created with the original option
	 * naming.
	 *
	 * The option key, cron hooks and batch-lock option moved from the
	 * wp_fastlayer_* prefix to the fastlayer_* prefix. Existing, non-empty
	 * settings are copied across, and a scheduled legacy preload event is
	 * re-created under its new name instead of being left to fire with no
	 * handler. Nothing is deleted from the legacy row; the mirror hooks in the
	 * constructor keep both rows in sync until the next settings save.
	 */
	private function migrate_legacy_state() {
		if ( false === get_option( 'fastlayer_options', false ) ) {
			$legacy = get_option( 'wp_fastlayer_options', array() );
			if ( is_array( $legacy ) && ! empty( $legacy ) ) {
				update_option( 'fastlayer_options', $legacy, false );
			}
		}

		$legacy_cron = wp_next_scheduled( 'wp_fastlayer_preload_cache' );
		if ( $legacy_cron ) {
			wp_clear_scheduled_hook( 'wp_fastlayer_preload_cache' );
			if ( ! wp_next_scheduled( 'fastlayer_preload_cache' ) ) {
				wp_schedule_event( $legacy_cron, 'hourly', 'fastlayer_preload_cache' );
			}
		}

		if ( wp_next_scheduled( 'wp_fastlayer_preload_batch' ) ) {
			wp_clear_scheduled_hook( 'wp_fastlayer_preload_batch' );
		}
	}

	/**
	 * Keeps the migrated option row in sync with writes made to the legacy
	 * wp_fastlayer_options key. Signature mirrors sync_static_config().
	 */
	public function mirror_legacy_options( $param1, $param2 = null, $param3 = null ) {
		$value = is_array( $param3 ) ? $param3 : $param2;
		if ( is_array( $value ) && ! empty( $value ) ) {
			update_option( 'fastlayer_options', $value, false );
		}
	}

	private function reset_options_if_needed() {
		$options = get_option( 'fastlayer_options', array() );

		if ( ! is_array( $options ) || empty( $options ) ) {
			$default_options                 = self::get_default_options();
			$default_options['enable_cache'] = '0';
			$this->set_default_options( $default_options );
			return;
		}

		$default_options                = self::get_default_options();
		$normalized_options             = wp_parse_args( $options, $default_options );
		$normalized_options['_version'] = FASTLAYER_VERSION;

		if ( $normalized_options !== $options ) {
			update_option( 'fastlayer_options', $normalized_options );
		}
	}

	public function activate( $network_wide = false ) {
		$fresh_install = ! self::has_saved_options();

		Admin::initialize_review_notice();
		Preload_Queue::upgrade();
		$this->create_cache_directory();
		$this->create_logs_directory();
		$this->migrate_legacy_state();
		$options = get_option( 'fastlayer_options', array() );
		if ( $fresh_install ) {
			$options                 = self::get_default_options();
			$options['enable_cache'] = '0';
		}
		$this->set_default_options( $options );
		wp_clear_scheduled_hook( 'wp_fastlayer_preload_cache' );
		if ( ! wp_next_scheduled( 'fastlayer_preload_cache' ) ) {
			wp_schedule_event( time(), 'hourly', 'fastlayer_preload_cache' );
		}

		if ( $fresh_install ) {
			self::turn_on_page_cache();
		} else {
			// Existing installations retain their saved settings; activation
			// still refreshes FastLayer's drop-in and uses the safe config writer.
			self::prepare_page_cache();
		}

		// Network activation must seed the site index for every existing site,
		// so the drop-in can resolve each one before it has been visited. A
		// site-level activation only writes the current site's entry.
		if ( self::is_multisite_install() && $network_wide ) {
			self::rebuild_multisite_index();
		} elseif ( ! $network_wide ) {
			set_transient( 'fastlayer_activation_redirect', 1, 60 );
		}
	}

	/**
	 * Installs the drop-in and WP_CACHE, unless another cache plugin owns them.
	 *
	 * @return string Why page caching cannot be turned on, or an empty string.
	 */
	private static function prepare_page_cache() {
		$conflict = self::detect_foreign_advanced_cache_dropin();
		if ( '' === $conflict ) {
			$conflict = self::get_active_cache_plugin();
		}
		if ( '' !== $conflict ) {
			return sprintf(
				/* translators: %s: name of the other cache plugin. */
				__( 'Turn off %s first, then turn on page caching on the Overview tab.', 'fastlayer' ),
				$conflict
			);
		}
		if ( ! self::install_advanced_cache_dropin() ) {
			return __( 'FastLayer could not safely install its page-cache drop-in. Check the write failures before enabling page caching.', 'fastlayer' );
		}
		if ( ! self::add_wp_cache_constant() ) {
			return __( 'FastLayer could not safely enable WP_CACHE. Check the wp-config.php write notice before enabling page caching.', 'fastlayer' );
		}

		return '';
	}

	/**
	 * Turns page caching on when it is safe, or stores a notice saying why not.
	 *
	 * Shared by activation and the Overview button, so both run the same checks.
	 *
	 * @return bool Whether page caching was turned on.
	 */
	public static function turn_on_page_cache() {
		$block_reason = self::prepare_page_cache();
		if ( '' !== $block_reason ) {
			self::update_nonautoload_option(
				self::ACTIVATION_NOTICE_OPTION,
				array( 'message' => $block_reason )
			);
			return false;
		}

		$options                 = get_option( 'fastlayer_options', array() );
		$options                 = is_array( $options ) ? $options : array();
		$options['enable_cache'] = '1';
		update_option( 'fastlayer_options', $options );
		self::mark_cache_self_check_pending();
		delete_option( self::ACTIVATION_NOTICE_OPTION );

		return true;
	}

	/**
	 * Whether either current or legacy settings have been stored for this site.
	 *
	 * @return bool
	 */
	private static function has_saved_options() {
		$missing_option = new \stdClass();
		return get_option( 'fastlayer_options', $missing_option ) !== $missing_option
			|| get_option( 'wp_fastlayer_options', $missing_option ) !== $missing_option;
	}

	/**
	 * Returns the first active, known page-cache plugin.
	 *
	 * @return string Plugin label, or an empty string.
	 */
	private static function get_active_cache_plugin() {
		$known_plugins  = array(
			'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
			'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'            => 'SiteGround Optimizer',
			'breeze/breeze.php'                          => 'Breeze',
			'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'autoptimize/autoptimize.php'                => 'Autoptimize',
		);
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( $known_plugins as $plugin_file => $label ) {
			if ( in_array( $plugin_file, $active_plugins, true ) ) {
				return $label;
			}
		}

		return '';
	}

	/**
	 * Stores an option without autoloading it.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	private static function update_nonautoload_option( $name, $value ) {
		if ( add_option( $name, $value, '', false ) ) {
			return;
		}

		update_option( $name, $value, false );
	}

	/**
	 * Marks a newly enabled cache for its one-time loopback check.
	 *
	 * @return void
	 */
	public static function mark_cache_self_check_pending() {
		self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'pending' );
	}

	/**
	 * Queues the one-time self-check whenever page caching changes from off to on.
	 *
	 * @param mixed  $old_value Previous settings.
	 * @param mixed  $value     New settings.
	 * @return void
	 */
	public function maybe_mark_cache_self_check_pending( $old_value, $value ) {
		if (
			is_array( $value )
			&& '1' === (string) ( $value['enable_cache'] ?? '0' )
			&& ( ! is_array( $old_value ) || '1' !== (string) ( $old_value['enable_cache'] ?? '0' ) )
		) {
			self::mark_cache_self_check_pending();
		}
	}

	/**
	 * Performs the one-time cache warm/hit check on an admin request.
	 *
	 * @return void
	 */
	public static function maybe_run_cache_self_check() {
		if (
			! current_user_can( 'manage_options' )
			|| 'pending' !== get_option( self::CACHE_SELF_CHECK_OPTION, '' )
		) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( ! is_array( $options ) || '1' !== (string) ( $options['enable_cache'] ?? '0' ) ) {
			self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'skipped' );
			return;
		}

		self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'running' );
		$request_args = array(
			'timeout'     => 5,
			'redirection' => 0,
			'cookies'     => array(),
			'user-agent'  => 'FastLayer-Cache-Self-Check/' . FASTLAYER_VERSION,
		);
		$home_url     = home_url( '/' );
		$first        = wp_remote_get( $home_url, $request_args );
		if ( is_wp_error( $first ) ) {
			self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'unknown' );
			return;
		}

		$second = wp_remote_get( $home_url, $request_args );
		if ( is_wp_error( $second ) ) {
			self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'unknown' );
			return;
		}

		$first_is_valid  = 200 === (int) wp_remote_retrieve_response_code( $first )
			&& false !== stripos( wp_remote_retrieve_body( $first ), '</html>' );
		$second_is_valid = 200 === (int) wp_remote_retrieve_response_code( $second )
			&& false !== stripos( wp_remote_retrieve_body( $second ), '</html>' );

		if ( $first_is_valid && ! $second_is_valid ) {
			$options['enable_cache'] = '0';
			update_option( 'fastlayer_options', $options );
			if ( class_exists( __NAMESPACE__ . '\\Page_Cache' ) ) {
				Page_Cache::get_instance()->clear_all_cache( false );
			}
			self::update_nonautoload_option(
				self::ACTIVATION_NOTICE_OPTION,
				array( 'message' => __( 'The cache self-check found that cached pages may be incomplete. Page caching was turned off; review the site before enabling it again.', 'fastlayer' ) )
			);
			self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'failed' );
			return;
		}

		self::update_nonautoload_option( self::CACHE_SELF_CHECK_OPTION, 'complete' );
	}

	public static function get_default_options() {
		return array(
			'enable_cache'                            => '1',
			'enable_cache_gzip'                       => '1',
			'enable_logged_in_cache'                  => '0',
			'enable_mobile_cache'                     => '0',
			'ignore_php_session_cache_block'          => '0',
			'enable_browser_cache'                    => self::server_honours_htaccess() ? '1' : '0',
			'enable_htaccess_gzip'                    => self::server_honours_htaccess() ? '1' : '0',
			'enable_cloudflare_addon'                 => '0',
			'cloudflare_zone_id'                      => '',
			'enable_varnish_addon'                    => '0',
			'varnish_host'                            => '127.0.0.1',
			'enable_speculation_rules'                => '0',
			'speculation_mode'                        => 'prefetch',
			'enable_preload'                          => '1',
			'enable_minify'                           => '0',
			'enable_minify_css'                       => '0',
			'enable_minify_js'                        => '0',
			'enable_instant_click'                    => '1',
			'enable_lazyload'                         => '1',
			'lazyload_mode'                           => 'native',
			'lazyload_skip_first'                     => 2,
			'lazyload_exclusions'                     => '',
			'enable_lazyload_iframes'                 => '0',
			'enable_lazyload_videos'                  => '0',
			'enable_lazyload_bg_images'               => '0',
			'enable_youtube_facade'                   => '0',
			'enable_vimeo_facade'                     => '0',
			'enable_image_dimensions'                 => '0',
			'enable_smart_lcp_optimization'           => '1',
			'enable_lcp_preload'                      => '1',
			'enable_lcp_hero_background'              => '1',
			'enable_lcp_debug_mode'                   => '0',
			'enable_webp'                             => '0',
			'enable_bulk_webp_generation'             => '1',
			'enable_image_delivery'                   => '0',
			'enable_cdn'                              => '0',
			'cdn_cname'                               => '',
			'enable_imagekit_cdn'                     => '0',
			'imagekit_endpoint'                       => '',
			'imagekit_origin_path_mode'               => 'full_uploads_path',
			'imagekit_auto_quality'                   => '1',
			'imagekit_auto_format'                    => '1',
			'imagekit_auto_format_mode'               => 'f-auto',
			'imagekit_max_oversize_ratio'             => '1.5',
			'imagekit_runtime_correction'             => '1',
			'imagekit_debug_overlay'                  => '0',
			'webp_quality'                            => 80,
			'enable_progressive_image_loading'        => '0',
			'enable_lqip_placeholders'                => '1',
			'lqip_quality'                            => 25,
			'lqip_width'                              => 40,
			'lqip_blur_intensity'                     => 20,
			'lqip_fade_duration'                      => 250,
			'enable_html_remove_comments'             => '1',
			'enable_html_remove_whitespace'           => '0',
			'enable_html_preserve_gutenberg_comments' => '1',
			'enable_css_combine'                      => '0',
			'enable_css_remove_comments'              => '0',
			'enable_css_remove_unused'                => '0',
			'enable_smart_gutenberg_css_optimization' => '1',
			'enable_google_fonts_display'             => '1',
			'enable_google_fonts_preconnect'          => '1',
			'enable_google_fonts_combine'             => '0',
			'enable_google_fonts_local'               => '0',
			'dns_prefetch_list'                       => '',
			'enable_local_font_display_swap'          => '1',
			'enable_elementor_icon_font_swap'         => '1',
			'enable_preload_fonts'                    => '1',
			'preload_fonts_list'                      => '',
			'enable_disable_dashicons'                => '0',
			'enable_css_inline'                       => '0',
			'enable_css_delivery'                     => '0',
			'enable_critical_css'                     => '0',
			'enable_auto_critical_css'                => '0',
			'critical_css_custom'                     => '',
			'enable_rucss'                            => '0',
			'enable_rucss_external'                   => '0',
			'rucss_exclusions'                        => '',
			'exclude_css_files'                       => '',
			'enable_js_combine'                       => '0',
			'enable_js_remove_comments'               => '0',
			'enable_js_defer'                         => '0',
			'enable_js_async'                         => '0',
			'enable_js_safe_mode'                     => '0',
			'enable_js_smart_delay'                   => '0',
			'enable_js_delay_inline'                  => '0',
			'enable_js_delay_click_replay'            => '1',
			'smart_js_delay_inline_patterns'          => '',
			'enable_js_smart_delay_debug'             => '0',
			'exclude_js_files'                        => '',
			'exclude_js_defer'                        => '',
			'smart_js_delay_timeout'                  => '6000',
			'smart_js_delay_exclusions'               => '',
			'heartbeat_control'                       => 'default',
			'heartbeat_frontend_behavior'             => 'default',
			'heartbeat_frequency'                     => '60',
			'enable_script_manager'                   => '0',
			'disabled_scripts_list'                   => '',
			'disabled_styles_list'                    => '',
			'enable_woocommerce_turbo'                => '0',
			'wc_disable_cart_fragments'               => '0',
			'wc_dequeue_styles_non_shop'              => '0',
			'wc_defer_scripts'                        => '0',
			'enable_disable_xmlrpc'                   => '0',
			'enable_hide_wp_version'                  => '1',
			'enable_disable_self_pingbacks'           => '1',
			'enable_security_headers'                 => '0',
			'enable_permissions_policy_header'        => '0',
			'enable_block_bad_queries'                => '0',
			'enable_block_user_enumeration'           => '0',
			'enable_disable_application_passwords'    => '0',
			'enable_disable_emojis'                   => '1',
			'enable_disable_oembeds'                  => '0',
			'enable_disable_jquery_migrate'           => '0',
			'enable_clean_wp_head'                    => '0',
			'debug_mode'                              => '0',
			'db_clean_post_revisions'                 => '0',
			'db_clean_trashed_posts'                  => '0',
			'db_clean_spam_comments'                  => '0',
			'db_clean_auto_drafts'                    => '0',
			'db_clean_all_transients'                 => '0',
			'db_clean_duplicated_postmeta'            => '0',
			'db_clean_duplicated_commentmeta'         => '0',
			'db_clean_duplicated_usermeta'            => '0',
			'db_clean_duplicated_termmeta'            => '0',
			'db_clean_expired_transients'             => '0',
			'db_clean_oembed_cache'                   => '0',
			'db_clean_orphaned_postmeta'              => '0',
			'db_clean_orphaned_usermeta'              => '0',
			'db_clean_orphaned_termmeta'              => '0',
			'db_clean_orphaned_commentmeta'           => '0',
			'db_cleanup_schedule'                     => 'disabled',
			'cache_expiration'                        => 10,
			'exclude_urls'                            => '',
			'exclude_cookies'                         => '',
			'exclude_user_agents'                     => '',
			'always_purge_urls'                       => '',
			'cache_query_strings'                     => '',
			'_version'                                => FASTLAYER_VERSION,
		);
	}

	private function set_default_options( $existing_options = array() ) {
		$options             = wp_parse_args( is_array( $existing_options ) ? $existing_options : array(), self::get_default_options() );
		$options['_version'] = FASTLAYER_VERSION;

		update_option( 'fastlayer_options', $options );
		self::write_static_config( $options );
	}

	/**
	 * Writes the static config used by the advanced-cache.php drop-in.
	 *
	 * On a single-site install this is one config.json file. On multisite the
	 * options are per site, so each site gets sites/{blog_id}.json and a shared
	 * sites.json index maps a site's home URL to its id; the drop-in resolves
	 * the current request against that index (it cannot call
	 * get_current_blog_id() before ms-settings.php runs).
	 *
	 * The files live in FastLayer's own cache directory and only serve as a
	 * pre-bootstrap mirror of the options row, which stays the source of truth.
	 * They are plain JSON, not PHP, so nothing under wp-content/ is ever
	 * executed by including it. Every target path is forced to remain inside
	 * the cache directory, and a failed or partial write is recorded instead of
	 * being silenced, so a read-only directory raises a notice rather than
	 * silently leaving the drop-in on stale settings.
	 *
	 * @param array $options Plugin options (pre-migration form is fine too).
	 * @return bool True when the config file on disk matches the options.
	 */
	public static function write_static_config( $options ) {
		$cache_dir = wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) );
		if ( ! file_exists( $cache_dir ) ) {
			wp_mkdir_p( $cache_dir );
		}

		self::ensure_directory_protection( $cache_dir );

		$options = is_array( $options ) ? $options : array();

		// WooCommerce is not loaded by advanced-cache.php, so persist its
		// resolved page paths for the early cache decision.
		$options['_woocommerce_excluded_paths'] = Page_Cache::get_woocommerce_page_paths();

		// The advanced-cache.php drop-in runs before WordPress is loaded, so it
		// cannot call home_url() itself. Store the canonical hosts here so the
		// drop-in can validate the client-supplied HTTP_HOST before it is used
		// in a cache key. This key exists only in the generated config file; it
		// is never written back to the fastlayer_options database row.
		$options['_home_host'] = self::get_expected_hosts();

		// Store the resolved cache directory so the drop-in can locate it.
		$options['cache_dir'] = $cache_dir;

		if ( self::is_multisite_install() ) {
			if ( ! self::write_multisite_static_config( $cache_dir, $options ) ) {
				return false;
			}
			return self::write_cache_dir_pointer( $cache_dir );
		}

		$options['_blog_id'] = 1;

		$config_file = wp_normalize_path( $cache_dir . 'config.json' );
		if ( 0 !== strpos( $config_file, $cache_dir ) ) {
			self::record_write_failure( 'config.json', 'the target path escaped the cache directory; no file was written.' );
			return false;
		}

		if ( ! self::write_json_file( $config_file, $options ) ) {
			self::record_write_failure( 'config.json', 'the file could not be written to ' . $config_file . '.' );
			return false;
		}

		// A single-site install must not leave a multisite index behind: the
		// drop-in prefers the index over config.json, so a stale index would
		// shadow every later settings change.
		self::remove_legacy_config_files( $cache_dir );
		self::remove_multisite_artifacts( $cache_dir );

		return self::write_cache_dir_pointer( $cache_dir );
	}

	/**
	 * Writes the per-site config file and the network site index on multisite.
	 *
	 * Every site keeps its own file under sites/{blog_id}.json, while
	 * sites.json maps a site's home URL to its id. advanced-cache.php cannot
	 * call get_current_blog_id() (it runs before ms-settings.php), so it
	 * resolves the current site by matching the request host and path against
	 * that index. The index is additive: each write only adds or updates the
	 * current site's entry, so one site's save never clobbers another's.
	 *
	 * @param string $cache_dir Normalized cache directory (trailing slash).
	 * @param array  $options   Plugin options, already carrying _home_host.
	 * @return bool
	 */
	private static function write_multisite_static_config( $cache_dir, $options ) {
		$blog_id = self::current_site_id();
		if ( $blog_id <= 0 ) {
			self::record_write_failure( 'config.json', 'the multisite site id could not be determined; no per-site file was written.' );
			return false;
		}

		$sites_dir = wp_normalize_path( $cache_dir . 'sites/' );
		if ( 0 !== strpos( $sites_dir, $cache_dir ) ) {
			self::record_write_failure( 'config.json', 'the per-site directory escaped the cache directory; no file was written.' );
			return false;
		}
		if ( ! file_exists( $sites_dir ) ) {
			wp_mkdir_p( $sites_dir );
		}
		self::ensure_directory_protection( $sites_dir );

		$home_url = self::site_home_url( $blog_id );

		$options['_blog_id']  = $blog_id;
		$options['_home_url'] = $home_url;

		$site_file = wp_normalize_path( $sites_dir . $blog_id . '.json' );
		if ( 0 !== strpos( $site_file, $cache_dir ) ) {
			self::record_write_failure( 'config.json', 'the per-site config path escaped the cache directory; no file was written.' );
			return false;
		}
		if ( ! self::write_json_file( $site_file, $options ) ) {
			self::record_write_failure( 'config.json', 'the per-site config could not be written to ' . $site_file . '.' );
			return false;
		}

		if ( '' !== $home_url ) {
			self::update_site_index( wp_normalize_path( $cache_dir . 'sites.json' ), $home_url, $blog_id );
		}

		// A stale shared config must not remain: the drop-in falls back to
		// config.json only when there is no index, and leaving one behind would
		// let a single site's settings leak to the whole network.
		$single_file = wp_normalize_path( $cache_dir . 'config.json' );
		if ( file_exists( $single_file ) ) {
			wp_delete_file( $single_file );
		}
		self::remove_legacy_config_files( $cache_dir );

		return true;
	}

	/**
	 * Adds or updates one site's entry in the network index.
	 *
	 * A malformed or missing index is rebuilt from the sites table first, so a
	 * single site's write can never silently drop the other sites' entries. Any
	 * stale entry that still points at this site's previous home URL is removed,
	 * so a changed home URL or domain does not leave the old URL resolving here.
	 *
	 * @param string $index_file Absolute path to sites.json.
	 * @param string $home_url   Untrailingslashed site home URL.
	 * @param int    $blog_id    Site id.
	 * @return bool
	 */
	private static function update_site_index( $index_file, $home_url, $blog_id ) {
		$index_file = wp_normalize_path( $index_file );
		if ( 0 !== strpos( $index_file, wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) ) ) ) {
			return false;
		}

		$index = self::read_json_file( $index_file );
		if ( ! is_array( $index ) ) {
			// Missing or malformed: rebuild from the sites table instead of
			// starting from an empty array, which would drop every other site.
			self::rebuild_multisite_index();
			$index = self::read_json_file( $index_file );
			if ( ! is_array( $index ) ) {
				$index = array();
			}
		}

		$blog_id = (int) $blog_id;
		$target  = self::home_url_host_path( $home_url );
		$kept    = false;

		foreach ( $index as $existing_home => $existing_id ) {
			if ( (int) $existing_id !== $blog_id ) {
				continue;
			}

			// Same site and same host+path: keep the existing key (it may differ
			// only by scheme, which the drop-in deliberately ignores) instead of
			// adding a duplicate.
			if ( self::home_url_host_path( (string) $existing_home ) === $target ) {
				$kept = true;
				continue;
			}

			// Stale entry for this site's previous home URL.
			unset( $index[ $existing_home ] );
		}

		if ( ! $kept ) {
			$index[ $home_url ] = $blog_id;
		}

		return self::write_json_file( $index_file, $index );
	}

	/**
	 * True when the index contains an entry for the given site at its current
	 * home URL.
	 *
	 * The comparison ignores the scheme because the drop-in resolves a request
	 * by host and path only, and get_home_url() reports "https" whenever the
	 * request is over TLS even if the stored home URL is "http". Comparing the
	 * exact URLs would therefore rewrite a perfectly usable index on every
	 * scheme change.
	 *
	 * @param mixed $index   Decoded index, or null when missing/invalid.
	 * @param int   $blog_id Site id.
	 * @return bool
	 */
	private static function index_maps_site( $index, $blog_id ) {
		if ( ! is_array( $index ) || empty( $index ) ) {
			return false;
		}

		$blog_id = (int) $blog_id;
		if ( $blog_id <= 0 ) {
			return false;
		}

		$home = self::site_home_url( $blog_id );
		if ( '' === $home ) {
			// The home URL cannot be read; accept the site only if the index
			// still lists it, so we do not rewrite for an unrelated reason.
			return in_array( $blog_id, array_map( 'intval', $index ), true );
		}

		$target = self::home_url_host_path( $home );
		foreach ( $index as $index_home => $site_id ) {
			if ( (int) $site_id === $blog_id && self::home_url_host_path( (string) $index_home ) === $target ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Host + untrailingslashed path of a URL, used to compare home URLs
	 * regardless of scheme.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function home_url_host_path( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path = isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '';

		return $host . $path;
	}

	/**
	 * Refreshes the static config when a site's home or site URL changes.
	 *
	 * Hooked to update_option_home / update_option_siteurl. These actions fire
	 * in the changed site's own context (update_blog_option() switches to it
	 * first), so get_current_blog_id() names the right site. On single-site the
	 * same call refreshes config.json, whose trusted-host list is derived from
	 * the home and site URLs.
	 */
	public function on_home_option_updated() {
		$options = get_option( 'fastlayer_options', array() );
		if ( is_array( $options ) && ! empty( $options ) ) {
			self::write_static_config( $options );
		}
	}

	/**
	 * Rebuilds the whole network index from the sites table.
	 *
	 * Used on network activation, when the index is missing, and after the
	 * cache directory has been emptied. Reads each site's home URL with
	 * get_home_url() so mapped domains are indexed exactly as WordPress
	 * resolves them.
	 *
	 * @return bool
	 */
	private static function rebuild_multisite_index() {
		if ( ! self::is_multisite_install() || ! function_exists( 'get_sites' ) ) {
			return false;
		}

		$index_file = wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) . 'sites.json' );
		$index      = array();

		foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
			$blog_id = isset( $site->blog_id ) ? (int) $site->blog_id : 0;
			if ( $blog_id <= 0 ) {
				continue;
			}
			$home = self::site_home_url( $blog_id );
			if ( '' !== $home ) {
				$index[ $home ] = $blog_id;
			}
		}

		if ( empty( $index ) ) {
			return false;
		}

		return self::write_json_file( $index_file, $index );
	}

	/**
	 * Adds a newly created site to the network index.
	 *
	 * Hooked to wp_initialize_site. Without this a site created after network
	 * activation would only enter the index on its first front-end request, and
	 * until then the main site's index entry would answer for it.
	 *
	 * @param \WP_Site|int $new_site Site object (wp_initialize_site) or id.
	 */
	public function on_initialize_site( $new_site ) {
		if ( ! self::is_multisite_install() ) {
			return;
		}

		if ( is_object( $new_site ) && isset( $new_site->blog_id ) ) {
			$blog_id = (int) $new_site->blog_id;
		} else {
			$blog_id = (int) $new_site;
		}
		if ( $blog_id <= 0 ) {
			return;
		}

		$home = self::site_home_url( $blog_id );
		if ( '' === $home ) {
			return;
		}

		self::update_site_index( wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) . 'sites.json' ), $home, $blog_id );
	}

	/**
	 * Deletes the legacy executable config.php written before 1.1.0.
	 *
	 * @param string $cache_dir Normalized cache directory (trailing slash).
	 */
	private static function remove_legacy_config_files( $cache_dir ) {
		$legacy_config = wp_normalize_path( $cache_dir . 'config.php' );
		if ( file_exists( $legacy_config ) ) {
			wp_delete_file( $legacy_config );
		}
	}

	/**
	 * Removes a stale multisite index and per-site files on a single-site
	 * install (for example after a multisite network was reduced to one site).
	 *
	 * @param string $cache_dir Normalized cache directory (trailing slash).
	 */
	private static function remove_multisite_artifacts( $cache_dir ) {
		$index_file = wp_normalize_path( $cache_dir . 'sites.json' );
		if ( file_exists( $index_file ) ) {
			wp_delete_file( $index_file );
		}

		$sites_dir = wp_normalize_path( $cache_dir . 'sites/' );
		if ( ! is_dir( $sites_dir ) ) {
			return;
		}

		try {
			$iterator = new \DirectoryIterator( $sites_dir );
		} catch ( \Exception $e ) {
			return;
		}

		foreach ( $iterator as $item ) {
			if ( $item->isDot() ) {
				continue;
			}
			if ( $item->isFile() ) {
				wp_delete_file( $item->getPathname() );
			}
		}

		self::delete_empty_directory( $sites_dir );
	}

	/**
	 * True when the install is a multisite network.
	 *
	 * @return bool
	 */
	private static function is_multisite_install() {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * The id of the site currently being rendered, or 1 on single-site.
	 *
	 * @return int
	 */
	private static function current_site_id() {
		if ( function_exists( 'get_current_blog_id' ) ) {
			return (int) get_current_blog_id();
		}
		return 1;
	}

	/**
	 * Untrailingslashed home URL for a site.
	 *
	 * @param int $blog_id Site id.
	 * @return string
	 */
	private static function site_home_url( $blog_id ) {
		$blog_id = (int) $blog_id;
		if ( $blog_id <= 0 ) {
			return '';
		}

		// get_home_url( $blog_id ) switches to that blog and back even for the
		// current site, which is wasteful on the per-request path. Use home_url()
		// directly when the id is already current. The current id is read into a
		// variable rather than compared inline so the cast is not mistaken for a
		// literal by the Yoda-conditions sniff.
		$current_blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$is_current      = ( $blog_id === $current_blog_id );

		if ( $is_current ) {
			$home = home_url( '/' );
		} else {
			$home = function_exists( 'get_home_url' ) ? get_home_url( $blog_id ) : home_url( '/' );
		}

		if ( ! is_string( $home ) || '' === $home ) {
			return '';
		}

		return untrailingslashit( $home );
	}

	/**
	 * Writes an array as JSON and verifies the bytes that landed on disk.
	 *
	 * @param string $path Absolute target path.
	 * @param array  $data Data to encode.
	 * @return bool
	 */
	private static function write_json_file( $path, $data ) {
		$content = wp_json_encode( $data );
		if ( false === $content ) {
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- the config directory is not reachable through WP_Filesystem in every path that writes it (activation and pre-init); the write is verified byte-for-byte below.
		$written = @file_put_contents( $path, $content, LOCK_EX );
		if ( false === $written || strlen( $content ) !== $written ) {
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read-back verification of the file just written; WP_Filesystem is not always initialised on this path.
		return file_get_contents( $path ) === $content;
	}

	/**
	 * Reads and decodes a JSON file.
	 *
	 * @param string $path Absolute path.
	 * @return array|null Decoded array, or null when missing or invalid.
	 */
	private static function read_json_file( $path ) {
		if ( ! file_exists( $path ) ) {
			return null;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the small network index; WP_Filesystem is not initialised on every front-end request.
		$raw = file_get_contents( $path );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Returns the lowercase hostnames that are trusted for cache purposes.
	 */
	public static function get_expected_hosts() {
		$hosts = array();
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $candidate ) {
			$host = wp_parse_url( $candidate, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Resolves a candidate cache directory path.
	 *
	 * Accepts a directory inside WP_CONTENT_DIR and returns its canonical path.
	 * Paths outside WP_CONTENT_DIR, traversal, and symlinks that escape it use
	 * the hard-coded default directory.
	 *
	 * @param string $candidate The candidate directory path to validate.
	 * @return string The resolved directory path (inside WP_CONTENT_DIR or the default).
	 */
	public static function resolve_cache_dir( $candidate ) {
		$default_dir = self::default_cache_dir();
		if ( ! is_string( $candidate ) || '' === $candidate || false !== strpos( $candidate, "\0" ) ) {
			return $default_dir;
		}

		$candidate_norm = self::normalize_cache_path( $candidate );
		$wp_content_dir = self::normalize_cache_path( WP_CONTENT_DIR );
		if ( false === $candidate_norm || false === $wp_content_dir ) {
			return $default_dir;
		}

		$wp_content_prefix = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$prefix_matches    = '\\' === DIRECTORY_SEPARATOR
			? 0 === stripos( trailingslashit( $candidate_norm ), $wp_content_prefix )
			: 0 === strpos( trailingslashit( $candidate_norm ), $wp_content_prefix );
		if ( ! $prefix_matches ) {
			return $default_dir;
		}

		if ( trailingslashit( $candidate_norm ) === trailingslashit( $wp_content_dir ) ) {
			return $default_dir;
		}

		$existing_path = untrailingslashit( $candidate_norm );
		$missing_parts = array();
		while ( ! file_exists( $existing_path ) && ! is_link( $existing_path ) ) {
			$parent_path = dirname( $existing_path );
			if ( $parent_path === $existing_path ) {
				return $default_dir;
			}
			array_unshift( $missing_parts, basename( $existing_path ) );
			$existing_path = $parent_path;
		}

		if ( ! is_dir( $existing_path ) ) {
			return $default_dir;
		}

		$real_existing_path = realpath( $existing_path );
		$real_content_dir   = realpath( WP_CONTENT_DIR );
		if ( false === $real_existing_path || false === $real_content_dir ) {
			return $default_dir;
		}

		$resolved_path = wp_normalize_path( $real_existing_path );
		if ( ! empty( $missing_parts ) ) {
			$resolved_path = trailingslashit( $resolved_path ) . implode( '/', $missing_parts );
		}
		$resolved_path = trailingslashit( wp_normalize_path( $resolved_path ) );

		$real_content_prefix = trailingslashit( wp_normalize_path( $real_content_dir ) );
		$real_prefix_matches = '\\' === DIRECTORY_SEPARATOR
			? 0 === stripos( $resolved_path, $real_content_prefix )
			: 0 === strpos( $resolved_path, $real_content_prefix );
		if ( ! $real_prefix_matches || $resolved_path === $real_content_prefix ) {
			return $default_dir;
		}

		$default_config_dir = self::default_cache_dir();
		$contains_default   = '\\' === DIRECTORY_SEPARATOR
			? 0 === stripos( $default_config_dir, $resolved_path )
			: 0 === strpos( $default_config_dir, $resolved_path );
		if ( ! self::paths_match( $resolved_path, $default_config_dir ) && $contains_default ) {
			return $default_dir;
		}

		return $resolved_path;
	}

	/**
	 * Returns the plugin's fixed default cache directory.
	 *
	 * @return string
	 */
	public static function default_cache_dir() {
		return trailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/cache/wp-fastlayer/' ) );
	}

	/**
	 * Normalizes an absolute path and resolves dot segments without filesystem access.
	 *
	 * @param string $path Candidate path.
	 * @return string|false Normalized path or false for an unsupported path.
	 */
	private static function normalize_cache_path( $path ) {
		$path = wp_normalize_path( $path );
		if ( preg_match( '/^[A-Za-z]:\//', $path ) ) {
			$root = substr( $path, 0, 3 );
			$rest = substr( $path, 3 );
		} elseif ( 0 === strpos( $path, '//' ) ) {
			$segments = explode( '/', trim( substr( $path, 2 ), '/' ) );
			if ( count( $segments ) < 2 ) {
				return false;
			}
			$root = '//' . array_shift( $segments ) . '/' . array_shift( $segments ) . '/';
			$rest = implode( '/', $segments );
		} elseif ( 0 === strpos( $path, '/' ) ) {
			$root = '/';
			$rest = ltrim( $path, '/' );
		} else {
			return false;
		}

		$parts = array();
		foreach ( explode( '/', $rest ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				if ( empty( $parts ) ) {
					return false;
				}
				array_pop( $parts );
				continue;
			}
			$parts[] = $part;
		}

		return $root . implode( '/', $parts );
	}

	/**
	 * Checks whether the default config points to the currently resolved cache directory.
	 *
	 * @param string $cache_dir Resolved cache directory.
	 * @return bool
	 */
	private static function cache_dir_pointer_is_valid( $cache_dir ) {
		$default_dir = self::default_cache_dir();
		$pointer     = self::read_json_file( $default_dir . 'config.json' );
		return is_array( $pointer )
			&& isset( $pointer['cache_dir'] )
			&& self::paths_match(
				self::resolve_cache_dir( $pointer['cache_dir'] ),
				trailingslashit( wp_normalize_path( $cache_dir ) )
			);
	}

	/**
	 * Compares normalized paths using the platform's case-sensitivity rules.
	 *
	 * @param string $first  First path.
	 * @param string $second Second path.
	 * @return bool
	 */
	private static function paths_match( $first, $second ) {
		return '\\' === DIRECTORY_SEPARATOR ? 0 === strcasecmp( $first, $second ) : $first === $second;
	}

	/**
	 * Writes a JSON pointer at the fixed default path for early drop-in loading.
	 *
	 * @param string $cache_dir Resolved cache directory.
	 * @return bool
	 */
	private static function write_cache_dir_pointer( $cache_dir ) {
		$cache_dir   = trailingslashit( wp_normalize_path( $cache_dir ) );
		$default_dir = self::default_cache_dir();
		if ( $cache_dir === $default_dir ) {
			return true;
		}

		if ( ! is_dir( $default_dir ) && ! wp_mkdir_p( $default_dir ) ) {
			self::record_write_failure( 'config.json', 'the cache directory pointer could not be created.' );
			return false;
		}
		self::ensure_directory_protection( $default_dir );

		if ( ! self::write_json_file( $default_dir . 'config.json', array( 'cache_dir' => $cache_dir ) ) ) {
			self::record_write_failure( 'config.json', 'the cache directory pointer could not be written to ' . $default_dir . 'config.json.' );
			return false;
		}

		return true;
	}

	/**
	 * Accurately determines if the current request or site is running over HTTPS.
	 *
	 * Handles direct SSL, reverse proxies (Cloudflare, AWS ALB, Nginx, LiteSpeed),
	 * and site configuration to prevent Mixed Content security blocking.
	 *
	 * @return bool
	 */
	public static function is_ssl() {
		if ( function_exists( 'is_ssl' ) && is_ssl() ) {
			return true;
		}

		if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) ) ) {
			return true;
		}

		if ( isset( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && 'on' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ) ) ) {
			return true;
		}

		if ( isset( $_SERVER['HTTP_CF_VISITOR'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_VISITOR'] ) ), '"scheme":"https"' ) ) {
			return true;
		}

		if ( isset( $_SERVER['REQUEST_SCHEME'] ) && 'https' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_SCHEME'] ) ) ) ) {
			return true;
		}

		if ( isset( $_SERVER['SERVER_PORT'] ) && 443 === (int) $_SERVER['SERVER_PORT'] ) {
			return true;
		}

		if ( 0 === strpos( (string) get_option( 'home', '' ), 'https://' ) || 0 === strpos( (string) get_option( 'siteurl', '' ), 'https://' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Ensures an asset URL matches the active site/request scheme (HTTPS or HTTP),
	 * preventing Mixed Content blocking by browsers when loading minified or combined assets.
	 *
	 * @param string $url          The generated asset URL to adjust.
	 * @param string $fallback_url Optional original asset URL to inherit scheme from.
	 * @return string
	 */
	public static function set_url_scheme( $url, $fallback_url = '' ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		$is_ssl = self::is_ssl() || ( '' !== $fallback_url && 0 === strpos( (string) $fallback_url, 'https://' ) );
		$scheme = $is_ssl ? 'https' : 'http';

		if ( function_exists( 'set_url_scheme' ) ) {
			return set_url_scheme( $url, $scheme );
		}

		return preg_replace( '#^https?://#i', $scheme . '://', $url );
	}

	/**
	 * Converts an internal URL into an absolute filesystem path.
	 *
	 * Every module uses this one implementation so a URL is never mapped with
	 * the wrong assumption that site_url() equals ABSPATH. The host must belong
	 * to this site, the query string and fragment are dropped, and any ".." or
	 * NUL byte aborts the conversion. The longest matching base URL (content,
	 * includes, admin, plugins, uploads, then the site root) wins, so a custom
	 * content directory or a subdirectory install maps to the right folder.
	 *
	 * @param string $url Absolute or site-relative URL.
	 * @return string|false Absolute path, or false when the URL is not a safe
	 *                      internal URL.
	 */
	public static function url_to_path( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || ! isset( $parsed['path'] ) || '' === $parsed['path'] ) {
			return false;
		}

		// A host that is not one of ours is never mapped to a local file.
		if ( ! empty( $parsed['host'] ) && ! self::url_host_is_internal( $url ) ) {
			return false;
		}

		$request_path = rawurldecode( (string) $parsed['path'] );
		if ( self::path_has_traversal( $request_path ) ) {
			return false;
		}

		// No host: resolve a site-relative path against the WordPress root.
		if ( empty( $parsed['host'] ) ) {
			$relative = ltrim( $request_path, '/' );
			if ( '' === $relative ) {
				return false;
			}
			$home_path = function_exists( 'get_home_path' ) ? get_home_path() : ( defined( 'ABSPATH' ) ? constant( 'ABSPATH' ) : '' );
			return wp_normalize_path( trailingslashit( $home_path ) . $relative );
		}

		$bases = array();

		$register_base = static function ( $base_url, $base_dir ) use ( &$bases ) {
			if ( ! is_string( $base_url ) || '' === $base_url || ! is_string( $base_dir ) || '' === $base_dir ) {
				return;
			}
			$base_path = wp_parse_url( $base_url, PHP_URL_PATH );
			$base_path = is_string( $base_path ) ? untrailingslashit( rawurldecode( $base_path ) ) : '';
			$bases[]   = array(
				'path' => $base_path,
				'dir'  => trailingslashit( wp_normalize_path( $base_dir ) ),
			);
		};

		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['error'] ) ) {
			$register_base( $upload_dir['baseurl'], $upload_dir['basedir'] );
		}

		if ( function_exists( 'get_theme_root' ) && function_exists( 'get_theme_root_uri' ) ) {
			$register_base( get_theme_root_uri(), get_theme_root() );
		}

		$plugin_dir = dirname( plugin_dir_path( FASTLAYER_FILE ) );
		$register_base( plugins_url(), $plugin_dir );

		$home_path = function_exists( 'get_home_path' ) ? get_home_path() : ( defined( 'ABSPATH' ) ? constant( 'ABSPATH' ) : '' );
		if ( '' !== $home_path ) {
			$content_dir = defined( 'WP_CONTENT_DIR' ) ? constant( 'WP_CONTENT_DIR' ) : trailingslashit( $home_path ) . 'wp-content';
			$register_base( content_url(), $content_dir );
			$inc_dir = defined( 'WPINC' ) ? trailingslashit( $home_path ) . constant( 'WPINC' ) : trailingslashit( $home_path ) . 'wp-includes';
			$register_base( includes_url(), $inc_dir );
			$register_base( admin_url(), trailingslashit( $home_path ) . 'wp-admin' );
			$register_base( site_url(), $home_path );
			$register_base( home_url(), $home_path );
		}

		$best = null;
		foreach ( $bases as $candidate ) {
			$base_path = $candidate['path'];
			if ( '' !== $base_path && $request_path !== $base_path && 0 !== strpos( $request_path, $base_path . '/' ) ) {
				continue;
			}
			if ( null === $best || strlen( $base_path ) > strlen( $best['path'] ) ) {
				$best = $candidate;
			}
		}

		if ( null === $best ) {
			return false;
		}

		$relative = ltrim( substr( $request_path, strlen( $best['path'] ) ), '/' );
		if ( '' === $relative ) {
			return untrailingslashit( $best['dir'] );
		}

		return wp_normalize_path( $best['dir'] . $relative );
	}

	/**
	 * True when a URL path contains a directory traversal or NUL byte.
	 *
	 * Backslashes are treated as separators too, so a Windows-style "..\\"
	 * segment is rejected as well as the usual "../".
	 *
	 * @param string $path URL path component.
	 * @return bool
	 */
	public static function path_has_traversal( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return true;
		}

		if ( false !== strpos( $path, "\0" ) ) {
			return true;
		}

		// Iteratively decode percent-encoding to catch multi-encoded traversal (e.g. %252e) and encoded NULs.
		$decoded_path = $path;
		for ( $i = 0; $i < 3; $i++ ) {
			if ( false === strpos( $decoded_path, '%' ) ) {
				break;
			}
			$next = rawurldecode( $decoded_path );
			if ( $next === $decoded_path ) {
				break;
			}
			$decoded_path = $next;
		}

		if ( false !== strpos( $decoded_path, "\0" ) ) {
			return true;
		}

		$segments = explode( '/', str_replace( '\\', '/', $decoded_path ) );
		foreach ( $segments as $segment ) {
			if ( '..' === $segment ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * True when a URL's host belongs to this WordPress install.
	 *
	 * @param string $url Full URL.
	 * @return bool
	 */
	public static function url_host_is_internal( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$host = strtolower( $host );
		foreach ( self::get_expected_hosts() as $expected ) {
			if ( $host === $expected ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Keeps the generated static config in sync with the options row.
	 *
	 * The two hooks pass different signatures:
	 *   add_option_fastlayer_options    ( $option, $value )
	 *   update_option_fastlayer_options ( $option, $old_value, $value )
	 *
	 * The third argument therefore holds the new value on the update path,
	 * while the second holds it on the add path. Prefer the third argument
	 * when it is an array so the update path does not write the stale value.
	 */
	public function sync_static_config( $param1, $param2 = null, $param3 = null ) {
		$value = is_array( $param3 ) ? $param3 : $param2;
		if ( is_array( $value ) && ! empty( $value ) ) {
			self::write_static_config( $value );
		}
	}

	/**
	 * Automatically starts background cache warming whenever page cache or preload is enabled.
	 *
	 * When a user turns on caching or preloading in settings, FastLayer immediately
	 * enqueues the site URLs and kicks off the background preloader so pages are
	 * warmed into static HTML without requiring manual clicks.
	 *
	 * @param mixed  $old_value Previous option array.
	 * @param mixed  $value     New option array.
	 * @param string $option    Option name ('fastlayer_options').
	 * @return void
	 */
	public function maybe_auto_preload_on_cache_enable( $old_value, $value, $option = '' ) {
		if ( ! is_array( $value ) || empty( $value['enable_cache'] ) || '1' !== (string) $value['enable_cache'] ) {
			return;
		}

		if ( empty( $value['enable_preload'] ) || '1' !== (string) $value['enable_preload'] ) {
			return;
		}

		$old_cache   = is_array( $old_value ) && ! empty( $old_value['enable_cache'] ) ? (string) $old_value['enable_cache'] : '0';
		$old_preload = is_array( $old_value ) && ! empty( $old_value['enable_preload'] ) ? (string) $old_value['enable_preload'] : '0';

		$cache_newly_enabled   = ( '1' !== $old_cache && '1' === (string) $value['enable_cache'] );
		$preload_newly_enabled = ( '1' !== $old_preload && '1' === (string) $value['enable_preload'] );

		if ( $cache_newly_enabled || $preload_newly_enabled ) {
			if ( class_exists( __NAMESPACE__ . '\\Page_Cache' ) ) {
				Page_Cache::get_instance()->preload_cache( 'auto_setting_enable' );
			}
		}
	}

	public function deactivate() {
		wp_clear_scheduled_hook( 'fastlayer_preload_cache' );
		// A batch event can be left pending when the plugin is switched off, so
		// it is cleared here too rather than firing against a disabled plugin.
		wp_clear_scheduled_hook( Page_Cache::PRELOAD_BATCH_HOOK );
		// Also clear the legacy hook names an upgraded install may still have.
		wp_clear_scheduled_hook( 'wp_fastlayer_preload_cache' );
		wp_clear_scheduled_hook( 'wp_fastlayer_preload_batch' );
		wp_clear_scheduled_hook( 'fastlayer_scheduled_db_cleanup' );
		wp_clear_scheduled_hook( 'fastlayer_download_local_fonts' );
		wp_clear_scheduled_hook( 'fastlayer_rucss_gc' );

		// Clear all cached HTML/Gzip pages and notify hosting edge caches (without re-scheduling preload).
		if ( class_exists( __NAMESPACE__ . '\\Page_Cache' ) ) {
			Page_Cache::get_instance()->clear_all_cache( false );
		}

		// Purge static config, remaining HTML/Gzip cache files, and minified bundles so no drop-in ever serves stale cache.
		self::cleanup_cache_on_deactivate();

		self::remove_advanced_cache_dropin();
		self::remove_wp_cache_constant();
		self::remove_browser_cache_htaccess_rules();
		// Clear FastLayer's WebP rewrite directives too: once the plugin is
		// unloaded the init-time self-heal can no longer run, so the WebP
		// rules would otherwise stay active. The call is guarded and
		// best-effort so a deactivation can never fatal.
		if ( class_exists( __NAMESPACE__ . '\\Webp' ) ) {
			Webp::get_instance()->remove_rewrite_rules_on_deactivate();
		}
	}

	/**
	 * Determines whether an advanced-cache.php drop-in belongs to FastLayer.
	 *
	 * Ownership is proven by the FastLayer marker written into the drop-in, by
	 * an exact match against the bundled drop-in, or by the drop-in declaring
	 * FastLayer's own cache functions. The last signal matters for installs
	 * created before the marker existed: without it those drop-ins are mistaken
	 * for a foreign plugin's, so they are never refreshed on upgrade and never
	 * removed on deactivation. Anything else is treated as foreign and is never
	 * modified or deleted.
	 */
	public static function is_our_advanced_cache_dropin( $file ) {
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return false;
		}

		$source = FASTLAYER_PATH . 'advanced-cache.php';
		if ( is_readable( $source ) && md5_file( $file ) === md5_file( $source ) ) {
			return true;
		}

		$head = (string) file_get_contents( $file );
		if ( false !== strpos( $head, self::ADVANCED_CACHE_DROPIN_MARKER ) ) {
			return true;
		}

		// A drop-in that declares FastLayer's cache functions is ours, even if
		// it predates the marker (including the legacy wp_fastlayer_* names).
		return false !== strpos( $head, 'function fastlayer_should_skip_cache' )
			|| false !== strpos( $head, 'function wp_fastlayer_should_skip_cache' );
	}

	public static function detect_foreign_advanced_cache_dropin() {
		$file = self::ADVANCED_CACHE_DROPIN;
		if ( ! is_file( $file ) || ! is_readable( $file ) || self::is_our_advanced_cache_dropin( $file ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local wp-content/advanced-cache.php header to identify a foreign drop-in.
		$head = (string) file_get_contents( $file, false, null, 0, 4096 );
		$sigs = array(
			'WP Rocket'               => array( 'WP_ROCKET', 'wp-rocket' ),
			'W3 Total Cache'          => array( 'W3TC', 'w3-total-cache' ),
			'WP Super Cache'          => array( 'WPCACHEHOME', 'wp-super-cache' ),
			'LiteSpeed Cache'         => array( 'LSCWP', 'litespeed-cache' ),
			'Breeze'                  => array( 'BREEZE_', 'breeze' ),
			'FlyingPress'             => array( 'FLYING_PRESS', 'flying-press' ),
			'WP Fastest Cache'        => array( 'WPFC', 'wp-fastest-cache' ),
			'SiteGround Optimizer'    => array( 'SG_CachePress', 'sg-cachepress' ),
			'NitroPack'               => array( 'NITROPACK', 'nitropack' ),
			'Hummingbird Performance' => array( 'WPHB_', 'hummingbird' ),
		);

		foreach ( $sigs as $label => $tokens ) {
			foreach ( $tokens as $token ) {
				if ( false !== stripos( $head, $token ) ) {
					return $label;
				}
			}
		}

		return __( 'Another caching plugin', 'fastlayer' );
	}

	/**
	 * Checks wp-config.php for WP_CACHE status and returns 'false', 'commented', 'missing', or ''.
	 *
	 * @return string
	 */
	public static function get_wp_cache_config_issue() {
		$config_file = ABSPATH . 'wp-config.php';
		$content     = self::read_wp_config( $config_file );
		if ( false === $content ) {
			return '';
		}

		if ( preg_match( '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)/mi', $content ) ) {
			return '';
		}

		if ( preg_match( '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*false\s*\)/mi', $content ) ) {
			return 'false';
		}

		if ( preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,/i', $content ) ) {
			return 'commented';
		}

		return 'missing';
	}

	public static function install_advanced_cache_dropin( $force = false ) {
		$source = FASTLAYER_PATH . 'advanced-cache.php';
		$dest   = self::ADVANCED_CACHE_DROPIN;

		if ( ! file_exists( $source ) ) {
			return false;
		}

		// Never overwrite a drop-in owned by another caching plugin unless explicitly requested.
		if ( ! $force && file_exists( $dest ) && ! self::is_our_advanced_cache_dropin( $dest ) ) {
			\fastlayer_debug_log( 'WP FastLayer: a foreign advanced-cache.php drop-in is installed; leaving it untouched.' );
			return false;
		}

		$copied = self::copy_dropin_file( $source, $dest );
		if ( ! $copied ) {
			self::record_write_failure( 'advanced-cache.php', 'could not install the FastLayer cache drop-in into wp-content/advanced-cache.php.' );
			return false;
		}

		if ( $force && function_exists( 'update_option' ) ) {
			\update_option( self::DROPIN_VERSION_OPTION, FASTLAYER_VERSION, true );
		}

		return true;
	}

	/**
	 * Copies the drop-in into wp-content without exposing a partial file.
	 *
	 * wp-content/advanced-cache.php is included by wp-settings.php at the very
	 * start of every request. A plain copy() truncates the destination before
	 * writing it, so a request that starts in that window includes a truncated
	 * PHP file and dies with a parse error. Staging next to the target and
	 * renaming keeps every other request on the old or the new file.
	 *
	 * @param string $source Bundled drop-in.
	 * @param string $dest   Installed drop-in.
	 * @return bool
	 */
	private static function copy_dropin_file( $source, $dest ) {
		// The staged name ends in .php on purpose: it lives inside wp-content,
		// and a file that a crash leaves behind must never be served as plain
		// text. PHP either executes it (it is the drop-in, which exits unless
		// ABSPATH is defined) or refuses it; it never prints the source.
		$staged = $dest . '.fastlayer-staged.php';

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a read-only wp-content is reported through record_write_failure() by the callers.
		if ( ! @copy( $source, $staged ) ) {
			\wp_delete_file( $staged );
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- must stay atomic: a non-atomic copy would let a concurrent request include a truncated drop-in.
		if ( ! @rename( $staged, $dest ) ) {
			\wp_delete_file( $staged );
			return false;
		}

		return true;
	}

	/**
	 * Refreshes an already installed drop-in once per plugin version.
	 *
	 * The drop-in is only written on activation, so an updated plugin kept
	 * serving the old copy until the user deactivated and reactivated it. The
	 * installed version is recorded in an autoloaded option, so this costs one
	 * option read per request and one file compare per version.
	 *
	 * @return void
	 */
	private function refresh_advanced_cache_dropin() {
		if ( FASTLAYER_VERSION === (string) get_option( self::DROPIN_VERSION_OPTION, '' ) ) {
			return;
		}

		$dest   = self::ADVANCED_CACHE_DROPIN;
		$source = FASTLAYER_PATH . 'advanced-cache.php';

		// Nothing installed yet (the site never activated the drop-in, or the
		// file was removed on purpose) or nothing to install from.
		if ( ! file_exists( $dest ) || ! is_readable( $source ) ) {
			\update_option( self::DROPIN_VERSION_OPTION, FASTLAYER_VERSION, true );
			return;
		}

		// A drop-in owned by another caching plugin is never touched, and the
		// version is left unrecorded so a later request tries again.
		if ( ! self::is_our_advanced_cache_dropin( $dest ) ) {
			return;
		}

		if ( md5_file( $dest ) === md5_file( $source ) ) {
			\update_option( self::DROPIN_VERSION_OPTION, FASTLAYER_VERSION, true );
			return;
		}

		if ( ! self::copy_dropin_file( $source, $dest ) || md5_file( $dest ) !== md5_file( $source ) ) {
			self::record_write_failure(
				'advanced-cache.php',
				'the installed cache drop-in could not be updated to version ' . FASTLAYER_VERSION . '. Deactivate and reactivate FastLayer to update it.'
			);
		}

		\update_option( self::DROPIN_VERSION_OPTION, FASTLAYER_VERSION, true );
	}

	public static function remove_advanced_cache_dropin() {
		$dest = self::ADVANCED_CACHE_DROPIN;
		if ( file_exists( $dest ) && self::is_our_advanced_cache_dropin( $dest ) ) {
			wp_delete_file( $dest );
		}
	}

	/**
	 * Cleans up generated cache files, static config, and minified bundles on deactivation.
	 *
	 * @return void
	 */
	public static function cleanup_cache_on_deactivate() {
		$cache_dir = wp_normalize_path( self::resolve_cache_dir( FASTLAYER_CACHE_DIR ) );
		if ( is_dir( $cache_dir ) ) {
			// Invalidate config.json immediately so any lingering drop-in refuses to serve cache.
			$config_file = $cache_dir . 'config.json';
			if ( file_exists( $config_file ) ) {
				wp_delete_file( $config_file );
			}
			$sites_file = $cache_dir . 'sites.json';
			if ( file_exists( $sites_file ) ) {
				wp_delete_file( $sites_file );
			}

			// Delete all cached HTML and Gzip files.
			foreach ( array( '*.html', '*.html.gz' ) as $pattern ) {
				$files = glob( $cache_dir . $pattern );
				if ( is_array( $files ) ) {
					foreach ( $files as $file ) {
						if ( is_file( $file ) ) {
							wp_delete_file( $file );
						}
					}
				}
			}

			// Clean up any multisite site subdirectories.
			$sites_dir = $cache_dir . 'sites/';
			if ( is_dir( $sites_dir ) ) {
				$site_files = glob( $sites_dir . '*.json' );
				if ( is_array( $site_files ) ) {
					foreach ( $site_files as $sf ) {
						if ( is_file( $sf ) ) {
							wp_delete_file( $sf );
						}
					}
				}
				self::delete_empty_directory( $sites_dir );
			}
		}

		// Prune expired minified assets (older than 24 hours); retain recent ones so active CDN caches do not break.
		self::flush_all_minified_assets( false );
	}

	/**
	 * Whether the current web server processes .htaccess files (Apache or LiteSpeed).
	 *
	 * @return bool
	 */
	public static function server_honours_htaccess() {
		$honours = false;
		if ( ! empty( $GLOBALS['is_apache'] ) ) {
			$honours = true;
		} else {
			$server_software = ( isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
			if ( '' !== $server_software && ( false !== strpos( $server_software, 'apache' ) || false !== strpos( $server_software, 'litespeed' ) ) ) {
				$honours = true;
			}
		}

		/**
		 * Filters whether FastLayer considers the web server capable of reading .htaccess files.
		 *
		 * @param bool $honours True on Apache/LiteSpeed, false otherwise.
		 */
		return (bool) apply_filters( 'fastlayer_server_honours_htaccess', $honours );
	}

	/**
	 * Whether FastLayer is allowed to modify the site-root .htaccess file.
	 *
	 * Multisite subsites never touch the shared network root .htaccess (R16).
	 *
	 * @return bool
	 */
	public static function can_modify_root_htaccess() {
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site() ) {
			return false;
		}

		return self::server_honours_htaccess();
	}

	/**
	 * Returns the absolute path to the site-root .htaccess file.
	 *
	 * @return string
	 */
	public static function get_root_htaccess_path() {
		$home_path = function_exists( 'get_home_path' ) ? get_home_path() : ( defined( 'ABSPATH' ) ? constant( 'ABSPATH' ) : '' );
		$path      = trailingslashit( (string) $home_path ) . '.htaccess';

		/**
		 * Filters the site-root .htaccess path used by FastLayer.
		 *
		 * @param string $path Absolute path to .htaccess.
		 */
		return (string) apply_filters( 'fastlayer_root_htaccess_path', $path );
	}

	/**
	 * Whether .htaccess contents contain the given marker block.
	 *
	 * @param string $contents File contents.
	 * @param string $marker   Marker name without '# BEGIN '.
	 * @return bool
	 */
	public static function contains_htaccess_marker( $contents, $marker ) {
		return is_string( $contents ) && false !== strpos( $contents, '# BEGIN ' . $marker );
	}

	/**
	 * Builds the Apache/LiteSpeed browser-caching and compression directive lines.
	 *
	 * Every directive is wrapped in an <IfModule> block so missing server modules
	 * can never trigger an HTTP 500 error.
	 *
	 * @param array $options Plugin options array.
	 * @return array<int,string>
	 */
	public static function build_browser_cache_htaccess_rules( $options ) {
		$options              = is_array( $options ) ? $options : array();
		$enable_browser_cache = isset( $options['enable_browser_cache'] ) && '1' === (string) $options['enable_browser_cache'];
		$enable_gzip          = isset( $options['enable_htaccess_gzip'] ) && '1' === (string) $options['enable_htaccess_gzip'];

		$rules = array();

		if ( $enable_browser_cache ) {
			$rules = array_merge(
				$rules,
				array(
					'<IfModule mod_expires.c>',
					'ExpiresActive On',
					'ExpiresDefault "access plus 1 month"',
					'ExpiresByType text/html "access plus 0 seconds"',
					'ExpiresByType application/xml "access plus 0 seconds"',
					'ExpiresByType text/xml "access plus 0 seconds"',
					'ExpiresByType application/json "access plus 0 seconds"',
					'ExpiresByType application/rss+xml "access plus 1 hour"',
					'ExpiresByType application/atom+xml "access plus 1 hour"',
					'ExpiresByType text/css "access plus 1 year"',
					'ExpiresByType text/javascript "access plus 1 year"',
					'ExpiresByType application/javascript "access plus 1 year"',
					'ExpiresByType application/x-javascript "access plus 1 year"',
					'ExpiresByType image/jpeg "access plus 1 year"',
					'ExpiresByType image/jpg "access plus 1 year"',
					'ExpiresByType image/png "access plus 1 year"',
					'ExpiresByType image/gif "access plus 1 year"',
					'ExpiresByType image/webp "access plus 1 year"',
					'ExpiresByType image/avif "access plus 1 year"',
					'ExpiresByType image/svg+xml "access plus 1 year"',
					'ExpiresByType image/x-icon "access plus 1 year"',
					'ExpiresByType font/woff2 "access plus 1 year"',
					'ExpiresByType font/woff "access plus 1 year"',
					'ExpiresByType font/ttf "access plus 1 year"',
					'ExpiresByType font/otf "access plus 1 year"',
					'ExpiresByType application/font-woff2 "access plus 1 year"',
					'ExpiresByType application/font-woff "access plus 1 year"',
					'ExpiresByType video/mp4 "access plus 1 year"',
					'ExpiresByType video/webm "access plus 1 year"',
					'</IfModule>',
					'<IfModule mod_headers.c>',
					'Header unset ETag',
					'<FilesMatch "\.(css|js|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf)$">',
					'Header set Cache-Control "public, max-age=31536000"',
					'</FilesMatch>',
					'</IfModule>',
					'FileETag None',
				)
			);
		}

		if ( $enable_gzip ) {
			$rules = array_merge(
				$rules,
				array(
					'<IfModule mod_deflate.c>',
					'AddOutputFilterByType DEFLATE text/plain',
					'AddOutputFilterByType DEFLATE text/html',
					'AddOutputFilterByType DEFLATE text/xml',
					'AddOutputFilterByType DEFLATE text/css',
					'AddOutputFilterByType DEFLATE text/javascript',
					'AddOutputFilterByType DEFLATE application/xml',
					'AddOutputFilterByType DEFLATE application/xhtml+xml',
					'AddOutputFilterByType DEFLATE application/rss+xml',
					'AddOutputFilterByType DEFLATE application/javascript',
					'AddOutputFilterByType DEFLATE application/x-javascript',
					'AddOutputFilterByType DEFLATE application/json',
					'AddOutputFilterByType DEFLATE image/svg+xml',
					'AddOutputFilterByType DEFLATE font/ttf',
					'AddOutputFilterByType DEFLATE font/otf',
					'AddOutputFilterByType DEFLATE application/vnd.ms-fontobject',
					'</IfModule>',
					'<IfModule mod_brotli.c>',
					'AddOutputFilterByType BROTLI_COMPRESS text/html text/plain text/xml text/css text/javascript application/javascript application/json application/xml image/svg+xml',
					'</IfModule>',
					'<IfModule mod_headers.c>',
					'Header append Vary Accept-Encoding',
					'</IfModule>',
				)
			);
		}

		/**
		 * Filters the Apache/LiteSpeed directives written under FastLayer Browser Cache.
		 *
		 * @param array<int,string> $rules   Directive lines.
		 * @param array             $options Plugin options array.
		 */
		return (array) apply_filters( 'fastlayer_browser_cache_htaccess_rules', $rules, $options );
	}

	/**
	 * Copies the current .htaccess file to the system temp directory before modifying it.
	 *
	 * @param string $htaccess_file Absolute path to .htaccess.
	 * @return bool True on backup success, false otherwise.
	 */
	private static function backup_htaccess_file( $htaccess_file ) {
		if ( ! is_file( $htaccess_file ) || ! is_readable( $htaccess_file ) ) {
			return false;
		}

		$backup_path = rtrim( sys_get_temp_dir(), '/\\' ) . '/fastlayer-htaccess-backup-' . md5( $htaccess_file ) . '.bak';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort backup before insert_with_markers().
		return (bool) @copy( $htaccess_file, $backup_path );
	}

	/**
	 * Loads the WordPress admin helpers required by insert_with_markers().
	 *
	 * @return bool True when insert_with_markers() is available.
	 */
	private static function ensure_htaccess_helpers_loaded() {
		$base_dir = defined( 'ABSPATH' ) ? constant( 'ABSPATH' ) : '';
		if ( ! function_exists( 'insert_with_markers' ) && '' !== $base_dir ) {
			$misc_file = trailingslashit( $base_dir ) . 'wp-admin/includes/misc.php';
			if ( file_exists( $misc_file ) ) {
				require_once $misc_file;
			}
		}
		if ( ! function_exists( 'get_home_path' ) && '' !== $base_dir ) {
			$file_include = trailingslashit( $base_dir ) . 'wp-admin/includes/file.php';
			if ( file_exists( $file_include ) ) {
				require_once $file_include;
			}
		}

		return function_exists( 'insert_with_markers' );
	}

	/**
	 * Installs or removes the `# BEGIN FastLayer Browser Cache` .htaccess block
	 * based on the current plugin options.
	 *
	 * @param array|null $options Optional options array; reads fastlayer_options when null.
	 * @return bool True when rules were synced or no write was needed, false on write failure.
	 */
	public static function sync_browser_cache_htaccess_rules( $options = null ) {
		if ( ! self::can_modify_root_htaccess() ) {
			return true;
		}

		if ( ! self::ensure_htaccess_helpers_loaded() ) {
			return false;
		}

		$htaccess_file = self::get_root_htaccess_path();
		if ( ! file_exists( $htaccess_file ) ) {
			return true;
		}

		if ( null === $options ) {
			$options = get_option( 'fastlayer_options', array() );
		}

		$rules = self::build_browser_cache_htaccess_rules( $options );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local .htaccess before updating markers.
		$existing   = is_readable( $htaccess_file ) ? (string) file_get_contents( $htaccess_file ) : '';
		$has_marker = self::contains_htaccess_marker( $existing, self::HTACCESS_BROWSER_CACHE_MARKER );

		if ( empty( $rules ) && ! $has_marker ) {
			return true;
		}

		if ( ! wp_is_writable( $htaccess_file ) ) {
			self::record_write_failure( '.htaccess', 'FastLayer Browser Cache rules could not be updated because ' . $htaccess_file . ' is not writable.' );
			return false;
		}

		self::backup_htaccess_file( $htaccess_file );

		if ( ! insert_with_markers( $htaccess_file, self::HTACCESS_BROWSER_CACHE_MARKER, $rules ) ) {
			self::record_write_failure( '.htaccess', 'insert_with_markers() failed while updating FastLayer Browser Cache rules in ' . $htaccess_file . '.' );
			return false;
		}

		return true;
	}

	/**
	 * Removes FastLayer Browser Cache directives from .htaccess on deactivation.
	 *
	 * @return void
	 */
	public static function remove_browser_cache_htaccess_rules() {
		try {
			self::sync_browser_cache_htaccess_rules(
				array(
					'enable_browser_cache' => '0',
					'enable_htaccess_gzip' => '0',
				)
			);
		} catch ( \Throwable $e ) {
			\fastlayer_debug_log( 'WP FastLayer: deactivation browser-cache .htaccess cleanup failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Syncs .htaccess browser cache & compression rules when fastlayer_options changes.
	 *
	 * @param mixed $first  Old value (update_option) or option name (add_option).
	 * @param mixed $second New value.
	 * @return void
	 */
	public function sync_browser_cache_htaccess_on_option_change( $first, $second = null ) {
		$new_options = is_array( $second ) ? $second : ( is_array( $first ) ? $first : null );
		if ( ! is_array( $new_options ) ) {
			return;
		}

		self::sync_browser_cache_htaccess_rules( $new_options );
	}

	/**
	 * Returns a copyable Nginx configuration snippet for browser caching and gzip
	 * when the site runs on Nginx (which does not read .htaccess).
	 *
	 * @return string
	 */
	public static function get_nginx_browser_cache_snippet() {
		return implode(
			"\n",
			array(
				'# FastLayer Browser Caching & Gzip (place inside your server { ... } block)',
				'gzip on;',
				'gzip_vary on;',
				'gzip_comp_level 6;',
				'gzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml image/svg+xml font/ttf font/otf;',
				'',
				'location ~* \.(css|js|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf)$ {',
				'    expires 1y;',
				'    add_header Cache-Control "public, max-age=31536000";',
				'    access_log off;',
				'}',
			)
		);
	}

	/**
	 * Returns a copyable Nginx configuration snippet for browser-safe static
	 * page-cache security & direct cache-dir protection.
	 *
	 * @return string
	 */
	public static function get_nginx_page_cache_snippet() {
		return implode(
			"\n",
			array(
				'# FastLayer Nginx Protection & FastCGI / Static Cache Hints (server { ... } block)',
				'location ~* ^/wp-content/cache/wp-fastlayer/ {',
				'    deny all;',
				'    return 403;',
				'}',
				'',
				'# Optional: add gzip_static on; so Nginx serves pre-compressed .gz assets directly',
				'gzip_static on;',
			)
		);
	}

	/**
	 * Reads wp-config.php and refuses anything that is not safely editable.
	 *
	 * is_writable() also returns true for a write-only file, so a config that
	 * FastLayer may write but not read reaches file_get_contents() as false.
	 * That false must never be treated as content: handing it to preg_replace()
	 * yields an empty string, which would then be written back over the config
	 * and leave the site with a zero-byte wp-config.php. Every read failure is
	 * therefore reported and the file is left untouched.
	 *
	 * @param string $config_file Absolute path to wp-config.php.
	 * @return string|false Contents, or false when the file must not be touched.
	 */
	private static function read_wp_config( $config_file ) {
		if ( ! is_file( $config_file ) ) {
			self::record_write_failure( 'wp-config.php', 'the file does not exist; it was not modified.' );
			return false;
		}

		if ( ! is_readable( $config_file ) ) {
			self::record_write_failure( 'wp-config.php', 'the file is not readable, so it was not modified.' );
			return false;
		}

		if ( ! wp_is_writable( $config_file ) ) {
			self::record_write_failure( 'wp-config.php', 'the file is not writable, so it was not modified.' );
			return false;
		}

		$content = file_get_contents( $config_file );
		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			self::record_write_failure( 'wp-config.php', 'the file could not be read, or is empty; it was not modified.' );
			return false;
		}

		if ( 0 !== strpos( $content, '<?php' ) ) {
			self::record_write_failure( 'wp-config.php', 'the file does not start with "<?php" and was left untouched.' );
			return false;
		}

		return $content;
	}

	/**
	 * Copies wp-config.php to a temporary file outside the web root before it is
	 * modified, and returns the path that was written.
	 *
	 * The copy exists only for the duration of the write and is deleted again by
	 * write_wp_config() once the result has been verified. If the write cannot be
	 * completed the copy is kept and its path is reported, so the original can be
	 * restored by hand. It is placed in the system temp directory rather than
	 * next to wp-config.php because it contains database credentials and salts,
	 * and anything in the document root may be served as plain text.
	 *
	 * @param string $config_file Absolute path to wp-config.php.
	 * @param string $content     Current contents of wp-config.php.
	 * @return string|false Absolute path of the verified backup, or false.
	 */
	private static function backup_wp_config( $config_file, $content ) {
		$temp_dir = sys_get_temp_dir();
		if ( ! is_string( $temp_dir ) || '' === trim( $temp_dir ) ) {
			self::record_write_failure( 'wp-config.php', 'the system temp directory could not be determined, so no backup was made and the file was not modified.' );
			return false;
		}

		$backup = rtrim( $temp_dir, '/\\' ) . DIRECTORY_SEPARATOR
			. 'wp-fastlayer-wp-config-' . substr( md5( $config_file . wp_rand() ), 0, 12 ) . '.bak';

		$written = file_put_contents( $backup, $content, LOCK_EX );
		if ( false === $written || strlen( $content ) !== $written ) {
			wp_delete_file( $backup );
			self::record_write_failure( 'wp-config.php', 'the backup could not be written to ' . $backup . ', so the file was not modified.' );
			return false;
		}

		$verify = file_get_contents( $backup );
		if ( ! is_string( $verify ) || $verify !== $content ) {
			wp_delete_file( $backup );
			self::record_write_failure( 'wp-config.php', 'the backup at ' . $backup . ' could not be verified, so the file was not modified.' );
			return false;
		}

		return $backup;
	}

	/**
	 * Replaces wp-config.php atomically.
	 *
	 * The new content is staged next to the original and read back before it is
	 * moved into place, so the original file is never opened for writing. A
	 * failed or partial write can therefore not leave wp-config.php empty or
	 * truncated, and a failed rename leaves the original exactly as it was.
	 *
	 * @param string $config_file Absolute path to wp-config.php.
	 * @param string $content     Full contents to write.
	 * @param string $backup      Path of the backup created for this change.
	 * @return bool True when the file on disk matches $content.
	 */
	private static function write_wp_config( $config_file, $content, $backup ) {
		// Staged in the same directory so that rename() stays within one
		// filesystem and is therefore atomic.
		//
		// The staged file sits in the document root, so its name ends in .php:
		// a crash between the write and the rename must not leave a copy of
		// wp-config.php that a web server would serve as text (it holds the
		// database credentials and the salts). As a .php file it is executed
		// instead, which produces no output rather than the source.
		$staged = $config_file . '.fastlayer-staged.php';

		$written = file_put_contents( $staged, $content, LOCK_EX );
		if ( false === $written || strlen( $content ) !== $written ) {
			wp_delete_file( $staged );
			self::record_write_failure( 'wp-config.php', 'the updated file could not be staged, so wp-config.php was left unchanged.' );
			return false;
		}

		$verify = file_get_contents( $staged );
		if ( ! is_string( $verify ) || $verify !== $content ) {
			wp_delete_file( $staged );
			self::record_write_failure( 'wp-config.php', 'the staged file did not match the intended content, so wp-config.php was left unchanged.' );
			return false;
		}

        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Must stay atomic: WP_Filesystem::move() can fall back to a non-atomic copy+delete that could truncate wp-config.php; the staged file is already verified above.
		if ( ! @rename( $staged, $config_file ) ) {
			wp_delete_file( $staged );
			self::record_write_failure( 'wp-config.php', 'the staged file could not be moved into place, so wp-config.php was left unchanged.' );
			return false;
		}

		$final = file_get_contents( $config_file );
		if ( ! is_string( $final ) || $final !== $content ) {
			self::record_write_failure( 'wp-config.php', 'the file on disk does not match what was written. Restore the original from ' . $backup . '.' );
			return false;
		}

		// Only now is the backup redundant.
		wp_delete_file( $backup );
		return true;
	}

	public static function add_wp_cache_constant( $force_enable = false ) {
		$config_file = ABSPATH . 'wp-config.php';
		$content     = self::read_wp_config( $config_file );
		if ( false === $content ) {
			return false;
		}

		// A WP_CACHE define that is already present belongs to WordPress core,
		// to a manual edit, or to another caching plugin. Never rewrite it unless
		// the site administrator explicitly clicks the one-click takeover action.
		//
		// The active check is anchored to the start of a line, so a commented
		// out copy (// define( 'WP_CACHE', true ); -- a very common leftover
		// from tutorials) does not count as present. It used to match anywhere
		// in the file, which left those sites with no WP_CACHE define at all
		// and therefore no page cache, silently.
		$active_true_define = '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)/mi';
		if ( preg_match( $active_true_define, $content ) ) {
			return true;
		}

		$active_define = '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,/m';
		$define        = "define( 'WP_CACHE', true ); // " . self::WP_CACHE_OWNER_MARKER;
		$new_content   = null;

		if ( ! $force_enable ) {
			if ( preg_match( $active_define, $content ) ) {
				return false;
			}

			if ( preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,/', $content ) ) {
				self::record_write_failure(
					'wp-config.php',
					'a commented-out define( \'WP_CACHE\', true ); was found in wp-config.php. It counts as a manual edit, so FastLayer did not add its own line and page caching cannot work until that line is uncommented or removed.'
				);
				return false;
			}
		} elseif ( preg_match( '/^[ \t]*(?:\/\/[ \t]*)?define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,[^\r\n]*;/mi', $content ) ) {
			$new_content = preg_replace(
				'/^[ \t]*(?:\/\/[ \t]*)?define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,[^\r\n]*/mi',
				$define,
				$content,
				1
			);
		}

		if ( null === $new_content ) {
			$marker = "/* That's all, stop editing! Happy publishing. */";
			$pos    = strpos( $content, $marker );
			if ( false === $pos ) {
				if ( $force_enable && preg_match( '/^[ \t]*require_once\b[^\n]*wp-settings\.php/m', $content, $req_match, PREG_OFFSET_CAPTURE ) ) {
					$pos = (int) $req_match[0][1];
				} else {
					self::record_write_failure( 'wp-config.php', 'the "' . $marker . '" comment was not found, so WP_CACHE was not added. Add define( \'WP_CACHE\', true ); above that comment manually.' );
					return false;
				}
			}

			$new_content = substr_replace( $content, $define . "\n\n", $pos, 0 );
		}

		if ( ! is_string( $new_content ) || '' === trim( $new_content ) || 0 !== strpos( $new_content, '<?php' ) ) {
			return false;
		}

		$backup = self::backup_wp_config( $config_file, $content );
		if ( false === $backup ) {
			return false;
		}

		return self::write_wp_config( $config_file, $new_content, $backup );
	}

	/**
	 * Removes the WP_CACHE constant, but only the exact definition that
	 * FastLayer inserted itself.
	 *
	 * The ownership marker is mandatory in the pattern, so a WP_CACHE define
	 * written by WordPress core, a manual edit, or another caching plugin is
	 * never matched and never removed. Installs created before the marker
	 * existed therefore leave their constant in place, which is the safe
	 * outcome: the constant is not ours to delete.
	 */
	public static function remove_wp_cache_constant() {
		$config_file = ABSPATH . 'wp-config.php';
		$content     = self::read_wp_config( $config_file );
		if ( false === $content ) {
			return;
		}

		$pattern     = '/\r?\n[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)\s*;[^\n]*'
			. preg_quote( self::WP_CACHE_OWNER_MARKER, '/' ) . '[^\n]*(\r?\n)*/';
		$new_content = preg_replace( $pattern, "\n", $content );
		if ( null === $new_content || $new_content === $content ) {
			return;
		}

		// A removal must never leave a config that WordPress cannot boot from.
		if ( '' === trim( $new_content ) || 0 !== strpos( $new_content, '<?php' ) ) {
			self::record_write_failure( 'wp-config.php', 'the WP_CACHE definition was not removed because the result would not have been a usable config file.' );
			return;
		}

		$backup = self::backup_wp_config( $config_file, $content );
		if ( false === $backup ) {
			return;
		}

		self::write_wp_config( $config_file, $new_content, $backup );
	}

	/**
	 * Blocks direct web access to a directory FastLayer owns.
	 *
	 * The page cache files and the debug log are only ever read from PHP, never
	 * requested by a browser, so the whole directory can be denied outright. The
	 * index.php stops directory listings on any server that runs PHP, and it is
	 * the only protection available under nginx or IIS, which never read
	 * .htaccess. On Apache and LiteSpeed the .htaccess closes the gap for
	 * requests that do not resolve to index.php.
	 *
	 * The server directives are wrapped in <IfModule> guards because a
	 * directive the running server does not understand raises a 500, which
	 * would be worse than the exposure it prevents. mod_authz_core carries
	 * "Require" on Apache 2.4, and the legacy "Order"/"Deny" pair applies only
	 * when it is absent on Apache 2.2.
	 */
	private static function ensure_directory_protection( $dir ) {
		$dir = trailingslashit( wp_normalize_path( $dir ) );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}

		$index_file = $dir . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			@file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}

		$htaccess_file = $dir . '.htaccess';
		$marker        = 'WP FastLayer protected directory';
		$rules         = "# {$marker}. Denies direct web access; these files are read from PHP only.\n"
			. "<IfModule mod_authz_core.c>\n"
			. "Require all denied\n"
			. "</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n"
			. "Order allow,deny\n"
			. "Deny from all\n"
			. "</IfModule>\n";

		$current      = file_exists( $htaccess_file ) ? (string) file_get_contents( $htaccess_file ) : '';
		$legacy_rules = "Deny from all\nRequire all denied\n";

		// Write when missing, refresh when the file is FastLayer's own (either
		// carrying the marker or the exact legacy string written before), and
		// leave a hand-edited .htaccess untouched.
		$is_ours = ( '' === $current || $legacy_rules === $current || false !== strpos( $current, $marker ) );
		if ( $is_ours && $current !== $rules ) {
			@file_put_contents( $htaccess_file, $rules, LOCK_EX );
		}
	}

	private function create_cache_directory() {
		$cache_dir = self::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		if ( ! file_exists( $cache_dir ) ) {
			wp_mkdir_p( $cache_dir );
		}

		self::ensure_directory_protection( $cache_dir );
	}


	/**
	 * Returns an initialised WP_Filesystem instance, or false when unavailable.
	 *
	 * Initialised once per request and cached, because WP_Filesystem() performs
	 * a write test on every call.
	 *
	 * @return \WP_Filesystem_Base|false
	 */
	private static function get_filesystem() {
		static $filesystem = null;

		if ( null !== $filesystem ) {
			return $filesystem;
		}

		$filesystem = false;
		global $wp_filesystem;

		if ( ! ( $wp_filesystem instanceof \WP_Filesystem_Base ) ) {
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				$home_path       = function_exists( 'get_home_path' ) ? get_home_path() : ( defined( 'ABSPATH' ) ? constant( 'ABSPATH' ) : '' );
				$filesystem_file = trailingslashit( $home_path ) . 'wp-admin/includes/file.php';
				if ( ! file_exists( $filesystem_file ) ) {
					return $filesystem;
				}
				require_once $filesystem_file;
			}

			if ( ! WP_Filesystem() ) {
				return $filesystem;
			}
		}

		if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
			$filesystem = $wp_filesystem;
		}

		return $filesystem;
	}

	/**
	 * Removes an empty directory through the WordPress filesystem API.
	 *
	 * rmdir() is not called directly: WP_Filesystem is the supported filesystem
	 * abstraction (and what the WordPress.org Plugin Check expects). When the
	 * filesystem cannot be initialised the directory is left in place rather
	 * than falling back to a raw PHP call.
	 *
	 * @param string $directory Absolute path to the (empty) directory.
	 * @return bool True when the directory was removed.
	 */
	public static function delete_empty_directory( $directory ) {
		$directory = wp_normalize_path( (string) $directory );
		if ( '' === $directory || ! is_dir( $directory ) ) {
			return false;
		}

		$filesystem = self::get_filesystem();
		if ( false === $filesystem ) {
			return false;
		}

		return (bool) $filesystem->rmdir( $directory );
	}

	private function create_logs_directory() {
		// Actively clean up any legacy public log files in uploads/ to prevent direct HTTP access on Nginx.
		$upload_dir            = wp_upload_dir();
		$legacy_upload_log_dir = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-logs/';
		if ( is_dir( $legacy_upload_log_dir ) ) {
			$legacy_upload_log = $legacy_upload_log_dir . 'performance.log';
			if ( file_exists( $legacy_upload_log ) ) {
				wp_delete_file( $legacy_upload_log );
			}
			foreach ( array( '.htaccess', 'index.php' ) as $protection_file ) {
				$p_file = $legacy_upload_log_dir . $protection_file;
				if ( file_exists( $p_file ) ) {
					wp_delete_file( $p_file );
				}
			}
			self::delete_empty_directory( $legacy_upload_log_dir );
		}

		$old_log_dir = FASTLAYER_PATH . 'logs/';
		if ( is_dir( $old_log_dir ) ) {
			$old_log_file = $old_log_dir . 'performance.log';
			if ( file_exists( $old_log_file ) ) {
				wp_delete_file( $old_log_file );
			}
			self::delete_empty_directory( $old_log_dir );
		}
	}

	public function log( $message, $type = 'info' ) {
		if ( ! $this->is_debug_mode ) {
			return;
		}

		\fastlayer_debug_log( sprintf( '[WP FastLayer] [%s] %s', strtoupper( $type ), $message ) );
	}
}
