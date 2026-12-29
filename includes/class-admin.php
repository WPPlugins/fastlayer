<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {
	const REVIEW_NOTICE_OPTION = 'fastlayer_review_notice';
	const REVIEW_URL           = 'https://wordpress.org/support/plugin/fastlayer/reviews/#new-post';

	private const OPTION_PARENTS = array(
		'enable_minify',
		'enable_minify_css',
		'enable_minify_js',
		'enable_js_smart_delay',
		'enable_css_remove_unused',
		'enable_css_delivery',
		'enable_smart_lcp_optimization',
		'enable_imagekit_cdn',
		'enable_lazyload',
		'enable_woocommerce_turbo',
		'enable_google_fonts_display',
		'enable_preload_fonts',
		'enable_lqip_placeholders',
		'enable_cdn',
	);

	private const MERGED_TOGGLES = array(
		'enable_css_remove_unused' => 'enable_rucss',
		'enable_css_inline'        => 'enable_critical_css',
	);

	private static $instance       = null;
	private $option_name           = 'fastlayer_options';
	private $review_notice_screens = array();

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// WordPress can reject unregistered page slugs before admin_init.
		add_action( 'admin_menu', array( $this, 'redirect_legacy_settings_page' ), 1 );
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_initialize_review_notice' ) );
		add_action( 'admin_notices', array( $this, 'render_review_notice' ) );
		add_action( 'wp_ajax_fastlayer_review_notice', array( $this, 'ajax_review_notice' ) );
		add_action( 'admin_post_fastlayer_review_notice', array( $this, 'handle_review_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FASTLAYER_FILE ), array( $this, 'add_plugin_action_links' ) );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: Admin constructor running, admin_menu hook added.' );
		}
		add_action( 'admin_init', array( $this, 'redirect_legacy_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_on_activation' ) );
		add_action( 'admin_post_fastlayer_apply_preset', array( $this, 'apply_performance_preset' ) );
		add_action( 'admin_post_fastlayer_reset_safe_mode', array( $this, 'reset_safe_mode_settings' ) );
		add_action( 'admin_post_fastlayer_restore_backup', array( $this, 'handle_restore_backup_snapshot' ) );
		add_action( 'admin_post_fastlayer_takeover_dropin', array( $this, 'handle_takeover_dropin' ) );
		add_action( 'admin_post_fastlayer_takeover_plugins', array( $this, 'handle_takeover_plugins' ) );
		add_action( 'admin_post_fastlayer_clear_cache', array( $this, 'clear_cache' ) );
		add_action( 'wp_ajax_fastlayer_clear_cache_ajax', array( $this, 'ajax_clear_cache' ) );
		add_action( 'wp_ajax_fastlayer_apply_preset_ajax', array( $this, 'ajax_apply_performance_preset' ) );
		add_action( 'wp_ajax_fastlayer_fetch_pagespeed', array( $this, 'ajax_fetch_pagespeed' ) );
		add_action( 'admin_post_fastlayer_cache_debug_test', array( $this, 'handle_cache_debug_test' ) );
		add_action( 'admin_post_fastlayer_manual_preload', array( $this, 'manual_preload' ) );
		add_action( 'admin_post_fastlayer_enable_automatic_warming', array( $this, 'enable_automatic_warming' ) );
		add_action( 'admin_post_fastlayer_enable_autopilot', array( $this, 'enable_autopilot' ) );
		add_action( 'admin_post_fastlayer_enable_boost', array( $this, 'enable_boost' ) );
		add_action( 'admin_post_fastlayer_enable_page_cache', array( $this, 'enable_page_cache' ) );
		add_action( 'wp_ajax_fastlayer_manual_preload_ajax', array( $this, 'ajax_manual_preload' ) );
		add_action( 'admin_post_fastlayer_test_imagekit', array( $this, 'test_imagekit_connection' ) );
		add_action( 'admin_post_fastlayer_generate_image_debug_report', array( $this, 'generate_image_debug_report' ) );
		add_action( 'admin_post_fastlayer_download_image_debug_report', array( $this, 'download_image_debug_report' ) );
		add_action( 'admin_post_fastlayer_generate_critical_css', array( $this, 'generate_critical_css' ) );
		add_action( 'admin_post_fastlayer_bulk_webp', array( $this, 'bulk_generate_webp' ) );
		add_action( 'admin_post_fastlayer_export_settings', array( $this, 'handle_export_settings' ) );
		add_action( 'admin_post_fastlayer_import_settings', array( $this, 'handle_import_settings' ) );
		add_action( 'admin_post_fastlayer_cloudflare_dev_mode', array( $this, 'handle_cloudflare_dev_mode' ) );
		add_action( 'admin_post_fastlayer_test_cloudflare', array( $this, 'handle_test_cloudflare_connection' ) );
		add_action( 'admin_post_fastlayer_test_varnish', array( $this, 'handle_test_varnish_connection' ) );
		add_action( 'admin_post_fastlayer_sync_local_fonts', array( $this, 'handle_sync_local_fonts' ) );
		add_action( 'admin_post_fastlayer_clear_local_fonts', array( $this, 'handle_clear_local_fonts' ) );
		add_action( 'admin_post_fastlayer_clear_rucss_cache', array( $this, 'handle_clear_rucss_cache' ) );
		add_action( 'admin_post_fastlayer_scan_fonts', array( $this, 'handle_scan_fonts' ) );
		add_action( 'admin_post_fastlayer_scan_assets', array( $this, 'handle_scan_assets' ) );
		add_action( 'wp_ajax_fastlayer_dismiss_onboarding', array( $this, 'ajax_dismiss_onboarding' ) );
		add_action( 'wp_ajax_fastlayer_bulk_webp_batch', array( $this, 'ajax_bulk_generate_webp_batch' ) );
		add_action( 'wp_ajax_fastlayer_webp_summary', array( $this, 'ajax_get_webp_summary' ) );
		add_action( 'wp_ajax_fastlayer_webp_last_run', array( $this, 'ajax_save_webp_last_run' ) );
		add_action( 'wp_ajax_fastlayer_preload_status', array( $this, 'ajax_get_preload_status' ) );
		add_action( 'current_screen', array( $this, 'setup_admin_notice_suppression' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_head', array( $this, 'print_admin_theme_bootstrap' ) );
		add_action( 'wp_ajax_fastlayer_deactivation_feedback', array( $this, 'ajax_deactivation_feedback' ) );
		add_action( 'wp_ajax_fastlayer_toggle_health_pillar', array( $this, 'ajax_toggle_health_pillar' ) );
		add_action( 'admin_footer-plugins.php', array( $this, 'render_deactivation_feedback_modal' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_page_optimization_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_page_optimization_meta_box' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_post_list_optimization_columns' ) );
		add_action( 'admin_head-edit.php', array( $this, 'print_post_list_column_css' ) );
	}

	private function get_menu_title() {
		return defined( 'FASTLAYER_WHITE_LABEL' ) && FASTLAYER_WHITE_LABEL ? __( 'Performance', 'fastlayer' ) : __( 'FastLayer', 'fastlayer' );
	}

	public function add_menu_page() {
		$title                       = $this->get_menu_title();
		$this->review_notice_screens = array( add_menu_page( $title, $title, 'manage_options', 'wp-fastlayer', array( $this, 'render_settings_page' ), 'dashicons-performance', 100 ) );
	}

	/**
	 * Initializes site-local review timing without loading it on front-end requests.
	 */
	public static function initialize_review_notice() {
		if ( false === get_option( self::REVIEW_NOTICE_OPTION ) ) {
			add_option( self::REVIEW_NOTICE_OPTION, self::default_review_notice_state(), '', false );
		}
	}

	/**
	 * Initializes existing installations on the first ordinary admin request.
	 */
	public function maybe_initialize_review_notice() {
		if ( ! wp_doing_ajax() && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			self::initialize_review_notice();
		}
	}

	private static function default_review_notice_state() {
		return array(
			'first_seen'    => time(),
			'snoozed_until' => 0,
			'dismissed'     => false,
		);
	}

	/**
	 * Checks whether a preload state contains a raw loopback error.
	 *
	 * @param array $state Preload job state.
	 * @return bool
	 */
	private function has_preload_loopback_error( $state ) {
		if ( ! is_array( $state ) ) {
			return false;
		}

		if ( isset( $state['message'] ) && $this->is_preload_loopback_error( $state['message'] ) ) {
			return true;
		}

		foreach ( $state['errors'] ?? array() as $error ) {
			if ( is_array( $error ) && isset( $error['reason'] ) && $this->is_preload_loopback_error( $error['reason'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Uses site-local state and a page registered by this plugin to gate the notice.
	 */
	public function render_review_notice() {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $screen->id, $this->review_notice_screens, true ) ) {
			return;
		}

		$state   = get_option( self::REVIEW_NOTICE_OPTION );
		$options = get_option( $this->option_name, array() );
		$now     = time();
		if ( ! is_array( $state ) || empty( $state['first_seen'] ) || (int) $state['first_seen'] > $now - 14 * DAY_IN_SECONDS ||
			! empty( $state['dismissed'] ) || (int) ( $state['snoozed_until'] ?? 0 ) > $now || '1' !== (string) ( $options['enable_cache'] ?? '0' ) ) {
			return;
		}
		?>
		<div class="notice notice-info is-dismissible wpfastlayer-notice" id="fastlayer-review-notice">
			<p><?php esc_html_e( 'If FastLayer has helped your site, a review on WordPress.org can help others find it.', 'fastlayer' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" rel="noopener noreferrer" data-wpfl-review-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
				<input type="hidden" name="action" value="fastlayer_review_notice">
				<?php wp_nonce_field( 'fastlayer_review_notice', 'fastlayer_review_nonce' ); ?>
				<p>
					<a href="<?php echo esc_url( self::REVIEW_URL ); ?>" target="_blank" rel="noopener noreferrer" data-wpfl-review-link hidden><?php esc_html_e( 'Leave a review', 'fastlayer' ); ?></a>
					<button type="submit" class="button button-link" name="choice" value="review" formtarget="_blank" data-wpfl-review-fallback><?php esc_html_e( 'Leave a review', 'fastlayer' ); ?></button>
					<button type="submit" class="button button-link" name="choice" value="later"><?php esc_html_e( 'Maybe later', 'fastlayer' ); ?></button>
					<button type="submit" class="button button-link" name="choice" value="done"><?php esc_html_e( 'I already did', 'fastlayer' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Processes a permitted review notice choice over AJAX.
	 */
	public function ajax_review_notice() {
		$choice = $this->get_review_notice_choice();
		if ( false === $choice ) {
			wp_send_json_error( null, 403 );
		}

		$this->save_review_notice_choice( $choice );
		wp_send_json_success();
	}

	/**
	 * Handles the form submission when the admin script is unavailable.
	 */
	public function handle_review_notice() {
		$choice = $this->get_review_notice_choice();
		if ( false === $choice ) {
			wp_die( esc_html__( 'The review notice preference could not be saved.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}

		$this->save_review_notice_choice( $choice );
		if ( 'review' === $choice ) {
			// Permit only the fixed review destination for this response.
			add_filter(
				'allowed_redirect_hosts',
				static function ( $hosts ) {
					$hosts[] = 'wordpress.org';
					return $hosts;
				}
			);
			wp_safe_redirect( self::REVIEW_URL );
			exit;
		}

		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'admin.php?page=wp-fastlayer' ) );
		exit;
	}

	/**
	 * Validates the local POST shared by both notice handlers.
	 *
	 * @return string|false Allowed choice, or false when the request is invalid.
	 */
	private function get_review_notice_choice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ||
			! isset( $_POST['fastlayer_review_nonce'] ) || ! is_string( $_POST['fastlayer_review_nonce'] ) ||
			! check_ajax_referer( 'fastlayer_review_notice', 'fastlayer_review_nonce', false ) ) {
			return false;
		}

		$choice = isset( $_POST['choice'] ) && is_string( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		return in_array( $choice, array( 'review', 'later', 'done' ), true ) ? $choice : false;
	}

	/**
	 * Stores the preference for this site only.
	 *
	 * @param string $choice Validated notice choice.
	 */
	private function save_review_notice_choice( $choice ) {
		$state = get_option( self::REVIEW_NOTICE_OPTION );
		$state = is_array( $state ) ? $state : self::default_review_notice_state();
		if ( ! empty( $state['dismissed'] ) ) {
			return;
		}

		update_option(
			self::REVIEW_NOTICE_OPTION,
			array(
				'first_seen'    => ! empty( $state['first_seen'] ) ? (int) $state['first_seen'] : time(),
				'snoozed_until' => 'later' === $choice ? time() + 30 * DAY_IN_SECONDS : 0,
				'dismissed'     => 'later' !== $choice,
			),
			false
		);
	}

	public function register_settings() {
		register_setting( $this->option_name, $this->option_name, array( $this, 'sanitize_options' ) );
	}

	/**
	 * Redirects single-plugin activations to the FastLayer Dashboard with the
	 * Safety Backup & Quick Setup onboarding modal open.
	 */
	public function maybe_redirect_on_activation() {
		if ( ! get_transient( 'fastlayer_activation_redirect' ) ) {
			return;
		}

		delete_transient( 'fastlayer_activation_redirect' );

		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || is_network_admin() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- standard WordPress bulk activation query flag check.
		if ( isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer' ) );
		exit;
	}

	public function setup_admin_notice_suppression( $screen ) {
		if ( ! $this->is_fastlayer_admin_screen( $screen ) ) {
			return;
		}

		// Use CSS instead of removing notice callbacks so that only third-party
		// admin notices are hidden on WP FastLayer screens.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_notice_scope_css' ) );
	}

	public function enqueue_admin_notice_scope_css() {
		wp_register_style( 'fastlayer-admin-notice-scope', false, array(), FASTLAYER_VERSION );
		wp_enqueue_style( 'fastlayer-admin-notice-scope' );
		wp_add_inline_style(
			'fastlayer-admin-notice-scope',
			'.wrap .notice:not(.wpfastlayer-notice), .wrap .update-nag, .wrap .notice-warning:not(.wpfastlayer-notice), .wrap .notice-info:not(.wpfastlayer-notice) { display: none !important; }'
		);
	}

	private function is_fastlayer_admin_screen( $screen ) {
		if ( ! is_object( $screen ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		}
		return $screen && in_array( $screen->id, $this->review_notice_screens, true );
	}

	/**
	 * Matches the hook returned by WordPress when registering the settings page.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return bool
	 */
	private function is_fastlayer_admin_hook( $hook ) {
		return in_array( $hook, $this->review_notice_screens, true );
	}

	/**
	 * Resolves the colour scheme before the stylesheet paints.
	 *
	 * The admin stylesheet ships a dark variant under `[data-wpfl-theme="dark"]`,
	 * but nothing ever set that attribute, so the dark theme was unreachable.
	 * The preference is stored per browser and defaults to light.
	 *
	 * @return void
	 */
	public function print_admin_theme_bootstrap() {
		if ( ! $this->is_fastlayer_admin_screen( null ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$script = "(function(){try{var p=localStorage.getItem('fastlayer-admin-theme');"
			. "var t=p==='dark'?'dark':'light';"
			. "document.documentElement.setAttribute('data-wpfl-theme',t);"
			. 'document.documentElement.style.colorScheme=t;}catch(e){}})();';

		wp_print_inline_script_tag( $script );
	}

	public function add_plugin_action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=wp-fastlayer' ) ),
			esc_html__( 'Settings', 'fastlayer' )
		);

		array_unshift( $links, $settings_link );
		return $links;
	}

	public function handle_cache_debug_test() {
		check_admin_referer( 'fastlayer_cache_debug_test_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$cache_dir = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
		$result    = array(
			'cache_dir' => wp_normalize_path( $cache_dir ),
			'writable'  => false,
			'write'     => 'not_attempted',
			'read'      => 'not_attempted',
			'delete'    => 'not_attempted',
			'detail'    => '',
			'timestamp' => time(),
		);

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: cache debug test started. dir=' . wp_normalize_path( $cache_dir ) );
		}

		if ( ! is_dir( $cache_dir ) ) {
			$result['detail'] = 'Cache directory does not exist.';
		} else {
			$result['writable'] = wp_is_writable( $cache_dir );
			$test_file          = trailingslashit( wp_normalize_path( $cache_dir ) ) . '_admin_cache_debug_' . wp_rand() . '.tmp';
			$written            = @file_put_contents( $test_file, 'wp-fastlayer-admin-debug', LOCK_EX );
			$result['write']    = false === $written ? 'failed' : 'success';
			$result['detail']   = 'write_bytes=' . ( false === $written ? '0' : $written );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				\fastlayer_debug_log( 'WP FastLayer: cache debug test write result=' . $result['write'] . ' ; file=' . basename( $test_file ) . ' ; dir=' . wp_normalize_path( $cache_dir ) );
			}
			if ( false !== $written && file_exists( $test_file ) ) {
				$result['read'] = @file_get_contents( $test_file ) === 'wp-fastlayer-admin-debug' ? 'success' : 'mismatch';
				// wp_delete_file() is the recommended replacement for unlink().
				// It has no reliable return value before WordPress 6.7, so the
				// outcome is verified by checking whether the file still exists.
				wp_delete_file( $test_file );
				$result['delete'] = file_exists( $test_file ) ? 'failed' : 'success';
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					\fastlayer_debug_log( 'WP FastLayer: cache debug test read=' . $result['read'] . ' ; delete=' . $result['delete'] );
				}
			}
		}

		set_transient( 'fastlayer_cache_debug_test_result', $result, 300 );

		$redirect_url = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wp-fastlayer&tab=boost' );
		$redirect_url = add_query_arg( 'cache_debug_test', '1', $redirect_url );
		wp_safe_redirect( $redirect_url );
		exit;
	}

	public function sanitize_options( $input ) {
		$defaults         = Bootstrap::get_default_options();
		$existing_options = wp_parse_args( get_option( $this->option_name, array() ), $defaults );
		$sanitized        = $existing_options;
		$input            = is_array( $input ) ? $input : array();
		// Only submissions from a combined control link its two stored keys.
		foreach ( self::MERGED_TOGGLES as $primary => $alias ) {
			if ( 'wpfl-merged' === ( $input[ $alias ] ?? '' ) && isset( $input[ $primary ] ) ) {
				$input[ $alias ] = $input[ $primary ];
			}
		}

		$checkbox_fields = array(
			'enable_cache',
			'enable_cache_gzip',
			'enable_logged_in_cache',
			'enable_mobile_cache',
			'ignore_php_session_cache_block',
			'enable_browser_cache',
			'enable_htaccess_gzip',
			'enable_cloudflare_addon',
			'enable_varnish_addon',
			'enable_speculation_rules',
			'enable_preload',
			'enable_instant_click',
			'enable_minify',
			'enable_minify_css',
			'enable_minify_js',
			'enable_lazyload',
			'enable_lazyload_iframes',
			'enable_lazyload_videos',
			'enable_lazyload_bg_images',
			'enable_youtube_facade',
			'enable_vimeo_facade',
			'enable_image_dimensions',
			'enable_smart_lcp_optimization',
			'enable_lcp_preload',
			'enable_lcp_hero_background',
			'enable_lcp_debug_mode',
			'enable_webp',
			'enable_bulk_webp_generation',
			'enable_image_delivery',
			'enable_progressive_image_loading',
			'enable_lqip_placeholders',
			'enable_css_combine',
			'enable_css_remove_comments',
			'enable_css_remove_unused',
			'enable_smart_gutenberg_css_optimization',
			'enable_google_fonts_display',
			'enable_google_fonts_preconnect',
			'enable_google_fonts_combine',
			'enable_google_fonts_local',
			'enable_local_font_display_swap',
			'enable_elementor_icon_font_swap',
			'enable_preload_fonts',
			'enable_disable_dashicons',
			'enable_css_inline',
			'enable_css_delivery',
			'enable_critical_css',
			'enable_auto_critical_css',
			'enable_rucss',
			'enable_rucss_external',
			'enable_html_remove_comments',
			'enable_html_remove_whitespace',
			'enable_html_preserve_gutenberg_comments',
			'enable_js_combine',
			'enable_js_remove_comments',
			'enable_js_defer',
			'enable_js_async',
			'enable_js_safe_mode',
			'enable_js_smart_delay',
			'enable_js_delay_inline',
			'enable_js_delay_click_replay',
			'enable_js_smart_delay_debug',
			'debug_mode',
			'enable_cdn',
			'enable_imagekit_cdn',
			'imagekit_auto_quality',
			'imagekit_auto_format',
			'imagekit_runtime_correction',
			'imagekit_debug_overlay',
			'enable_script_manager',
			'enable_woocommerce_turbo',
			'wc_disable_cart_fragments',
			'wc_dequeue_styles_non_shop',
			'wc_defer_scripts',
			'enable_disable_xmlrpc',
			'enable_hide_wp_version',
			'enable_disable_self_pingbacks',
			'enable_security_headers',
			'enable_permissions_policy_header',
			'enable_block_bad_queries',
			'enable_block_user_enumeration',
			'enable_disable_application_passwords',
			'enable_disable_emojis',
			'enable_disable_oembeds',
			'enable_disable_jquery_migrate',
			'enable_clean_wp_head',
			'db_clean_post_revisions',
			'db_clean_trashed_posts',
			'db_clean_spam_comments',
			'db_clean_auto_drafts',
			'db_clean_all_transients',
			'db_clean_duplicated_postmeta',
			'db_clean_duplicated_commentmeta',
			'db_clean_duplicated_usermeta',
			'db_clean_duplicated_termmeta',
			'db_clean_expired_transients',
			'db_clean_oembed_cache',
			'db_clean_orphaned_postmeta',
			'db_clean_orphaned_usermeta',
			'db_clean_orphaned_termmeta',
			'db_clean_orphaned_commentmeta',
		);

		foreach ( $checkbox_fields as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$sanitized[ $field ] = '1' === (string) $input[ $field ] ? '1' : '0';
			}
		}

		if ( isset( $sanitized['enable_js_defer'] ) && '1' === $sanitized['enable_js_defer'] ) {
			$sanitized['enable_js_combine'] = '0';
		}

		if ( isset( $sanitized['enable_js_smart_delay'] ) && '1' === $sanitized['enable_js_smart_delay'] ) {
			$sanitized['enable_js_async']   = '0';
			$sanitized['enable_js_combine'] = '0';
		}

		$sanitized['cache_expiration']          = isset( $input['cache_expiration'] ) ? absint( $input['cache_expiration'] ) : ( isset( $existing_options['cache_expiration'] ) ? $existing_options['cache_expiration'] : 10 );
		$sanitized['exclude_urls']              = isset( $input['exclude_urls'] ) ? sanitize_textarea_field( $input['exclude_urls'] ) : ( isset( $existing_options['exclude_urls'] ) ? $existing_options['exclude_urls'] : '' );
		$sanitized['exclude_cookies']           = isset( $input['exclude_cookies'] ) ? sanitize_textarea_field( $input['exclude_cookies'] ) : ( isset( $existing_options['exclude_cookies'] ) ? $existing_options['exclude_cookies'] : '' );
		$sanitized['exclude_user_agents']       = isset( $input['exclude_user_agents'] ) ? sanitize_textarea_field( $input['exclude_user_agents'] ) : ( isset( $existing_options['exclude_user_agents'] ) ? $existing_options['exclude_user_agents'] : '' );
		$sanitized['always_purge_urls']         = isset( $input['always_purge_urls'] ) ? sanitize_textarea_field( $input['always_purge_urls'] ) : ( isset( $existing_options['always_purge_urls'] ) ? $existing_options['always_purge_urls'] : '' );
		$sanitized['cache_query_strings']       = isset( $input['cache_query_strings'] ) ? sanitize_textarea_field( $input['cache_query_strings'] ) : ( isset( $existing_options['cache_query_strings'] ) ? $existing_options['cache_query_strings'] : '' );
		$sanitized['exclude_css_files']         = isset( $input['exclude_css_files'] ) ? sanitize_textarea_field( $input['exclude_css_files'] ) : ( isset( $existing_options['exclude_css_files'] ) ? $existing_options['exclude_css_files'] : '' );
		$sanitized['exclude_js_files']          = isset( $input['exclude_js_files'] ) ? sanitize_textarea_field( $input['exclude_js_files'] ) : ( isset( $existing_options['exclude_js_files'] ) ? $existing_options['exclude_js_files'] : '' );
		$sanitized['exclude_js_defer']          = isset( $input['exclude_js_defer'] ) ? sanitize_textarea_field( $input['exclude_js_defer'] ) : ( isset( $existing_options['exclude_js_defer'] ) ? $existing_options['exclude_js_defer'] : '' );
		$timeout_input                          = isset( $input['smart_js_delay_timeout'] ) ? absint( $input['smart_js_delay_timeout'] ) : ( isset( $existing_options['smart_js_delay_timeout'] ) ? absint( $existing_options['smart_js_delay_timeout'] ) : 6000 );
		$sanitized['smart_js_delay_timeout']    = (string) max( 1000, min( 15000, $timeout_input ) );
		$sanitized['smart_js_delay_exclusions'] = isset( $input['smart_js_delay_exclusions'] ) ? sanitize_textarea_field( $input['smart_js_delay_exclusions'] ) : ( isset( $existing_options['smart_js_delay_exclusions'] ) ? $existing_options['smart_js_delay_exclusions'] : '' );
		$sanitized['critical_css_custom']       = isset( $input['critical_css_custom'] ) ? $this->sanitize_critical_css_field( $input['critical_css_custom'] ) : ( isset( $existing_options['critical_css_custom'] ) ? $existing_options['critical_css_custom'] : '' );
		$sanitized['cdn_cname']                 = isset( $input['cdn_cname'] ) ? esc_url_raw( $input['cdn_cname'] ) : ( isset( $existing_options['cdn_cname'] ) ? $existing_options['cdn_cname'] : '' );
		$sanitized['imagekit_endpoint']         = isset( $input['imagekit_endpoint'] ) ? esc_url_raw( trim( $input['imagekit_endpoint'] ) ) : ( isset( $existing_options['imagekit_endpoint'] ) ? $existing_options['imagekit_endpoint'] : '' );
		$sanitized['imagekit_origin_path_mode'] = isset( $input['imagekit_origin_path_mode'] ) ? sanitize_key( $input['imagekit_origin_path_mode'] ) : ( isset( $existing_options['imagekit_origin_path_mode'] ) ? $existing_options['imagekit_origin_path_mode'] : 'full_uploads_path' );
		if ( ! in_array( $sanitized['imagekit_origin_path_mode'], array( 'full_uploads_path', 'uploads_relative_path' ), true ) ) {
			$sanitized['imagekit_origin_path_mode'] = 'full_uploads_path';
		}
		$sanitized['imagekit_auto_format_mode'] = isset( $input['imagekit_auto_format_mode'] ) ? sanitize_key( $input['imagekit_auto_format_mode'] ) : ( isset( $existing_options['imagekit_auto_format_mode'] ) ? $existing_options['imagekit_auto_format_mode'] : 'f-auto' );
		if ( ! in_array( $sanitized['imagekit_auto_format_mode'], array( 'f-auto', 'fm-auto' ), true ) ) {
			$sanitized['imagekit_auto_format_mode'] = 'f-auto';
		}
		$ratio_input                                   = isset( $input['imagekit_max_oversize_ratio'] ) ? (float) $input['imagekit_max_oversize_ratio'] : ( isset( $existing_options['imagekit_max_oversize_ratio'] ) ? (float) $existing_options['imagekit_max_oversize_ratio'] : 1.5 );
		$sanitized['imagekit_max_oversize_ratio']      = (string) round( max( 1.0, min( 3.0, $ratio_input ) ), 2 );
		$sanitized['webp_quality']                     = isset( $input['webp_quality'] ) ? min( 100, max( 50, absint( $input['webp_quality'] ) ) ) : ( isset( $existing_options['webp_quality'] ) ? absint( $existing_options['webp_quality'] ) : 80 );
		$sanitized['enable_progressive_image_loading'] = isset( $input['enable_progressive_image_loading'] ) ? '1' === (string) $input['enable_progressive_image_loading'] ? '1' : '0' : ( isset( $existing_options['enable_progressive_image_loading'] ) ? $existing_options['enable_progressive_image_loading'] : '0' );
		$sanitized['enable_lqip_placeholders']         = isset( $input['enable_lqip_placeholders'] ) ? '1' === (string) $input['enable_lqip_placeholders'] ? '1' : '0' : ( isset( $existing_options['enable_lqip_placeholders'] ) ? $existing_options['enable_lqip_placeholders'] : '1' );
		$sanitized['lqip_quality']                     = isset( $input['lqip_quality'] ) ? min( 50, max( 1, absint( $input['lqip_quality'] ) ) ) : ( isset( $existing_options['lqip_quality'] ) ? absint( $existing_options['lqip_quality'] ) : 25 );
		$sanitized['lqip_width']                       = isset( $input['lqip_width'] ) ? min( 80, max( 20, absint( $input['lqip_width'] ) ) ) : ( isset( $existing_options['lqip_width'] ) ? absint( $existing_options['lqip_width'] ) : 40 );
		$sanitized['lqip_blur_intensity']              = isset( $input['lqip_blur_intensity'] ) ? min( 50, max( 0, absint( $input['lqip_blur_intensity'] ) ) ) : ( isset( $existing_options['lqip_blur_intensity'] ) ? absint( $existing_options['lqip_blur_intensity'] ) : 20 );
		$sanitized['lqip_fade_duration']               = isset( $input['lqip_fade_duration'] ) ? min( 1000, max( 0, absint( $input['lqip_fade_duration'] ) ) ) : ( isset( $existing_options['lqip_fade_duration'] ) ? absint( $existing_options['lqip_fade_duration'] ) : 250 );
		$sanitized['enable_html_remove_comments']      = isset( $input['enable_html_remove_comments'] ) ? '1' === (string) $input['enable_html_remove_comments'] ? '1' : '0' : ( isset( $existing_options['enable_html_remove_comments'] ) ? $existing_options['enable_html_remove_comments'] : '1' );
		$sanitized['enable_html_remove_whitespace']    = isset( $input['enable_html_remove_whitespace'] ) ? '1' === (string) $input['enable_html_remove_whitespace'] ? '1' : '0' : ( isset( $existing_options['enable_html_remove_whitespace'] ) ? $existing_options['enable_html_remove_whitespace'] : '1' );
		$sanitized['enable_html_preserve_gutenberg_comments'] = isset( $input['enable_html_preserve_gutenberg_comments'] ) ? '1' === (string) $input['enable_html_preserve_gutenberg_comments'] ? '1' : '0' : ( isset( $existing_options['enable_html_preserve_gutenberg_comments'] ) ? $existing_options['enable_html_preserve_gutenberg_comments'] : '1' );
		$sanitized['enable_css_remove_unused']                = isset( $input['enable_css_remove_unused'] ) ? '1' === (string) $input['enable_css_remove_unused'] ? '1' : '0' : ( isset( $existing_options['enable_css_remove_unused'] ) ? $existing_options['enable_css_remove_unused'] : '0' );
		$sanitized['enable_google_fonts_display']             = isset( $input['enable_google_fonts_display'] ) ? '1' === (string) $input['enable_google_fonts_display'] ? '1' : '0' : ( isset( $existing_options['enable_google_fonts_display'] ) ? $existing_options['enable_google_fonts_display'] : ( isset( $existing_options['enable_font_display_swap'] ) ? $existing_options['enable_font_display_swap'] : '1' ) );
		$sanitized['preload_fonts_list']                      = isset( $input['preload_fonts_list'] ) ? sanitize_textarea_field( $input['preload_fonts_list'] ) : ( isset( $existing_options['preload_fonts_list'] ) ? $existing_options['preload_fonts_list'] : '' );
		$sanitized['rucss_exclusions']                        = isset( $input['rucss_exclusions'] ) ? sanitize_textarea_field( $input['rucss_exclusions'] ) : ( isset( $existing_options['rucss_exclusions'] ) ? $existing_options['rucss_exclusions'] : '' );
		$sanitized['heartbeat_control']                       = isset( $input['heartbeat_control'] ) && in_array( $input['heartbeat_control'], array( 'modify', 'disable', 'default' ), true ) ? sanitize_key( $input['heartbeat_control'] ) : ( isset( $existing_options['heartbeat_control'] ) ? $existing_options['heartbeat_control'] : 'modify' );
		$sanitized['heartbeat_frontend_behavior']             = isset( $input['heartbeat_frontend_behavior'] ) && in_array( $input['heartbeat_frontend_behavior'], array( 'disable', 'modify', 'default' ), true ) ? sanitize_key( $input['heartbeat_frontend_behavior'] ) : ( isset( $existing_options['heartbeat_frontend_behavior'] ) ? $existing_options['heartbeat_frontend_behavior'] : 'disable' );
		$sanitized['heartbeat_frequency']                     = isset( $input['heartbeat_frequency'] ) ? absint( $input['heartbeat_frequency'] ) : ( isset( $existing_options['heartbeat_frequency'] ) ? absint( $existing_options['heartbeat_frequency'] ) : 60 );
		$sanitized['disabled_scripts_list']                   = isset( $input['disabled_scripts_list'] ) ? sanitize_textarea_field( $input['disabled_scripts_list'] ) : ( isset( $existing_options['disabled_scripts_list'] ) ? $existing_options['disabled_scripts_list'] : '' );
		$sanitized['disabled_styles_list']                    = isset( $input['disabled_styles_list'] ) ? sanitize_textarea_field( $input['disabled_styles_list'] ) : ( isset( $existing_options['disabled_styles_list'] ) ? $existing_options['disabled_styles_list'] : '' );
		$sanitized['lazyload_mode']                           = isset( $input['lazyload_mode'] ) && in_array( $input['lazyload_mode'], array( 'native', 'js' ), true ) ? sanitize_key( $input['lazyload_mode'] ) : ( isset( $existing_options['lazyload_mode'] ) ? $existing_options['lazyload_mode'] : 'native' );
		$sanitized['lazyload_skip_first']                     = isset( $input['lazyload_skip_first'] ) ? min( 10, max( 0, absint( $input['lazyload_skip_first'] ) ) ) : ( isset( $existing_options['lazyload_skip_first'] ) ? absint( $existing_options['lazyload_skip_first'] ) : 2 );
		$sanitized['lazyload_exclusions']                     = isset( $input['lazyload_exclusions'] ) ? sanitize_textarea_field( $input['lazyload_exclusions'] ) : ( isset( $existing_options['lazyload_exclusions'] ) ? $existing_options['lazyload_exclusions'] : '' );
		$sanitized['smart_js_delay_inline_patterns']          = isset( $input['smart_js_delay_inline_patterns'] ) ? sanitize_textarea_field( $input['smart_js_delay_inline_patterns'] ) : ( isset( $existing_options['smart_js_delay_inline_patterns'] ) ? $existing_options['smart_js_delay_inline_patterns'] : '' );
		$sanitized['dns_prefetch_list']                       = isset( $input['dns_prefetch_list'] ) ? sanitize_textarea_field( $input['dns_prefetch_list'] ) : ( isset( $existing_options['dns_prefetch_list'] ) ? $existing_options['dns_prefetch_list'] : '' );
		$sanitized['cloudflare_zone_id']                      = isset( $input['cloudflare_zone_id'] ) ? Addons::sanitize_zone_id( $input['cloudflare_zone_id'] ) : ( isset( $existing_options['cloudflare_zone_id'] ) ? Addons::sanitize_zone_id( $existing_options['cloudflare_zone_id'] ) : '' );
		$sanitized['varnish_host']                            = isset( $input['varnish_host'] ) ? Addons::sanitize_varnish_host( $input['varnish_host'] ) : ( isset( $existing_options['varnish_host'] ) ? Addons::sanitize_varnish_host( $existing_options['varnish_host'] ) : '127.0.0.1' );
		$sanitized['speculation_mode']                        = isset( $input['speculation_mode'] ) && in_array( $input['speculation_mode'], array( 'prefetch', 'prerender' ), true ) ? sanitize_key( $input['speculation_mode'] ) : ( isset( $existing_options['speculation_mode'] ) ? $existing_options['speculation_mode'] : 'prefetch' );
		$sanitized['db_cleanup_schedule']                     = isset( $input['db_cleanup_schedule'] ) && in_array( $input['db_cleanup_schedule'], array( 'disabled', 'daily', 'weekly', 'monthly' ), true ) ? sanitize_key( $input['db_cleanup_schedule'] ) : ( isset( $existing_options['db_cleanup_schedule'] ) ? $existing_options['db_cleanup_schedule'] : 'disabled' );
		$sanitized['_version']                                = FASTLAYER_VERSION;

		$this->save_options_backup_snapshot( $existing_options, 'settings_save' );

		if ( $this->should_clear_cache_on_option_change( $existing_options, $sanitized ) ) {
			Page_Cache::get_instance()->clear_all_cache();
		}

		// Debug logging: capture sanitized array before returning (only when WP_DEBUG is enabled).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'CSS OPTION SANITIZED: ' . wp_json_encode( $sanitized ) );
		}

		Bootstrap::write_static_config( $sanitized );

		return $sanitized;
	}

	private function should_clear_cache_on_option_change( $existing_options, $new_options ) {
		// Every setting can change the page markup, so compare them all; only the database-cleanup choices and the version stamp cannot.
		foreach ( array_unique( array_merge( array_keys( (array) $existing_options ), array_keys( $new_options ) ) ) as $key ) {
			if ( '_version' === $key || 0 === strpos( $key, 'db_' ) ) {
				continue;
			}
			$old_value = isset( $existing_options[ $key ] ) ? $existing_options[ $key ] : '0';
			$new_value = isset( $new_options[ $key ] ) ? $new_options[ $key ] : '0';
			if ( is_scalar( $old_value ) && is_scalar( $new_value ) ? (string) $old_value !== (string) $new_value : $old_value !== $new_value ) {
				return true;
			}
		}

		return false;
	}

	private function render_toggle_input( $field, $value, $class = '', $attributes = '' ) {
		$name      = sprintf( '%s[%s]', $this->option_name, $field );
		$high_risk = $this->is_high_risk_setting( $field );
		?>
		<?php if ( isset( self::MERGED_TOGGLES[ $field ] ) ) : ?>
			<input type="hidden" form="wpfl-tab-settings" name="<?php echo esc_attr( sprintf( '%s[%s]', $this->option_name, self::MERGED_TOGGLES[ $field ] ) ); ?>" value="wpfl-merged">
		<?php endif; ?>
		<input type="hidden" form="wpfl-tab-settings" name="<?php echo esc_attr( $name ); ?>" value="0">
		<input type="checkbox"
			id="wpfl-option-<?php echo esc_attr( $field ); ?>"
			form="wpfl-tab-settings"
			name="<?php echo esc_attr( $name ); ?>"
			value="1"
			<?php checked( $value ); ?>
			data-high-risk="<?php echo esc_attr( $high_risk ? '1' : '0' ); ?>"
			data-high-risk-field="<?php echo esc_attr( $field ); ?>"
			data-high-risk-label="<?php echo esc_attr( $high_risk ? $this->get_high_risk_feature_map()[ $field ]['label'] : '' ); ?>"
			data-high-risk-summary="<?php echo esc_attr( $high_risk ? $this->get_high_risk_feature_map()[ $field ]['summary'] : '' ); ?>"
			data-original-value="<?php echo esc_attr( $value ? '1' : '0' ); ?>"
			<?php if ( in_array( $field, self::OPTION_PARENTS, true ) ) : ?>
				aria-expanded="<?php echo esc_attr( '1' === (string) $value ? 'true' : 'false' ); ?>"
			<?php endif; ?>
			<?php echo $class ? ' class="' . esc_attr( $class ) . '"' : ''; ?>
			<?php echo wp_kses_post( $attributes ); ?>
		>

		<?php
	}

	private function is_high_risk_setting( $field ) {
		$high_risk_features = $this->get_high_risk_feature_map();
		return isset( $high_risk_features[ $field ] );
	}

	private function get_high_risk_feature_map() {
		return array(
			'enable_css_combine'      => array(
				'label'   => __( 'Combine CSS Files', 'fastlayer' ),
				'summary' => __( 'Combining CSS files can change CSS execution order and may affect layout or dynamic styling.', 'fastlayer' ),
			),
			'enable_css_delivery'     => array(
				'label'   => __( 'Optimize CSS Delivery', 'fastlayer' ),
				'summary' => __( 'Optimizing CSS delivery can affect how styles are loaded and may impact theme or page rendering.', 'fastlayer' ),
			),
			'enable_critical_css'     => array(
				'label'   => __( 'Inline Critical CSS', 'fastlayer' ),
				'summary' => __( 'Inlined critical CSS can improve first paint but may alter how page styles are applied.', 'fastlayer' ),
			),
			'enable_js_combine'       => array(
				'label'   => __( 'Combine JavaScript Files', 'fastlayer' ),
				'summary' => __( 'Combining JavaScript may delay or change execution order and can affect scripts, widgets, and page behavior.', 'fastlayer' ),
			),
			'enable_js_defer'         => array(
				'label'   => __( 'Defer JavaScript Execution', 'fastlayer' ),
				'summary' => __( 'Deferring JavaScript may prevent scripts from running at the expected time, affecting layout, sliders, or forms.', 'fastlayer' ),
			),
			'enable_js_smart_delay'   => array(
				'label'   => __( 'Enable Smart JS Delay', 'fastlayer' ),
				'summary' => __( 'Delaying scripts until user interaction can improve performance but may impact third-party integrations and dynamic content.', 'fastlayer' ),
			),
			'enable_lazyload'         => array(
				'label'   => __( 'Enable Lazyload', 'fastlayer' ),
				'summary' => __( 'Lazyloading images can impact how media is displayed and may affect carousels, galleries, or Elementor layouts.', 'fastlayer' ),
			),
			'enable_lazyload_iframes' => array(
				'label'   => __( 'Lazyload iframes', 'fastlayer' ),
				'summary' => __( 'Lazyloading iframes may delay third-party embeds and affect interactive content or tracking scripts.', 'fastlayer' ),
			),
			'enable_lazyload_videos'  => array(
				'label'   => __( 'Lazyload videos', 'fastlayer' ),
				'summary' => __( 'Lazyloading videos can alter playback timing and may change how media is presented on pages.', 'fastlayer' ),
			),
		);
	}

	private function get_newly_enabled_high_risk_features( $existing_options, $sanitized_options ) {
		$newly_enabled = array();
		foreach ( $this->get_high_risk_feature_map() as $field => $meta ) {
			$old_value = isset( $existing_options[ $field ] ) ? (string) $existing_options[ $field ] : '0';
			$new_value = isset( $sanitized_options[ $field ] ) ? (string) $sanitized_options[ $field ] : '0';
			if ( '0' === $old_value && '1' === $new_value ) {
				$newly_enabled[ $field ] = $meta;
			}
		}
		return $newly_enabled;
	}

	private function record_high_risk_confirmation_log( $existing_options, $sanitized_options, $newly_enabled_features ) {
		$log          = isset( $existing_options['high_risk_confirmation_log'] ) && is_array( $existing_options['high_risk_confirmation_log'] ) ? $existing_options['high_risk_confirmation_log'] : array();
		$current_user = wp_get_current_user();
		$user_name    = is_object( $current_user ) && ! empty( $current_user->user_login ) ? $current_user->user_login : '';
		$timestamp    = current_time( 'mysql' );
		foreach ( $newly_enabled_features as $field => $meta ) {
			$log[ $field ] = array(
				'label'      => $meta['label'],
				'enabled_by' => $user_name,
				'enabled_at' => $timestamp,
			);
		}
		return $log;
	}

	private function get_high_risk_architecture_support() {
		return array(
			'safe_mode'                 => false,
			'emergency_recovery_mode'   => false,
			'rollback_system'           => false,
			'last_known_working_config' => false,
		);
	}


	private function is_bulk_webp_generation_enabled( $options = null ) {
		if ( ! is_array( $options ) ) {
			$options = get_option( $this->option_name, array() );
		}

		return ! isset( $options['enable_bulk_webp_generation'] ) || '1' === (string) $options['enable_bulk_webp_generation'];
	}
	private function render_help_icon( $text ) {
		return sprintf(
			'<span class="wpfl-help-icon" title="%s" aria-label="Help">?</span>',
			esc_attr( $text )
		);
	}

	/**
	 * Returns the settings sections and labels for the single admin page.
	 *
	 * @return array
	 */
	private static function get_admin_tabs() {
		$tools   = array( 'render_tools_page' );
		$tools[] = 'render_addons_page';
		$tools[] = 'render_import_export_page';

		array_unshift( $tools, 'render_database_page' );

		return array(
			'overview' => array( __( 'Overview', 'fastlayer' ), 'dashicons-dashboard', array( 'render_dashboard' ) ),
			'boost'    => array( __( 'Speed boosts', 'fastlayer' ), 'dashicons-performance', array() ),
			'rules'    => array( __( 'Rules & exclusions', 'fastlayer' ), 'dashicons-admin-generic', array( 'render_advanced_page' ) ),
			'tools'    => array( __( 'Database & tools', 'fastlayer' ), 'dashicons-database', $tools ),
		);
	}

	/**
	 * Selects a whitelisted settings tab from the read-only request.
	 *
	 * @return string
	 */
	private static function get_active_settings_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only, with no state change.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return self::normalize_settings_tab( $tab );
	}

	/**
	 * Maps bookmarked tabs to the current navigation.
	 *
	 * @param string $tab Requested tab key.
	 * @return string
	 */
	private static function normalize_settings_tab( $tab ) {
		$legacy = array(
			'dashboard'         => 'overview',
			'cache'             => 'boost',
			'file-optimization' => 'boost',
			'media'             => 'boost',
			'advanced'          => 'rules',
			'database'          => 'tools',
		);
		$tab    = $legacy[ $tab ] ?? $tab;
		return in_array( $tab, array( 'overview', 'boost', 'rules', 'tools' ), true ) ? $tab : 'overview';
	}

	/**
	 * Tests whether an admin notice belongs on the current settings tab.
	 *
	 * @param string $tab Tab key.
	 * @return bool
	 */
	public function is_current_settings_tab( $tab ) {
		return $this->is_fastlayer_admin_screen( null ) && self::get_active_settings_tab() === self::normalize_settings_tab( $tab );
	}

	/**
	 * Redirects bookmarked settings page URLs to the corresponding tab.
	 */
	public function redirect_legacy_settings_page() {
		if ( ! current_user_can( 'manage_options' ) || 'admin.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}
		$legacy_tabs = array(
			'wp-fastlayer-cache'         => 'boost',
			'wp-fastlayer-warmup'        => 'boost',
			'wp-fastlayer-css'           => 'boost',
			'wp-fastlayer-html'          => 'boost',
			'wp-fastlayer-js'            => 'boost',
			'wp-fastlayer-fonts'         => 'boost',
			'wp-fastlayer-media'         => 'boost',
			'wp-fastlayer-cdn'           => 'boost',
			'wp-fastlayer-database'      => 'tools',
			'wp-fastlayer-advanced'      => 'rules',
			'wp-fastlayer-tools'         => 'tools',
			'wp-fastlayer-woocommerce'   => 'tools',
			'wp-fastlayer-addons'        => 'tools',
			'wp-fastlayer-import-export' => 'tools',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only, with no state change.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! isset( $legacy_tabs[ $page ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only query values are sanitized recursively and encoded before redirecting.
		$query = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' );
		$args  = array(
			'page' => 'wp-fastlayer',
			'tab'  => $legacy_tabs[ $page ],
		) + $query;
		wp_safe_redirect( admin_url( 'admin.php?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) ) );
		exit;
	}

	/**
	 * Renders only the active tab. Settings controls reference one form so the
	 * action forms inside the tab can keep their own endpoints and nonces.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = self::get_admin_tabs();
		$tab  = self::get_active_settings_tab();
		?>
		<div class="wrap wpfl-wrap wpfl-admin">
			<?php $this->render_page_header(); ?>
			<?php $this->render_page_navigation( $tabs, $tab ); ?>
			<div class="wpfl-settings-content <?php echo 'overview' === $tab ? '' : 'has-savebar'; ?>" data-wpfl-settings-tab="<?php echo esc_attr( $tab ); ?>">
				<h1 class="wpfl-page-title"><?php echo esc_html( $tabs[ $tab ][0] ); ?></h1>
				<?php $this->render_option_layout( $tab, $tabs[ $tab ][2] ); ?>
				<form id="wpfl-tab-settings" method="post" action="options.php">
					<?php
					settings_fields( $this->option_name );
					if ( 'overview' !== $tab ) {
						$this->render_save_bar();
					}
					?>
				</form>
			</div>
		</div>
		<?php
	}


	/**
	 * Renders the active tab with its primary controls ahead of the disclosure.
	 *
	 * @param string $tab Active tab.
	 * @param array  $sections Section render callbacks.
	 */
	private function render_option_layout( $tab, $sections ) {
		$options       = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$introductions = array(
			'overview' => __( 'See your site performance and cache status.', 'fastlayer' ),
			'boost'    => __( 'Fine-tune how your site loads scripts, styles, and media.', 'fastlayer' ),
			'rules'    => __( 'Choose what FastLayer should skip.', 'fastlayer' ),
			'tools'    => __( 'Maintain the database, manage integrations, and troubleshoot.', 'fastlayer' ),
		);
		echo '<p class="wpfl-tab-intro">' . esc_html( $introductions[ $tab ] ) . '</p>';

		if ( 'overview' === $tab ) {
			$this->render_dashboard();
			return;
		}

		if ( 'boost' === $tab ) {
			$this->render_conflict_detector_banner( '', 'safe_mode_limiting' );
			$this->render_boost_presets( $options );
			$this->render_speed_boosts( $options );
		}

		$essentials = $this->get_essential_options( $tab );
		if ( ! empty( $essentials ) ) {
			$values  = array_intersect_key( $options, $essentials );
			$enabled = count( array_filter( $values ) );
			/* translators: 1: enabled essential settings, 2: total essential settings. */
			$status = __( '%1$d of %2$d essentials on', 'fastlayer' );
			?>
			<div class="wpfl-essentials">
				<h2><?php esc_html_e( 'Essentials', 'fastlayer' ); ?></h2>
				<p class="wpfl-essentials-status" data-wpfl-essentials-format="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( sprintf( $status, $enabled, count( $essentials ) ) ); ?></p>
				<?php
				foreach ( $essentials as $key => $setting ) {
					$this->render_option_row( $key, $values[ $key ], $setting, '', $options );
				}
				?>
			</div>
			<?php
		}

		foreach ( $sections as $section ) {
			if ( 'tools' === $tab && 'render_database_page' !== $section ) {
				$this->render_tool_section( $section );
			} else {
				$this->$section();
			}
		}
		if ( 'tools' === $tab ) {
			if ( class_exists( 'WooCommerce' ) ) {
				echo '<p class="wpfl-tool-section"><a href="' . esc_url( admin_url( 'admin.php?page=wp-fastlayer&tab=boost#wpfl-woocommerce-boosts' ) ) . '">' . esc_html__( 'WooCommerce settings', 'fastlayer' ) . '</a></p>';
			}
			echo '<details class="wpfl-option-card" data-wpfl-icon="heartbeat">';
			$this->render_tool_summary( __( 'WordPress Heartbeat', 'fastlayer' ), __( 'Control how often WordPress checks in with the server.', 'fastlayer' ) );
			$this->render_heartbeat_settings( $options );
			echo '</details>';
			$this->render_option_card(
				__( 'Diagnostics', 'fastlayer' ),
				$options,
				array(
					'debug_mode'                  => array( __( 'Cache debug log', 'fastlayer' ), __( 'Record why a request hit, missed, or bypassed the cache.', 'fastlayer' ) ),
					'enable_lcp_debug_mode'       => array( __( 'Main image diagnostics', 'fastlayer' ), __( 'Log how FastLayer selects and prioritizes the main image.', 'fastlayer' ) ),
					'enable_js_smart_delay_debug' => array( __( 'JavaScript delay diagnostics', 'fastlayer' ), __( 'Log script decisions in the browser console.', 'fastlayer' ) ),
					'imagekit_debug_overlay'      => array( __( 'ImageKit diagnostics overlay', 'fastlayer' ), __( 'Show image delivery details while troubleshooting.', 'fastlayer' ) ),
				),
				'diagnostics',
				__( 'Logs that explain why a page was slow or not cached.', 'fastlayer' )
			);
			$this->render_option_card(
				__( 'WordPress hardening (optional)', 'fastlayer' ),
				$options,
				array(
					'enable_disable_xmlrpc'                => array( __( 'Disable XML-RPC', 'fastlayer' ), __( 'Leave off if a mobile app or integration needs XML-RPC.', 'fastlayer' ) ),
					'enable_security_headers'              => array( __( 'Send security headers', 'fastlayer' ), __( 'Add browser protections. Leave off if your server already provides them.', 'fastlayer' ) ),
					'enable_permissions_policy_header'     => array( __( 'Limit browser permissions', 'fastlayer' ), __( 'Restrict access to the camera, microphone, and location. Works only when "Send security headers" is also on.', 'fastlayer' ) ),
					'enable_block_bad_queries'             => array( __( 'Block suspicious query strings', 'fastlayer' ), __( 'Reject common suspicious URL patterns. Leave off if legitimate links are blocked.', 'fastlayer' ) ),
					'enable_block_user_enumeration'        => array( __( 'Limit public author lookups', 'fastlayer' ), __( 'Prevent common requests that reveal WordPress usernames.', 'fastlayer' ) ),
					'enable_disable_application_passwords' => array( __( 'Disable application passwords', 'fastlayer' ), __( 'Leave off if an integration signs in with a WordPress application password.', 'fastlayer' ) ),
				),
				'hardening',
				__( 'Optional security switches. Leave them off if unsure.', 'fastlayer' )
			);
		}
	}

	/**
	 * Prints a tool row's title with its one-line description.
	 *
	 * @param string $title Row title.
	 * @param string $description One-line description.
	 */
	private function render_tool_summary( $title, $description ) {
		echo '<summary><span class="wpfl-tool-title">' . esc_html( $title ) . '<small>' . esc_html( $description ) . '</small></span></summary>';
	}

	/**
	 * Renders a tool in the Database & tools list.
	 *
	 * @param string $section Registered section renderer.
	 */
	private function render_tool_section( $section ) {
		$labels = array(
			'render_tools_page'         => array( 'scripts', __( 'Script manager', 'fastlayer' ), __( 'Stop selected scripts and styles from loading, or restore safe settings.', 'fastlayer' ) ),
			'render_addons_page'        => array( 'addons', __( 'Add-ons', 'fastlayer' ), __( 'Cloudflare, Varnish and instant loading of the next page.', 'fastlayer' ) ),
			'render_import_export_page' => array( 'import', __( 'Import and export', 'fastlayer' ), __( 'Back up your settings or copy them to another site.', 'fastlayer' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by our own scan redirect.
		$open = 'render_tools_page' === $section && isset( $_GET['assets_scanned'] );
		?>
		<details class="wpfl-tool-section" data-wpfl-icon="<?php echo esc_attr( $labels[ $section ][0] ); ?>"<?php echo 'render_tools_page' === $section ? ' id="wpfl-script-manager"' : ''; ?><?php echo $open ? ' open' : ''; ?>>
			<?php $this->render_tool_summary( $labels[ $section ][1], $labels[ $section ][2] ); ?>
			<?php $this->$section(); ?>
		</details>
		<?php
	}

	/**
	 * Defines the Speed boosts and their qualitative impact.
	 *
	 * @return array
	 */
	private function get_speed_boosts() {
		return array(
			__( 'JavaScript', 'fastlayer' )      => array(
				'enable_js_smart_delay' => array( __( 'Delay JavaScript', 'fastlayer' ), __( 'Wait for visitor interaction before running eligible scripts.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 3, true ),
				'enable_js_defer'       => array( __( 'Defer JavaScript', 'fastlayer' ), __( 'Run scripts after the browser reads the page markup.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 2, false ),
				'enable_minify_js'      => array( __( 'Minify JavaScript', 'fastlayer' ), __( 'Reduce script size without changing when scripts run.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 1, false ),
				'enable_js_combine'     => array( __( 'Combine JavaScript', 'fastlayer' ), __( 'Bundle eligible scripts into fewer requests.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 1, false ),
			),
			__( 'CSS', 'fastlayer' )             => array(
				'enable_minify_css'        => array( __( 'Minify CSS', 'fastlayer' ), __( 'Reduce stylesheet size.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 1, true ),
				'enable_minify'            => array( __( 'Minify HTML', 'fastlayer' ), __( 'Reduce the size of the page markup.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 1, false ),
				'enable_css_remove_unused' => array( __( 'Remove unused CSS', 'fastlayer' ), __( 'Skip styles that the current page does not use.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 3, true ),
				'enable_css_delivery'      => array( __( 'Async CSS delivery', 'fastlayer' ), __( 'Let the page start displaying before the full stylesheet loads.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 2, true ),
				'enable_css_combine'       => array( __( 'Combine CSS files', 'fastlayer' ), __( 'Bundle eligible stylesheets into fewer requests.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 1, false ),
			),
			__( 'Caching choices', 'fastlayer' ) => array(
				'enable_logged_in_cache' => array( __( 'Cache for signed-in visitors', 'fastlayer' ), __( 'Leave off if pages show private or frequently changing information. Editors and admins always get live pages.', 'fastlayer' ), false, __( 'Privacy', 'fastlayer' ), 2, false ),
				'enable_mobile_cache'    => array( __( 'Separate mobile cache', 'fastlayer' ), __( 'Enable when phones receive different page markup.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 1, false ),
			),
			__( 'Media delivery', 'fastlayer' )  => array(
				'enable_cdn'                       => array( __( 'Use a CDN', 'fastlayer' ), __( 'Serve static files from your CDN address.', 'fastlayer' ), false, __( 'Advanced', 'fastlayer' ), 2, false ),
				'enable_imagekit_cdn'              => array( __( 'ImageKit delivery', 'fastlayer' ), __( 'Serve and optimize images through ImageKit.', 'fastlayer' ), false, __( 'Advanced', 'fastlayer' ), 2, false ),
				'enable_youtube_facade'            => array( __( 'YouTube previews', 'fastlayer' ), __( 'Load the player only after a visitor clicks the preview.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 2, false ),
				'enable_vimeo_facade'              => array( __( 'Vimeo previews', 'fastlayer' ), __( 'Load the player only after a visitor clicks the preview.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 2, false ),
				'enable_lazyload_videos'           => array( __( 'Lazy-load videos', 'fastlayer' ), __( 'Load off-screen videos as visitors approach.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 2, false ),
				'enable_lazyload_iframes'          => array( __( 'Lazy-load iframes', 'fastlayer' ), __( 'Load maps, forms and other embeds as visitors approach.', 'fastlayer' ), false, __( 'Test first', 'fastlayer' ), 1, false ),
				'enable_webp'                      => array( __( 'WebP conversion', 'fastlayer' ), __( 'Create WebP copies of supported images.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 2, true ),
				'enable_image_dimensions'          => array( __( 'Image dimensions', 'fastlayer' ), __( 'Reserve space for images to reduce layout shifts.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 1, false ),
				'enable_progressive_image_loading' => array( __( 'Progressive images', 'fastlayer' ), __( 'Show a preview while the full image loads.', 'fastlayer' ), false, __( 'Safe', 'fastlayer' ), 1, false ),
			),
		);
	}

	/**
	 * Checks a boost, including the stored alias for unused CSS.
	 *
	 * @param string $key Option key.
	 * @param array  $options Saved settings.
	 * @return bool
	 */
	private function is_speed_boost_on( $key, $options ) {
		return '1' === (string) $options[ $key ] || ( 'enable_css_remove_unused' === $key && '1' === (string) $options['enable_rucss'] );
	}

	/**
	 * Returns the number of recommended boosts that are off.
	 *
	 * @return int
	 */
	private function count_recommended_boosts() {
		$options = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$count   = 0;
		foreach ( $this->get_speed_boosts() as $boosts ) {
			foreach ( $boosts as $key => $boost ) {
				if ( $boost[5] && ! $this->is_speed_boost_on( $key, $options ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Renders the critical settings and their inline options.
	 *
	 * @param array $options Saved settings.
	 */
	private function render_speed_boosts( $options ) {
		$panels = $this->get_boost_panels();
		$first  = key( $panels );
		?>
		<div class="wpfl-boost-sections" data-wpfl-boost-panels>
			<div class="wpfl-boost-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Speed boosts', 'fastlayer' ); ?>">
				<?php foreach ( $panels as $panel_id => $panel ) : ?>
					<button type="button" class="wpfl-boost-tab" role="tab" id="<?php echo esc_attr( $panel_id ); ?>-tab" aria-controls="<?php echo esc_attr( $panel_id ); ?>" aria-selected="<?php echo $first === $panel_id ? 'true' : 'false'; ?>"<?php echo $first === $panel_id ? '' : ' tabindex="-1"'; ?>>
						<span class="dashicons <?php echo esc_attr( $panel['icon'] ); ?>" aria-hidden="true"></span>
						<span><?php echo esc_html( $panel['label'] ); ?></span>
						<?php if ( $panel['boosts'] ) : ?>
							<span class="wpfl-boost-tab-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( $this->count_boosts_on( $panel['boosts'], $options ) ) ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
			<?php foreach ( $panels as $panel_id => $panel ) : ?>
				<section class="wpfl-boost-group wpfl-boost-panel wpfl-v4-cat<?php echo $first === $panel_id ? ' is-active' : ''; ?>" id="<?php echo esc_attr( $panel_id ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( $panel_id ); ?>-tab">
					<div class="wpfl-v4-cathead">
						<span class="wpfl-v4-caticon dashicons <?php echo esc_attr( $panel['icon'] ); ?>" aria-hidden="true"></span>
						<h2><?php echo esc_html( $panel['label'] ); ?></h2>
						<?php if ( $panel['boosts'] ) : ?>
							<?php
							/* translators: 1: boosts switched on, 2: boosts in this group. */
							$count_format = __( '%1$s of %2$s on', 'fastlayer' );
							?>
							<span class="wpfl-v4-muted" data-wpfl-boost-count="<?php echo esc_attr( $count_format ); ?>"><?php echo esc_html( sprintf( $count_format, number_format_i18n( $this->count_boosts_on( $panel['boosts'], $options ) ), number_format_i18n( count( $panel['boosts'] ) ) ) ); ?></span>
						<?php endif; ?>
					</div>
					<?php
					if ( $panel['boosts'] ) {
						$this->render_boost_list( $panel['boosts'], $options );
					}
					if ( isset( $panel['boosts']['enable_cdn'] ) ) {
						echo '<details class="wpfl-boost-more"><summary>' . esc_html__( 'CDN and ImageKit settings', 'fastlayer' ) . '</summary>';
						$this->render_cdn_page();
						echo '</details>';
					}
					foreach ( $panel['sections'] as $section ) {
						$this->$section();
					}
					if ( $panel['more'] ) {
						echo '<details class="wpfl-boost-more"><summary>' . esc_html__( 'More settings', 'fastlayer' ) . '</summary>';
						foreach ( $panel['more'] as $section ) {
							$this->$section();
						}
						if ( 'wpfl-boost-js' === $panel_id ) {
							$this->render_option_card(
								__( 'WordPress extras', 'fastlayer' ),
								$options,
								array(
									'enable_disable_oembeds' => array( __( 'Disable WordPress embeds', 'fastlayer' ), __( 'Leave off if you embed WordPress posts or want other sites to embed yours.', 'fastlayer' ) ),
									'enable_disable_jquery_migrate' => array( __( 'Remove jQuery Migrate', 'fastlayer' ), __( 'Leave off if your theme or plugins use older jQuery APIs.', 'fastlayer' ) ),
								)
							);
						}
						echo '</details>';
					}
					?>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Groups the Speed boosts with the settings that belong to the same topic.
	 *
	 * The array key is the panel's element id. `sections` are always visible in
	 * the panel; `more` sits behind its "More settings" disclosure.
	 *
	 * @return array
	 */
	private function get_boost_panels() {
		$extras = array(
			array( 'wpfl-boost-js', 'dashicons-media-code', array( 'render_js_page' ) ),
			array( 'wpfl-boost-css', 'dashicons-admin-appearance', array( 'render_css_page' ) ),
			array( 'wpfl-boost-caching', 'dashicons-database', array( 'render_cache_page', 'render_cache_warmup_page' ) ),
			array( 'wpfl-boost-media', 'dashicons-format-image', array( 'render_media_page' ) ),
		);
		$panels = array();
		foreach ( $this->get_speed_boosts() as $label => $boosts ) {
			list( $panel_id, $icon, $more ) = array_shift( $extras );

			$panels[ $panel_id ] = array(
				'label'    => $label,
				'icon'     => $icon,
				'boosts'   => $boosts,
				'sections' => array(),
				'more'     => $more,
			);
		}
		$panels['wpfl-boost-fonts'] = array(
			'label'    => __( 'Fonts', 'fastlayer' ),
			'icon'     => 'dashicons-editor-textcolor',
			'boosts'   => array(),
			'sections' => array( 'render_fonts_page' ),
			'more'     => array(),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$panels['wpfl-woocommerce-boosts'] = array(
				'label'    => 'WooCommerce',
				'icon'     => 'dashicons-cart',
				'boosts'   => array(),
				'sections' => array( 'render_woocommerce_page' ),
				'more'     => array(),
			);
		}
		return $panels;
	}

	/**
	 * Counts the boosts in a group that are switched on.
	 *
	 * @param array $boosts Boost definitions keyed by option.
	 * @param array $options Saved settings.
	 * @return int
	 */
	private function count_boosts_on( $boosts, $options ) {
		$enabled = 0;
		foreach ( array_keys( $boosts ) as $key ) {
			$enabled += $this->is_speed_boost_on( $key, $options ) ? 1 : 0;
		}
		return $enabled;
	}

	/**
	 * Renders one group's boosts as a list of rows.
	 *
	 * @param array $boosts Boost definitions keyed by option.
	 * @param array $options Saved settings.
	 */
	private function render_boost_list( $boosts, $options ) {
		?>
		<div class="wpfl-boost-grid wpfl-v4-list">
			<?php foreach ( $boosts as $key => $boost ) : ?>
				<?php
				$on         = $this->is_speed_boost_on( $key, $options );
				$attributes = $this->is_js_setting_blocked( $key, $options ) ? 'disabled' : '';
				if ( 'enable_webp' === $key && ! $on && ! WebP::get_instance()->is_webp_supported() ) {
					$attributes = 'disabled';
				}
				?>
				<article class="wpfl-boost-card wpfl-v4-boost<?php echo $boost[5] ? ' is-recommended' : ''; ?>">
					<?php $this->render_option_row( $key, $on ? '1' : '0', $boost, '', $options, $attributes ); ?>
					<div class="wpfl-v4-meta">
						<?php if ( $boost[5] ) : ?>
							<span class="wpfl-v4-tag"><?php esc_html_e( 'Recommended', 'fastlayer' ); ?></span>
						<?php endif; ?>
						<?php $this->render_boost_risk_and_impact( $boost, false ); ?>
					</div>
					<?php $this->render_boost_fields( $key, $options ); ?>
				</article>
			<?php endforeach; ?>
			<?php if ( isset( $boosts['enable_mobile_cache'] ) ) : ?>
				<div class="wpfl-boost-card wpfl-boost-value"><?php $this->render_boost_fields( 'cache_expiration', $options ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the optional fields for a Speed boost.
	 *
	 * @param string $key Boost or field key.
	 * @param array  $options Saved settings.
	 */
	private function render_boost_fields( $key, $options ) {
		switch ( $key ) {
			case 'enable_js_smart_delay':
				?>
				<details class="wpfl-boost-exclusions">
					<summary><?php esc_html_e( 'Exclusions', 'fastlayer' ); ?></summary>
					<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_js_smart_delay', $options ); ?>>
						<label for="smart_js_delay_exclusions"><?php esc_html_e( 'Scripts to run without delay', 'fastlayer' ); ?></label>
						<textarea id="smart_js_delay_exclusions" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_exclusions]" rows="5"><?php echo esc_textarea( $options['smart_js_delay_exclusions'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One pattern per line. Supports handle-based exclusions with handle:keyword, URL keywords, and regex patterns (for example /gtag|analytics/i or regex:/hotjar|clarity/i).', 'fastlayer' ); ?></p>
					</div>
				</details>
				<?php
				break;
			case 'enable_css_remove_unused':
				?>
				<details class="wpfl-boost-exclusions">
					<summary><?php esc_html_e( 'Exclusions', 'fastlayer' ); ?></summary>
					<div class="wpfl-field">
						<label for="rucss_exclusions"><?php esc_html_e( 'RUCSS Exclusions', 'fastlayer' ); ?></label>
						<textarea id="rucss_exclusions" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[rucss_exclusions]" rows="3"><?php echo esc_textarea( $options['rucss_exclusions'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Specify selectors, class fragments or keywords to keep exempt from unused CSS pruning (one per line, e.g. .is-active, .modal-open).', 'fastlayer' ); ?></p>
					</div>
				</details>
				<?php
				break;
			case 'enable_css_delivery':
				?>
				<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_css_delivery', $options ); ?>>
					<label class="wpfl-toggle" for="wpfl-option-enable_css_inline">
						<?php $this->render_toggle_input( 'enable_css_inline', '1' === (string) ( $options['enable_css_inline'] ?? '0' ) || '1' === (string) ( $options['enable_critical_css'] ?? '0' ) ); ?>
						<span class="wpfl-toggle-slider"></span>
						<span class="wpfl-toggle-label"><?php esc_html_e( 'Inline critical CSS', 'fastlayer' ); ?></span>
					</label>
					<p class="description"><?php esc_html_e( 'Put the styles for the first screen in the page HTML.', 'fastlayer' ); ?></p>
				</div>
				<?php
				break;
			case 'cache_expiration':
				?>
				<div class="wpfl-field">
					<label for="cache_expiration"><?php esc_html_e( 'Cache lifetime (hours)', 'fastlayer' ); ?></label>
					<input type="number" id="cache_expiration" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[cache_expiration]" value="<?php echo esc_attr( $options['cache_expiration'] ?? 10 ); ?>" min="1" max="720">
					<p class="description"><?php esc_html_e( 'How long the cache files should be kept before being automatically cleared.', 'fastlayer' ); ?></p>
				</div>
				<?php
				break;
		}
	}

	/**
	 * Returns the primary toggles for a settings tab.
	 *
	 * @param string $tab Active tab.
	 * @return array
	 */
	private function get_essential_options( $tab ) {
		// V3 has no essentials block; Script manager is an option card on Tools.
		unset( $tab );
		return array();
	}

	/**
	 * Opens the tab's single More options disclosure.
	 */
	private function open_more_options() {
		echo '<details class="wpfl-advanced" id="wpfl-more-options"><summary>' . esc_html__( 'More options', 'fastlayer' ) . '</summary>';
	}

	/**
	 * Renders a subordinate card within More options.
	 *
	 * @param string $title Card label.
	 * @param array  $options Saved settings.
	 * @param array  $settings Toggle definitions.
	 */
	private function render_option_card( $title, $options, $settings, $icon = '', $description = '' ) {
		if ( '' === $description ) {
			echo '<details class="wpfl-option-card"><summary>' . esc_html( $title ) . '</summary>';
		} else {
			echo '<details class="wpfl-option-card" data-wpfl-icon="' . esc_attr( $icon ) . '">';
			$this->render_tool_summary( $title, $description );
		}
		foreach ( $settings as $key => $setting ) {
			$parent = 'imagekit_debug_overlay' === $key ? 'enable_imagekit_cdn' : '';
			$this->render_option_row( $key, $options[ $key ], $setting, $parent, $options );
		}
		echo '</details>';
	}

	/**
	 * Renders a checkbox with a short label and help line.
	 *
	 * @param string $key Setting key.
	 * @param string $value Saved value.
	 * @param array  $setting Label, help and optional caution.
	 * @param string $parent_key Optional parent toggle key.
	 * @param array  $options Saved settings used to determine visibility.
	 */
	private function render_option_row( $key, $value, $setting, $parent_key = '', $options = array(), $attributes = '' ) {
		$field_id = 'wpfl-option-' . $key;
		?>
		<div class="wpfl-field wpfl-option-row" <?php $this->render_option_dependency( $parent_key, $options ); ?>>
			<label class="wpfl-toggle" for="<?php echo esc_attr( $field_id ); ?>">
				<?php $this->render_toggle_input( $key, '1' === (string) $value, '', $attributes ); ?>
				<span class="wpfl-toggle-slider"></span>
				<span class="wpfl-toggle-label"><?php echo esc_html( $setting[0] ); ?></span>
			</label>
			<p class="description"><?php echo esc_html( $setting[1] ); ?></p>
			<?php if ( in_array( $key, array( 'enable_js_defer', 'enable_js_smart_delay', 'enable_css_combine', 'enable_js_combine' ), true ) && '1' === (string) ( $options['enable_js_safe_mode'] ?? '0' ) ) : ?>
				<?php $this->render_safe_mode_pause_note(); ?>
			<?php endif; ?>
			<?php $this->render_js_blocked_note( $key, $options ); ?>
			<?php if ( ! empty( $setting[2] ) ) : ?>
				<?php $this->render_layout_caution(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Emits the initial state of a dependent row without changing its form value.
	 *
	 * @param string $parent_key Parent toggle key.
	 * @param array  $options Saved settings.
	 */
	private function render_option_dependency( $parent_key, $options ) {
		if ( '' === $parent_key ) {
			return;
		}
		$enabled = '1' === (string) ( $options[ $parent_key ] ?? '0' ) ||
			( 'enable_css_remove_unused' === $parent_key && '1' === (string) ( $options['enable_rucss'] ?? '0' ) );
		printf( 'data-wpfl-option-parent="%s"', esc_attr( $parent_key ) );
		if ( ! $enabled ) {
			echo ' hidden';
		}
	}

	/**
	 * Renders server-side navigation for the available settings tabs.
	 *
	 * @param array  $tabs    Available settings tabs.
	 * @param string $current Active tab.
	 */
	private function render_page_navigation( $tabs, $current ) {
		$recommended = $this->count_recommended_boosts();
		?>
		<nav class="wpfl-page-navigation" aria-label="<?php esc_attr_e( 'FastLayer navigation', 'fastlayer' ); ?>">
			<?php
			foreach ( $tabs as $key => $tab ) :
				$url = add_query_arg(
					array(
						'page' => 'wp-fastlayer',
						'tab'  => $key,
					),
					admin_url( 'admin.php' )
				);
				?>
				<a class="wpfl-page-navigation-item<?php echo $key === $current ? ' wpfl-page-navigation-item-active' : ''; ?>"
					href="<?php echo esc_url( $url ); ?>"
					data-wpfl-tab="<?php echo esc_attr( $key ); ?>"
					<?php
					if ( $key === $current ) :
						?>
						aria-current="page"<?php endif; ?>>
					<span class="wpfl-nav-icon dashicons <?php echo esc_attr( $tab[1] ); ?>" aria-hidden="true"></span>
					<span class="wpfl-nav-label"><?php echo esc_html( $tab[0] ); ?></span>
					<?php if ( 'boost' === $key && $recommended > 0 ) : ?>
					<span class="wpfl-nav-count"><?php echo esc_html( number_format_i18n( $recommended ) ); ?></span>
				<?php endif; ?>
			</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	private function render_save_bar() {
		$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.

		echo '<div class="wpfl-savebar">';
		printf(
			'<span class="wpfl-unsaved-changes" role="status" data-one="%1$s" data-many="%2$s" hidden>%3$s</span>',
			/* translators: %d: number of changed settings (always 1). */
			esc_attr__( '%d unsaved change', 'fastlayer' ),
			/* translators: %d: number of changed settings. */
			esc_attr__( '%d unsaved changes', 'fastlayer' ),
			esc_html__( 'Unsaved changes', 'fastlayer' )
		);
		echo '<button type="button" class="wpfl-discard-btn" hidden>' . esc_html__( 'Discard', 'fastlayer' ) . '</button>';
		if ( 'true' === $settings_updated ) {
			echo '<div class="wpfl-save-success-pill" id="wpfl-save-success-pill" role="status" aria-live="polite">';
			echo '<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>';
			echo '<span class="wpfl-save-success-text">' . esc_html__( 'Settings saved successfully.', 'fastlayer' ) . '</span>';
			echo '</div>';
		}
		submit_button( __( 'Save Changes', 'fastlayer' ), 'primary', 'submit', true, array( 'class' => 'wpfl-submit-btn' ) );
		echo '</div>';
	}

	private function render_layout_caution() {
		echo '<p class="description wpfl-setting-caution">' . esc_html__( 'Test your site after enabling.', 'fastlayer' ) . '</p>';
	}

	private function render_safe_mode_pause_note() {
		echo '<p class="description wpfl-safe-mode-note"><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span><span>' . esc_html__( 'Paused by Safe Mode', 'fastlayer' ) . '</span></p>';
	}

	/**
	 * Tells whether another JavaScript setting switches this one off on save.
	 *
	 * Mirrors the conflict rules in sanitize_options().
	 *
	 * @param string $key     Setting key.
	 * @param array  $options Saved settings.
	 * @return bool
	 */
	private function is_js_setting_blocked( $key, $options ) {
		$delay = '1' === (string) ( $options['enable_js_smart_delay'] ?? '0' );
		$defer = '1' === (string) ( $options['enable_js_defer'] ?? '0' );
		return ( 'enable_js_async' === $key && $delay ) || ( 'enable_js_combine' === $key && ( $delay || $defer ) );
	}

	/**
	 * Explains why a blocked JavaScript setting cannot be switched on.
	 *
	 * @param string $key     Setting key.
	 * @param array  $options Saved settings.
	 */
	private function render_js_blocked_note( $key, $options ) {
		if ( ! $this->is_js_setting_blocked( $key, $options ) ) {
			return;
		}
		$note = 'enable_js_async' === $key
			? __( 'To use this, turn off Delay JavaScript and save.', 'fastlayer' )
			: __( 'To use this, turn off Delay JavaScript and Defer JavaScript, then save.', 'fastlayer' );
		echo '<p class="description wpfl-safe-mode-note"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span>' . esc_html( $note ) . '</span></p>';
	}

	private function render_page_header() {
		$options      = get_option( $this->option_name, array() );
		$cache_on     = '1' === (string) ( $options['enable_cache'] ?? '0' );
		$cache_ready  = $cache_on && defined( 'WP_CACHE' ) && WP_CACHE
			&& Bootstrap::is_our_advanced_cache_dropin( Bootstrap::ADVANCED_CACHE_DROPIN );
		$can_rebuild  = $cache_ready && '1' === (string) ( $options['enable_preload'] ?? '0' );
		$cache_status = __( 'Page caching is off', 'fastlayer' );
		if ( $cache_on ) {
			$cache_status = $cache_ready
				? __( 'Site is fast & protected', 'fastlayer' )
				: __( 'Page cache drop-in is unavailable', 'fastlayer' );
		}
		?>
		<div class="wpfl-header">
			<div class="wpfl-logo">
				<span class="wpfl-logo-tile dashicons dashicons-performance" aria-hidden="true"></span>
				<div class="wpfl-logo-text">
					<div class="wpfl-title-wrap">
						<strong class="wpfl-brand"><?php echo esc_html( $this->get_menu_title() ); ?></strong>
						<?php if ( defined( 'FASTLAYER_VERSION' ) ) : ?>
							<span class="wpfl-version-pill"><?php echo esc_html__( 'v', 'fastlayer' ) . esc_html( FASTLAYER_VERSION ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<p class="wpfl-cache-pill<?php echo $cache_ready ? ' is-ready' : ''; ?>"><?php echo esc_html( $cache_status ); ?></p>
			<div class="wpfl-header-actions">
				<button type="button" class="button wpfl-cmd-trigger" id="wpfl-cmd-trigger" data-wpfl-cmd-open aria-label="<?php esc_attr_e( 'Quick Search & Command Palette (Ctrl+K)', 'fastlayer' ); ?>">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<span class="wpfl-cmd-trigger-text"><?php esc_html_e( 'Quick Search...', 'fastlayer' ); ?></span>
					<kbd class="wpfl-cmd-kbd">Ctrl K</kbd>
				</button>
				<?php
				$backup_snapshot = get_option( 'fastlayer_options_backup', array() );
				if ( is_array( $backup_snapshot ) && ! empty( $backup_snapshot['options'] ) ) :
					$backup_age = isset( $backup_snapshot['timestamp'] ) ? human_time_diff( (int) $backup_snapshot['timestamp'], time() ) : '';
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-undo-form">
						<input type="hidden" name="action" value="fastlayer_restore_backup">
						<?php wp_nonce_field( 'fastlayer_restore_backup_nonce' ); ?>
						<button type="submit" class="button wpfl-header-action wpfl-header-undo-btn" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: relative time ago */ __( 'Undo Last Change (Restore snapshot from %s ago)', 'fastlayer' ), $backup_age ) ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: relative time ago */ __( 'Undo Last Change (Restore snapshot from %s ago)', 'fastlayer' ), $backup_age ) ); ?>">
							<span class="dashicons dashicons-backup" aria-hidden="true"></span>
						</button>
					</form>
				<?php endif; ?>
				<button type="button" class="button wpfl-header-action wpfl-theme-toggle" data-wpfl-theme-toggle aria-label="<?php esc_attr_e( 'Switch colour scheme', 'fastlayer' ); ?>" title="<?php esc_attr_e( 'Colour scheme', 'fastlayer' ); ?>">
					<span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span>
				</button>
				<?php if ( $can_rebuild ) : ?>
					<button type="button" class="button button-primary wpfl-rebuild-cache" id="wpfl-rebuild-cache"><?php esc_html_e( 'Clear & rebuild cache', 'fastlayer' ); ?></button>
					<span id="wpfl-rebuild-status" class="wpfl-rebuild-status" role="status"></span>
					<noscript><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer&tab=overview#wpfl-cache-overview' ) ); ?>"><?php esc_html_e( 'Cache actions', 'fastlayer' ); ?></a></noscript>
				<?php else : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer&tab=overview#wpfl-cache-overview' ) ); ?>"><?php esc_html_e( 'Cache settings', 'fastlayer' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		$this->render_conflict_detector_banner( 'safe_mode_limiting' );
		$this->render_settings_saved_notice();
		$this->render_option_guide_modal();
		$this->render_command_palette_modal();
	}

	private function render_settings_saved_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice flags after redirect; no state changes.
		$backup_restored  = isset( $_GET['backup_restored'] ) ? sanitize_key( wp_unslash( $_GET['backup_restored'] ) ) : '';
		$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_key( wp_unslash( $_GET['settings-updated'] ) ) : '';
		$cache_notice     = isset( $_GET['cache'] ) ? sanitize_key( wp_unslash( $_GET['cache'] ) ) : '';
		$css_js_notice    = isset( $_GET['css_js_cache'] ) ? sanitize_key( wp_unslash( $_GET['css_js_cache'] ) ) : '';
		$preset_notice    = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '';
		$import_success   = isset( $_GET['import_success'] ) ? sanitize_key( wp_unslash( $_GET['import_success'] ) ) : '';
		$takeover_notice  = isset( $_GET['fastlayer_takeover'] ) ? sanitize_key( wp_unslash( $_GET['fastlayer_takeover'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$toast_title = '';
		$toast_text  = '';

		if ( '1' === $backup_restored ) {
			$toast_title = __( 'Snapshot Restored', 'fastlayer' );
			$toast_text  = __( 'Previous FastLayer configuration snapshot restored and caches refreshed successfully!', 'fastlayer' );
		} elseif ( 'dropin_ok' === $takeover_notice ) {
			$toast_title = __( 'Cache Drop-In Activated', 'fastlayer' );
			$toast_text  = __( 'FastLayer took over advanced-cache.php, enabled WP_CACHE in wp-config.php, and refreshed the cache!', 'fastlayer' );
		} elseif ( 'plugins_ok' === $takeover_notice ) {
			$toast_title = __( 'Conflicts Resolved', 'fastlayer' );
			$toast_text  = __( 'Conflicting cache/lazy-load plugins were deactivated and FastLayer took over page caching cleanly!', 'fastlayer' );
		} elseif ( 'true' === $settings_updated ) {
			$toast_title = __( 'Settings Saved', 'fastlayer' );
			$toast_text  = __( 'Your FastLayer optimization settings have been saved and synchronized.', 'fastlayer' );
		} elseif ( 'cleared' === $cache_notice ) {
			$toast_title = __( 'All Cache Purged', 'fastlayer' );
			$toast_text  = __( 'All cached HTML pages and minified assets were cleared successfully!', 'fastlayer' );
		} elseif ( 'cleared' === $css_js_notice ) {
			$toast_title = __( 'CSS/JS Cache Cleared', 'fastlayer' );
			$toast_text  = __( 'Combined and minified CSS/JS assets were refreshed successfully!', 'fastlayer' );
		} elseif ( '' !== $preset_notice ) {
			$presets = $this->get_performance_presets();
			if ( isset( $presets[ $preset_notice ] ) ) {
				$toast_title = __( 'Performance Preset Activated', 'fastlayer' );
				$toast_text  = sprintf(
					/* translators: %s: Name of the applied performance preset. */
					__( 'Applied "%s" profile and refreshed all caches.', 'fastlayer' ),
					$presets[ $preset_notice ]['label']
				);
			}
		} elseif ( '1' === $import_success ) {
			$toast_title = __( 'Configuration Imported', 'fastlayer' );
			$toast_text  = __( 'FastLayer settings restored from JSON snapshot and caches cleared!', 'fastlayer' );
		}

		if ( '' !== $toast_title && '' !== $toast_text ) {
			?>
			<div class="wpfl-toast-popup" id="wpfl-restore-toast-popup" role="status" aria-live="polite">
				<div class="wpfl-toast-popup-inner">
					<span class="wpfl-toast-popup-icon" aria-hidden="true">
						<span class="dashicons dashicons-yes-alt"></span>
					</span>
					<div class="wpfl-toast-popup-body">
						<strong class="wpfl-toast-popup-title"><?php echo esc_html( $toast_title ); ?></strong>
						<p class="wpfl-toast-popup-text"><?php echo esc_html( $toast_text ); ?></p>
					</div>
					<button type="button" class="wpfl-toast-popup-close" data-wpfl-toast-close aria-label="<?php esc_attr_e( 'Dismiss notification', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>
				<div class="wpfl-toast-popup-bar">
					<span class="wpfl-toast-popup-bar-fill"></span>
				</div>
			</div>
			<?php
		}

		$imagekit_notice = get_transient( 'fastlayer_imagekit_test_notice' );
		if ( is_array( $imagekit_notice ) && ! empty( $imagekit_notice['message'] ) ) {
			$notice_class = ( isset( $imagekit_notice['type'] ) && 'success' === $imagekit_notice['type'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $notice_class ) . ' wpfastlayer-notice is-dismissible"><p>' . esc_html( $imagekit_notice['message'] ) . '</p></div>';
			delete_transient( 'fastlayer_imagekit_test_notice' );
		}
	}

	/**
	 * Collects active plugin, caching, and configuration conflicts that can reduce site speed.
	 *
	 * @param array|null $options Optional FastLayer options override.
	 * @return array<int, array<string, string>>
	 */
	public static function get_detected_conflicts( $options = null ) {
		if ( ! is_array( $options ) ) {
			$options = get_option( 'fastlayer_options', array() );
		}
		if ( ! is_array( $options ) ) {
			$options = array();
		}

		$conflicts      = array();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active_plugins  = array_merge( $active_plugins, array_keys( $network_plugins ) );
		}

		$known_cache_conflicts = array(
			'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
			'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
			'autoptimize/autoptimize.php'                => 'Autoptimize',
			'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'            => 'SiteGround Speed Optimizer',
			'breeze/breeze.php'                          => 'Breeze',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird Performance',
			'flying-press/flying-press.php'              => 'FlyingPress',
			'perfmatters/perfmatters.php'                => 'Perfmatters',
			'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
		);

		$detected_cache = array();
		foreach ( $known_cache_conflicts as $slug => $label ) {
			if ( in_array( $slug, $active_plugins, true ) ) {
				$detected_cache[] = $label;
			}
		}

		if ( ! empty( $detected_cache ) ) {
			$conflicts[] = array(
				'id'           => 'competing_cache_plugins',
				'severity'     => 'warning',
				'title'        => sprintf(
					/* translators: %s: comma-separated list of competing optimization plugins */
					__( 'Smart Conflict Detector: %s is also active on this site.', 'fastlayer' ),
					implode( ', ', $detected_cache )
				),
				'message'      => __( 'Running two page caching or CSS/JS minification plugins simultaneously can cause broken layouts, duplicate script delaying, or slower server response times. For best results, keep only FastLayer active for caching and asset optimization.', 'fastlayer' ),
				'action_url'   => admin_url( 'plugins.php' ),
				'action_label' => __( 'Manage Plugins', 'fastlayer' ),
				'action_icon'  => 'dashicons-admin-plugins',
				'post_action'  => 'fastlayer_takeover_plugins',
				'post_nonce'   => 'fastlayer_takeover_plugins_nonce',
				'post_label'   => __( 'Deactivate & Take Over', 'fastlayer' ),
			);
		}

		$fastlayer_image_opt_on = ( ! isset( $options['enable_lazyload'] ) || '1' === (string) $options['enable_lazyload'] )
			|| ( isset( $options['enable_smart_lcp_optimization'] ) && '1' === (string) $options['enable_smart_lcp_optimization'] )
			|| ( isset( $options['enable_webp'] ) && '1' === (string) $options['enable_webp'] );

		if ( $fastlayer_image_opt_on ) {
			$known_media_conflicts = array(
				'wp-smushit/wp-smush.php'               => 'WP Smush',
				'wp-smush-pro/wp-smush.php'             => 'WP Smush Pro',
				'a3-lazy-load/a3-lazy-load.php'         => 'a3 Lazy Load',
				'rocket-lazy-load/rocket-lazy-load.php' => 'Lazy Load by WP Rocket',
				'ewww-image-optimizer/ewww-image-optimizer.php' => 'EWWW Image Optimizer',
				'imagify/imagify.php'                   => 'Imagify',
				'shortpixel-image-optimiser/wp-shortpixel.php' => 'ShortPixel Image Optimizer',
				'optimole-wp/optimole-wp.php'           => 'Optimole',
				'jetpack-boost/jetpack-boost.php'       => 'Jetpack Boost',
			);

			$detected_media = array();
			foreach ( $known_media_conflicts as $slug => $label ) {
				if ( ! in_array( $slug, $active_plugins, true ) ) {
					continue;
				}
				if ( 0 === strpos( $slug, 'wp-smush' ) ) {
					$smush_settings = get_option( 'wp-smush-settings', array() );
					if ( is_array( $smush_settings ) && array_key_exists( 'lazy_load', $smush_settings ) && empty( $smush_settings['lazy_load'] ) ) {
						continue;
					}
				}
				if ( ! in_array( $label, $detected_media, true ) ) {
					$detected_media[] = $label;
				}
			}

			if ( ! empty( $detected_media ) ) {
				$media_list  = implode( ', ', $detected_media );
				$conflicts[] = array(
					'id'           => 'competing_lazyload_plugins',
					'severity'     => 'warning',
					'title'        => sprintf(
						/* translators: %s: comma-separated list of competing image/lazy-load plugins */
						__( 'Image / Lazy-Load Conflict: %s is active alongside FastLayer.', 'fastlayer' ),
						$media_list
					),
					'message'      => sprintf(
						/* translators: %s: comma-separated list of competing image/lazy-load plugins */
						__( 'Running another plugin\'s Lazy Load or WebP replacement at the same time as FastLayer can replace hero/LCP images with placeholder data URIs and slow down page rendering. Disable Lazy Load & WebP delivery inside %s (or turn them off in FastLayer Media Settings).', 'fastlayer' ),
						$media_list
					),
					'action_url'   => admin_url( 'plugins.php' ),
					'action_label' => __( 'Manage Plugins', 'fastlayer' ),
					'action_icon'  => 'dashicons-admin-plugins',
					'post_action'  => 'fastlayer_takeover_plugins',
					'post_nonce'   => 'fastlayer_takeover_plugins_nonce',
					'post_label'   => __( 'Auto-Fix Conflicts', 'fastlayer' ),
				);
			}
		}

		$cache_enabled = ! isset( $options['enable_cache'] ) || '1' === (string) $options['enable_cache'];
		if ( $cache_enabled ) {
			if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) ) {
				$foreign_dropin = Bootstrap::detect_foreign_advanced_cache_dropin();
				if ( '' !== $foreign_dropin ) {
					$conflicts[] = array(
						'id'           => 'foreign_dropin_blocking',
						'severity'     => 'warning',
						'title'        => sprintf(
							/* translators: %s: foreign caching plugin name */
							__( 'Leftover Cache Drop-In Blocking 0ms Cache (%s)', 'fastlayer' ),
							$foreign_dropin
						),
						'message'      => __( 'An old advanced-cache.php file from another caching plugin is still in wp-content/, so pages boot full WordPress before serving cache. Click Take Over Drop-In to replace it with FastLayer safely without FTP.', 'fastlayer' ),
						'action_url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
						'action_label' => __( 'Open Cache Settings', 'fastlayer' ),
						'action_icon'  => 'dashicons-image-filter',
						'post_action'  => 'fastlayer_takeover_dropin',
						'post_nonce'   => 'fastlayer_takeover_dropin_nonce',
						'post_label'   => __( 'Take Over Drop-In Now', 'fastlayer' ),
					);
				}

				$wp_cache_issue = Bootstrap::get_wp_cache_config_issue();
				if ( '' !== $wp_cache_issue ) {
					$conflicts[] = array(
						'id'           => 'wp_cache_disabled',
						'severity'     => 'warning',
						'title'        => __( 'Early Page Cache Disabled in wp-config.php (WP_CACHE is not true)', 'fastlayer' ),
						'message'      => __( 'WP_CACHE is currently set to false, commented out, or missing in wp-config.php (often left by an old cache plugin). Click Enable WP_CACHE Now to activate 0ms early caching without FTP.', 'fastlayer' ),
						'action_url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
						'action_label' => __( 'Open Cache Settings', 'fastlayer' ),
						'action_icon'  => 'dashicons-image-filter',
						'post_action'  => 'fastlayer_takeover_dropin',
						'post_nonce'   => 'fastlayer_takeover_dropin_nonce',
						'post_label'   => __( 'Enable WP_CACHE Now', 'fastlayer' ),
					);
				}
			}

			$cache_block = get_transient( 'fastlayer_cache_block_notice' );
			if ( is_array( $cache_block ) && ! empty( $cache_block['reason'] ) ) {
				$detail         = ! empty( $cache_block['detail'] ) ? (string) $cache_block['detail'] : (string) $cache_block['reason'];
				$blocked_url    = ! empty( $cache_block['url'] ) ? (string) $cache_block['url'] : home_url( '/' );
				$is_php_session = false !== stripos( $detail, 'phpsessid' ) || 'session_cookie' === (string) $cache_block['reason'];
				$conflicts[]    = array(
					'id'           => 'frontend_cache_blocked',
					'severity'     => 'warning',
					'title'        => sprintf(
						/* translators: %s: blocking header or session cookie detail */
						__( 'Page Caching Blocked on Frontend (%s)', 'fastlayer' ),
						$detail
					),
					'message'      => $is_php_session
						? sprintf(
							/* translators: %s: URL whose cache save was blocked */
							__( 'Guest requests (such as %s) are receiving a PHPSESSID cookie or PHP session Cache-Control: no-store header, so 0 pages are being cached. Either stop the plugin/theme from calling session_start() on public pages, or enable "Allow Caching When Plugins Start PHP Sessions (PHPSESSID)" in Cache Settings.', 'fastlayer' ),
							$blocked_url
						)
						: sprintf(
							/* translators: %s: URL whose cache save was blocked */
							__( 'Guest requests (such as %s) are sending a private/no-store Cache-Control header, which forces FastLayer and server/CDN caches to bypass caching. Find the plugin or theme calling nocache_headers() or session_start() on public pages.', 'fastlayer' ),
							$blocked_url
						),
					'action_url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
					'action_label' => __( 'Open Cache Settings', 'fastlayer' ),
					'action_icon'  => 'dashicons-image-filter',
				);
			}
		}

		$safe_mode_on     = isset( $options['enable_js_safe_mode'] ) && '1' === (string) $options['enable_js_safe_mode'];
		$js_or_combine_on = ( isset( $options['enable_js_defer'] ) && '1' === (string) $options['enable_js_defer'] )
			|| ( isset( $options['enable_js_smart_delay'] ) && '1' === (string) $options['enable_js_smart_delay'] )
			|| ( isset( $options['enable_js_async'] ) && '1' === (string) $options['enable_js_async'] )
			|| ( isset( $options['enable_js_combine'] ) && '1' === (string) $options['enable_js_combine'] )
			|| ( isset( $options['enable_css_combine'] ) && '1' === (string) $options['enable_css_combine'] );

		if ( $safe_mode_on && $js_or_combine_on ) {
			$conflicts[] = array(
				'id'           => 'safe_mode_limiting',
				'severity'     => 'warning',
				'title'        => __( 'Settings Conflict: Safe Mode is Bypassing JS & CSS Optimization', 'fastlayer' ),
				'message'      => __( 'Safe Mode bypasses Defer, Async, Smart Delay, and CSS/JS Combine for local theme and plugin assets. Minification still runs. Turn Safe Mode off to use those delivery options.', 'fastlayer' ),
				'action_url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost&wpfl_focus=enable_js_safe_mode#wpfl-safe-mode-control' ),
				'action_label' => __( 'Review Safe Mode', 'fastlayer' ),
				'action_icon'  => 'dashicons-admin-page',
			);
		}

		$css_inline_on   = isset( $options['enable_css_inline'] ) && '1' === (string) $options['enable_css_inline'];
		$css_delivery_on = ( isset( $options['enable_css_delivery'] ) && '1' === (string) $options['enable_css_delivery'] )
			|| ( isset( $options['enable_rucss'] ) && '1' === (string) $options['enable_rucss'] )
			|| ( isset( $options['enable_css_remove_unused'] ) && '1' === (string) $options['enable_css_remove_unused'] );

		if ( $css_inline_on && ! $css_delivery_on ) {
			$conflicts[] = array(
				'id'           => 'critical_css_without_delivery',
				'severity'     => 'warning',
				'title'        => __( 'Settings Conflict: Inline Critical CSS Active Without CSS Delivery', 'fastlayer' ),
				'message'      => __( 'FastLayer is inlining Critical CSS into <head>, but external stylesheets remain render-blocking because Optimize CSS Delivery and RUCSS are OFF. Enable Optimize CSS Delivery (or RUCSS) in HTML & CSS Settings.', 'fastlayer' ),
				'action_url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
				'action_label' => __( 'Open CSS Settings', 'fastlayer' ),
				'action_icon'  => 'dashicons-editor-code',
			);
		}

		return $conflicts;
	}

	/**
	 * Scans active plugins, runtime cache blockers, and conflicting settings and displays top banners.
	 */
	private function render_conflict_detector_banner( $excluded_conflict_id = '', $only_conflict_id = '' ) {
		$conflicts = self::get_detected_conflicts();
		if ( empty( $conflicts ) ) {
			return;
		}

		foreach ( $conflicts as $conflict ) :
			if ( $excluded_conflict_id === $conflict['id'] || ( '' !== $only_conflict_id && $only_conflict_id !== $conflict['id'] ) ) {
				continue;
			}
			$action_url   = ! empty( $conflict['action_url'] ) ? $conflict['action_url'] : admin_url( 'plugins.php' );
			$action_label = ! empty( $conflict['action_label'] ) ? $conflict['action_label'] : __( 'Review', 'fastlayer' );
			$action_icon  = ! empty( $conflict['action_icon'] ) ? $conflict['action_icon'] : 'dashicons-admin-plugins';
			?>
		<div class="wpfl-conflict-banner" role="alert" data-wpfl-conflict-id="<?php echo esc_attr( $conflict['id'] ); ?>">
			<div class="wpfl-conflict-icon">
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			</div>
			<div class="wpfl-conflict-content">
				<strong><?php echo esc_html( $conflict['title'] ); ?></strong>
				<p><?php echo esc_html( $conflict['message'] ); ?></p>
			</div>
			<div class="wpfl-conflict-actions">
				<?php if ( ! empty( $conflict['post_action'] ) && ! empty( $conflict['post_nonce'] ) && ! empty( $conflict['post_label'] ) && ( 'fastlayer_takeover_plugins' !== $conflict['post_action'] || current_user_can( 'activate_plugins' ) ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 6px 0 0;">
						<input type="hidden" name="action" value="<?php echo esc_attr( $conflict['post_action'] ); ?>">
						<?php wp_nonce_field( $conflict['post_nonce'] ); ?>
						<button type="submit" class="wpfl-btn wpfl-conflict-btn">
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<span><?php echo esc_html( $conflict['post_label'] ); ?></span>
						</button>
					</form>
				<?php else : ?>
					<a href="<?php echo esc_url( $action_url ); ?>" class="wpfl-btn wpfl-conflict-btn">
						<span class="dashicons <?php echo esc_attr( $action_icon ); ?>" aria-hidden="true"></span>
						<span><?php echo esc_html( $action_label ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</div>
			<?php
		endforeach;
	}

	/**
	 * One-click admin action to take over a foreign advanced-cache.php drop-in
	 * and enable WP_CACHE in wp-config.php without requiring FTP access.
	 *
	 * @return void
	 */
	public function handle_takeover_dropin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		check_admin_referer( 'fastlayer_takeover_dropin_nonce' );

		$dropin_ok = Bootstrap::install_advanced_cache_dropin( true );
		$config_ok = Bootstrap::add_wp_cache_constant( true );
		Bootstrap::get_instance()->ensure_static_config();
		Page_Cache::get_instance()->clear_all_cache( false );

		$redirect_flag = ( $dropin_ok && $config_ok ) ? 'dropin_ok' : 'dropin_error';
		$referer       = wp_get_referer();
		$redirect_url  = $referer ? add_query_arg( 'fastlayer_takeover', $redirect_flag, $referer ) : admin_url( 'admin.php?page=wp-fastlayer&fastlayer_takeover=' . $redirect_flag );
		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * One-click admin action to deactivate competing caching / lazy-load plugins
	 * (or disable WP Smush lazy load) and take over advanced-cache.php + WP_CACHE.
	 *
	 * @return void
	 */
	public function handle_takeover_plugins() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		check_admin_referer( 'fastlayer_takeover_plugins_nonce' );

		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$competing_slugs = array(
			'wp-rocket/wp-rocket.php',
			'litespeed-cache/litespeed-cache.php',
			'autoptimize/autoptimize.php',
			'w3-total-cache/w3-total-cache.php',
			'wp-super-cache/wp-cache.php',
			'wp-fastest-cache/wpFastestCache.php',
			'sg-cachepress/sg-cachepress.php',
			'breeze/breeze.php',
			'hummingbird-performance/wp-hummingbird.php',
			'flying-press/flying-press.php',
			'perfmatters/perfmatters.php',
			'wp-optimize/wp-optimize.php',
			'a3-lazy-load/a3-lazy-load.php',
			'rocket-lazy-load/rocket-lazy-load.php',
		);

		$active_plugins = (array) get_option( 'active_plugins', array() );
		$to_deactivate  = array_values( array_intersect( $competing_slugs, $active_plugins ) );
		if ( ! empty( $to_deactivate ) && function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( $to_deactivate, true );
		}

		// Keep WP Smush image compression active, while disabling only its conflicting lazy-load module.
		foreach ( array( 'wp-smushit/wp-smush.php', 'wp-smush-pro/wp-smush.php' ) as $smush_slug ) {
			if ( in_array( $smush_slug, $active_plugins, true ) ) {
				$smush_settings = get_option( 'wp-smush-settings', array() );
				if ( ! is_array( $smush_settings ) ) {
					$smush_settings = array();
				}
				$smush_settings['lazy_load'] = false;
				update_option( 'wp-smush-settings', $smush_settings );
				break;
			}
		}

		Bootstrap::install_advanced_cache_dropin( true );
		Bootstrap::add_wp_cache_constant( true );
		Bootstrap::get_instance()->ensure_static_config();
		Page_Cache::get_instance()->clear_all_cache( false );

		$referer      = wp_get_referer();
		$redirect_url = $referer ? add_query_arg( 'fastlayer_takeover', 'plugins_ok', $referer ) : admin_url( 'admin.php?page=wp-fastlayer&fastlayer_takeover=plugins_ok' );
		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Returns the curated one-click performance presets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_performance_presets() {
		$safe = array(
			'enable_cache'                            => '1',
			'enable_preload'                          => '1',
			'cache_expiration'                        => 24,
			'enable_instant_click'                    => '1',
			'enable_minify'                           => '1',
			'enable_html_remove_comments'             => '1',
			'enable_html_remove_whitespace'           => '1',
			'enable_html_preserve_gutenberg_comments' => '1',
			'enable_minify_css'                       => '1',
			'enable_css_combine'                      => '0',
			'enable_css_remove_comments'              => '1',
			'enable_css_remove_unused'                => '0',
			'enable_smart_gutenberg_css_optimization' => '1',
			'enable_google_fonts_display'             => '1',
			'enable_google_fonts_preconnect'          => '1',
			'enable_elementor_icon_font_swap'         => '0',
			'enable_local_font_display_swap'          => '1',
			'enable_preload_fonts'                    => '1',
			'enable_disable_dashicons'                => '0',
			'enable_css_inline'                       => '0',
			'enable_css_delivery'                     => '0',
			'enable_critical_css'                     => '0',
			'enable_auto_critical_css'                => '0',
			'enable_rucss'                            => '0',
			'enable_minify_js'                        => '1',
			'enable_js_combine'                       => '0',
			'enable_js_remove_comments'               => '1',
			'enable_js_defer'                         => '1',
			'enable_js_async'                         => '0',
			'enable_js_safe_mode'                     => '1',
			'enable_js_smart_delay'                   => '0',
			'enable_lazyload'                         => '1',
			'enable_lazyload_iframes'                 => '1',
			'enable_lazyload_videos'                  => '0',
			'enable_smart_lcp_optimization'           => '1',
			'enable_lcp_preload'                      => '1',
			'enable_lcp_hero_background'              => '0',
			'enable_webp'                             => '1',
			'enable_image_delivery'                   => '1',
			'enable_progressive_image_loading'        => '0',
			'heartbeat_control'                       => 'modify',
			'heartbeat_frontend_behavior'             => 'disable',
			'heartbeat_frequency'                     => '60',
			'enable_woocommerce_turbo'                => '1',
			'wc_disable_cart_fragments'               => '1',
			'wc_dequeue_styles_non_shop'              => '0',
			'wc_defer_scripts'                        => '0',
		);

		$recommended = array_merge(
			$safe,
			array(
				'enable_css_remove_unused'   => '1',
				'enable_css_inline'          => '1',
				'enable_css_delivery'        => '1',
				'enable_auto_critical_css'   => '1',
				'enable_disable_dashicons'   => '1',
				'enable_js_safe_mode'        => '1',
				'enable_js_smart_delay'      => '1',
				'enable_lazyload_videos'     => '1',
				'enable_lcp_hero_background' => '1',
				'wc_dequeue_styles_non_shop' => '1',
				'wc_defer_scripts'           => '1',
			)
		);

		$extreme = array_merge(
			$recommended,
			array(
				'enable_css_delivery'              => '1',
				'enable_js_safe_mode'              => '0',
				'enable_css_combine'               => '1',
				'enable_critical_css'              => '1',
				'enable_rucss'                     => '1',
				'enable_progressive_image_loading' => '1',
				'enable_lqip_placeholders'         => '1',
			)
		);

		return array(
			'safe'        => array(
				'label'       => __( 'Safe', 'fastlayer' ),
				'badge'       => __( 'Recommended', 'fastlayer' ),
				'description' => __( 'Apply basic caching, minification, fonts, and image optimizations.', 'fastlayer' ),
				'highlights'  => array(
					__( 'Page cache, warming, and link prefetching', 'fastlayer' ),
					__( 'HTML/CSS/JS Minify + Safe JS Defer + WebP', 'fastlayer' ),
					__( 'Font Swap & Preconnect + Heartbeat Control (60s)', 'fastlayer' ),
				),
				'settings'    => $safe,
			),
			'recommended' => array(
				'label'       => __( 'Recommended', 'fastlayer' ),
				'badge'       => __( 'Test your site after enabling', 'fastlayer' ),
				'description' => __( 'Add script delays, CSS delivery improvements, and image prioritization.', 'fastlayer' ),
				'highlights'  => array(
					__( 'Smart JS Delay + Non-Blocking CSS + Auto Critical CSS', 'fastlayer' ),
					__( 'Smart LCP Preload + Google/Elementor Font Swap', 'fastlayer' ),
					__( 'WooCommerce Turbo (Disable Cart Fragments & Bloat)', 'fastlayer' ),
				),
				'settings'    => $recommended,
			),
			'extreme'     => array(
				'label'       => __( 'Advanced', 'fastlayer' ),
				'badge'       => __( 'Test your site after enabling', 'fastlayer' ),
				'description' => __( 'Add unused CSS removal, CSS combination, and image placeholders. Test layouts and interactions afterward.', 'fastlayer' ),
				'highlights'  => array(
					__( 'Everything in Recommended Preset', 'fastlayer' ),
					__( 'Smart Unused CSS Engine (RUCSS) + Combine CSS', 'fastlayer' ),
					__( 'Inline Critical CSS + Progressive LQIP Blur Placeholders', 'fastlayer' ),
				),
				'settings'    => $extreme,
			),
		);
	}

	/**
	 * Detects which performance preset matches the current options, if any.
	 *
	 * @param array $options Current plugin options.
	 * @return string Preset key ('safe', 'recommended', 'extreme') or '' if custom.
	 */
	public function detect_active_preset( $options ) {
		if ( ! is_array( $options ) || empty( $options['enable_cache'] ) || '1' !== (string) $options['enable_cache'] ) {
			return '';
		}

		$presets = $this->get_performance_presets();
		foreach ( array( 'extreme', 'recommended', 'safe' ) as $preset_key ) {
			$matches = true;
			foreach ( $presets[ $preset_key ]['settings'] as $k => $v ) {
				if ( 'cache_expiration' === $k ) {
					continue;
				}
				$current_val = isset( $options[ $k ] ) ? (string) $options[ $k ] : '0';
				if ( $current_val !== (string) $v ) {
					$matches = false;
					break;
				}
			}
			if ( $matches ) {
				return $preset_key;
			}
		}

		return '';
	}

	/**
	 * Handles the one-click performance preset form submission.
	 */
	public function apply_performance_preset() {
		check_admin_referer( 'fastlayer_apply_preset_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$preset_key = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$presets    = $this->get_performance_presets();
		if ( '' === $preset_key || ! isset( $presets[ $preset_key ] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&preset=invalid' ) );
			exit;
		}

		$existing            = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$updated             = array_merge( $existing, $presets[ $preset_key ]['settings'] );
		$updated['_version'] = FASTLAYER_VERSION;

		$this->save_options_backup_snapshot( $existing, 'preset_' . $preset_key );
		update_option( $this->option_name, $updated );
		Bootstrap::write_static_config( $updated );

		Page_Cache::get_instance()->clear_all_cache();
		$this->clear_minify_cache();
		if ( ! empty( $updated['enable_cache'] ) && '1' === (string) $updated['enable_cache'] && ! empty( $updated['enable_preload'] ) && '1' === (string) $updated['enable_preload'] ) {
			Page_Cache::get_instance()->preload_cache( 'preset_' . $preset_key );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&preset=' . rawurlencode( $preset_key ) ) );
		exit;
	}

	/**
	 * Handles the AJAX one-click performance preset application with real-time status.
	 */
	public function ajax_apply_performance_preset() {
		check_ajax_referer( 'fastlayer_apply_preset_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change optimization settings.', 'fastlayer' ) ), 403 );
		}

		$preset_key = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$presets    = $this->get_performance_presets();
		if ( '' === $preset_key || ! isset( $presets[ $preset_key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid performance preset selected.', 'fastlayer' ) ), 400 );
		}

		$preset_info         = $presets[ $preset_key ];
		$existing            = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$updated             = array_merge( $existing, $preset_info['settings'] );
		$updated['_version'] = FASTLAYER_VERSION;

		$this->save_options_backup_snapshot( $existing, 'preset_' . $preset_key );
		$saved          = update_option( $this->option_name, $updated );
		$config_written = Bootstrap::write_static_config( $updated );

		Page_Cache::get_instance()->clear_all_cache();
		$this->clear_minify_cache();
		$preload_started = false;
		if ( ! empty( $updated['enable_cache'] ) && '1' === (string) $updated['enable_cache'] && ! empty( $updated['enable_preload'] ) && '1' === (string) $updated['enable_preload'] ) {
			$preload_status  = Page_Cache::get_instance()->preload_cache( 'preset_' . $preset_key );
			$preload_started = ( 'started' === $preload_status || 'busy' === $preload_status );
		}

		wp_send_json_success(
			array(
				'preset_key'      => $preset_key,
				'preset_label'    => $preset_info['label'],
				'preload_started' => $preload_started,
				'health'          => $this->get_optimization_health_data( $updated ),
				'message'         => sprintf(
					/* translators: %s: Preset name */
					__( 'Preset "%s" applied and cache refreshed successfully!', 'fastlayer' ),
					$preset_info['label']
				),
			)
		);
	}

	/**
	 * Handles deactivation feedback submitted from the plugins.php modal.
	 */
	public function ajax_deactivation_feedback() {
		check_ajax_referer( 'fastlayer_deactivation_feedback_nonce', 'nonce' );
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to submit deactivation feedback.', 'fastlayer' ) ), 403 );
		}

		$reason_key = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : 'other';
		$details    = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';
		$details    = substr( trim( $details ), 0, 1000 );

		$reason_labels = array(
			'broke_layout'    => 'Site layout, styling, or scripts broke',
			'not_faster'      => 'Did not see expected speed / PageSpeed improvement',
			'found_another'   => 'Switched to another optimization / caching plugin',
			'temporary'       => 'Temporary deactivation (debugging / testing)',
			'missing_feature' => 'Missing a specific feature',
			'other'           => 'Other reason',
		);

		if ( ! isset( $reason_labels[ $reason_key ] ) ) {
			$reason_key = 'other';
		}

		$reason_label = $reason_labels[ $reason_key ];
		$site_url     = home_url( '/' );
		$site_host    = wp_parse_url( $site_url, PHP_URL_HOST );
		if ( ! is_string( $site_host ) || '' === $site_host ) {
			$site_host = 'unknown-host';
		}

		$entry = array(
			'timestamp'      => gmdate( 'c' ),
			'reason_key'     => $reason_key,
			'reason_label'   => $reason_label,
			'details'        => $details,
			'plugin_version' => FASTLAYER_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'site_url'       => esc_url_raw( $site_url ),
		);

		$history = get_option( 'fastlayer_deactivation_feedback_log', array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}
		array_unshift( $history, $entry );
		$history = array_slice( $history, 0, 20 );
		update_option( 'fastlayer_deactivation_feedback_log', $history, false );

		$recipient = apply_filters( 'fastlayer_deactivation_feedback_email', 'kanhajatthap@gmail.com', $entry );
		if ( is_string( $recipient ) && is_email( $recipient ) ) {
			$subject = sprintf( '[FastLayer Feedback] Deactivation on %s (%s)', $site_host, $reason_label );
			$lines   = array(
				'FastLayer Deactivation Feedback Report',
				'======================================',
				'Reason:         ' . $reason_label . ' (' . $reason_key . ')',
				'Details:        ' . ( '' !== $details ? $details : '(No additional details provided)' ),
				'Site URL:       ' . $site_url,
				'Plugin Version: ' . FASTLAYER_VERSION,
				'WP Version:     ' . get_bloginfo( 'version' ),
				'PHP Version:    ' . PHP_VERSION,
				'Timestamp (UTC):' . gmdate( 'Y-m-d H:i:s' ),
			);
			wp_mail(
				$recipient,
				$subject,
				implode( "\n", $lines ),
				array( 'Content-Type: text/plain; charset=UTF-8' )
			);
		}

		wp_send_json_success( array( 'recorded' => true ) );
	}

	/**
	 * Stores a 1-step rollback snapshot of the previous FastLayer configuration.
	 *
	 * @param array  $previous_options Options before the new save/preset/import.
	 * @param string $context          Label describing what triggered the save.
	 */
	private function save_options_backup_snapshot( $previous_options, $context = 'settings_save' ) {
		if ( ! is_array( $previous_options ) || empty( $previous_options ) ) {
			return;
		}

		$snapshot = array(
			'timestamp' => time(),
			'context'   => sanitize_key( (string) $context ),
			'options'   => $previous_options,
		);

		update_option( 'fastlayer_options_backup', $snapshot, false );
	}

	/**
	 * Restores the previous FastLayer configuration from the 1-click undo snapshot.
	 */
	public function handle_restore_backup_snapshot() {
		check_admin_referer( 'fastlayer_restore_backup_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$snapshot = get_option( 'fastlayer_options_backup', array() );
		if ( ! is_array( $snapshot ) || empty( $snapshot['options'] ) || ! is_array( $snapshot['options'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer' ) );
			exit;
		}

		$restored             = wp_parse_args( $snapshot['options'], Bootstrap::get_default_options() );
		$restored['_version'] = FASTLAYER_VERSION;

		delete_option( 'fastlayer_options_backup' );
		update_option( $this->option_name, $restored );
		Bootstrap::write_static_config( $restored );

		Page_Cache::get_instance()->clear_all_cache();
		$this->clear_minify_cache();

		$redirect = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wp-fastlayer' );
		$redirect = add_query_arg( 'backup_restored', '1', remove_query_arg( array( 'settings-updated', 'preset', 'cache', 'css_js_cache' ), $redirect ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handles 1-click live AJAX toggling of a core optimization pillar from the Dashboard Health Card.
	 */
	public function ajax_toggle_health_pillar() {
		check_ajax_referer( 'fastlayer_health_pillar_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'fastlayer' ) ), 403 );
		}

		$pillar_id = isset( $_POST['pillar_id'] ) ? sanitize_key( wp_unslash( $_POST['pillar_id'] ) ) : '';
		$existing  = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$updated   = $existing;
		$label     = '';
		$enabled   = false;

		switch ( $pillar_id ) {
			case 'cache':
				$enabled                   = empty( $existing['enable_cache'] ) || '1' !== (string) $existing['enable_cache'];
				$updated['enable_cache']   = $enabled ? '1' : '0';
				$updated['enable_preload'] = $enabled ? '1' : '0';
				$label                     = __( 'Page Cache & Preload', 'fastlayer' );
				break;
			case 'instant_click':
				$enabled                         = empty( $existing['enable_instant_click'] ) || '1' !== (string) $existing['enable_instant_click'];
				$updated['enable_instant_click'] = $enabled ? '1' : '0';
				$label                           = __( 'Instant Click (0ms Nav)', 'fastlayer' );
				break;
			case 'css':
				$enabled                                   = empty( $existing['enable_minify_css'] ) || '1' !== (string) $existing['enable_minify_css'];
				$updated['enable_minify_css']              = $enabled ? '1' : '0';
				$updated['enable_local_font_display_swap'] = $enabled ? '1' : ( isset( $existing['enable_local_font_display_swap'] ) ? $existing['enable_local_font_display_swap'] : '1' );
				$updated['enable_google_fonts_display']    = $enabled ? '1' : ( isset( $existing['enable_google_fonts_display'] ) ? $existing['enable_google_fonts_display'] : '1' );
				$label                                     = __( 'CSS & Font Swap', 'fastlayer' );
				break;
			case 'js':
				$is_done                          = ( ! empty( $existing['enable_js_defer'] ) && '1' === (string) $existing['enable_js_defer'] ) || ( ! empty( $existing['enable_js_smart_delay'] ) && '1' === (string) $existing['enable_js_smart_delay'] );
				$enabled                          = ! $is_done;
				$updated['enable_js_defer']       = $enabled ? '1' : '0';
				$updated['enable_js_smart_delay'] = $enabled ? $existing['enable_js_smart_delay'] : '0';
				if ( $enabled ) {
					$updated['enable_js_safe_mode'] = '1';
				}
				$label = __( 'JS Defer / Smart Delay', 'fastlayer' );
				break;
			case 'media':
				$is_done                    = ! empty( $existing['enable_webp'] ) && '1' === (string) $existing['enable_webp'] && ! empty( $existing['enable_lazyload'] ) && '1' === (string) $existing['enable_lazyload'];
				$enabled                    = ! $is_done;
				$updated['enable_webp']     = $enabled ? '1' : '0';
				$updated['enable_lazyload'] = $enabled ? '1' : '0';
				$label                      = __( 'WebP & Lazy Loading', 'fastlayer' );
				break;
			case 'db':
				$is_done                        = ! empty( $existing['db_cleanup_schedule'] ) && 'disabled' !== (string) $existing['db_cleanup_schedule'];
				$enabled                        = ! $is_done;
				$updated['db_cleanup_schedule'] = $enabled ? 'weekly' : 'disabled';
				$label                          = __( 'Auto DB Cleanup', 'fastlayer' );
				Database_Optimization::get_instance()->sync_scheduled_cleanup( $updated['db_cleanup_schedule'] );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown optimization pillar.', 'fastlayer' ) ), 400 );
		}

		$updated['_version'] = FASTLAYER_VERSION;
		$this->save_options_backup_snapshot( $existing, 'pillar_' . $pillar_id );
		update_option( $this->option_name, $updated );
		Bootstrap::write_static_config( $updated );

		Page_Cache::get_instance()->clear_all_cache();
		$this->clear_minify_cache();

		$preload_started = false;
		if ( 'cache' === $pillar_id && $enabled ) {
			$preload_status  = Page_Cache::get_instance()->preload_cache( 'health_pillar' );
			$preload_started = ( 'started' === $preload_status || 'busy' === $preload_status );
		}

		wp_send_json_success(
			array(
				'pillar_id'       => $pillar_id,
				'enabled'         => $enabled,
				'preload_started' => $preload_started,
				'health'          => $this->get_optimization_health_data( $updated ),
				'active_preset'   => $this->detect_active_preset( $updated ),
				'message'         => $enabled
					? sprintf(
						/* translators: %s: Pillar name */
						__( '%s enabled and caches refreshed!', 'fastlayer' ),
						$label
					)
					: sprintf(
						/* translators: %s: Pillar name */
						__( '%s disabled and caches refreshed.', 'fastlayer' ),
						$label
					),
			)
		);
	}

	/**
	 * Exports all FastLayer settings as a JSON file download.
	 *
	 * Verifies nonce and capability, then streams the current options as
	 * a JSON attachment so the user can back up their configuration.
	 */
	public function handle_export_settings() {
		check_admin_referer( 'fastlayer_export_settings_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export FastLayer settings.', 'fastlayer' ) );
		}

		$defaults    = Bootstrap::get_default_options();
		$export_data = wp_parse_args( get_option( $this->option_name, array() ), $defaults );
		$settings_js = wp_json_encode( $export_data );
		$checksum    = is_string( $settings_js ) ? hash( 'sha256', 'fastlayer-export-v1|' . $settings_js ) : '';

		$export_payload = array(
			'plugin'      => 'fastlayer',
			'version'     => FASTLAYER_VERSION,
			'export_date' => current_time( 'mysql' ),
			'checksum'    => $checksum,
			'settings'    => $export_data,
		);

		$json = wp_json_encode( $export_payload );
		if ( false === $json ) {
			wp_die( esc_html__( 'Failed to prepare settings export.', 'fastlayer' ) );
		}

		$filename = 'fastlayer-settings-' . gmdate( 'Ymd-His' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . esc_attr( $filename ) . '"' );
		header( 'Content-Length: ' . (string) strlen( $json ) );
		header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download: the response is sent as application/json with an attachment disposition, and the body is produced by wp_json_encode().
		echo $json;
		exit;
	}

	/**
	 * Imports FastLayer settings from an uploaded JSON file.
	 *
	 * Verifies nonce and capability, validates the uploaded file is JSON,
	 * sanitizes every setting against the plugin defaults, saves the merged
	 * result, writes the static config, clears the cache, then redirects
	 * back to the Dashboard with a success notice.
	 */
	public function handle_import_settings() {
		check_admin_referer( 'fastlayer_import_settings_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import FastLayer settings.', 'fastlayer' ) );
		}

		if ( empty( $_FILES ) || ! isset( $_FILES['fastlayer_settings_file'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'missing', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES is an upload descriptor, not request text; every field used below is validated (error code, extension, is_uploaded_file(), size cap).
		$file = $_FILES['fastlayer_settings_file'];

		if ( ! is_array( $file ) || ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		// Only a genuine upload is read: a request that forges the $_FILES
		// array must not be able to point the importer at an arbitrary path.
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		// A settings export is a few kilobytes. The cap keeps a large upload
		// from being read into memory by an admin request.
		if ( (int) $file['size'] > 2 * MB_IN_BYTES ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'too_large', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		// Not wp_check_filetype(): core's MIME list has no json entry, so it rejected every export.
		if ( 'json' !== strtolower( (string) pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_type', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'read_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		$content = file_get_contents( $file['tmp_name'] );
		if ( false === $content ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'read_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		$decoded = json_decode( $content, true, 16 );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_json', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		// Accept both wrapper format { plugin, version, settings } and raw settings array.
		$imported_settings = isset( $decoded['settings'] ) && is_array( $decoded['settings'] )
			? $decoded['settings']
			: $decoded;

		if ( ! is_array( $imported_settings ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_settings', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		// Verify SHA-256 integrity checksum when present in the export wrapper.
		if ( isset( $decoded['checksum'] ) && is_string( $decoded['checksum'] ) && '' !== $decoded['checksum'] ) {
			$settings_json     = wp_json_encode( $imported_settings );
			$expected_checksum = is_string( $settings_json ) ? hash( 'sha256', 'fastlayer-export-v1|' . $settings_json ) : '';
			if ( '' === $expected_checksum || ! hash_equals( $expected_checksum, $decoded['checksum'] ) ) {
				wp_safe_redirect( add_query_arg( 'import_error', 'checksum_mismatch', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
				exit;
			}
		}

		$defaults  = Bootstrap::get_default_options();
		$sanitized = $defaults;

		$checkbox_fields = array(
			'enable_cache',
			'enable_cache_gzip',
			'enable_logged_in_cache',
			'enable_mobile_cache',
			'ignore_php_session_cache_block',
			'enable_browser_cache',
			'enable_htaccess_gzip',
			'enable_cloudflare_addon',
			'enable_varnish_addon',
			'enable_speculation_rules',
			'enable_preload',
			'enable_instant_click',
			'enable_minify',
			'enable_minify_css',
			'enable_minify_js',
			'enable_lazyload',
			'enable_lazyload_iframes',
			'enable_lazyload_videos',
			'enable_lazyload_bg_images',
			'enable_youtube_facade',
			'enable_vimeo_facade',
			'enable_image_dimensions',
			'enable_smart_lcp_optimization',
			'enable_lcp_preload',
			'enable_lcp_hero_background',
			'enable_lcp_debug_mode',
			'enable_webp',
			'enable_bulk_webp_generation',
			'enable_image_delivery',
			'enable_progressive_image_loading',
			'enable_lqip_placeholders',
			'enable_css_combine',
			'enable_css_remove_comments',
			'enable_css_remove_unused',
			'enable_smart_gutenberg_css_optimization',
			'enable_google_fonts_display',
			'enable_google_fonts_preconnect',
			'enable_google_fonts_combine',
			'enable_google_fonts_local',
			'enable_local_font_display_swap',
			'enable_elementor_icon_font_swap',
			'enable_preload_fonts',
			'enable_disable_dashicons',
			'enable_css_inline',
			'enable_css_delivery',
			'enable_critical_css',
			'enable_auto_critical_css',
			'enable_rucss',
			'enable_rucss_external',
			'enable_html_remove_comments',
			'enable_html_remove_whitespace',
			'enable_html_preserve_gutenberg_comments',
			'enable_js_combine',
			'enable_js_remove_comments',
			'enable_js_defer',
			'enable_js_async',
			'enable_js_safe_mode',
			'enable_js_smart_delay',
			'enable_js_delay_inline',
			'enable_js_delay_click_replay',
			'enable_js_smart_delay_debug',
			'debug_mode',
			'enable_cdn',
			'enable_imagekit_cdn',
			'imagekit_auto_quality',
			'imagekit_auto_format',
			'imagekit_runtime_correction',
			'imagekit_debug_overlay',
			'enable_script_manager',
			'enable_woocommerce_turbo',
			'wc_disable_cart_fragments',
			'wc_dequeue_styles_non_shop',
			'wc_defer_scripts',
			'enable_disable_xmlrpc',
			'enable_hide_wp_version',
			'enable_disable_self_pingbacks',
			'enable_security_headers',
			'enable_permissions_policy_header',
			'enable_block_bad_queries',
			'enable_block_user_enumeration',
			'enable_disable_application_passwords',
			'enable_disable_emojis',
			'enable_disable_oembeds',
			'enable_disable_jquery_migrate',
			'enable_clean_wp_head',
			'db_clean_post_revisions',
			'db_clean_trashed_posts',
			'db_clean_spam_comments',
			'db_clean_auto_drafts',
			'db_clean_all_transients',
			'db_clean_duplicated_postmeta',
			'db_clean_duplicated_commentmeta',
			'db_clean_duplicated_usermeta',
			'db_clean_duplicated_termmeta',
			'db_clean_expired_transients',
			'db_clean_oembed_cache',
			'db_clean_orphaned_postmeta',
			'db_clean_orphaned_usermeta',
			'db_clean_orphaned_termmeta',
			'db_clean_orphaned_commentmeta',
		);

		foreach ( $checkbox_fields as $field ) {
			if ( isset( $imported_settings[ $field ] ) ) {
				$sanitized[ $field ] = '1' === (string) $imported_settings[ $field ] ? '1' : '0';
			}
		}

		$numeric_fields = array(
			'cache_expiration'       => array( 1, 720 ),
			'lazyload_skip_first'    => array( 0, 10 ),
			'smart_js_delay_timeout' => array( 1000, 15000 ),
			'webp_quality'           => array( 50, 100 ),
			'lqip_quality'           => array( 1, 50 ),
			'lqip_width'             => array( 20, 80 ),
			'lqip_blur_intensity'    => array( 0, 50 ),
			'lqip_fade_duration'     => array( 0, 1000 ),
			'heartbeat_frequency'    => array( 15, 120 ),
		);

		foreach ( $numeric_fields as $field => $range ) {
			if ( ! isset( $imported_settings[ $field ] ) ) {
				continue;
			}
			$val = absint( $imported_settings[ $field ] );
			$min = $range[0];
			$max = $range[1];
			if ( $val < $min ) {
				$val = $min;
			}
			if ( $val > $max ) {
				$val = $max;
			}
			$sanitized[ $field ] = $val;
		}

		if ( isset( $imported_settings['imagekit_max_oversize_ratio'] ) ) {
			$ratio_val                                = (float) $imported_settings['imagekit_max_oversize_ratio'];
			$sanitized['imagekit_max_oversize_ratio'] = (string) round( max( 1.0, min( 3.0, $ratio_val ) ), 2 );
		}

		$textarea_fields = array(
			'exclude_urls',
			'exclude_cookies',
			'exclude_user_agents',
			'always_purge_urls',
			'cache_query_strings',
			'exclude_css_files',
			'exclude_js_files',
			'exclude_js_defer',
			'smart_js_delay_exclusions',
			'preload_fonts_list',
			'rucss_exclusions',
			'disabled_scripts_list',
			'disabled_styles_list',
			'lazyload_exclusions',
			'smart_js_delay_inline_patterns',
			'dns_prefetch_list',
		);

		foreach ( $textarea_fields as $field ) {
			if ( isset( $imported_settings[ $field ] ) ) {
				$sanitized[ $field ] = sanitize_textarea_field( $imported_settings[ $field ] );
			}
		}

		if ( isset( $imported_settings['critical_css_custom'] ) ) {
			$sanitized['critical_css_custom'] = $this->sanitize_critical_css_field( $imported_settings['critical_css_custom'] );
		}

		$url_fields = array( 'cdn_cname', 'imagekit_endpoint' );
		foreach ( $url_fields as $field ) {
			if ( isset( $imported_settings[ $field ] ) ) {
				$sanitized[ $field ] = esc_url_raw( trim( $imported_settings[ $field ] ) );
			}
		}

		$select_fields = array(
			'lazyload_mode'               => array( 'native', 'js' ),
			'speculation_mode'            => array( 'prefetch', 'prerender' ),
			'imagekit_origin_path_mode'   => array( 'full_uploads_path', 'uploads_relative_path' ),
			'imagekit_auto_format_mode'   => array( 'f-auto', 'fm-auto' ),
			'heartbeat_control'           => array( 'modify', 'disable', 'default' ),
			'heartbeat_frontend_behavior' => array( 'disable', 'modify', 'default' ),
			'db_cleanup_schedule'         => array( 'disabled', 'daily', 'weekly', 'monthly' ),
		);

		foreach ( $select_fields as $field => $allowed ) {
			if ( isset( $imported_settings[ $field ] ) && in_array( $imported_settings[ $field ], $allowed, true ) ) {
				$sanitized[ $field ] = sanitize_key( $imported_settings[ $field ] );
			}
		}

		if ( isset( $imported_settings['cloudflare_zone_id'] ) ) {
			$sanitized['cloudflare_zone_id'] = Addons::sanitize_zone_id( $imported_settings['cloudflare_zone_id'] );
		}
		if ( isset( $imported_settings['varnish_host'] ) ) {
			$sanitized['varnish_host'] = Addons::sanitize_varnish_host( $imported_settings['varnish_host'] );
		}

		$sanitized['_version'] = FASTLAYER_VERSION;

		$this->save_options_backup_snapshot( get_option( $this->option_name, array() ), 'import' );
		$existing_before = get_option( $this->option_name, array() );
		$saved           = update_option( $this->option_name, $sanitized );
		if ( false === $saved && $existing_before !== $sanitized ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'save_failed', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
			exit;
		}

		Bootstrap::write_static_config( $sanitized );
		Page_Cache::get_instance()->clear_all_cache();

		wp_safe_redirect( add_query_arg( 'import_success', '1', admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) ) );
		exit;
	}

	/**
	 * Fetches genuine real-time Google PageSpeed Insights score via Google's free REST API.
	 */
	public function ajax_fetch_pagespeed() {
		check_ajax_referer( 'fastlayer_pagespeed_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'fastlayer' ) ), 403 );
		}

		$strategy = isset( $_POST['strategy'] ) && 'desktop' === sanitize_key( wp_unslash( $_POST['strategy'] ) ) ? 'desktop' : 'mobile';
		$site_url = home_url( '/' );

		// If local or private IP, return friendly notice
		$host = wp_parse_url( $site_url, PHP_URL_HOST );
		if ( 'localhost' === $host || '127.0.0.1' === $host || substr( (string) $host, -6 ) === '.local' || substr( (string) $host, -5 ) === '.test' ) {
			wp_send_json_error(
				array(
					'is_local' => true,
					'message'  => __( 'Google PageSpeed Insights API requires a live, publicly accessible domain. Local test environments cannot be accessed by Google servers directly.', 'fastlayer' ),
				),
				400
			);
		}

		$response = wp_remote_get(
			$this->get_pagespeed_endpoint( $site_url, $strategy ),
			array(
				'timeout'    => 60,
				'user-agent' => 'FastLayer-WordPress-Plugin/' . FASTLAYER_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 500 );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( empty( $data['lighthouseResult']['categories']['performance']['score'] ) ) {
			wp_send_json_error(
				array(
					'message'    => $this->get_pagespeed_error_message( wp_remote_retrieve_response_code( $response ), $data ),
					'report_url' => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $site_url ),
					'needs_key'  => $this->pagespeed_needs_own_key( wp_remote_retrieve_response_code( $response ), $data ),
				),
				500
			);
		}

		$score  = round( (float) $data['lighthouseResult']['categories']['performance']['score'] * 100 );
		$audits = $data['lighthouseResult']['audits'] ?? array();

		$fcp = isset( $audits['first-contentful-paint']['displayValue'] ) ? $audits['first-contentful-paint']['displayValue'] : '';
		$lcp = isset( $audits['largest-contentful-paint']['displayValue'] ) ? $audits['largest-contentful-paint']['displayValue'] : '';
		$cls = isset( $audits['cumulative-layout-shift']['displayValue'] ) ? $audits['cumulative-layout-shift']['displayValue'] : '';
		$tbt = isset( $audits['total-blocking-time']['displayValue'] ) ? $audits['total-blocking-time']['displayValue'] : '';

		$cached_result = array(
			'strategy'   => $strategy,
			'score'      => $score,
			'fcp'        => $fcp,
			'lcp'        => $lcp,
			'cls'        => $cls,
			'tbt'        => $tbt,
			'checked_at' => current_time( 'mysql' ),
		);

		update_option( 'fastlayer_pagespeed_last_audit_' . $strategy, $cached_result );
		$this->record_pagespeed_history( $strategy, $cached_result );

		wp_send_json_success( $cached_result );
	}

	/**
	 * Builds the PageSpeed Insights request URL.
	 *
	 * Keyless requests share Google's anonymous daily quota, which is often
	 * exhausted, so an optional FASTLAYER_PAGESPEED_API_KEY constant in
	 * wp-config.php is sent when defined. The key is never stored in the database.
	 *
	 * @param string $site_url Page to audit.
	 * @param string $strategy mobile or desktop.
	 * @return string
	 */
	public function get_pagespeed_endpoint( $site_url, $strategy ) {
		$args = array(
			'url'      => rawurlencode( $site_url ),
			'strategy' => 'desktop' === $strategy ? 'desktop' : 'mobile',
			'category' => 'performance',
		);
		if ( defined( 'FASTLAYER_PAGESPEED_API_KEY' ) && is_string( FASTLAYER_PAGESPEED_API_KEY ) && '' !== trim( FASTLAYER_PAGESPEED_API_KEY ) ) {
			$args['key'] = rawurlencode( trim( FASTLAYER_PAGESPEED_API_KEY ) );
		}
		return add_query_arg( $args, 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );
	}

	/**
	 * Turns a failed PageSpeed response into a message the site owner can act on.
	 *
	 * @param int|string $code HTTP status code.
	 * @param mixed      $data Decoded response body.
	 * @return string
	 */
	public function get_pagespeed_error_message( $code, $data ) {
		if ( $this->pagespeed_needs_own_key( $code, $data ) ) {
			return __( 'Google\'s shared daily PageSpeed limit is used up. Open the full report on PageSpeed Insights, or add a free Google API key to wp-config.php as FASTLAYER_PAGESPEED_API_KEY so audits always run.', 'fastlayer' );
		}
		if ( $this->is_pagespeed_quota_error( $code, $data ) ) {
			return __( 'Google\'s daily PageSpeed limit for your API key is used up. Try again tomorrow, or open the full report on PageSpeed Insights.', 'fastlayer' );
		}
		return ! empty( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'Unable to retrieve audit score from Google.', 'fastlayer' );
	}

	/**
	 * Tells whether Google refused the audit because a daily limit is used up.
	 *
	 * @param int|string $code HTTP status code.
	 * @param mixed      $data Decoded response body.
	 * @return bool
	 */
	private function is_pagespeed_quota_error( $code, $data ) {
		return 429 === (int) $code || ( ! empty( $data['error']['message'] ) && false !== stripos( (string) $data['error']['message'], 'quota' ) );
	}

	/**
	 * Tells whether the shared limit is used up and an own API key would help.
	 *
	 * @param int|string $code HTTP status code.
	 * @param mixed      $data Decoded response body.
	 * @return bool
	 */
	public function pagespeed_needs_own_key( $code, $data ) {
		$has_key = defined( 'FASTLAYER_PAGESPEED_API_KEY' ) && '' !== trim( (string) FASTLAYER_PAGESPEED_API_KEY );
		return ! $has_key && $this->is_pagespeed_quota_error( $code, $data );
	}

	public function clear_cache( $redirect_url = '' ) {
		check_admin_referer( 'fastlayer_clear_cache_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$cache_stats_before = $this->get_cache_stats();
		$this->log_cache_clear( 'Cache clear started.', $cache_stats_before );

		$preload_stats = $this->clear_preload_cache_artifacts();
		$minify_stats  = $this->clear_minify_cache();
		$invalidation  = Page_Cache::get_instance();
		$invalidation->clear_all_cache();

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		$cache_stats_after = $this->get_cache_stats();
		$this->log_cache_clear( 'Cache clear completed.', $cache_stats_after, $minify_stats, $preload_stats );

		wp_safe_redirect( $this->get_safe_redirect_url( $redirect_url, admin_url( 'admin.php?page=wp-fastlayer&cache=cleared' ) ) );
		exit;
	}

	public function manual_preload( $redirect_url = '' ) {
		check_admin_referer( 'fastlayer_preload_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$preload = Page_Cache::get_instance();
		$status  = $preload->preload_cache( 'manual' );

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		wp_safe_redirect( $this->get_safe_redirect_url( $redirect_url, admin_url( 'admin.php?page=wp-fastlayer&preload=' . rawurlencode( $status ) ) ) );
		exit;
	}

	/**
	 * Enables automatic warming from the Speed boosts tab through the Settings API.
	 */
	public function enable_automatic_warming() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $method ) {
			wp_die( esc_html__( 'Permission denied.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fastlayer_enable_automatic_warming' );
		// The setting registered on admin_init sanitizes this partial update.
		update_option( $this->option_name, array( 'enable_preload' => '1' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
		exit;
	}

	/**
	 * Reports the live preload job state so the progress shown in the admin
	 * reflects the job that is actually running rather than the moment the
	 * request that started it returned.
	 */
	public function ajax_get_preload_status() {
		check_ajax_referer( 'fastlayer_preload_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view the preload status.', 'fastlayer' ) ), 403 );
		}

		$preload = Page_Cache::get_instance();
		$state   = $preload->sync_stale_preload_state();

		// If a preload job is active (queued or running), drive the queue forward!
		if ( $preload->is_preload_job_active( $state ) ) {
			$preload->process_preload_batch();
			$state = $preload->get_preload_state();
		}
		$state = $this->prepare_preload_state_for_display( $state );

		$cache_stats = $this->get_cache_stats();

		$discovered_items = $this->get_warmup_discovered_urls_list();
		$discovered_total = count( $discovered_items );
		$actual_cached    = 0;
		$urls_status      = array();

		foreach ( $discovered_items as $item ) {
			if ( ! empty( $item['is_cached'] ) ) {
				++$actual_cached;
			}
			$urls_status[] = array(
				'url'         => $item['url'],
				'is_cached'   => $item['is_cached'],
				'in_queue'    => $item['in_queue'],
				'is_excluded' => $item['is_excluded'],
			);
		}

		$queue_remaining = max( 0, $discovered_total - $actual_cached );

		$percent = $discovered_total > 0 ? min( 100, round( ( $actual_cached / $discovered_total ) * 100 ) ) : 0;

		wp_send_json_success(
			array(
				'state'          => $state,
				'percentage'     => $percent,
				'files'          => isset( $cache_stats['html_files'] ) ? (int) $cache_stats['html_files'] : $actual_cached,
				'size_formatted' => isset( $cache_stats['size'] ) ? size_format( (int) $cache_stats['size'], 2 ) : '0 B',
				'urls'           => $urls_status,
				'pending'        => $queue_remaining,
				'discovered'     => $discovered_total,
				'cached'         => $actual_cached,
				'view'           => $this->get_warmup_view( $state, $discovered_total, $actual_cached ),
			)
		);
	}

	public function ajax_clear_cache() {
		check_ajax_referer( 'fastlayer_clear_cache_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'fastlayer' ) ), 403 );
		}

		$cache_stats_before = $this->get_cache_stats();
		$this->log_cache_clear( 'AJAX Cache clear started.', $cache_stats_before );

		$preload_stats = $this->clear_preload_cache_artifacts();
		$minify_stats  = $this->clear_minify_cache();
		$invalidation  = Page_Cache::get_instance();
		$invalidation->clear_all_cache();

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		$cache_stats_after = $this->get_cache_stats();
		$this->log_cache_clear( 'AJAX Cache clear completed.', $cache_stats_after, $minify_stats, $preload_stats );

		wp_send_json_success(
			array(
				'message' => __( 'All cache cleared successfully!', 'fastlayer' ),
				'stats'   => array(
					'files'     => number_format( $cache_stats_after['files'] ),
					'size'      => size_format( $cache_stats_after['size'] ),
					'raw_files' => $cache_stats_after['files'],
					'raw_size'  => $cache_stats_after['size'],
				),
			)
		);
	}

	public function ajax_manual_preload() {
		check_ajax_referer( 'fastlayer_preload_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'fastlayer' ) ), 403 );
		}

		$preload = Page_Cache::get_instance();
		$status  = $preload->preload_cache( 'manual' );

		if ( 'disabled' === $status ) {
			wp_send_json_error(
				array(
					'message' => __( 'Cache preloading is disabled. Enable Cache Preloading in Cache Settings first.', 'fastlayer' ),
					'status'  => $status,
				)
			);
		}

		if ( 'busy' === $status ) {
			wp_send_json_error(
				array(
					'message' => __( 'A cache preload job is already actively running.', 'fastlayer' ),
					'status'  => $status,
					'state'   => $preload->get_preload_state(),
				)
			);
		}

		// Process first batch immediately so warming starts without delay.
		if ( 'started' === $status ) {
			$preload->process_preload_batch();
		}

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		$state = $preload->get_preload_state();

		wp_send_json_success(
			array(
				'message' => __( 'Cache preload started successfully!', 'fastlayer' ),
				'status'  => $status,
				'state'   => $state,
			)
		);
	}

	public function test_imagekit_connection() {
		check_admin_referer( 'fastlayer_test_imagekit_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$options  = get_option( $this->option_name, array() );
		$endpoint = isset( $options['imagekit_endpoint'] ) ? trim( (string) $options['imagekit_endpoint'] ) : '';

		if ( '' === $endpoint ) {
			set_transient(
				'fastlayer_imagekit_test_notice',
				array(
					'type'    => 'error',
					'message' => __( 'ImageKit test failed: Endpoint is missing. Please enter your ImageKit URL Endpoint first.', 'fastlayer' ),
				),
				120
			);

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
			exit;
		}

		if ( ! $this->is_valid_imagekit_endpoint( $endpoint ) ) {
			set_transient(
				'fastlayer_imagekit_test_notice',
				array(
					'type'    => 'error',
					'message' => __( 'ImageKit test failed: The endpoint format looks invalid. Use a full URL like https://ik.imagekit.io/your_endpoint', 'fastlayer' ),
				),
				120
			);

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
			exit;
		}

		$test_url = $this->build_imagekit_test_url( $endpoint, $options );

		if ( ! $this->is_permitted_imagekit_request_url( $test_url ) ) {
			set_transient(
				'fastlayer_imagekit_test_notice',
				array(
					'type'    => 'error',
					'message' => __( 'ImageKit test failed: The endpoint format looks invalid. Use a full URL like https://ik.imagekit.io/your_endpoint', 'fastlayer' ),
				),
				120
			);

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
			exit;
		}

		$response = wp_safe_remote_head(
			$test_url,
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'headers'     => array(
					'Accept' => 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$response = wp_safe_remote_get(
				$test_url,
				array(
					'timeout'     => 8,
					'redirection' => 2,
					'headers'     => array(
						'Accept' => 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
					),
				)
			);
		}

		if ( is_wp_error( $response ) ) {
			set_transient(
				'fastlayer_imagekit_test_notice',
				array(
					'type'    => 'error',
					'message' => sprintf(
						/* translators: %s: WP error from remote request. */
						__( 'ImageKit test failed: %s', 'fastlayer' ),
						$response->get_error_message()
					),
				),
				120
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$mode = $this->get_imagekit_origin_path_mode( $options );

			if ( $code >= 200 && $code < 500 ) {
				set_transient(
					'fastlayer_imagekit_test_notice',
					array(
						'type'    => 'success',
						'message' => sprintf(
							/* translators: 1: rewrite mode, 2: tested URL, 3: HTTP code. */
							__( 'ImageKit test successful (%1$s): %2$s (HTTP %3$d).', 'fastlayer' ),
							$mode,
							$test_url,
							$code
						),
					),
					120
				);
			} else {
				set_transient(
					'fastlayer_imagekit_test_notice',
					array(
						'type'    => 'error',
						'message' => sprintf(
							/* translators: 1: rewrite mode, 2: tested URL, 3: HTTP code. */
							__( 'ImageKit test failed (%1$s): %2$s returned HTTP %3$d.', 'fastlayer' ),
							$mode,
							$test_url,
							$code
						),
					),
					120
				);
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
		exit;
	}

	public function generate_image_debug_report() {
		check_admin_referer( 'fastlayer_generate_image_debug_report_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$samples = get_option( 'fastlayer_image_runtime_debug_samples', array() );
		$samples = is_array( $samples ) ? $samples : array();

		$report = $this->build_image_runtime_debug_report( $samples );
		set_transient( 'fastlayer_image_debug_report_payload', $report, 1800 );

		wp_safe_redirect( add_query_arg( 'image_debug_report', 'generated', admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) ) );
		exit;
	}

	public function download_image_debug_report() {
		check_admin_referer( 'fastlayer_download_image_debug_report_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$report = get_transient( 'fastlayer_image_debug_report_payload' );
		if ( ! is_array( $report ) ) {
			$samples = get_option( 'fastlayer_image_runtime_debug_samples', array() );
			$report  = $this->build_image_runtime_debug_report( is_array( $samples ) ? $samples : array() );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=wp-fastlayer-responsive-image-debug-report.json' );

		echo wp_json_encode( $report, JSON_PRETTY_PRINT );
		exit;
	}

	private function build_image_runtime_debug_report( array $samples ) {
		$summary = array(
			'total_samples'       => count( $samples ),
			'oversized_images'    => 0,
			'runtime_corrections' => 0,
			'max_oversize_ratio'  => 0,
			'avg_oversize_ratio'  => 0,
		);

		$ratio_total = 0.0;

		foreach ( $samples as $sample ) {
			if ( ! is_array( $sample ) ) {
				continue;
			}

			$ratio        = isset( $sample['oversizeRatio'] ) ? (float) $sample['oversizeRatio'] : 0.0;
			$ratio_total += $ratio;

			if ( $ratio > 1.5 ) {
				++$summary['oversized_images'];
			}

			if ( ! empty( $sample['runtimeCorrectionApplied'] ) ) {
				++$summary['runtime_corrections'];
			}

			if ( $ratio > $summary['max_oversize_ratio'] ) {
				$summary['max_oversize_ratio'] = round( $ratio, 3 );
			}
		}

		if ( $summary['total_samples'] > 0 ) {
			$summary['avg_oversize_ratio'] = round( $ratio_total / $summary['total_samples'], 3 );
		}

		return array(
			'generated_at'        => current_time( 'mysql' ),
			'generated_timestamp' => time(),
			'summary'             => $summary,
			'samples'             => array_values( $samples ),
		);
	}

	private function is_valid_imagekit_endpoint( $endpoint ) {
		$endpoint = trim( (string) $endpoint );

		if ( '' === $endpoint ) {
			return false;
		}

		if ( ! preg_match( '#^https?://#i', $endpoint ) ) {
			$endpoint = 'https://' . ltrim( $endpoint, '/' );
		}

		if ( ! filter_var( $endpoint, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		$parts = wp_parse_url( $endpoint );

		if ( empty( $parts['host'] ) ) {
			return false;
		}

		return false !== filter_var( $parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
	}

	private function is_permitted_imagekit_request_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return false;
		}

		$parsed = wp_parse_url( $url );

		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return false;
		}

		if ( ! in_array( strtolower( (string) $parsed['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}

		if ( isset( $parsed['user'] ) || isset( $parsed['pass'] ) ) {
			return false;
		}

		$host = strtolower( (string) $parsed['host'] );

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		if ( 'imagekit.io' !== $host && '.imagekit.io' !== substr( $host, -12 ) ) {
			return false;
		}

		return false !== filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
	}

	private function build_imagekit_test_url( $endpoint, $options ) {
		$endpoint = trim( (string) $endpoint );

		if ( ! preg_match( '#^https?://#i', $endpoint ) ) {
			$endpoint = 'https://' . ltrim( $endpoint, '/' );
		}

		$endpoint          = untrailingslashit( $endpoint );
		$original_test_url = '';

		$attachment = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'post_status'    => 'inherit',
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $attachment ) ) {
			$attachment_url = $this->get_local_upload_attachment_url( (int) $attachment[0] );
			if ( is_string( $attachment_url ) && '' !== $attachment_url ) {
				$original_test_url = $attachment_url;
			}
		}

		if ( '' === $original_test_url ) {
			$uploads           = wp_upload_dir();
			$baseurl           = isset( $uploads['baseurl'] ) && is_string( $uploads['baseurl'] ) ? untrailingslashit( $uploads['baseurl'] ) : '';
			$original_test_url = '' !== $baseurl ? $baseurl . '/demo.jpg' : content_url( 'uploads' ) . '/demo.jpg';
		}

		$url = $this->build_imagekit_rewritten_url( $endpoint, $original_test_url, $options );

		if ( '' === $url ) {
			$url = $endpoint . '/demo.jpg';
		}

		return $this->append_imagekit_transform( $url, 400, $options );
	}

	private function get_imagekit_origin_path_mode( $options ) {
		$mode = isset( $options['imagekit_origin_path_mode'] ) ? sanitize_key( (string) $options['imagekit_origin_path_mode'] ) : 'full_uploads_path';

		return in_array( $mode, array( 'full_uploads_path', 'uploads_relative_path' ), true ) ? $mode : 'full_uploads_path';
	}

	private function build_imagekit_rewritten_url( $endpoint, $original_url, $options ) {
		$endpoint = untrailingslashit( (string) $endpoint );
		$parsed   = wp_parse_url( (string) $original_url );

		if ( '' === $endpoint || empty( $parsed['path'] ) ) {
			return '';
		}

		if ( ! empty( $parsed['host'] ) && false !== stripos( (string) $parsed['host'], 'imagekit.io' ) ) {
			return '';
		}

		$normalized_path = preg_replace( '#/+#', '/', (string) $parsed['path'] );
		$normalized_path = is_string( $normalized_path ) ? $normalized_path : (string) $parsed['path'];
		$normalized_path = '/' . ltrim( $normalized_path, '/' );

		$uploads      = wp_upload_dir();
		$uploads_path = wp_parse_url( isset( $uploads['baseurl'] ) ? $uploads['baseurl'] : '', PHP_URL_PATH );
		$uploads_path = is_string( $uploads_path ) ? '/' . ltrim( untrailingslashit( $uploads_path ), '/' ) : '';

		if ( '' === $uploads_path || 0 !== strpos( $normalized_path, $uploads_path ) ) {
			return '';
		}

		$mode           = $this->get_imagekit_origin_path_mode( $options );
		$relative_path  = ltrim( substr( $normalized_path, strlen( $uploads_path ) ), '/' );
		$rewritten_path = 'uploads_relative_path' === $mode ? $relative_path : ltrim( $normalized_path, '/' );
		$rewritten_path = $this->normalize_imagekit_rewritten_path( $rewritten_path, $mode );
		$rewritten_path = $this->strip_endpoint_prefix_from_rewritten_path( $endpoint, $rewritten_path );

		if ( '' === $rewritten_path ) {
			return '';
		}

		return $this->build_imagekit_endpoint_url( $endpoint, $rewritten_path );
	}

	private function append_imagekit_transform( $url, $width, $options ) {
		if ( '' === $url ) {
			return '';
		}

		$transforms = array();

		$format_transform = $this->get_imagekit_auto_format_transform( $options );
		if ( '' !== $format_transform ) {
			$transforms[] = $format_transform;
		}

		if ( ! isset( $options['imagekit_auto_quality'] ) || '1' === (string) $options['imagekit_auto_quality'] ) {
			$transforms[] = 'q-auto';
		}

		$transforms[] = 'w-' . max( 1, absint( $width ) );

		return str_replace( '%2C', ',', add_query_arg( 'tr', implode( ',', $transforms ), $url ) );
	}

	private function get_imagekit_auto_format_transform( $options ) {
		if ( isset( $options['imagekit_auto_format'] ) && '1' === (string) $options['imagekit_auto_format'] ) {
			if ( isset( $options['imagekit_auto_format_mode'] ) && 'fm-auto' === $options['imagekit_auto_format_mode'] ) {
				return 'fm-auto';
			}
			return 'f-auto';
		}

		return '';
	}

	private function get_imagekit_debug_data( $imagekit_url ) {
		$data = array(
			'final_url'               => $imagekit_url,
			'accept_header'           => 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
			'content_type'            => 'n/a',
			'cache_status'            => 'n/a',
			'cache_control'           => 'n/a',
			'vary_header'             => 'n/a',
			'detected_format'         => 'unknown',
			'modern_format_detected'  => false,
			'http_code'               => 'n/a',
			'is_background_image'     => false,
			'normalized_path'         => '',
			'duplicate_path_segments' => array(),
			'path_warning'            => '',
			'error'                   => '',
		);

		if ( ! $this->is_permitted_imagekit_request_url( $imagekit_url ) ) {
			$data['error'] = __( 'No ImageKit URL available for testing.', 'fastlayer' );
			return $data;
		}

		$parsed_debug_url                = wp_parse_url( $imagekit_url );
		$path_for_debug                  = isset( $parsed_debug_url['path'] ) ? (string) $parsed_debug_url['path'] : '';
		$normalized_path                 = preg_replace( '#/+#', '/', $path_for_debug );
		$normalized_path                 = is_string( $normalized_path ) ? $normalized_path : $path_for_debug;
		$data['normalized_path']         = $normalized_path;
		$data['duplicate_path_segments'] = $this->detect_duplicate_path_segments( $normalized_path );

		if ( ! empty( $data['duplicate_path_segments'] ) ) {
			$data['path_warning'] = __( 'Duplicate path segments detected in rewritten URL path.', 'fastlayer' );
		}

		$response = wp_safe_remote_get(
			$imagekit_url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array(
					'Accept' => $data['accept_header'],
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$data['error'] = $response->get_error_message();
			return $data;
		}

		$headers      = wp_remote_retrieve_headers( $response );
		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		$cache_header = wp_remote_retrieve_header( $response, 'x-cache' );
		if ( empty( $cache_header ) ) {
			$cache_header = wp_remote_retrieve_header( $response, 'cf-cache-status' );
		}
		if ( empty( $cache_header ) ) {
			$cache_header = wp_remote_retrieve_header( $response, 'x-imagekit-cache' );
		}
		$cache_control = wp_remote_retrieve_header( $response, 'cache-control' );
		$vary_header   = wp_remote_retrieve_header( $response, 'vary' );

		$data['http_code']              = (string) wp_remote_retrieve_response_code( $response );
		$data['content_type']           = $content_type ? (string) $content_type : 'n/a';
		$data['cache_status']           = $cache_header ? (string) $cache_header : 'n/a';
		$data['cache_control']          = $cache_control ? (string) $cache_control : 'n/a';
		$data['vary_header']            = $vary_header ? (string) $vary_header : 'n/a';
		$data['detected_format']        = $this->detect_image_format_from_content_type( $data['content_type'] );
		$data['modern_format_detected'] = in_array( $data['detected_format'], array( 'webp', 'avif' ), true );

		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$all_headers = $headers->getAll();
			foreach ( array( 'x-cache', 'cf-cache-status', 'x-imagekit-cache', 'cache-control', 'vary' ) as $header_name ) {
				if ( isset( $all_headers[ $header_name ] ) && 'n/a' === $data['cache_status'] ) {
					$data['cache_status'] = (string) $all_headers[ $header_name ];
				}
			}
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( '[WP FastLayer ImageKit] imagekit_request_url=' . $data['final_url'] . ' | browser_accept_header=' . $data['accept_header'] . ' | final_content_type=' . $data['content_type'] . ' | modern_format_detected=' . ( $data['modern_format_detected'] ? 'yes' : 'no' ) . ' | imagekit_cache_status=' . $data['cache_status'] );
		}

		return $data;
	}

	private function detect_image_format_from_content_type( $content_type ) {
		$content_type = strtolower( (string) $content_type );

		if ( false !== strpos( $content_type, 'image/avif' ) ) {
			return 'avif';
		}

		if ( false !== strpos( $content_type, 'image/webp' ) ) {
			return 'webp';
		}

		if ( false !== strpos( $content_type, 'image/png' ) ) {
			return 'png';
		}

		if ( false !== strpos( $content_type, 'image/jpeg' ) || false !== strpos( $content_type, 'image/jpg' ) ) {
			return 'jpg';
		}

		return 'unknown';
	}

	public function reset_safe_mode_settings() {
		check_admin_referer( 'fastlayer_reset_safe_mode_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$existing                 = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$presets                  = $this->get_performance_presets();
		$safe_options             = array_merge( $existing, $presets['safe']['settings'] );
		$safe_options['_version'] = FASTLAYER_VERSION;

		$this->save_options_backup_snapshot( $existing, 'safe_mode_reset' );
		update_option( $this->option_name, $safe_options );
		Bootstrap::write_static_config( $safe_options );

		Page_Cache::get_instance()->clear_all_cache();
		$this->clear_minify_cache();
		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&preset=safe' ) );
		exit;
	}

	public function clear_css_js_cache( $redirect_url = '' ) {
		check_admin_referer( 'fastlayer_clear_cache_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$cache_stats_before = $this->get_cache_stats();
		$this->log_cache_clear( 'CSS/JS cache clear started.', $cache_stats_before );

		$minify_stats = $this->clear_minify_cache();

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		$cache_stats_after = $this->get_cache_stats();
		$this->log_cache_clear( 'CSS/JS cache clear completed.', $cache_stats_after, $minify_stats );

		wp_safe_redirect( $this->get_safe_redirect_url( $redirect_url, admin_url( 'admin.php?page=wp-fastlayer&css_js_cache=cleared' ) ) );
		exit;
	}

	public function generate_critical_css() {
		check_admin_referer( 'fastlayer_generate_critical_css_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$css = $this->build_critical_css_sample();
		if ( $css ) {
			$options                        = get_option( $this->option_name, array() );
			$options['critical_css_custom'] = $this->sanitize_critical_css_field( $css );
			update_option( $this->option_name, $options );
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost&critical_css=generated' ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost&critical_css=error' ) );
		exit;
	}

	public function bulk_generate_webp() {
		check_admin_referer( 'fastlayer_bulk_webp_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		if ( ! $this->is_bulk_webp_generation_enabled() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ) );
			exit;
		}

		$webp = Webp::get_instance();
		if ( ! $webp->is_webp_supported() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost&webp_bulk=unsupported' ) );
			exit;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- large bulk operation legitimately needs the default time limit lifted; guarded by function_exists( 'set_time_limit' ).
		}

		$count = $webp->bulk_generate_webp();
		if ( $count > 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost&webp_bulk=success&count=' . absint( $count ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=boost&webp_bulk=error' ) );
		}
		exit;
	}

	public function ajax_bulk_generate_webp_batch() {
		check_ajax_referer( 'fastlayer_bulk_webp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to perform this action.', 'fastlayer' ) ), 403 );
		}

		if ( ! $this->is_bulk_webp_generation_enabled() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Bulk WebP generation is currently disabled. Existing generated WebP files will continue working normally.', 'fastlayer' ),
				),
				403
			);
		}

		$webp = Webp::get_instance();
		if ( ! $webp->is_webp_supported() ) {
			wp_send_json_error(
				array(
					'message' => __( 'WebP conversion is not supported on this server.', 'fastlayer' ),
					'support' => $webp->get_webp_support_details(),
				)
			);
		}

		$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 20;
		$batch_size = $batch_size > 0 ? min( 50, $batch_size ) : 20;
		$page       = $page > 0 ? $page : 1;

		$result = $webp->bulk_generate_webp_batch( $page, $batch_size );
		wp_send_json_success( $result );
	}

	public function ajax_get_webp_summary() {
		check_ajax_referer( 'fastlayer_bulk_webp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view WebP summary data.', 'fastlayer' ) ), 403 );
		}

		wp_send_json_success( Webp::get_instance()->get_conversion_summary() );
	}

	public function ajax_save_webp_last_run() {
		check_ajax_referer( 'fastlayer_bulk_webp_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to save WebP run data.', 'fastlayer' ) ), 403 );
		}

		$status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'success';
		$duration = isset( $_POST['duration'] ) ? absint( $_POST['duration'] ) : 0;

		Webp::get_instance()->save_last_run_summary( $status, $duration );
		wp_send_json_success( Webp::get_instance()->get_conversion_summary() );
	}

	private function build_critical_css_sample() {
		$body = Optimizer::fetch_homepage_html_for_scan();
		if ( empty( $body ) ) {
			return '';
		}

		preg_match_all( '/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $body, $matches );
		if ( empty( $matches[0] ) ) {
			return '';
		}

		$optimizer = Optimizer::get_instance();
		$rules     = array();
		foreach ( $matches[0] as $link_tag ) {
			if ( preg_match( '/href=["\']([^"\']+)["\']/', $link_tag, $href_match ) ) {
				$stylesheet_url = esc_url_raw( $href_match[1] );
				if ( $this->is_internal_url( $stylesheet_url ) ) {
					$path = $this->url_to_path( $stylesheet_url );
					if ( $path && is_file( $path ) && is_readable( $path ) && 'css' === strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
						$rules = array_merge( $rules, $optimizer->extract_critical_css_rules( file_get_contents( $path ), $stylesheet_url ) );
					}
				}
			}
		}

		// Also check inline style blocks on home page
		preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $body, $inline_matches );
		foreach ( $inline_matches[1] as $inline_block ) {
			$rules = array_merge( $rules, $optimizer->extract_critical_css_rules( $inline_block, home_url( '/' ) ) );
		}

		return Optimizer::join_critical_css_rules( $rules );
	}

	private function is_internal_url( $url ) {
		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['host'] ) ) {
			return true;
		}

		$site = wp_parse_url( site_url() );
		return isset( $site['host'] ) && strtolower( $parsed['host'] ) === strtolower( $site['host'] );
	}

	private function url_to_path( $url ) {
		return Bootstrap::url_to_path( $url );
	}

	private function get_cache_stats() {
		$stats = array(
			'files'           => 0,
			'size'            => 0,
			'html_files'      => 0,
			'gzip_files'      => 0,
			'webp_files'      => 0,
			'mobile_files'    => 0,
			'desktop_files'   => 0,
			'cache_dirs'      => array(),
			'cache_dir_found' => false,
		);

		$cache_dirs = $this->detect_cache_directories();
		if ( empty( $cache_dirs ) && defined( 'FASTLAYER_CACHE_DIR' ) && is_dir( Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR ) ) ) {
			$cache_dirs[] = trailingslashit( wp_normalize_path( Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR ) ) );
		}

		$stats['cache_dirs'] = $cache_dirs;

		if ( empty( $cache_dirs ) ) {
			$this->log_cache_stats_debug( $stats );
			return $stats;
		}

		$stats['cache_dir_found'] = true;
		$visited_paths            = array();

		foreach ( $cache_dirs as $cache_dir ) {
			$real_cache_dir = realpath( $cache_dir );
			if ( false === $real_cache_dir ) {
				if ( is_dir( $cache_dir ) ) {
					$real_cache_dir = wp_normalize_path( untrailingslashit( $cache_dir ) );
				} else {
					continue;
				}
			}

			if ( isset( $visited_paths[ $real_cache_dir ] ) ) {
				continue;
			}

			$visited_paths[ $real_cache_dir ] = true;

			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $real_cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $iterator as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}

				$file_size = (int) $file->getSize();
				if ( $file_size <= 0 ) {
					continue;
				}

				$path      = str_replace( '\\', '/', $file->getPathname() );
				$filename  = strtolower( $file->getFilename() );
				$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

				if ( preg_match( '/\.(tmp|temp|part|lock)$/', $filename ) || preg_match( '/(^|\/)tmp(\/|$)/', $path ) ) {
					continue;
				}

				++$stats['files'];
				$stats['size'] += $file_size;

				if ( in_array( $extension, array( 'html', 'htm' ), true ) ) {
					++$stats['html_files'];
				}

				if ( in_array( $extension, array( 'gz', 'gzip' ), true ) ) {
					++$stats['gzip_files'];
				}

				if ( 'webp' === $extension ) {
					++$stats['webp_files'];
				}

				if ( false !== strpos( $path, '/mobile/' ) || false !== strpos( $filename, 'mobile' ) ) {
					++$stats['mobile_files'];
				}

				if ( false !== strpos( $path, '/desktop/' ) || false !== strpos( $filename, 'desktop' ) ) {
					++$stats['desktop_files'];
				}
			}
		}

		// Keep the main dashboard card focused on real cached page artifacts (.html only; .html.gz is tracked in gzip_files).
		$stats['files'] = $stats['html_files'];

		$this->log_cache_stats_debug( $stats );

		return $stats;
	}

	private function detect_cache_directories() {
		$candidates = array();

		if ( defined( 'FASTLAYER_CACHE_DIR' ) ) {
			$cache_dir = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
			if ( Bootstrap::default_cache_dir() !== $cache_dir ) {
				$candidates[] = $cache_dir;
			}
		}

		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$candidates[] = WP_CONTENT_DIR . '/cache/wp-fastlayer/';

			$pattern      = WP_CONTENT_DIR . '/cache/*fastlayer*';
			$matched_dirs = glob( $pattern, GLOB_ONLYDIR );
			if ( is_array( $matched_dirs ) ) {
				foreach ( $matched_dirs as $matched_dir ) {
					$candidates[] = trailingslashit( $matched_dir );
				}
			}

			// Discover real cache path by scanning for md5-style generated cache files.
			$cache_root = WP_CONTENT_DIR . '/cache/';
			if ( is_dir( $cache_root ) ) {
				$iterator = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator( $cache_root, \RecursiveDirectoryIterator::SKIP_DOTS ),
					\RecursiveIteratorIterator::SELF_FIRST
				);

				foreach ( $iterator as $item ) {
					if ( ! $item->isFile() ) {
						continue;
					}

					$name = strtolower( $item->getFilename() );
					if ( ! preg_match( '/^[a-f0-9]{32}\.(html(\.gz)?|htm|gz|gzip)$/', $name ) ) {
						continue;
					}

					$candidates[] = trailingslashit( wp_normalize_path( dirname( $item->getPathname() ) ) );
				}
			}
		}

		$valid_dirs = array();
		$seen       = array();

		foreach ( $candidates as $candidate ) {
			$normalized = wp_normalize_path( untrailingslashit( (string) $candidate ) );
			if ( '' === $normalized || isset( $seen[ $normalized ] ) ) {
				continue;
			}

			$seen[ $normalized ] = true;
			if ( is_dir( $normalized ) ) {
				$valid_dirs[] = trailingslashit( $normalized );
			}
		}

		return $valid_dirs;
	}

	private function log_cache_stats_debug( $stats ) {
		if ( ! class_exists( 'FastLayer\\Logger' ) ) {
			return;
		}

		$payload = array(
			'cache_dirs'       => isset( $stats['cache_dirs'] ) ? $stats['cache_dirs'] : array(),
			'cache_dir_found'  => ! empty( $stats['cache_dir_found'] ),
			'cached_pages'     => isset( $stats['files'] ) ? (int) $stats['files'] : 0,
			'total_size_bytes' => isset( $stats['size'] ) ? (int) $stats['size'] : 0,
			'html_files'       => isset( $stats['html_files'] ) ? (int) $stats['html_files'] : 0,
			'gzip_files'       => isset( $stats['gzip_files'] ) ? (int) $stats['gzip_files'] : 0,
			'webp_files'       => isset( $stats['webp_files'] ) ? (int) $stats['webp_files'] : 0,
			'mobile_files'     => isset( $stats['mobile_files'] ) ? (int) $stats['mobile_files'] : 0,
			'desktop_files'    => isset( $stats['desktop_files'] ) ? (int) $stats['desktop_files'] : 0,
			'calculated_size'  => isset( $stats['size'] ) ? size_format( (int) $stats['size'] ) : '0 B',
		);

		Bootstrap::get_instance()->log( '[Dashboard Cache Stats] ' . wp_json_encode( $payload ), 'debug' );
	}


	private function clear_minify_cache() {
		if ( class_exists( 'FastLayer\\Bootstrap' ) ) {
			Bootstrap::flush_all_minified_assets();
		}
		$upload_dir = wp_upload_dir();
		$min_dir    = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-min/';
		$result     = $this->clear_cache_directory( $min_dir );
		if ( class_exists( 'FastLayer\\Optimizer' ) ) {
			Optimizer::ensure_min_directory_protection( $min_dir );
		}
		delete_transient( 'fastlayer_auto_critical_css' );
		return $result;
	}

	private function get_safe_redirect_url( $redirect_url, $fallback ) {
		$redirect_url = trim( (string) $redirect_url );
		$redirect_url = esc_url_raw( $redirect_url );
		$redirect_url = wp_validate_redirect( $redirect_url, $fallback );

		if ( empty( $redirect_url ) ) {
			return $fallback;
		}

		return $redirect_url;
	}

	private function clear_preload_cache_artifacts() {
		$upload_dir = wp_upload_dir();
		$results    = array(
			'files_deleted' => 0,
			'bytes_deleted' => 0,
			'dirs'          => array(),
		);

		$candidate_dirs = array(
			trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-preload/',
		);

		foreach ( $candidate_dirs as $dir ) {
			if ( is_dir( $dir ) ) {
				$results['dirs'][]         = $dir;
				$cleared                   = $this->clear_cache_directory( $dir );
				$results['files_deleted'] += $cleared['files_deleted'];
				$results['bytes_deleted'] += $cleared['bytes_deleted'];
			}
		}

		return $results;
	}

	private function clear_cache_directory( $directory ) {
		return Page_Cache::delete_directory_tree( $directory );
	}

	private function log_cache_clear( $message, $cache_stats, $minify_stats = null, $upload_stats = null ) {
		if ( ! class_exists( 'FastLayer\\Logger' ) ) {
			return;
		}

		$payload = array(
			'message'      => $message,
			'cache_stats'  => $cache_stats,
			'minify_stats' => $minify_stats,
			'upload_stats' => $upload_stats,
		);

		Bootstrap::get_instance()->log( '[Cache Clear] ' . wp_json_encode( $payload ), 'cache' );
	}

	public function enqueue_admin_assets( $hook ) {
		if ( ! $this->is_fastlayer_admin_hook( $hook ) ) {
			return;
		}

		$css_ver = FASTLAYER_VERSION . '.' . ( file_exists( FASTLAYER_PATH . 'assets/css/admin.css' ) ? (string) filemtime( FASTLAYER_PATH . 'assets/css/admin.css' ) : '0' );
		$js_ver  = FASTLAYER_VERSION . '.' . ( file_exists( FASTLAYER_PATH . 'assets/js/admin.js' ) ? (string) filemtime( FASTLAYER_PATH . 'assets/js/admin.js' ) : '0' );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'fastlayer-admin', FASTLAYER_URL . 'assets/css/admin.css', array(), $css_ver );
		wp_enqueue_script( 'fastlayer-admin', FASTLAYER_URL . 'assets/js/admin.js', array( 'jquery' ), $js_ver, true );
		$uploads      = wp_upload_dir();
		$uploads_path = wp_parse_url( isset( $uploads['baseurl'] ) ? $uploads['baseurl'] : '', PHP_URL_PATH );
		$uploads_path = is_string( $uploads_path ) ? '/' . ltrim( untrailingslashit( $uploads_path ), '/' ) : '/wp-content/uploads';
		wp_localize_script(
			'fastlayer-admin',
			'fastLayerAdmin',
			array(
				'ajax_url'                             => admin_url( 'admin-ajax.php' ),
				'nonce'                                => wp_create_nonce( 'fastlayer_bulk_webp_nonce' ),
				'clear_cache_nonce'                    => wp_create_nonce( 'fastlayer_clear_cache_nonce' ),
				'preload_nonce'                        => wp_create_nonce( 'fastlayer_preload_nonce' ),
				'warmup'                               => $this->get_warmup_labels(),
				'switch_to_light_theme'                => __( 'Switch to light theme', 'fastlayer' ),
				'switch_to_dark_theme'                 => __( 'Switch to dark theme', 'fastlayer' ),
				'rebuild_queued'                       => __( 'Cache rebuild started.', 'fastlayer' ),
				'rebuild_purge_failed'                 => __( 'Could not clear the cache.', 'fastlayer' ),
				'rebuild_warm_failed'                  => __( 'Cache cleared. Could not start the rebuild.', 'fastlayer' ),
				'overview_option_keys'                 => array_merge( array_keys( array_merge( ...array_values( $this->get_autopilot_options() ) ) ), array( 'heartbeat_frontend_behavior', 'heartbeat_frequency' ) ),
				'option_titles'                        => array(
					'enable_cache'                     => __( 'Page caching', 'fastlayer' ),
					'enable_cache_gzip'                => __( 'Pre-Compressed Gzip Cache (.html.gz)', 'fastlayer' ),
					'enable_mobile_cache'              => __( 'Separate mobile cache', 'fastlayer' ),
					'enable_browser_cache'             => __( 'Browser caching', 'fastlayer' ),
					'enable_htaccess_gzip'             => __( 'Enable Server Gzip & Brotli Compression (.htaccess)', 'fastlayer' ),
					'enable_youtube_facade'            => __( 'YouTube previews', 'fastlayer' ),
					'enable_image_dimensions'          => __( 'Add missing image dimensions', 'fastlayer' ),
					'enable_lazyload_bg_images'        => __( 'Lazy Load CSS Background Images', 'fastlayer' ),
					'enable_js_delay_inline'           => __( 'Delay Raw HTML Third-Party Scripts', 'fastlayer' ),
					'enable_google_fonts_local'        => __( 'Self-Host Google Fonts Locally', 'fastlayer' ),
					'enable_rucss_external'            => __( 'Prune Local External Stylesheets (RUCSS)', 'fastlayer' ),
					'enable_cloudflare_addon'          => __( 'Enable Cloudflare Automatic Cache Purge', 'fastlayer' ),
					'enable_varnish_addon'             => __( 'Enable Varnish HTTP PURGE Sync', 'fastlayer' ),
					'enable_speculation_rules'         => __( 'Enable Browser Speculation Rules', 'fastlayer' ),
					'cache_expiration'                 => __( 'Cache Expiration (Hours)', 'fastlayer' ),
					'enable_preload'                   => __( 'Automatic cache warming', 'fastlayer' ),
					'enable_instant_click'             => __( 'Prefetch links on hover', 'fastlayer' ),
					'enable_minify'                    => __( 'Minify HTML', 'fastlayer' ),
					'enable_html_remove_comments'      => __( 'Remove HTML Comments', 'fastlayer' ),
					'enable_html_remove_whitespace'    => __( 'Remove HTML Whitespace', 'fastlayer' ),
					'enable_html_preserve_gutenberg_comments' => __( 'Preserve Gutenberg Block Comments', 'fastlayer' ),
					'enable_minify_css'                => __( 'Minify CSS', 'fastlayer' ),
					'enable_css_delivery'              => __( 'Optimize CSS Delivery', 'fastlayer' ),
					'enable_css_remove_unused'         => __( 'Remove unused CSS', 'fastlayer' ),
					'enable_smart_gutenberg_css_optimization' => __( 'Smart Gutenberg CSS Optimization', 'fastlayer' ),
					'enable_google_fonts_display'      => __( 'Optimize Google Fonts Display', 'fastlayer' ),
					'enable_css_combine'               => __( 'Combine CSS Files', 'fastlayer' ),
					'enable_css_remove_comments'       => __( 'Remove CSS Comments', 'fastlayer' ),
					'enable_css_inline'                => __( 'Inline critical CSS', 'fastlayer' ),
					'enable_critical_css'              => __( 'Inline critical CSS', 'fastlayer' ),
					'enable_auto_critical_css'         => __( 'Generate critical CSS automatically', 'fastlayer' ),
					'enable_rucss'                     => __( 'Remove unused CSS', 'fastlayer' ),
					'rucss_exclusions'                 => __( 'RUCSS Exclusions (Preserve Dynamic Selectors)', 'fastlayer' ),
					'critical_css_custom'              => __( 'Custom Critical CSS', 'fastlayer' ),
					'exclude_css_files'                => __( 'Excluded CSS Files', 'fastlayer' ),
					'enable_google_fonts_preconnect'   => __( 'Preconnect to Google Fonts (fonts.gstatic.com)', 'fastlayer' ),
					'enable_elementor_icon_font_swap'  => __( 'Enforce font-display: swap on Elementor & Font Awesome Icons', 'fastlayer' ),
					'enable_local_font_display_swap'   => __( 'Auto-Inject font-display: swap for All @font-face Rules', 'fastlayer' ),
					'enable_preload_fonts'             => __( 'Enable Critical Webfont Preloading', 'fastlayer' ),
					'preload_fonts_list'               => __( 'Font URLs to Preload (One URL per line)', 'fastlayer' ),
					'enable_disable_dashicons'         => __( 'Disable Dashicons for Public Visitors', 'fastlayer' ),
					'enable_minify_js'                 => __( 'Minify JavaScript', 'fastlayer' ),
					'exclude_js_files'                 => __( 'Excluded JavaScript Files (From Minify & Combine)', 'fastlayer' ),
					'enable_js_combine'                => __( 'Combine JavaScript Files', 'fastlayer' ),
					'enable_js_remove_comments'        => __( 'Remove JavaScript Comments', 'fastlayer' ),
					'enable_js_defer'                  => __( 'Defer JavaScript', 'fastlayer' ),
					'enable_js_async'                  => __( 'Load JavaScript Asynchronously', 'fastlayer' ),
					'exclude_js_defer'                 => __( 'Excluded JavaScript Files (From Defer / Async)', 'fastlayer' ),
					'enable_js_safe_mode'              => __( 'JavaScript Safe Mode', 'fastlayer' ),
					'enable_js_smart_delay'            => __( 'Delay JavaScript', 'fastlayer' ),
					'smart_js_delay_timeout'           => __( 'Smart Delay Timeout Fallback (ms)', 'fastlayer' ),
					'smart_js_delay_exclusions'        => __( 'Smart Delay Exclusions (Never Delay These Scripts)', 'fastlayer' ),
					'enable_js_smart_delay_debug'      => __( 'JavaScript delay diagnostics', 'fastlayer' ),
					'enable_webp'                      => __( 'Convert Images to WebP Format', 'fastlayer' ),
					'enable_image_delivery'            => __( 'Improve Image Delivery', 'fastlayer' ),
					'webp_quality'                     => __( 'WebP Quality (50–100)', 'fastlayer' ),
					'enable_progressive_image_loading' => __( 'Enable Progressive Image Loading', 'fastlayer' ),
					'enable_lqip_placeholders'         => __( 'Generate LQIP Placeholders', 'fastlayer' ),
					'lqip_width'                       => __( 'LQIP Width (Pixels)', 'fastlayer' ),
					'lqip_quality'                     => __( 'LQIP Quality (1–50)', 'fastlayer' ),
					'lqip_blur_intensity'              => __( 'Placeholder Blur Strength (px)', 'fastlayer' ),
					'lqip_fade_duration'               => __( 'Placeholder Fade Duration (ms)', 'fastlayer' ),
					'enable_smart_lcp_optimization'    => __( 'Enable Smart LCP Optimization', 'fastlayer' ),
					'enable_lcp_preload'               => __( 'Enable LCP Preload Hint', 'fastlayer' ),
					'enable_lcp_hero_background'       => __( 'Enable Hero Background LCP Support', 'fastlayer' ),
					'enable_lcp_debug_mode'            => __( 'Main image diagnostics', 'fastlayer' ),
					'enable_bulk_webp_generation'      => __( 'Enable Bulk WebP Generation', 'fastlayer' ),
					'enable_lazyload'                  => __( 'Lazy-load images', 'fastlayer' ),
					'enable_lazyload_iframes'          => __( 'Enable Lazy Loading for Iframes', 'fastlayer' ),
					'enable_lazyload_videos'           => __( 'Enable Lazy Loading for Videos', 'fastlayer' ),
					'enable_cdn'                       => __( 'Use a CDN', 'fastlayer' ),
					'cdn_cname'                        => __( 'CDN Hostname / CNAME', 'fastlayer' ),
					'enable_imagekit_cdn'              => __( 'Enable ImageKit for Image Delivery', 'fastlayer' ),
					'imagekit_endpoint'                => __( 'ImageKit URL Endpoint', 'fastlayer' ),
					'imagekit_origin_path_mode'        => __( 'ImageKit Origin Path Mode', 'fastlayer' ),
					'imagekit_auto_quality'            => __( 'Auto Quality Compression (q-auto)', 'fastlayer' ),
					'imagekit_auto_format'             => __( 'Auto Format Delivery (WebP / AVIF)', 'fastlayer' ),
					'imagekit_auto_format_mode'        => __( 'Auto Format Mode (f-auto vs. fm-auto)', 'fastlayer' ),
					'imagekit_max_oversize_ratio'      => __( 'Max Oversize Ratio (1.0 – 3.0)', 'fastlayer' ),
					'imagekit_runtime_correction'      => __( 'Runtime Width Correction (WP_DEBUG)', 'fastlayer' ),
					'imagekit_debug_overlay'           => __( 'ImageKit diagnostics overlay', 'fastlayer' ),
					'exclude_urls'                     => __( 'Never Cache URLs (One per line)', 'fastlayer' ),
					'exclude_cookies'                  => __( 'Never Cache Cookies (One per line)', 'fastlayer' ),
					'exclude_user_agents'              => __( 'Never Cache User Agents (One per line)', 'fastlayer' ),
					'debug_mode'                       => __( 'Cache debug log', 'fastlayer' ),
					'heartbeat_control'                => __( 'Heartbeat Behavior (Global)', 'fastlayer' ),
					'heartbeat_frontend_behavior'      => __( 'Frontend Heartbeat Behavior', 'fastlayer' ),
					'heartbeat_frequency'              => __( 'Heartbeat Interval (Seconds)', 'fastlayer' ),
					'enable_script_manager'            => __( 'Enable Asset Script Manager', 'fastlayer' ),
					'disabled_scripts_list'            => __( 'Disabled Script Handles (One per line)', 'fastlayer' ),
					'disabled_styles_list'             => __( 'Disabled Style Handles (One per line)', 'fastlayer' ),
					'enable_woocommerce_turbo'         => __( 'Enable WooCommerce Turbo Engine', 'fastlayer' ),
					'wc_disable_cart_fragments'        => __( 'Disable Cart Fragments on Non-Shop Pages', 'fastlayer' ),
					'wc_dequeue_styles_non_shop'       => __( 'Dequeue WooCommerce Styles on Non-Shop Pages', 'fastlayer' ),
					'wc_defer_scripts'                 => __( 'Defer WooCommerce Scripts on Shop Pages', 'fastlayer' ),
					'db_clean_post_revisions'          => __( 'Clean Post Revisions', 'fastlayer' ),
					'db_clean_trashed_posts'           => __( 'Clean Trashed Posts', 'fastlayer' ),
					'db_clean_spam_comments'           => __( 'Clean Spam Comments', 'fastlayer' ),
					'db_clean_auto_drafts'             => __( 'Clean Auto Drafts', 'fastlayer' ),
					'db_clean_all_transients'          => __( 'Clean All Transients', 'fastlayer' ),
					'db_clean_expired_transients'      => __( 'Clean Expired Transients', 'fastlayer' ),
					'db_clean_oembed_cache'            => __( 'Clean oEmbed Cache in Post Metadata', 'fastlayer' ),
					'db_clean_duplicated_postmeta'     => __( 'Clean Duplicated Posts Metadata', 'fastlayer' ),
					'db_clean_duplicated_commentmeta'  => __( 'Clean Duplicated Comments Metadata', 'fastlayer' ),
					'db_clean_duplicated_usermeta'     => __( 'Clean Duplicated User Metadata', 'fastlayer' ),
					'db_clean_duplicated_termmeta'     => __( 'Clean Duplicated Term Metadata', 'fastlayer' ),
					'db_clean_orphaned_postmeta'       => __( 'Clean Orphaned Posts Metadata', 'fastlayer' ),
					'db_clean_orphaned_usermeta'       => __( 'Clean Orphan User Metadata', 'fastlayer' ),
					'db_clean_orphaned_termmeta'       => __( 'Clean Orphan Term Metadata', 'fastlayer' ),
					'db_clean_orphaned_commentmeta'    => __( 'Clean Orphaned Comments Metadata', 'fastlayer' ),
				),
				'bulk_button_text'                     => __( 'Generate WebP for Existing Images', 'fastlayer' ),
				'bulk_cancel_text'                     => __( 'Cancel Conversion', 'fastlayer' ),
				'bulk_running'                         => __( 'Starting WebP conversion...', 'fastlayer' ),
				'bulk_processing'                      => __( 'Preparing next batch...', 'fastlayer' ),
				/* translators: %current%: current image number; %total%: total number of images. */
				'bulk_progress_template'               => __( 'Converting image %current% of %total%', 'fastlayer' ),
				/* translators: %converted%: number of images already converted; %total%: total number of images. */
				'bulk_progress_count_template'         => __( '%converted% / %total% converted', 'fastlayer' ),
				'bulk_success'                         => __( 'WebP generation completed.', 'fastlayer' ),
				'bulk_success_notice'                  => __( 'WebP generation completed successfully.', 'fastlayer' ),
				'bulk_error'                           => __( 'WebP generation failed.', 'fastlayer' ),
				'bulk_error_notice'                    => __( 'WebP generation stopped before completion. Please review the error details and try again.', 'fastlayer' ),
				'bulk_ready'                           => __( 'Ready', 'fastlayer' ),
				'bulk_running_label'                   => __( 'Running', 'fastlayer' ),
				'bulk_completed_label'                 => __( 'Completed', 'fastlayer' ),
				'bulk_failed_label'                    => __( 'Error', 'fastlayer' ),
				'bulk_cancelled_label'                 => __( 'Cancelled', 'fastlayer' ),
				'bulk_empty_notice'                    => __( 'No eligible JPEG or PNG images were found for conversion.', 'fastlayer' ),
				'bulk_empty_message'                   => __( 'No images needed WebP conversion.', 'fastlayer' ),
				'bulk_cancel_requested'                => __( 'Cancelling WebP conversion after the current request...', 'fastlayer' ),
				'bulk_cancelled_notice'                => __( 'WebP conversion was cancelled. Partial progress has been saved.', 'fastlayer' ),
				'bulk_cancelled_message'               => __( 'WebP conversion cancelled.', 'fastlayer' ),
				'bulk_percentage_template'             => __( '%percent%% complete', 'fastlayer' ),
				'import_choose_file'                   => __( 'Choose JSON file', 'fastlayer' ),
				/* translators: %converted%: converted count; %failed%: failed count; %remaining%: remaining count. These are client-side JavaScript template tokens, not PHP sprintf placeholders. */
				'bulk_summary_template'                => __( '%converted% converted, %failed% failed, %remaining% remaining.', 'fastlayer' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- client-side JavaScript template tokens; reordering them as sprintf placeholders would break the JS substitution.
				'bulk_refreshing'                      => __( 'Refreshing conversion stats...', 'fastlayer' ),
				'webp_summary_loading'                 => __( 'Loading conversion summary...', 'fastlayer' ),
				'webp_summary_error'                   => __( 'Unable to load current conversion summary.', 'fastlayer' ),
				'webp_summary_updated'                 => __( 'Conversion summary updated.', 'fastlayer' ),
				'webp_summary_coverage'                => __( '%percent%% of eligible images already have WebP files.', 'fastlayer' ),
				'webp_last_run_template'               => __( 'Last run: %time%', 'fastlayer' ),
				/* translators: %duration%: duration of the last WebP conversion run. */
				'webp_last_duration_template'          => __( 'Duration: %duration%', 'fastlayer' ),
				/* translators: %status%: status of the last WebP conversion run. */
				'webp_last_status_template'            => __( 'Status: %status%', 'fastlayer' ),
				'bulk_pause_text'                      => __( 'Pause Conversion', 'fastlayer' ),
				'bulk_resume_text'                     => __( 'Resume Conversion', 'fastlayer' ),
				'bulk_pausing'                         => __( 'Pausing after the current batch...', 'fastlayer' ),
				'bulk_resuming'                        => __( 'Resuming WebP conversion...', 'fastlayer' ),
				'bulk_paused_label'                    => __( 'Paused', 'fastlayer' ),
				'bulk_paused_message'                  => __( 'WebP conversion is paused. Resume when you are ready.', 'fastlayer' ),
				'bulk_log_started'                     => __( 'WebP conversion started. Processing batches in the background.', 'fastlayer' ),
				'bulk_log_pause_requested'             => __( 'Pause requested. Current batch will complete before stopping.', 'fastlayer' ),
				'bulk_log_paused'                      => __( 'Conversion paused after the current batch.', 'fastlayer' ),
				'bulk_log_resumed'                     => __( 'Resuming conversion from the remaining images.', 'fastlayer' ),
				'bulk_log_batch_started'               => __( 'Starting batch %page% (%processed% expected).', 'fastlayer' ),
				/* translators: %page%: batch page number; %processed%: images processed; %converted%: images converted; %failed%: images that failed. These are client-side JavaScript template tokens, not PHP sprintf placeholders. */
				'bulk_log_batch_completed'             => __( 'Batch %page% completed: %processed% processed, %converted% converted, %failed% failed.', 'fastlayer' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- client-side JavaScript template tokens; reordering them as sprintf placeholders would break the JS substitution.
				'bulk_batch_progress_template'         => __( 'Batch %page% progress: %processed% / %total%', 'fastlayer' ),
				/* translators: %page%: batch page number; %count%: total number of batches; %current%: current image number; %total%: total number of images. These are client-side JavaScript template tokens, not PHP sprintf placeholders. */
				'bulk_status_template'                 => __( 'Processing batch %page% of %count% - Converting image %current% of %total%', 'fastlayer' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- client-side JavaScript template tokens; reordering them as sprintf placeholders would break the JS substitution.
				/* translators: %eta%: estimated time remaining for the WebP conversion. */
				'bulk_eta_template'                    => __( 'Estimated time remaining: %eta%', 'fastlayer' ),
				'bulk_eta_unavailable'                 => __( 'ETA unavailable until conversion starts.', 'fastlayer' ),
				'bulk_view_logs_text'                  => __( 'View Detailed Logs', 'fastlayer' ),
				'bulk_hide_logs_text'                  => __( 'Hide Detailed Logs', 'fastlayer' ),
				'db_cleanup_processing'                => __( 'Cleaning...', 'fastlayer' ),
				'db_cleanup_default'                   => __( 'Clean selected', 'fastlayer' ),
				'db_cleanup_action'                    => 'fastlayer_database_cleanup',
				'db_cleanup_stats_action'              => 'fastlayer_database_stats',
				'db_cleanup_nonce'                     => wp_create_nonce( 'fastlayer_optimize_database_nonce' ),
				'db_cleanup_modal_title'               => __( 'Database cleanup in progress', 'fastlayer' ),
				'db_cleanup_modal_starting'            => __( 'Starting database cleanup...', 'fastlayer' ),
				'db_cleanup_modal_running'             => __( 'Removing selected records and optimizing tables. Please keep this tab open.', 'fastlayer' ),
				'db_cleanup_modal_finalizing'          => __( 'Refreshing database statistics...', 'fastlayer' ),
				'db_cleanup_modal_success_title'       => __( 'Database cleanup complete', 'fastlayer' ),
				'db_cleanup_modal_error_title'         => __( 'Database cleanup failed', 'fastlayer' ),
				/* translators: %s: number of database rows removed. */
				'db_cleanup_modal_rows_removed'        => __( 'Records removed: %s', 'fastlayer' ),
				'db_cleanup_modal_no_items'            => __( 'No database cleanup action was selected, so nothing was removed.', 'fastlayer' ),
				'db_cleanup_modal_stats_refreshed'     => __( 'All cleanup counters now reflect fresh database queries.', 'fastlayer' ),
				'db_cleanup_modal_close'               => __( 'Close', 'fastlayer' ),
				'db_cleanup_modal_retry'               => __( 'Try Again', 'fastlayer' ),
				'db_cleanup_modal_result_header'       => __( 'Cleanup results', 'fastlayer' ),
				'db_cleanup_modal_continue'            => __( 'Refreshing page...', 'fastlayer' ),
				'db_cleanup_running'                   => __( 'Database cleanup already running', 'fastlayer' ),
				'preload_status_action'                => 'fastlayer_preload_status',
				'preload_status_nonce'                 => wp_create_nonce( 'fastlayer_preload_nonce' ),
				'preload_status_queued'                => __( 'Queued. Warming pages in the background...', 'fastlayer' ),
				'preload_status_running'               => __( 'Running. Warming pages in the background...', 'fastlayer' ),
				'preload_status_completed'             => __( 'Completed.', 'fastlayer' ),
				'preload_status_completed_with_errors' => __( 'Completed with errors.', 'fastlayer' ),
				'preload_status_failed'                => __( 'Failed.', 'fastlayer' ),
				'preload_status_stopped'               => __( 'Paused', 'fastlayer' ),
				'preload_status_never_run'             => __( 'No preload job has been run yet.', 'fastlayer' ),
				'preload_status_progress_template'     => __( '%processed% of %total% pages processed', 'fastlayer' ),
				/* translators: %succeeded%: number of pages warmed successfully. */
				'preload_status_warmed_template'       => __( '%succeeded% warmed', 'fastlayer' ),
				/* translators: %failed%: number of pages that failed to warm. */
				'preload_status_failed_template'       => __( '%failed% failed', 'fastlayer' ),
				/* translators: %url%: page URL; %reason%: reason the page could not be warmed. */
				'preload_status_error_row_template'    => __( '%url% (%reason%)', 'fastlayer' ),
				'preload_status_errors_heading'        => __( 'Pages that could not be warmed', 'fastlayer' ),
				'copy_text'                            => __( 'Copy Example', 'fastlayer' ),
				'copied_text'                          => __( 'Copied', 'fastlayer' ),
				'copy_failed_text'                     => __( 'Copy failed', 'fastlayer' ),
				'imagekit_uploads_path'                => $uploads_path,
				'imagekit_preview_missing_endpoint'    => __( 'Enter ImageKit endpoint to generate preview URL.', 'fastlayer' ),
				'imagekit_preview_invalid'             => __( 'Preview unavailable for this URL and mode combination.', 'fastlayer' ),
				'preset_action'                        => 'fastlayer_apply_preset_ajax',
				'preset_nonce'                         => wp_create_nonce( 'fastlayer_apply_preset_nonce' ),
				'preset_confirm_title'                 => __( 'Apply Performance Preset', 'fastlayer' ),
				'preset_confirm_desc'                  => __( 'This will optimize caching, CSS/JS delivery, and script execution tailored for this profile. Any custom exclusions and CDN settings will be preserved.', 'fastlayer' ),
				'preset_applying'                      => __( 'Applying preset settings...', 'fastlayer' ),
				'preset_clearing_cache'                => __( 'Purging existing page & asset caches...', 'fastlayer' ),
				'preset_syncing_config'                => __( 'Writing static drop-in configuration...', 'fastlayer' ),
				'preset_success_title'                 => __( 'Preset Activated Successfully!', 'fastlayer' ),
				'preset_error_title'                   => __( 'Failed to Apply Preset', 'fastlayer' ),
				'preset_btn_apply'                     => __( 'Confirm & Apply', 'fastlayer' ),
				'preset_btn_close'                     => __( 'Done', 'fastlayer' ),
				'preset_btn_cancel'                    => __( 'Cancel', 'fastlayer' ),
				'pagespeed_action'                     => 'fastlayer_fetch_pagespeed',
				'pagespeed_nonce'                      => wp_create_nonce( 'fastlayer_pagespeed_nonce' ),
				'pagespeed_running'                    => __( 'Running mobile and desktop audits. This takes about a minute.', 'fastlayer' ),
				'pagespeed_button_running'             => __( 'Auditing...', 'fastlayer' ),
				'pagespeed_failed'                     => __( 'The audit could not finish. Google needs a public site address.', 'fastlayer' ),
				'pagespeed_report_link'                => __( 'Open PageSpeed Insights (opens in a new tab)', 'fastlayer' ),
				'pagespeed_key_get'                    => __( 'Get a free API key from Google (opens in a new tab)', 'fastlayer' ),
				'pagespeed_key_add'                    => __( 'Add this line to wp-config.php with your key:', 'fastlayer' ),
				'pagespeed_key_run'                    => __( 'Run the audit again.', 'fastlayer' ),
			)
		);
	}

	/**
	 * Reports the outcome of the request that started a preload job.
	 *
	 * A job no longer finishes inside the request that starts it, so the notice
	 * only reports what actually happened at that point: whether it was queued,
	 * refused because one was already running, or skipped. Claiming success here
	 * would report a warming job that had not warmed anything yet.
	 */
	private function render_preload_result_notice() {
		$result = isset( $_GET['preload'] ) ? sanitize_key( wp_unslash( $_GET['preload'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		if ( '' === $result ) {
			return;
		}

		switch ( $result ) {
			case 'started':
				$type    = 'notice-info';
				$message = __( 'Cache preload started in the background. Progress is shown below and you can safely leave this page.', 'fastlayer' );
				break;
			case 'busy':
				$type    = 'notice-warning';
				$message = __( 'A cache preload job is already running, so this request did not start a second one.', 'fastlayer' );
				break;
			case 'disabled':
				$type    = 'notice-warning';
				$message = __( 'Cache preloading is disabled, so nothing was queued.', 'fastlayer' );
				break;
			case 'error':
				$type    = 'notice-error';
				$message = __( 'The cache preload job could not be started.', 'fastlayer' );
				break;
			default:
				return;
		}

		printf(
			'<div class="notice %1$s wpfastlayer-notice is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Renders the live preload job state. The markup carries the raw numbers and
	 * the localized labels so the same panel can be refreshed in place while the
	 * job runs, instead of only showing the state at page load.
	 */
	private function render_preload_status_panel() {
		$state = $this->prepare_preload_state_for_display( Page_Cache::get_instance()->get_preload_state() );

		$status    = isset( $state['status'] ) ? sanitize_key( $state['status'] ) : '';
		$total     = isset( $state['total'] ) ? (int) $state['total'] : 0;
		$processed = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
		$succeeded = isset( $state['succeeded'] ) ? (int) $state['succeeded'] : 0;
		$failed    = isset( $state['failed'] ) ? (int) $state['failed'] : 0;
		$message   = isset( $state['message'] ) ? (string) $state['message'] : '';
		$errors    = ( isset( $state['errors'] ) && is_array( $state['errors'] ) ) ? $state['errors'] : array();

		$is_active = in_array( $status, array( 'queued', 'running' ), true );
		$labels    = array(
			'queued'                => __( 'Queued', 'fastlayer' ),
			'running'               => __( 'Running', 'fastlayer' ),
			'completed'             => __( 'Completed', 'fastlayer' ),
			'completed_with_errors' => __( 'Completed with errors', 'fastlayer' ),
			'failed'                => __( 'Failed', 'fastlayer' ),
			'stopped'               => __( 'Paused', 'fastlayer' ),
		);

		$status_label = isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'Not started', 'fastlayer' );
		$percentage   = ( $total > 0 ) ? min( 100, round( ( $processed / $total ) * 100 ) ) : 0;
		?>
		<div class="wpfl-preload-status notice notice-info" data-wpfl-preload-status="<?php echo esc_attr( $status ); ?>" data-wpfl-preload-active="<?php echo $is_active ? 'yes' : 'no'; ?>">
			<div class="wpfl-row-between wpfl-row-wrap">
				<p style="margin:0;">
					<strong><?php esc_html_e( 'Cache preload status:', 'fastlayer' ); ?></strong>
					<span data-wpfl-preload-label><?php echo esc_html( $status_label ); ?></span>
					&mdash;
					<span data-wpfl-preload-progress>
					<?php
						echo esc_html( sprintf( '%1$d of %2$d pages processed', $processed, $total ) );
					?>
					</span>
				</p>
				<p style="margin:0;font-size:12px;">
					<span data-wpfl-preload-succeeded class="wpfl-text-success wpfl-text-strong"><?php echo esc_html( sprintf( '%d warmed', $succeeded ) ); ?></span>,
					<span data-wpfl-preload-failed class="wpfl-text-danger wpfl-text-strong"><?php echo esc_html( sprintf( '%d failed', $failed ) ); ?></span>
				</p>
			</div>
			<div class="wpfl-preload-progressbar-wrap" style="margin-top:10px;background:#e2e8f0;border-radius:10px;height:8px;overflow:hidden;width:100%;display:<?php echo $total > 0 ? 'block' : 'none'; ?>;">
				<div id="wpfl-preload-progress-fill" style="background:var(--wpfl-primary);height:100%;width:<?php echo esc_attr( $percentage ); ?>%;transition:width 0.4s ease;border-radius:10px;"></div>
			</div>
			<?php if ( '' !== $message ) : ?>
				<p data-wpfl-preload-message><?php echo esc_html( $message ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $errors ) ) : ?>
				<details data-wpfl-preload-errors>
					<summary><?php esc_html_e( 'Details', 'fastlayer' ); ?></summary>
					<ul>
						<?php foreach ( array_slice( $errors, -20 ) as $error ) : ?>
							<li><?php echo esc_html( $error['url'] ?? '' ); ?> (<?php echo esc_html( $error['reason'] ?? '' ); ?>)</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Replaces loopback transport errors with a clear message while retaining details.
	 *
	 * @param array $state Preload job state.
	 * @return array
	 */
	private function prepare_preload_state_for_display( $state ) {
		if ( ! is_array( $state ) ) {
			return array();
		}

		$message            = isset( $state['message'] ) && is_string( $state['message'] ) ? $state['message'] : '';
		$errors             = isset( $state['errors'] ) && is_array( $state['errors'] ) ? $state['errors'] : array();
		$has_loopback_error = $this->is_preload_loopback_error( $message );
		foreach ( $errors as $error ) {
			if ( is_array( $error ) && isset( $error['reason'] ) && $this->is_preload_loopback_error( $error['reason'] ) ) {
				$has_loopback_error = true;
				break;
			}
		}

		if ( $has_loopback_error ) {
			if ( $this->is_preload_loopback_error( $message ) ) {
				$errors[] = array(
					'url'    => home_url( '/' ),
					'reason' => $message,
				);
			}
			$state['message'] = __( 'Your server could not reach its own homepage, so warming paused. FastLayer will retry. If this repeats, ask your host to allow loopback requests.', 'fastlayer' );
		}

		$state['errors'] = $errors;
		return $state;
	}

	/**
	 * Detects common loopback connection errors returned by the HTTP API.
	 *
	 * @param string $message Error message to inspect.
	 * @return bool
	 */
	private function is_preload_loopback_error( $message ) {
		return is_string( $message ) && 1 === preg_match( '/(?:curl error \d+|operation timed out|failed to connect|could not resolve|connection timed out)/i', $message );
	}

	/**
	 * Returns the optimizations FastLayer turns on by itself.
	 *
	 * Everything listed here is safe on any site, so it has no toggle: it is
	 * on from activation (see Bootstrap::get_default_options()) and is only
	 * shown as status. Anything that can change a layout or break a script
	 * lives in Speed boosts instead.
	 *
	 * @return array
	 */
	private function get_autopilot_options() {
		return array(
			__( 'Caching', 'fastlayer' ) => array(
				'enable_cache'         => array( __( 'Page cache', 'fastlayer' ), '', false, '' ),
				'enable_preload'       => array( __( 'Automatic rebuild', 'fastlayer' ), '', false, '' ),
				'enable_browser_cache' => array( __( 'Browser cache', 'fastlayer' ), '', false, '' ),
				'enable_htaccess_gzip' => array( __( 'Server compression', 'fastlayer' ), '', false, '' ),
				'enable_cache_gzip'    => array( __( 'GZIP compression', 'fastlayer' ), '', false, 'enable_cache' ),
				'enable_instant_click' => array( __( 'Instant page clicks', 'fastlayer' ), '', false, '' ),
			),
			__( 'Images', 'fastlayer' )  => array(
				'enable_lazyload'               => array( __( 'Lazy-load images', 'fastlayer' ), '', false, '' ),
				'enable_smart_lcp_optimization' => array( __( 'Main image priority', 'fastlayer' ), '', false, '' ),
				'enable_lcp_preload'            => array( __( 'Preload the main image', 'fastlayer' ), '', false, 'enable_smart_lcp_optimization' ),
			),
			__( 'Fonts', 'fastlayer' )   => array(
				'enable_google_fonts_display'    => array( __( 'Google Fonts swap', 'fastlayer' ), '', false, '' ),
				'enable_google_fonts_preconnect' => array( __( 'Google Fonts preconnect', 'fastlayer' ), '', false, 'enable_google_fonts_display' ),
				'enable_local_font_display_swap' => array( __( 'Local font swap', 'fastlayer' ), '', false, '' ),
				'enable_preload_fonts'           => array( __( 'Preload key fonts', 'fastlayer' ), '', false, '' ),
			),
			__( 'Cleanup', 'fastlayer' ) => array(
				'enable_disable_emojis'         => array( __( 'Remove emoji script', 'fastlayer' ), '', false, '' ),
				'enable_hide_wp_version'        => array( __( 'Hide WordPress version', 'fastlayer' ), '', false, '' ),
				'enable_disable_self_pingbacks' => array( __( 'Block self-pingbacks', 'fastlayer' ), '', false, '' ),
			),
		);
	}

	/**
	 * Displays the saved Autopilot configuration and its settings.
	 */
	private function render_autopilot() {
		$options     = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$groups      = $this->get_autopilot_options();
		$unsupported = $this->get_autopilot_unsupported();
		$active      = 0;
		$missing     = 0;
		foreach ( $groups as $rows ) {
			foreach ( $rows as $key => $setting ) {
				if ( ! empty( $unsupported[ $key ] ) ) {
					continue;
				}
				if ( $this->is_autopilot_item_on( $key, $setting[3], $options ) ) {
					++$active;
				} elseif ( 'enable_cache' !== $key ) {
					++$missing;
				}
			}
		}
		$total = 0;
		foreach ( $groups as $rows ) {
			$total += count( $rows );
		}
		$percent = $total > 0 ? (int) round( 100 * $active / $total ) : 0;
		?>
		<details class="wpfl-card wpfl-v4-auto">
			<summary class="wpfl-v4-auto-head">
				<span class="wpfl-v4-shield" aria-hidden="true">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>
				</span>
				<span class="wpfl-v4-auto-copy">
					<strong class="wpfl-v4-h2">
						<?php
						printf(
							/* translators: 1: number of active optimizations, 2: total number of optimizations. */
							esc_html__( '%1$s of %2$s safe optimizations running', 'fastlayer' ),
							esc_html( number_format_i18n( $active ) ),
							esc_html( number_format_i18n( $total ) )
						);
						?>
					</strong>
					<span class="wpfl-v4-muted"><?php esc_html_e( 'Autopilot runs these for you. Nothing to set up.', 'fastlayer' ); ?></span>
					<span class="wpfl-v4-progress" aria-hidden="true"><i style="width:<?php echo esc_attr( (string) $percent ); ?>%"></i></span>
				</span>
				<span class="wpfl-v4-btn is-sm wpfl-v4-auto-toggle">
					<?php esc_html_e( 'Details', 'fastlayer' ); ?>
					<svg class="wpfl-v4-chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
				</span>
			</summary>
			<div class="wpfl-v4-groups">
				<?php foreach ( $groups as $group => $rows ) : ?>
					<div>
						<h3><?php echo esc_html( $group ); ?></h3>
						<ul>
							<?php foreach ( $rows as $key => $setting ) : ?>
								<?php
								$on   = empty( $unsupported[ $key ] ) && $this->is_autopilot_item_on( $key, $setting[3], $options );
								$note = $on ? '' : ( empty( $unsupported[ $key ] ) ? __( 'Off', 'fastlayer' ) : $unsupported[ $key ] );
								?>
								<li class="wpfl-v4-item<?php echo $on ? ' is-on' : ''; ?>">
									<?php if ( $on ) : ?>
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
									<?php else : ?>
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M6 12h12"/></svg>
									<?php endif; ?>
									<span>
										<?php echo esc_html( $setting[0] ); ?>
										<small<?php echo $on ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $on ? __( 'On', 'fastlayer' ) : $note ); ?></small>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $missing > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-autopilot-restore">
					<input type="hidden" name="action" value="fastlayer_enable_autopilot">
					<?php wp_nonce_field( 'fastlayer_enable_autopilot' ); ?>
					<button type="submit" class="wpfl-v4-btn is-primary is-sm"><?php esc_html_e( 'Turn on all safe optimizations', 'fastlayer' ); ?></button>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}

	/**
	 * Renders a PageSpeed score gauge.
	 *
	 * @param int|null $score Score from 0 to 100, or null when untested.
	 * @param string   $label Gauge label.
	 * @param bool     $main  Whether this gauge carries the IDs the audit script updates.
	 * @param string   $trend Score trend SVG from render_score_history(), or an empty string.
	 */
	private function render_score_gauge( $score, $label, $main = false, $trend = '' ) {
		$value = null === $score ? 0 : max( 0, min( 100, (int) $score ) );
		$class = $value >= 90 ? '' : ( $value >= 50 ? ' is-orange' : ' is-red' );
		?>
		<div class="wpfl-v4-gauge">
			<svg viewBox="0 0 132 132" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: device label, 2: score. */ __( '%1$s score %2$s', 'fastlayer' ), $label, null === $score ? '--' : (string) $value ) ); ?>">
				<circle class="wpfl-v4-gauge-bg" cx="66" cy="66" r="54" pathLength="100"/>
				<circle class="wpfl-v4-gauge-fill<?php echo esc_attr( $class ); ?>"<?php echo $main ? ' id="wpfl-pagespeed-ring-fill"' : ''; ?> cx="66" cy="66" r="54" pathLength="100" stroke-dasharray="<?php echo esc_attr( $value . ', 100' ); ?>" transform="rotate(-90 66 66)"/>
				<text class="wpfl-v4-gauge-num"<?php echo $main ? ' id="wpfl-pagespeed-ring-text"' : ''; ?> x="66" y="78" text-anchor="middle"><?php echo null === $score ? '--' : esc_html( number_format_i18n( $value ) ); ?></text>
			</svg>
			<span class="wpfl-v4-gauge-label"><?php echo esc_html( $label ); ?></span>
			<?php
			echo wp_kses(
				$trend,
				array(
					'svg'      => array(
						'class'   => true,
						'viewbox' => true,
						'role'    => true,
					),
					'title'    => array(),
					'polyline' => array(
						'fill'   => true,
						'points' => true,
					),
					'circle'   => array(
						'cx' => true,
						'cy' => true,
						'r'  => true,
					),
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Converts a Lighthouse display value into a bar width and rating.
	 *
	 * @param string $metric  Metric key: lcp, tbt, cls or fcp.
	 * @param string $display Lighthouse display value, such as "1.4 s".
	 * @return array{0:int,1:string} Bar width in percent and rating class.
	 */
	private function get_vital_rating( $metric, $display ) {
		$limits = array(
			'lcp' => array( 2.5, 4.0, 6.0 ),
			'fcp' => array( 1.8, 3.0, 4.5 ),
			'tbt' => array( 200, 600, 1200 ),
			'cls' => array( 0.1, 0.25, 0.5 ),
		);
		if ( ! isset( $limits[ $metric ] ) || '' === trim( (string) $display ) ) {
			return array( 0, '' );
		}
		$number = (float) preg_replace( '/[^0-9.]/', '', str_replace( ',', '', (string) $display ) );
		if ( in_array( $metric, array( 'lcp', 'fcp' ), true ) && false !== stripos( (string) $display, 'ms' ) ) {
			$number = $number / 1000;
		}
		list( $good, $poor, $max ) = $limits[ $metric ];
		$width                     = (int) max( 6, min( 100, round( 100 * ( 1 - $number / $max ) ) ) );
		$rating                    = $number <= $good ? 'is-good' : ( $number <= $poor ? 'is-warn' : 'is-bad' );
		return array( $width, $rating );
	}

	/**
	 * Lists recommended boosts that are off, for the Overview.
	 *
	 * @param array $options Saved settings.
	 * @return array
	 */
	private function get_recommended_off_boosts( $options ) {
		$options = wp_parse_args( $options, Bootstrap::get_default_options() );
		$list    = array();
		foreach ( $this->get_speed_boosts() as $boosts ) {
			foreach ( $boosts as $key => $boost ) {
				if ( $boost[5] && ! $this->is_speed_boost_on( $key, $options ) ) {
					if ( 'enable_webp' === $key && ! WebP::get_instance()->is_webp_supported() ) {
						continue;
					}
					$list[ $key ] = $boost;
				}
			}
		}
		return $list;
	}

	/**
	 * Turns on one recommended boost that is marked Safe.
	 *
	 * Boosts marked Test first are never switched on from here: they link to
	 * the Speed boosts tab, where the layout warning is shown first.
	 */
	public function enable_boost() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $method ) {
			wp_die( esc_html__( 'Permission denied.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fastlayer_enable_boost' );

		$key     = isset( $_POST['boost'] ) ? sanitize_key( wp_unslash( $_POST['boost'] ) ) : '';
		$options = get_option( $this->option_name, array() );
		$allowed = $this->get_recommended_off_boosts( is_array( $options ) ? $options : array() );
		if ( ! isset( $allowed[ $key ] ) || __( 'Safe', 'fastlayer' ) !== $allowed[ $key ][3] ) {
			wp_die( esc_html__( 'This boost cannot be turned on from the Overview.', 'fastlayer' ), '', array( 'response' => 400 ) );
		}

		// The setting registered on admin_init sanitizes this partial update.
		update_option( $this->option_name, array( $key => '1' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=overview&settings-updated=true' ) );
		exit;
	}

	/**
	 * Turns page caching on from the Overview, with the same checks as activation.
	 */
	public function enable_page_cache() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $method ) {
			wp_die( esc_html__( 'Permission denied.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fastlayer_enable_page_cache' );

		// When it is blocked, Bootstrap stores the reason and shows it as a notice.
		Bootstrap::turn_on_page_cache();
		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=overview' ) );
		exit;
	}

	/**
	 * Returns why an Autopilot item cannot run on this server, keyed by option.
	 *
	 * @return array<string,string>
	 */
	private function get_autopilot_unsupported() {
		$htaccess = Bootstrap::server_honours_htaccess() ? '' : __( 'Server does not use .htaccess', 'fastlayer' );

		return array(
			'enable_browser_cache' => $htaccess,
			'enable_htaccess_gzip' => $htaccess,
		);
	}

	/**
	 * Turns every supported Autopilot optimization back on.
	 *
	 * Page cache is left out: it has its own enable flow, which checks the
	 * drop-in and WP_CACHE before switching it on.
	 */
	public function enable_autopilot() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== $method ) {
			wp_die( esc_html__( 'Permission denied.', 'fastlayer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fastlayer_enable_autopilot' );

		$unsupported = $this->get_autopilot_unsupported();
		$update      = array();
		foreach ( $this->get_autopilot_options() as $rows ) {
			foreach ( array_keys( $rows ) as $key ) {
				if ( 'enable_cache' !== $key && empty( $unsupported[ $key ] ) ) {
					$update[ $key ] = '1';
				}
			}
		}
		// The setting registered on admin_init sanitizes this partial update.
		update_option( $this->option_name, $update );
		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=overview' ) );
		exit;
	}

	/**
	 * Checks whether the saved configuration enables an Autopilot feature.
	 *
	 * @param string $key Option key.
	 * @param string $parent_key Required parent option, if any.
	 * @param array  $options Saved settings.
	 * @return bool
	 */
	private function is_autopilot_item_on( $key, $parent_key, $options ) {
		if ( 'enable_preload' === $key ) {
			$parent_key = 'enable_cache';
		}
		return '1' === (string) $options[ $key ] && ( '' === $parent_key || '1' === (string) $options[ $parent_key ] );
	}

	/**
	 * Renders the existing Heartbeat controls in Fine-tune.
	 *
	 * @param array $options Saved settings.
	 */
	private function render_heartbeat_settings( $options ) {
		?>
		<div class="wpfl-section">
			<h2><?php esc_html_e( 'Heartbeat settings', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'The WordPress Heartbeat API uses AJAX requests to keep admin sessions alive and sync post locks, but creates unnecessary server load on the frontend.', 'fastlayer' ) ) ); ?></h2>
			<div class="wpfl-field">
				<label for="heartbeat_control"><?php esc_html_e( 'Heartbeat Behavior', 'fastlayer' ); ?></label>
				<select id="heartbeat_control" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_control]">
					<option value="modify" <?php selected( $options['heartbeat_control'] ?? 'modify', 'modify' ); ?>><?php esc_html_e( 'Reduce Frequency (Recommended - 60s)', 'fastlayer' ); ?></option>
					<option value="disable" <?php selected( $options['heartbeat_control'] ?? '', 'disable' ); ?>><?php esc_html_e( 'Disable Completely', 'fastlayer' ); ?></option>
					<option value="default" <?php selected( $options['heartbeat_control'] ?? '', 'default' ); ?>><?php esc_html_e( 'Default WordPress Behavior (15s)', 'fastlayer' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Slow down or disable WordPress background AJAX polling to dramatically reduce CPU usage on your web server.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-field">
				<label for="heartbeat_frontend_behavior"><?php esc_html_e( 'Frontend Heartbeat', 'fastlayer' ); ?></label>
				<select id="heartbeat_frontend_behavior" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_frontend_behavior]">
					<option value="disable" <?php selected( $options['heartbeat_frontend_behavior'] ?? 'disable', 'disable' ); ?>><?php esc_html_e( 'Disable on Frontend (Recommended)', 'fastlayer' ); ?></option>
					<option value="modify" <?php selected( $options['heartbeat_frontend_behavior'] ?? '', 'modify' ); ?>><?php esc_html_e( 'Follow Global Frequency', 'fastlayer' ); ?></option>
					<option value="default" <?php selected( $options['heartbeat_frontend_behavior'] ?? '', 'default' ); ?>><?php esc_html_e( 'Default WordPress Behavior', 'fastlayer' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'Frontend visitors rarely need the Heartbeat API. Disabling it on public pages frees server resources for actual page generation.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-field">
				<label for="heartbeat_frequency"><?php esc_html_e( 'Heartbeat Interval (Seconds)', 'fastlayer' ); ?></label>
				<input type="number" id="heartbeat_frequency" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_frequency]" value="<?php echo esc_attr( $options['heartbeat_frequency'] ?? '60' ); ?>" min="15" max="120" step="5" class="small-text">
				<p class="description"><?php esc_html_e( 'Heartbeat tick interval in seconds (default WordPress interval is 15s; 60s is recommended to save 75% server queries).', 'fastlayer' ); ?></p>
			</div>
		</div>

		<?php
	}

	public function render_dashboard() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: render_dashboard called.' );
		}
		$options     = get_option( $this->option_name, array() );
		$cache_stats = $this->get_cache_stats();
		$state       = Page_Cache::get_instance()->get_preload_state();
		$warm_status = $state['status'] ?? '';
		$warm_class  = '';
		$last_warm   = __( 'Not yet', 'fastlayer' );
		if ( in_array( $warm_status, array( 'queued', 'running' ), true ) ) {
			$last_warm  = __( 'Warming now', 'fastlayer' );
			$warm_class = 'is-live';
		} elseif ( ! empty( $state['finished_at'] ) && in_array( $warm_status, array( 'completed', 'completed_with_errors' ), true ) ) {
			$last_warm = sprintf(
				/* translators: %s: human-readable time difference, such as "2 hours". */
				__( '%s ago', 'fastlayer' ),
				human_time_diff( (int) $state['finished_at'], time() )
			);
		} elseif ( in_array( $warm_status, array( 'failed', 'stopped' ), true ) ) {
			$last_warm  = __( 'Stopped, re-warm needed', 'fastlayer' );
			$warm_class = 'is-warn';
		}
		$merged   = wp_parse_args( is_array( $options ) ? $options : array(), Bootstrap::get_default_options() );
		$cache_on = '1' === (string) $merged['enable_cache'];
		?>
		<div class="wpfl-dashboard-overview">
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag rendered after a redirect; nothing is saved from it.
			$import_error = isset( $_GET['import_error'] ) ? sanitize_key( wp_unslash( $_GET['import_error'] ) ) : '';
			?>

			<?php if ( 'invalid_json' === $import_error || 'invalid_type' === $import_error || 'upload_failed' === $import_error || 'read_failed' === $import_error || 'invalid_settings' === $import_error || 'save_failed' === $import_error || 'missing' === $import_error || 'too_large' === $import_error ) : ?>
				<div class="notice notice-error wpfastlayer-notice">
					<p>
					<?php
						$error_messages = array(
							'invalid_json'     => __( 'The uploaded file is not valid JSON.', 'fastlayer' ),
							'invalid_type'     => __( 'The uploaded file is not a valid .json file.', 'fastlayer' ),
							'upload_failed'    => __( 'The settings file could not be uploaded.', 'fastlayer' ),
							'read_failed'      => __( 'The settings file could not be read.', 'fastlayer' ),
							'invalid_settings' => __( 'The settings file does not contain valid FastLayer settings.', 'fastlayer' ),
							'save_failed'      => __( 'The imported settings could not be saved.', 'fastlayer' ),
							'missing'          => __( 'No settings file was provided.', 'fastlayer' ),
							'too_large'        => __( 'The settings file is larger than 2 MB. A FastLayer export is only a few kilobytes, so the file is probably not an export.', 'fastlayer' ),
						);
						echo esc_html( $error_messages[ $import_error ] ?? __( 'There was an error importing the settings file.', 'fastlayer' ) );
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php
			$last_audit_mobile  = get_option( 'fastlayer_pagespeed_last_audit_mobile', array() );
			$last_audit_desktop = get_option( 'fastlayer_pagespeed_last_audit_desktop', array() );
			$last_audit_mobile  = is_array( $last_audit_mobile ) ? $last_audit_mobile : array();
			$last_audit_desktop = is_array( $last_audit_desktop ) ? $last_audit_desktop : array();
			$has_audit          = ! empty( $last_audit_mobile['score'] ) || ! empty( $last_audit_desktop['score'] );
			$vitals_source      = ! empty( $last_audit_mobile['score'] ) ? $last_audit_mobile : $last_audit_desktop;
			$checked_time       = ! empty( $last_audit_mobile['checked_at'] ) ? $last_audit_mobile['checked_at'] : ( $last_audit_desktop['checked_at'] ?? '' );
			$checked_ts         = $checked_time ? strtotime( get_gmt_from_date( $checked_time ) ) : 0;
			$audit_when         = $checked_ts ? sprintf(
				/* translators: %s: human-readable time difference, such as "2 hours". */
				__( 'Google PageSpeed · audited %s ago', 'fastlayer' ),
				human_time_diff( $checked_ts, time() )
			) : __( 'Google PageSpeed', 'fastlayer' );
			$vitals = array(
				'lcp' => array( __( 'Largest paint (LCP)', 'fastlayer' ), 'wpfl-metric-lcp' ),
				'tbt' => array( __( 'Blocking time (TBT)', 'fastlayer' ), '' ),
				'cls' => array( __( 'Layout shift (CLS)', 'fastlayer' ), 'wpfl-metric-cls' ),
				'fcp' => array( __( 'First paint (FCP)', 'fastlayer' ), 'wpfl-metric-fcp' ),
			);
			?>
			<div class="wpfl-v4-hero">
				<section class="wpfl-card wpfl-v4-score<?php echo $has_audit ? '' : ' is-empty'; ?>" id="wpfl-pagespeed-display">
					<div class="wpfl-v4-cardhead">
						<div>
							<h2 class="wpfl-v4-h2"><?php esc_html_e( 'Speed score', 'fastlayer' ); ?></h2>
							<span class="wpfl-v4-muted" id="wpfl-pagespeed-strategy-label"><?php echo esc_html( $audit_when ); ?></span>
						</div>
						<?php if ( $has_audit ) : ?>
							<div class="wpfl-v4-actions">
								<a class="wpfl-v4-btn is-sm is-ghost" href="<?php echo esc_url( 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( '/' ) ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full report', 'fastlayer' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'fastlayer' ); ?></span></a>
								<button type="button" class="wpfl-v4-btn is-sm" id="wpfl-run-pagespeed-btn"><?php esc_html_e( 'Run audit again', 'fastlayer' ); ?></button>
							</div>
						<?php endif; ?>
					</div>
					<strong class="screen-reader-text" id="wpfl-pagespeed-status-label" role="status" aria-live="polite"></strong>
					<?php if ( $has_audit ) : ?>
						<div class="wpfl-v4-scoregrid">
							<?php $this->render_score_gauge( isset( $last_audit_mobile['score'] ) ? (int) $last_audit_mobile['score'] : null, __( 'Mobile', 'fastlayer' ), true, $this->render_score_history( 'mobile' ) ); ?>
							<?php $this->render_score_gauge( isset( $last_audit_desktop['score'] ) ? (int) $last_audit_desktop['score'] : null, __( 'Desktop', 'fastlayer' ), false, $this->render_score_history( 'desktop' ) ); ?>
							<div class="wpfl-v4-vitals" id="wpfl-pagespeed-metrics">
								<?php foreach ( $vitals as $metric => $vital ) : ?>
									<?php
									$display = isset( $vitals_source[ $metric ] ) ? (string) $vitals_source[ $metric ] : '';
									if ( '' === $display && 'tbt' === $metric ) {
										continue;
									}
									list( $width, $rating ) = $this->get_vital_rating( $metric, $display );
									?>
									<div class="wpfl-v4-vital">
										<span><?php echo esc_html( $vital[0] ); ?></span>
										<b<?php echo $vital[1] ? ' id="' . esc_attr( $vital[1] ) . '"' : ''; ?>><?php echo esc_html( '' !== $display ? $display : '--' ); ?></b>
										<span class="wpfl-v4-bar" aria-hidden="true"><i class="<?php echo esc_attr( $rating ); ?>" style="width:<?php echo esc_attr( (string) $width ); ?>%"></i></span>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					<?php else : ?>
						<div class="wpfl-v4-empty">
							<span class="wpfl-v4-ghost" id="wpfl-pagespeed-ring-text" aria-hidden="true">?</span>
							<div>
								<h3><?php esc_html_e( 'How fast is your site?', 'fastlayer' ); ?></h3>
								<p><?php esc_html_e( 'Run a free Google PageSpeed audit. It takes about a minute and scores your site on mobile and desktop.', 'fastlayer' ); ?></p>
								<div class="wpfl-v4-actions">
									<button type="button" class="wpfl-v4-btn is-primary" id="wpfl-run-pagespeed-btn"><?php esc_html_e( 'Run first audit', 'fastlayer' ); ?></button>
								</div>
							</div>
						</div>
					<?php endif; ?>
				</section>
				<section class="wpfl-card wpfl-v4-cache<?php echo ( $cache_on && 0 === absint( $cache_stats['files'] ) ) ? ' is-empty-cache' : ''; ?>" id="wpfl-cache-overview">
					<div class="wpfl-v4-cardhead">
						<h2 class="wpfl-v4-h2"><?php esc_html_e( 'Page cache', 'fastlayer' ); ?></h2>
						<span class="wpfl-v4-pill<?php echo $cache_on ? '' : ' is-off'; ?>"><?php echo $cache_on ? esc_html__( 'On', 'fastlayer' ) : esc_html__( 'Off', 'fastlayer' ); ?></span>
					</div>
					<div class="wpfl-v4-big" id="wpfl-stat-cached-pages-count"><?php echo esc_html( number_format_i18n( $cache_stats['files'] ) ); ?></div>
					<p class="wpfl-v4-muted wpfl-v4-bigcap"><?php esc_html_e( 'pages ready to serve instantly', 'fastlayer' ); ?></p>
					<?php if ( $cache_on ) : ?>
						<p class="wpfl-v4-cache-hint" role="status">
							<span class="wpfl-v4-cache-hint-empty"><?php esc_html_e( 'Your cache is empty. Press Warm cache to build it now, so your first visitors get fast pages too.', 'fastlayer' ); ?></span>
							<span class="wpfl-v4-cache-hint-warming"><?php esc_html_e( 'Warming started. Pages fill in over the next few minutes.', 'fastlayer' ); ?></span>
						</p>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpfl-enable-cache-form">
							<input type="hidden" name="action" value="fastlayer_enable_page_cache">
							<?php wp_nonce_field( 'fastlayer_enable_page_cache' ); ?>
							<p class="wpfl-v4-muted"><?php esc_html_e( 'Turn on page caching to start warming pages.', 'fastlayer' ); ?></p>
							<button type="submit" class="wpfl-v4-btn is-sm is-primary"><?php esc_html_e( 'Turn on', 'fastlayer' ); ?><span class="screen-reader-text"> <?php esc_html_e( 'Page cache', 'fastlayer' ); ?></span></button>
						</form>
					<?php endif; ?>
					<div class="wpfl-v4-statrow"><span><?php esc_html_e( 'Cache size', 'fastlayer' ); ?></span><b id="wpfl-stat-cache-size-val"><?php echo esc_html( size_format( $cache_stats['size'] ) ); ?></b></div>
					<div class="wpfl-v4-statrow"><span><?php esc_html_e( 'Last rebuilt', 'fastlayer' ); ?></span><b class="<?php echo esc_attr( $warm_class ); ?>"><?php echo esc_html( $last_warm ); ?></b></div>
					<div class="wpfl-v4-statrow">
						<span><?php esc_html_e( 'Cache lifetime', 'fastlayer' ); ?></span>
						<b>
							<?php
							$lifetime = max( 1, absint( $merged['cache_expiration'] ) );
							/* translators: %s: number of hours. */
							echo esc_html( sprintf( _n( '%s hour', '%s hours', $lifetime, 'fastlayer' ), number_format_i18n( $lifetime ) ) );
							?>
						</b>
					</div>
					<?php if ( 'is-warn' === $warm_class && ! empty( $state['message'] ) ) : ?>
						<p class="wpfl-v4-muted wpfl-v4-warm-reason"><?php echo esc_html( $state['message'] ); ?></p>
					<?php endif; ?>
					<div class="wpfl-action-buttons">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" id="wpfl-purge-cache-form">
							<input type="hidden" name="action" value="fastlayer_clear_cache">
							<?php wp_nonce_field( 'fastlayer_clear_cache_nonce' ); ?>
							<button type="submit" class="button wpfl-btn-animated-action wpfl-btn-purge-action" id="wpfl-btn-purge-cache" data-default-text="<?php esc_attr_e( 'Purge All Cache', 'fastlayer' ); ?>">
								<span class="wpfl-btn-progress-track"><span class="wpfl-btn-progress-bar"></span></span>
								<span class="wpfl-btn-content">
									<span class="wpfl-trash-icon-wrap">
										<svg class="wpfl-trash-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
											<path class="wpfl-trash-lid" d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
											<path class="wpfl-trash-can" d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path>
											<line class="wpfl-trash-line" x1="10" y1="11" x2="10" y2="17"></line>
											<line class="wpfl-trash-line" x1="14" y1="11" x2="14" y2="17"></line>
										</svg>
									</span>
									<span class="wpfl-btn-label"><?php esc_html_e( 'Purge cache', 'fastlayer' ); ?></span>
								</span>
								<span class="wpfl-particle-stage"></span>
							</button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" id="wpfl-preload-cache-form">
							<input type="hidden" name="action" value="fastlayer_manual_preload">
							<?php wp_nonce_field( 'fastlayer_preload_nonce' ); ?>
							<button type="submit" class="button wpfl-btn-animated-action wpfl-btn-preload-action" id="wpfl-btn-preload-cache" data-default-text="<?php esc_attr_e( 'Warm Cache (Preload)', 'fastlayer' ); ?>">
								<span class="wpfl-btn-progress-track"><span class="wpfl-btn-progress-bar"></span></span>
								<span class="wpfl-btn-content">
									<span class="wpfl-preload-icon-wrap">
										<svg class="wpfl-preload-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
											<polyline points="23 4 23 10 17 10"></polyline>
											<polyline points="1 20 1 14 7 14"></polyline>
											<path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
										</svg>
									</span>
									<span class="wpfl-btn-label"><?php esc_html_e( 'Warm cache', 'fastlayer' ); ?></span>
								</span>
								<span class="wpfl-particle-stage"></span>
							</button>
						</form>
					</div>
					<?php $this->render_preload_result_notice(); ?>
					<?php $this->render_preload_status_panel(); ?>
				</section>
			</div>
			<?php $this->render_autopilot(); ?>
			<?php $this->render_boost_suggestions( $options ); ?>
			<?php $this->render_onboarding_modal(); ?>
		</div>
		<?php
	}

	/**
	 * Adds one PageSpeed run to the stored score history.
	 *
	 * Runs are kept oldest first, and only the newest 10 per strategy stay.
	 *
	 * @param string $strategy Audit strategy; anything but "desktop" counts as mobile.
	 * @param array  $result   Audit result holding score and checked_at.
	 */
	public function record_pagespeed_history( string $strategy, array $result ): void {
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		$stored   = get_option( 'fastlayer_pagespeed_history', array() );
		$history  = array(
			'mobile'  => isset( $stored['mobile'] ) && is_array( $stored['mobile'] ) ? $stored['mobile'] : array(),
			'desktop' => isset( $stored['desktop'] ) && is_array( $stored['desktop'] ) ? $stored['desktop'] : array(),
		);

		$history[ $strategy ][] = array(
			'score'      => max( 0, min( 100, (int) ( $result['score'] ?? 0 ) ) ),
			'checked_at' => sanitize_text_field( (string) ( $result['checked_at'] ?? '' ) ),
		);
		$history[ $strategy ]   = array_slice( $history[ $strategy ], -10 );

		update_option( 'fastlayer_pagespeed_history', $history, false );
	}

	/**
	 * Builds the score trend graph for one strategy.
	 *
	 * Coordinates are whole numbers, because PHP 7.4 prints floats with the
	 * locale's decimal comma, which would break the SVG points list.
	 *
	 * @param string $strategy Audit strategy; anything but "desktop" counts as mobile.
	 * @return string SVG markup, or an empty string with fewer than two runs.
	 */
	public function render_score_history( string $strategy ): string {
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		$history  = get_option( 'fastlayer_pagespeed_history', array() );
		$runs     = isset( $history[ $strategy ] ) && is_array( $history[ $strategy ] ) ? $history[ $strategy ] : array();
		$scores   = array_map( 'intval', array_column( $runs, 'score' ) );
		$count    = count( $scores );
		if ( $count < 2 ) {
			return '';
		}

		$points  = array();
		$circles = '';
		foreach ( $scores as $index => $score ) {
			$x        = (int) round( 4 + 112 * $index / ( $count - 1 ) );
			$y        = (int) round( 28 - 24 * max( 0, min( 100, $score ) ) / 100 );
			$points[] = $x . ',' . $y;
			$circles .= '<circle cx="' . esc_attr( (string) $x ) . '" cy="' . esc_attr( (string) $y ) . '" r="2"/>';
		}

		/* translators: 1: oldest stored score, 2: newest stored score. */
		$title = sprintf( __( 'Score trend: %1$s → %2$s', 'fastlayer' ), number_format_i18n( $scores[0] ), number_format_i18n( $scores[ $count - 1 ] ) );

		return '<svg class="wpfl-v4-trend" viewBox="0 0 120 32" role="img"><title>' . esc_html( $title ) . '</title><polyline fill="none" points="' . esc_attr( implode( ' ', $points ) ) . '"/>' . $circles . '</svg>';
	}

	/**
	 * Renders the Speed boosts preset picker with its original action forms.
	 *
	 * @param array $options Saved settings.
	 */
	private function render_boost_presets( $options ) {
		$presets       = $this->get_performance_presets();
		$active_preset = $this->detect_active_preset( $options );
		?>
		<div class="wpfl-v4-presets" id="wpfl-presets-section">
			<h2 class="screen-reader-text"><?php esc_html_e( 'Performance presets', 'fastlayer' ); ?></h2>
			<?php foreach ( $presets as $preset_key => $preset_data ) : ?>
				<?php
				$is_active_preset = ( $active_preset === $preset_key );
				$changes          = 0;
				foreach ( $preset_data['settings'] as $setting_key => $setting_value ) {
					if ( 'cache_expiration' !== $setting_key && ( isset( $options[ $setting_key ] ) ? (string) $options[ $setting_key ] : '0' ) !== (string) $setting_value ) {
						++$changes;
					}
				}
				?>
				<div class="wpfl-preset-card<?php echo $is_active_preset ? ' wpfl-preset-card-active' : ''; ?>">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-preset-form">
						<input type="hidden" name="action" value="fastlayer_apply_preset">
						<input type="hidden" name="preset" value="<?php echo esc_attr( $preset_key ); ?>">
						<?php wp_nonce_field( 'fastlayer_apply_preset_nonce' ); ?>
						<button type="submit" class="wpfl-preset-btn wpfl-v4-preset" aria-pressed="<?php echo $is_active_preset ? 'true' : 'false'; ?>" data-preset="<?php echo esc_attr( $preset_key ); ?>" data-preset-name="<?php echo esc_attr( $preset_data['label'] ); ?>" data-preset-desc="<?php echo esc_attr( $preset_data['description'] ); ?>" data-preset-highlights="<?php echo esc_attr( wp_json_encode( $preset_data['highlights'] ) ); ?>" data-is-active="<?php echo $is_active_preset ? '1' : '0'; ?>">
							<strong><?php echo esc_html( $preset_data['label'] ); ?></strong>
							<span class="wpfl-v4-muted"><?php echo esc_html( $preset_data['description'] ); ?></span>
							<span class="wpfl-v4-chg">
								<span class="wpfl-preset-active-pill"<?php echo $is_active_preset ? '' : ' hidden'; ?>><?php esc_html_e( 'Current setup', 'fastlayer' ); ?></span>
								<?php if ( ! $is_active_preset ) : ?>
									<?php
									/* translators: %s: number of settings the preset would change. */
									echo esc_html( sprintf( _n( 'Changes %s setting', 'Changes %s settings', $changes, 'fastlayer' ), number_format_i18n( $changes ) ) );
									?>
								<?php endif; ?>
							</span>
						</button>
					</form>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		$this->render_preset_modal();
	}

	/**
	 * Shows up to three recommended boosts that are still off.
	 *
	 * Safe boosts get a one-click "Turn on" form; Test first boosts link to
	 * the Speed boosts tab so the layout warning is seen before enabling.
	 *
	 * @param array $options Saved settings.
	 */
	private function render_boost_suggestions( $options ) {
		$suggestions = array_slice( $this->get_recommended_off_boosts( is_array( $options ) ? $options : array() ), 0, 3, true );
		$boost_url   = admin_url( 'admin.php?page=wp-fastlayer&tab=boost' );
		?>
		<section class="wpfl-card wpfl-v4-next">
			<div class="wpfl-v4-cardhead">
				<div>
					<h2 class="wpfl-v4-h2"><?php esc_html_e( 'Recommended next', 'fastlayer' ); ?></h2>
					<span class="wpfl-v4-muted"><?php esc_html_e( 'Boosts that suit most sites and are still off', 'fastlayer' ); ?></span>
				</div>
				<a class="wpfl-v4-btn is-sm" href="<?php echo esc_url( $boost_url ); ?>"><?php esc_html_e( 'See all boosts', 'fastlayer' ); ?></a>
			</div>
			<?php if ( ! $suggestions ) : ?>
				<p class="wpfl-v4-muted"><?php esc_html_e( 'All recommended boosts are on.', 'fastlayer' ); ?></p>
			<?php else : ?>
				<div class="wpfl-v4-nextlist">
					<?php foreach ( $suggestions as $key => $boost ) : ?>
						<?php $is_safe = __( 'Safe', 'fastlayer' ) === $boost[3]; ?>
						<div class="wpfl-v4-nextitem">
							<strong><?php echo esc_html( $boost[0] ); ?></strong>
							<span class="wpfl-v4-muted"><?php echo esc_html( $boost[1] ); ?></span>
							<div class="wpfl-v4-nextrow">
								<span class="wpfl-v4-meta">
									<?php $this->render_boost_risk_and_impact( $boost ); ?>
								</span>
								<?php if ( $is_safe ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="fastlayer_enable_boost">
										<input type="hidden" name="boost" value="<?php echo esc_attr( $key ); ?>">
										<?php wp_nonce_field( 'fastlayer_enable_boost' ); ?>
										<button type="submit" class="wpfl-v4-btn is-sm is-primary"><?php esc_html_e( 'Turn on', 'fastlayer' ); ?><span class="screen-reader-text"> <?php echo esc_html( $boost[0] ); ?></span></button>
									</form>
								<?php else : ?>
									<a class="wpfl-v4-btn is-sm" href="<?php echo esc_url( add_query_arg( 'wpfl_focus', $key, $boost_url ) ); ?>"><?php esc_html_e( 'Review', 'fastlayer' ); ?><span class="screen-reader-text"> <?php echo esc_html( $boost[0] ); ?></span></a>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints a boost's risk dot and, where there is room for it, its impact label.
	 *
	 * @param array $boost Boost definition from get_speed_boosts().
	 * @param bool  $show_impact Whether to print the impact label.
	 */
	private function render_boost_risk_and_impact( $boost, $show_impact = true ) {
		$impact_labels = array( __( 'Low', 'fastlayer' ), __( 'Medium', 'fastlayer' ), __( 'High', 'fastlayer' ) );
		$risk_classes  = array(
			__( 'Safe', 'fastlayer' )       => 'safe',
			__( 'Test first', 'fastlayer' ) => 'test',
			__( 'Advanced', 'fastlayer' )   => 'advanced',
			__( 'Privacy', 'fastlayer' )    => 'privacy',
		);
		$impact        = $impact_labels[ max( 1, min( 3, absint( $boost[4] ) ) ) - 1 ];
		?>
		<span class="wpfl-v4-risk is-<?php echo esc_attr( $risk_classes[ $boost[3] ] ?? 'safe' ); ?>"><?php echo esc_html( $boost[3] ); ?></span>
		<?php
		if ( ! $show_impact ) {
			return;
		}
		?>
		<span class="wpfl-v4-impact">
			<?php
			/* translators: %s: impact level (Low, Medium or High). */
			echo wp_kses( sprintf( __( '%s impact', 'fastlayer' ), '<b>' . esc_html( $impact ) . '</b>' ), array( 'b' => array() ) );
			?>
		</span>
		<?php
	}

	/**
	 * Handles the admin-post request to toggle Cloudflare Development Mode (3h).
	 *
	 * @return void
	 */
	public function handle_cloudflare_dev_mode() {
		check_admin_referer( 'fastlayer_cloudflare_dev_mode_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$enable = isset( $_POST['cf_dev_mode'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['cf_dev_mode'] ) );
		$result = Addons::get_instance()->toggle_cloudflare_dev_mode( $enable );
		$status = ! empty( $result['success'] ) ? 'ok' : 'error';

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'wp-fastlayer',
					'tab'        => 'tools',
					'cf_dev_res' => $status,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Tests Cloudflare API connectivity and stores the notice message for display.
	 *
	 * @return void
	 */
	public function handle_test_cloudflare_connection() {
		check_admin_referer( 'fastlayer_test_cloudflare_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$result = Addons::get_instance()->test_cloudflare_connection();
		set_transient(
			'fastlayer_addon_test_notice',
			array(
				'ok'      => ! empty( $result['success'] ),
				'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) );
		exit;
	}

	/**
	 * Tests Varnish HTTP PURGE reachability and stores the notice message for display.
	 *
	 * @return void
	 */
	public function handle_test_varnish_connection() {
		check_admin_referer( 'fastlayer_test_varnish_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$result = Addons::get_instance()->test_varnish_connection();
		set_transient(
			'fastlayer_addon_test_notice',
			array(
				'ok'      => ! empty( $result['success'] ),
				'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer&tab=tools' ) );
		exit;
	}

	/**
	 * Downloads pending self-hosted Google Fonts immediately on admin request.
	 *
	 * @return void
	 */
	public function handle_sync_local_fonts() {
		check_admin_referer( 'fastlayer_sync_local_fonts_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$synced = Optimizer::get_instance()->process_pending_local_fonts();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'wp-fastlayer',
					'tab'          => 'boost',
					'fonts_synced' => (int) $synced,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Clears cached self-hosted Google Fonts files and pending queue.
	 *
	 * @return void
	 */
	public function handle_clear_local_fonts() {
		check_admin_referer( 'fastlayer_clear_local_fonts_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$deleted = Optimizer::clear_local_fonts_cache();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'wp-fastlayer',
					'tab'           => 'boost',
					'fonts_cleared' => (int) $deleted,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Clears external RUCSS pruned stylesheet cache files.
	 *
	 * @return void
	 */
	public function handle_clear_rucss_cache() {
		check_admin_referer( 'fastlayer_clear_rucss_cache_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$deleted = Optimizer::clear_rucss_cache();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'wp-fastlayer',
					'tab'           => 'boost',
					'rucss_cleared' => (int) $deleted,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Scans the homepage HTML and local stylesheets for font files and adds them to preload_fonts_list.
	 *
	 * @return void
	 */
	public function handle_scan_fonts() {
		check_admin_referer( 'fastlayer_scan_fonts_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$found   = Optimizer::scan_homepage_fonts();
		$options = wp_parse_args( get_option( $this->option_name, array() ), Bootstrap::get_default_options() );
		$current = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $options['preload_fonts_list'] ?? '' ) ) ) );
		$merged  = array_values( array_unique( array_merge( $current, $found ) ) );
		$added   = max( 0, count( $merged ) - count( array_unique( $current ) ) );

		$options['preload_fonts_list'] = implode( "\n", $merged );
		if ( ! empty( $merged ) ) {
			$options['enable_preload_fonts'] = '1';
		}
		update_option( $this->option_name, $options );
		Bootstrap::write_static_config( $options );
		Page_Cache::get_instance()->clear_all_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'wp-fastlayer',
					'tab'           => 'boost',
					'fonts_scanned' => (int) count( $found ),
					'fonts_added'   => (int) $added,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Scans the homepage HTML for enqueued script and style handles and stores them for the visual Script Manager.
	 *
	 * @return void
	 */
	public function handle_scan_assets() {
		check_admin_referer( 'fastlayer_scan_assets_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ) );
		}

		$assets = Optimizer::scan_homepage_assets();
		update_option( 'fastlayer_discovered_assets', $assets, false );

		$total = count( $assets['scripts'] ) + count( $assets['styles'] );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'wp-fastlayer',
					'tab'            => 'tools',
					'assets_scanned' => (int) $total,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Marks the 3-step onboarding modal as completed or skipped.
	 *
	 * @return void
	 */
	public function ajax_dismiss_onboarding() {
		check_ajax_referer( 'fastlayer_apply_preset_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fastlayer' ) ), 403 );
		}

		update_option( 'fastlayer_onboarding_completed', '1', false );
		wp_send_json_success( array( 'dismissed' => true ) );
	}

	/**
	 * Renders the Add-ons settings screen (Cloudflare, Varnish, Speculation Rules).
	 *
	 * @return void
	 */
	public function render_addons_page() {
		$options        = get_option( $this->option_name, array() );
		$cf_token_ready = Addons::is_cloudflare_token_defined();
		$wp_core_spec   = function_exists( 'wp_get_speculation_rules_configuration' );
		$sync_statuses  = Addons::get_addon_sync_statuses();
		$test_notice    = get_transient( 'fastlayer_addon_test_notice' );
		if ( false !== $test_notice ) {
			delete_transient( 'fastlayer_addon_test_notice' );
		}
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Add-ons & Proxy Integrations', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Connect Cloudflare, Varnish reverse proxy purging, and browser Speculation Rules.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
				<?php
				if ( is_array( $test_notice ) && ! empty( $test_notice['message'] ) ) {
					$notice_cls = ! empty( $test_notice['ok'] ) ? 'notice-success' : 'notice-error';
					echo '<div class="notice ' . esc_attr( $notice_cls ) . ' wpfastlayer-notice"><p>' . esc_html( (string) $test_notice['message'] ) . '</p></div>';
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag from our own wp_safe_redirect().
				if ( isset( $_GET['cf_dev_res'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag from our own wp_safe_redirect().
					$cf_status = sanitize_key( wp_unslash( $_GET['cf_dev_res'] ) );
					if ( 'ok' === $cf_status ) {
						echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html__( 'Cloudflare Development Mode updated successfully.', 'fastlayer' ) . '</p></div>';
					} else {
						echo '<div class="notice notice-error wpfastlayer-notice"><p>' . esc_html__( 'Cloudflare Development Mode request failed. Verify your Zone ID and FASTLAYER_CF_API_TOKEN constant.', 'fastlayer' ) . '</p></div>';
					}
				}
				?>


					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Cloudflare Cache Sync', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_cloudflare_addon', $options['enable_cloudflare_addon'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Cloudflare Automatic Cache Purge', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Automatically purges Cloudflare edge cache (in non-blocking batches of 30 URLs or full purge) whenever FastLayer clears cache.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label for="cloudflare_zone_id"><?php esc_html_e( 'Cloudflare Zone ID', 'fastlayer' ); ?></label>
							<input type="text" id="cloudflare_zone_id" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[cloudflare_zone_id]" value="<?php echo esc_attr( $options['cloudflare_zone_id'] ?? '' ); ?>" class="regular-text code" placeholder="32-character hex Zone ID">
							<p class="description"><?php esc_html_e( 'Found on your domain Overview page in the Cloudflare dashboard.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<strong><?php esc_html_e( 'API Token Status:', 'fastlayer' ); ?></strong>
							<?php if ( $cf_token_ready ) : ?>
								<span class="wpfl-text-success"><?php esc_html_e( 'FASTLAYER_CF_API_TOKEN constant detected in wp-config.php.', 'fastlayer' ); ?></span>
							<?php else : ?>
								<span class="wpfl-text-danger"><?php esc_html_e( 'Not configured. For security, FastLayer never stores API tokens in the database. Add this line to wp-config.php:', 'fastlayer' ); ?></span>
								<pre class="wpfl-code-snippet" style="margin-top:8px;padding:10px;border-radius:6px;overflow-x:auto;">define( 'FASTLAYER_CF_API_TOKEN', 'your-cloudflare-cache-purge-token' );</pre>
							<?php endif; ?>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Varnish Reverse Proxy', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_varnish_addon', $options['enable_varnish_addon'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Varnish HTTP PURGE Sync', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Sends non-blocking HTTP PURGE requests to your local Varnish proxy whenever FastLayer purges a page or the full cache.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label for="varnish_host"><?php esc_html_e( 'Varnish Host / IP', 'fastlayer' ); ?></label>
							<input type="text" id="varnish_host" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[varnish_host]" value="<?php echo esc_attr( $options['varnish_host'] ?? '127.0.0.1' ); ?>" class="regular-text code" placeholder="127.0.0.1">
							<p class="description"><?php esc_html_e( 'Localhost or private proxy IP (optionally with :port, e.g. 127.0.0.1:6081).', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Speculation Rules API', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_speculation_rules', $options['enable_speculation_rules'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Browser Speculation Rules', 'fastlayer' ); ?></span>
							</label>
							<p class="description">
								<?php
								if ( $wp_core_spec ) {
									esc_html_e( 'WordPress 6.8+ core Speculation Rules detected: FastLayer configures core rules via filters and automatically disables Instant Click to avoid duplicate prefetching.', 'fastlayer' );
								} else {
									esc_html_e( 'Prints native browser <script type="speculationrules"> rules (conservative prefetch by default) and automatically steps Instant Click aside.', 'fastlayer' );
								}
								?>
							</p>
						</div>
						<div class="wpfl-field">
							<label for="speculation_mode"><?php esc_html_e( 'Speculation Mode', 'fastlayer' ); ?></label>
							<select id="speculation_mode" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[speculation_mode]">
								<option value="prefetch" <?php selected( $options['speculation_mode'] ?? 'prefetch', 'prefetch' ); ?>><?php esc_html_e( 'Prefetch — Conservative (Recommended, zero analytics side effects)', 'fastlayer' ); ?></option>
								<option value="prerender" <?php selected( $options['speculation_mode'] ?? 'prefetch', 'prerender' ); ?>><?php esc_html_e( 'Prerender — Conservative (Opt-in, instant navigation)', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Choose whether the browser fetches linked pages early or also prepares them to display.', 'fastlayer' ); ?></p>
						</div>
					</div>


				<div class="wpfl-section" style="margin-top:16px;">
					<h2><?php esc_html_e( 'Proxy Diagnostics & Quick Actions', 'fastlayer' ); ?></h2>
					<?php if ( ! empty( $sync_statuses['cloudflare'] ) ) : ?>
						<p class="description">
							<strong><?php esc_html_e( 'Last Cloudflare Probe:', 'fastlayer' ); ?></strong>
							<?php echo esc_html( (string) ( $sync_statuses['cloudflare']['detail'] ?? '' ) ); ?>
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $sync_statuses['varnish'] ) ) : ?>
						<p class="description">
							<strong><?php esc_html_e( 'Last Varnish Probe:', 'fastlayer' ); ?></strong>
							<?php echo esc_html( (string) ( $sync_statuses['varnish']['detail'] ?? '' ) ); ?>
						</p>
					<?php endif; ?>
					<div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
							<input type="hidden" name="action" value="fastlayer_test_varnish">
							<?php wp_nonce_field( 'fastlayer_test_varnish_nonce' ); ?>
							<button type="submit" class="wpfl-btn wpfl-btn-secondary"><?php esc_html_e( 'Test Varnish Connection', 'fastlayer' ); ?></button>
						</form>
						<?php if ( $cf_token_ready && ! empty( $options['cloudflare_zone_id'] ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
								<input type="hidden" name="action" value="fastlayer_test_cloudflare">
								<?php wp_nonce_field( 'fastlayer_test_cloudflare_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-secondary"><?php esc_html_e( 'Test Cloudflare Connection', 'fastlayer' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
								<input type="hidden" name="action" value="fastlayer_cloudflare_dev_mode">
								<input type="hidden" name="cf_dev_mode" value="1">
								<?php wp_nonce_field( 'fastlayer_cloudflare_dev_mode_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-secondary"><?php esc_html_e( 'Enable Dev Mode (3h)', 'fastlayer' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
								<input type="hidden" name="action" value="fastlayer_cloudflare_dev_mode">
								<input type="hidden" name="cf_dev_mode" value="0">
								<?php wp_nonce_field( 'fastlayer_cloudflare_dev_mode_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-ghost"><?php esc_html_e( 'Disable Dev Mode', 'fastlayer' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the 3-step Quick Setup Onboarding Modal on first visit to the Dashboard.
	 *
	 * @return void
	 */
	private function render_onboarding_modal() {
		$completed = '1' === (string) get_option( 'fastlayer_onboarding_completed', '0' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep-link flag to reopen onboarding modal.
		$force_open = isset( $_GET['fastlayer_onboarding'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['fastlayer_onboarding'] ) );
		if ( $completed && ! $force_open ) {
			return;
		}
		?>
		<div id="wpfl-onboarding-modal" class="wpfl-preset-modal wpfl-onb is-open" data-wpfl-step="1" role="dialog" aria-modal="true" aria-labelledby="wpfl-onboarding-title">
			<div class="wpfl-preset-modal-backdrop" data-wpfl-onboarding-dismiss="1"></div>
			<div class="wpfl-preset-modal-dialog wpfl-onb-dialog">
				<button type="button" class="wpfl-onb-close" data-wpfl-onboarding-dismiss="1" aria-label="<?php esc_attr_e( 'Close setup wizard', 'fastlayer' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
				<div class="wpfl-onb-hero">
					<span class="wpfl-onb-logo" aria-hidden="true"><span class="dashicons dashicons-performance"></span></span>
					<h3 id="wpfl-onboarding-title"><?php esc_html_e( 'Welcome to FastLayer', 'fastlayer' ); ?></h3>
					<p><?php esc_html_e( 'Quick setup, about a minute', 'fastlayer' ); ?></p>
					<ol class="wpfl-onb-steps">
						<li data-step="1"><?php esc_html_e( 'Choose', 'fastlayer' ); ?></li>
						<li data-step="2"><?php esc_html_e( 'Apply', 'fastlayer' ); ?></li>
						<li data-step="3"><?php esc_html_e( 'Done', 'fastlayer' ); ?></li>
					</ol>
				</div>
				<div class="wpfl-onb-body">
					<div class="wpfl-onboarding-step" data-step="1">
						<p class="wpfl-onb-lead"><?php esc_html_e( 'Safe settings are already on. Pick a profile to go further, or skip and keep what you have. You can undo it with one click.', 'fastlayer' ); ?></p>
						<div class="wpfl-onb-choices">
							<button type="button" class="wpfl-onb-choice is-recommended wpfl-onboarding-choose" data-preset="recommended">
								<span class="wpfl-onb-choice-icon dashicons dashicons-superhero-alt" aria-hidden="true"></span>
								<span class="wpfl-onb-choice-text">
									<strong><?php esc_html_e( 'Recommended Mode', 'fastlayer' ); ?> <em class="wpfl-onb-badge"><?php esc_html_e( 'Best for most sites', 'fastlayer' ); ?></em></strong>
									<span><?php esc_html_e( 'Page Cache + Preload + Smart JS Delay + WebP + Lazy Load', 'fastlayer' ); ?></span>
								</span>
								<span class="wpfl-onb-choice-arrow" aria-hidden="true">&rarr;</span>
							</button>
							<button type="button" class="wpfl-onb-choice wpfl-onboarding-choose" data-preset="safe">
								<span class="wpfl-onb-choice-icon dashicons dashicons-shield" aria-hidden="true"></span>
								<span class="wpfl-onb-choice-text">
									<strong><?php esc_html_e( 'Safe Mode', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Page Cache + Minify + Safe Defer (zero layout risk)', 'fastlayer' ); ?></span>
								</span>
								<span class="wpfl-onb-choice-arrow" aria-hidden="true">&rarr;</span>
							</button>
						</div>
						<button type="button" class="wpfl-onb-skip" data-wpfl-onboarding-dismiss="1"><?php esc_html_e( 'Skip — I will configure options manually', 'fastlayer' ); ?></button>
					</div>
					<div class="wpfl-onboarding-step wpfl-onb-center" data-step="2" style="display:none;">
						<span class="wpfl-onb-spinner" aria-hidden="true"></span>
						<p id="wpfl-onboarding-status" role="status"><?php esc_html_e( 'Applying your selected performance profile and priming the cache...', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-onboarding-step wpfl-onb-center" data-step="3" style="display:none;">
						<span class="wpfl-onb-done dashicons dashicons-yes" aria-hidden="true"></span>
						<h4><?php esc_html_e( 'All set!', 'fastlayer' ); ?></h4>
						<p><?php esc_html_e( 'Open your homepage in a private/logged-out browser window and check the Network tab for X-Cache-Status: HIT.', 'fastlayer' ); ?></p>
						<div class="wpfl-onb-actions">
							<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="wpfl-onb-btn"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php esc_html_e( 'Check homepage cache', 'fastlayer' ); ?></a>
							<button type="button" class="wpfl-onb-btn is-primary" data-wpfl-onboarding-dismiss="1"><?php esc_html_e( 'Go to Dashboard', 'fastlayer' ); ?><span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></button>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_cache_page() {
		$options = get_option( $this->option_name, array() );
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Cache Settings', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Manage page caching and preload behavior for your site.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Page Cache', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'ignore_php_session_cache_block', $options['ignore_php_session_cache_block'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Allow Caching When Plugins Start PHP Sessions (PHPSESSID)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Enable this if another plugin or theme calls session_start() on public pages (sending PHPSESSID and Cache-Control: no-store) and prevents FastLayer from caching pages. Private WordPress/WooCommerce login, cart, and checkout pages remain uncached.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Browser Caching & Server Compression', 'fastlayer' ); ?></h2>
						<?php if ( Bootstrap::can_modify_root_htaccess() ) : ?>
							<div class="wpfl-field">
								<label class="wpfl-toggle">
									<?php $this->render_toggle_input( 'enable_htaccess_gzip', $options['enable_htaccess_gzip'] ?? 0 ); ?>
									<span class="wpfl-toggle-slider"></span>
									<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Server Gzip & Brotli Compression (.htaccess)', 'fastlayer' ); ?></span>
								</label>
								<p class="description"><?php esc_html_e( 'Adds safe <IfModule mod_deflate.c> and <IfModule mod_brotli.c> directives to compress text, CSS, JS, JSON, SVG, and fonts on Apache and LiteSpeed servers.', 'fastlayer' ); ?></p>
							</div>
						<?php else : ?>
							<div class="wpfl-field">
								<p class="description">
									<?php
									if ( is_multisite() && ! is_main_site() ) {
										esc_html_e( 'Root .htaccess browser caching and compression rules are managed from the main network site only.', 'fastlayer' );
									} else {
										esc_html_e( 'Your server does not process .htaccess files (for example Nginx). Add the snippet below inside your server { ... } block for browser caching and Gzip compression:', 'fastlayer' );
									}
									?>
								</p>
								<?php if ( ! is_multisite() || is_main_site() ) : ?>
									<pre class="wpfl-code-snippet" id="wpfl-nginx-browser-cache-snippet" style="overflow-x:auto;padding:12px;border-radius:8px;font-size:12px;"><?php echo esc_html( Bootstrap::get_nginx_browser_cache_snippet() ); ?></pre>
									<details style="margin-top:10px;">
										<summary style="cursor:pointer;font-weight:600;"><?php esc_html_e( 'Nginx Cache Directory Protection & Static Gzip Snippet', 'fastlayer' ); ?></summary>
										<pre class="wpfl-code-snippet" id="wpfl-nginx-page-cache-snippet" style="overflow-x:auto;padding:12px;border-radius:8px;font-size:12px;margin-top:8px;"><?php echo esc_html( Bootstrap::get_nginx_page_cache_snippet() ); ?></pre>
									</details>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</div>


					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Link prefetching', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Fetch eligible pages before a visitor clicks a link.', 'fastlayer' ) ) ); ?></h2>
					</div>

					<?php $this->render_preload_result_notice(); ?>
					<?php $this->render_preload_status_panel(); ?>


				<?php
				$debug_trace        = get_transient( 'fastlayer_cache_debug_trace' );
				$debug_test         = get_transient( 'fastlayer_cache_debug_test_result' );
				$cache_dir          = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
				$cache_dir_writable = is_dir( $cache_dir ) && wp_is_writable( $cache_dir );
				?>

				<div class="wpfl-section wpfl-debug-panel" style="margin-top:15px; padding-bottom:40px;">
					<h2><?php esc_html_e( 'Temporary Cache Debug', 'fastlayer' ); ?></h2>
					<p><?php esc_html_e( 'This panel is for temporary diagnostics only. It displays the last cache flow trace and allows a direct filesystem test.', 'fastlayer' ); ?></p>
					<?php if ( ! is_array( $debug_trace ) ) : ?>
						<p class="description wpfl-text-danger">
							<strong>Cache decision tracing is currently off.</strong>
							That is the default: tracing writes a row on every single page view, so it stays disabled until you need it.
							Enable <em>Debug Mode</em> under <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer&tab=tools&wpfl_focus=debug_mode' ) ); ?>">Diagnostics</a>
							(or set <code>WP_DEBUG</code> to <code>true</code>), load the front end once, then reload this screen.
						</p>
					<?php endif; ?>
					<table class="widefat fixed striped">
						<tbody>
							<tr>
								<th>Cache directory</th>
								<td><?php echo esc_html( wp_normalize_path( $cache_dir ) ); ?></td>
							</tr>
							<tr>
								<th>Directory writable</th>
								<td><?php echo $cache_dir_writable ? esc_html__( 'Yes', 'fastlayer' ) : esc_html__( 'No', 'fastlayer' ); ?></td>
							</tr>
							<tr>
								<th>Last cache hook</th>
								<td><?php echo esc_html( $debug_trace['last_hook'] ?? 'n/a' ); ?></td>
							</tr>
							<tr>
								<th>Last URL</th>
								<td><?php echo esc_html( $debug_trace['last_url'] ?? 'n/a' ); ?></td>
							</tr>
							<tr>
								<th>Last skip reason</th>
								<td><?php echo esc_html( $debug_trace['skip_reason'] ?? 'none' ); ?></td>
							</tr>
							<tr>
								<th>Last save result</th>
								<td><?php echo esc_html( $debug_trace['save_result'] ?? 'none' ); ?></td>
							</tr>
							<tr>
								<th>Last cache file path</th>
								<td><?php echo esc_html( $debug_trace['cache_file'] ?? 'n/a' ); ?></td>
							</tr>
							<tr>
								<th>Last debug timestamp</th>
								<td><?php echo isset( $debug_trace['updated_at'] ) ? esc_html( date_i18n( 'Y-m-d H:i:s', $debug_trace['updated_at'] ) ) : 'n/a'; ?></td>
							</tr>
							<tr>
								<th>Filesystem test result</th>
								<td>
									<?php if ( $debug_test ) : ?>
										<strong>Write:</strong> <?php echo esc_html( $debug_test['write'] ); ?><br>
										<strong>Read:</strong> <?php echo esc_html( $debug_test['read'] ); ?><br>
										<strong>Delete:</strong> <?php echo esc_html( $debug_test['delete'] ); ?><br>
										<strong>Detail:</strong> <?php echo esc_html( $debug_test['detail'] ); ?>
									<?php else : ?>
										No test result available.
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:20px 0;">
						<input type="hidden" name="action" value="fastlayer_cache_debug_test">
						<?php wp_nonce_field( 'fastlayer_cache_debug_test_nonce' ); ?>
						<button type="submit" class="wpfl-btn wpfl-btn-secondary">Run Direct Filesystem Debug Test</button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Returns the Cache tab labels shared by PHP and the admin script.
	 *
	 * @return array
	 */
	private function get_warmup_labels() {
		return array(
			'auto_on'           => __( 'Automatic cache warming is on', 'fastlayer' ),
			'auto_off'          => __( 'Automatic cache warming is off', 'fastlayer' ),
			'auto_description'  => __( 'Pages are re-cached after you publish or update content, after a full purge, and every hour.', 'fastlayer' ),
			'cache_off'         => __( 'Turn on page caching to start warming pages.', 'fastlayer' ),
			'warming'           => __( 'Warming…', 'fastlayer' ),
			'warm'              => __( 'Warm', 'fastlayer' ),
			'partial'           => __( 'Partially warm', 'fastlayer' ),
			'cold'              => __( 'Not yet warm', 'fastlayer' ),
			'off'               => __( 'Off', 'fastlayer' ),
			'attention'         => __( 'Needs attention', 'fastlayer' ),
			'running'           => __( 'Cache warming is in progress', 'fastlayer' ),
			'error'             => __( 'Pages could not be cached.', 'fastlayer' ),
			'rewarm'            => __( 'Warm cache', 'fastlayer' ),
			'starting'          => __( 'Starting warming…', 'fastlayer' ),
			'started'           => __( 'Cache warming started', 'fastlayer' ),
			'started_details'   => __( 'Pages are being warmed in the background.', 'fastlayer' ),
			'completed'         => __( 'Cache warming complete', 'fastlayer' ),
			'completed_details' => __( 'The background warming run completed.', 'fastlayer' ),
			'start_error'       => __( 'Could not start preload.', 'fastlayer' ),
			'notice'            => __( 'Notice', 'fastlayer' ),
			'purge_confirm'     => __( 'Purge all cached pages?', 'fastlayer' ),
			'purged'            => __( 'Cache cleared', 'fastlayer' ),
			'purged_details'    => __( 'All cached pages were cleared.', 'fastlayer' ),
			'refreshed'         => __( 'Refreshed', 'fastlayer' ),
			'refresh_details'   => __( 'Cache analytics metrics synchronized.', 'fastlayer' ),
			'cached'            => __( 'Cached', 'fastlayer' ),
			'in_queue'          => __( 'In Queue', 'fastlayer' ),
			'pending'           => __( 'Pending', 'fastlayer' ),
			'excluded'          => __( 'Excluded (never cached)', 'fastlayer' ),
			'no_match'          => __( 'No matching URLs found', 'fastlayer' ),
			'no_urls'           => __( 'No URLs discovered', 'fastlayer' ),
			'previous'          => __( 'Previous page', 'fastlayer' ),
			'next'              => __( 'Next page', 'fastlayer' ),
			/* translators: %s: coverage percentage. */
			'coverage'          => __( '%s%% Cache Coverage', 'fastlayer' ),
			/* translators: 1: processed URLs, 2: total URLs, 3: failed URLs. */
			'progress_failed'   => __( 'Processed %1$s of %2$s URLs (0 cached on disk, %3$s blocked/failed).', 'fastlayer' ),
			/* translators: 1: cached URLs, 2: discovered URLs, 3: processed URLs, 4: total URLs. */
			'progress'          => __( 'Warmed %1$s of %2$s discovered URLs (%3$s of %4$s processed). Continuing in background.', 'fastlayer' ),
			/* translators: %s: count of pending URLs. */
			'queued_count'      => __( '%s URLs queued for warming', 'fastlayer' ),
			/* translators: %s: count of pending pages. */
			'pending_count'     => __( '%s pages pending warm-up', 'fastlayer' ),
			/* translators: %s: elapsed time, for example "5 minutes". */
			'last_completed'    => __( 'Last completed %s ago.', 'fastlayer' ),
			/* translators: 1: status message, 2: first error reason. */
			'with_reason'       => __( '%1$s (%2$s)', 'fastlayer' ),
			/* translators: 1: first visible URL number, 2: last visible URL number, 3: total displayed URLs. */
			'pagination'        => __( 'Showing %1$s–%2$s of %3$s URLs', 'fastlayer' ),
			/* translators: 1: URL range and count, 2: total URLs before filtering. */
			'filtered'          => __( '%1$s (filtered from %2$s total)', 'fastlayer' ),
		);
	}

	/**
	 * Describes the same warming status for the initial view and polling.
	 *
	 * @param array $state Preload job state.
	 * @param int   $discovered Discovered URLs.
	 * @param int   $cached Discovered URLs with cached pages.
	 * @return array
	 */
	private function get_warmup_view( $state, $discovered, $cached ) {
		$state          = $this->prepare_preload_state_for_display( $state );
		$labels         = $this->get_warmup_labels();
		$options        = get_option( $this->option_name, array() );
		$cache_enabled  = '1' === (string) ( $options['enable_cache'] ?? '0' );
		$preload_on     = '1' === (string) ( $options['enable_preload'] ?? '0' );
		$automatic      = $cache_enabled && $preload_on;
		$active         = $automatic && Page_Cache::get_instance()->is_preload_job_active( $state );
		$status         = $state['status'] ?? '';
		$headline       = $automatic ? $labels['auto_on'] : $labels['auto_off'];
		$description    = $automatic ? $labels['auto_description'] : '';
		$attention      = in_array( $status, array( 'failed', 'stopped', 'completed_with_errors' ), true );
		$badge          = $cached > 0 ? $labels['partial'] : $labels['cold'];
		$badge_class    = $cached > 0 ? 'is-partial' : 'is-idle';
		$last_completed = '';

		if ( ! $automatic ) {
			$badge       = $labels['off'];
			$badge_class = 'is-idle';
			if ( ! $cache_enabled ) {
				$description = $labels['cache_off'];
			} elseif ( $attention && ! empty( $state['message'] ) ) {
				$description = $state['message'];
			}
		} elseif ( $active ) {
			$badge       = $labels['warming'];
			$badge_class = 'is-warming';
			$headline    = $labels['running'];
			$processed   = (int) ( $state['processed'] ?? 0 );
			$total       = ! empty( $state['total'] ) ? (int) $state['total'] : $discovered;
			$failed      = (int) ( $state['failed'] ?? 0 );
			$description = $failed > 0 && 0 === $cached
				? sprintf( $labels['progress_failed'], $processed, $total, $failed )
				: sprintf( $labels['progress'], $cached, $discovered, $processed, $total );
		} elseif ( $attention ) {
			$badge       = $labels['attention'];
			$badge_class = 'is-partial';
			$headline    = $labels['attention'];
			$description = empty( $state['message'] ) ? $labels['error'] : $state['message'];
		} elseif ( $discovered > 0 && $cached >= $discovered ) {
			$badge       = $labels['warm'];
			$badge_class = 'is-optimal';
		}

		if ( ( $active || $attention ) && ! empty( $state['errors'][0]['reason'] ) && ! $this->has_preload_loopback_error( $state ) ) {
			$description = sprintf( $labels['with_reason'], $description, $state['errors'][0]['reason'] );
		}
		if ( ! empty( $state['finished_at'] ) && in_array( $status, array( 'completed', 'completed_with_errors' ), true ) ) {
			$last_completed = sprintf( $labels['last_completed'], human_time_diff( (int) $state['finished_at'] ) );
		}

		return array(
			'active'         => $active,
			'automatic'      => $automatic,
			'preload_on'     => $preload_on,
			'badge'          => $badge,
			'badge_class'    => $badge_class,
			'headline'       => $headline,
			'description'    => $description,
			'last_completed' => $last_completed,
			'button'         => $active ? $labels['warming'] : $labels['rewarm'],
			'queue'          => sprintf( $active ? $labels['queued_count'] : $labels['pending_count'], max( 0, $discovered - $cached ) ),
		);
	}

	/**
	 * Renders Cache analytics and the warming controls.
	 */
	public function render_cache_warmup_page() {
		$cache_stats = $this->get_cache_stats();
		$preload     = Page_Cache::get_instance();
		$state       = $preload->sync_stale_preload_state();

		$discovered_items = $this->get_warmup_discovered_urls_list();
		$discovered       = count( $discovered_items );
		$actual_cached    = 0;
		foreach ( $discovered_items as $item ) {
			if ( ! empty( $item['is_cached'] ) ) {
				++$actual_cached;
			}
		}

		$cached_count    = isset( $cache_stats['html_files'] ) ? (int) $cache_stats['html_files'] : $actual_cached;
		$cache_size      = isset( $cache_stats['size'] ) ? (int) $cache_stats['size'] : 0;
		$progress_pct    = $discovered > 0 ? min( 100, round( ( $actual_cached / $discovered ) * 100 ) ) : 0;
		$queue_remaining = max( 0, $discovered - $actual_cached );
		$view            = $this->get_warmup_view( $state, $discovered, $actual_cached );
		$labels          = $this->get_warmup_labels();
		?>
		<div class="wpfl-settings-panel" id="wpfl-warmup-dashboard" data-is-active="<?php echo $view['active'] ? '1' : '0'; ?>">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Cache Analytics & Real-Time Warming', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Real-time static cache inspection, discovered URL coverage, and background cache warming engine.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
				<!-- Live Real-Time Warming Controller Card -->
				<div class="wpfl-warmup-hero-card">
					<div class="wpfl-warmup-hero-header">
						<div class="wpfl-warmup-hero-titles">
							<div class="wpfl-warmup-badge-wrap">
								<span class="wpfl-warmup-status-badge <?php echo esc_attr( $view['badge_class'] ); ?>" id="wpfl-warmup-badge">
									<span class="wpfl-warmup-pulse-dot"></span>
									<span id="wpfl-warmup-status-text"><?php echo esc_html( $view['badge'] ); ?></span>
								</span>
								<span class="wpfl-warmup-coverage-label" id="wpfl-warmup-coverage-label">
									<?php echo esc_html( sprintf( $labels['coverage'], $progress_pct ) ); ?>
								</span>
							</div>
							<h2 id="wpfl-warmup-hero-headline"><?php echo esc_html( $view['headline'] ); ?></h2>
							<p id="wpfl-warmup-hero-desc" <?php echo empty( $view['description'] ) ? 'hidden' : ''; ?>><?php echo esc_html( $view['description'] ); ?></p>
							<p id="wpfl-warmup-last-completed" <?php echo empty( $view['last_completed'] ) ? 'hidden' : ''; ?>><?php echo esc_html( $view['last_completed'] ); ?></p>
						</div>

						<div class="wpfl-warmup-hero-actions">
							<?php if ( ! $view['preload_on'] ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="fastlayer_enable_automatic_warming">
									<?php wp_nonce_field( 'fastlayer_enable_automatic_warming' ); ?>
									<button type="submit" class="wpfl-btn wpfl-btn-primary"><?php esc_html_e( 'Turn on automatic warming', 'fastlayer' ); ?></button>
								</form>
							<?php elseif ( $view['automatic'] ) : ?>
								<button type="button" class="wpfl-btn wpfl-btn-secondary" id="wpfl-warmup-start-btn" <?php disabled( $view['active'] ); ?>>
									<span class="dashicons dashicons-update" aria-hidden="true"></span>
									<span id="wpfl-warmup-start-text"><?php echo esc_html( $view['button'] ); ?></span>
								</button>
							<?php endif; ?>
							<button type="button" class="wpfl-btn wpfl-btn-secondary" id="wpfl-warmup-purge-btn">
								<span class="dashicons dashicons-trash" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Purge All Cache', 'fastlayer' ); ?></span>
							</button>
							<button type="button" class="wpfl-btn wpfl-btn-secondary" id="wpfl-warmup-refresh-btn" title="<?php esc_attr_e( 'Refresh Metrics', 'fastlayer' ); ?>">
								<span class="dashicons dashicons-image-rotate" aria-hidden="true"></span>
							</button>
						</div>
					</div>

					<!-- Visual Progress Bar -->
					<div class="wpfl-warmup-progress-track">
						<div class="wpfl-warmup-progress-bar" id="wpfl-warmup-progress-bar" style="width: <?php echo esc_attr( $progress_pct ); ?>%;"></div>
					</div>
					<div class="wpfl-warmup-progress-labels">
						<span id="wpfl-warmup-pct-label"><?php echo esc_html( $progress_pct . '%' ); ?></span>
						<span id="wpfl-warmup-queue-msg"><?php echo esc_html( $view['queue'] ); ?></span>
					</div>
				</div>

				<!-- NitroPack Style KPI Grid -->
				<div class="wpfl-warmup-kpi-grid">
					<div class="wpfl-warmup-kpi-card">
						<div class="wpfl-warmup-kpi-icon icon-discovered">
							<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
						</div>
						<div class="wpfl-warmup-kpi-info">
							<span class="wpfl-warmup-kpi-label"><?php esc_html_e( 'Discovered Pages', 'fastlayer' ); ?></span>
							<strong class="wpfl-warmup-kpi-value" id="wpfl-kpi-discovered"><?php echo esc_html( number_format_i18n( $discovered ) ); ?></strong>
							<span class="wpfl-warmup-kpi-hint"><?php esc_html_e( 'Posts, pages, categories & sitemap', 'fastlayer' ); ?></span>
						</div>
					</div>

					<div class="wpfl-warmup-kpi-card">
						<div class="wpfl-warmup-kpi-icon icon-cached">
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						</div>
						<div class="wpfl-warmup-kpi-info">
							<span class="wpfl-warmup-kpi-label"><?php esc_html_e( 'Warmed & Cached', 'fastlayer' ); ?></span>
							<strong class="wpfl-warmup-kpi-value" id="wpfl-kpi-cached"><?php echo esc_html( number_format_i18n( $cached_count ) ); ?></strong>
							<span class="wpfl-warmup-kpi-hint"><?php esc_html_e( 'Static HTML copies', 'fastlayer' ); ?></span>
						</div>
					</div>

					<div class="wpfl-warmup-kpi-card">
						<div class="wpfl-warmup-kpi-icon icon-pending">
							<span class="dashicons dashicons-clock" aria-hidden="true"></span>
						</div>
						<div class="wpfl-warmup-kpi-info">
							<span class="wpfl-warmup-kpi-label"><?php esc_html_e( 'Pending in Queue', 'fastlayer' ); ?></span>
							<strong class="wpfl-warmup-kpi-value" id="wpfl-kpi-pending"><?php echo esc_html( number_format_i18n( $queue_remaining ) ); ?></strong>
							<span class="wpfl-warmup-kpi-hint"><?php esc_html_e( 'Awaiting background preloader', 'fastlayer' ); ?></span>
						</div>
					</div>

					<div class="wpfl-warmup-kpi-card">
						<div class="wpfl-warmup-kpi-icon icon-size">
							<span class="dashicons dashicons-database" aria-hidden="true"></span>
						</div>
						<div class="wpfl-warmup-kpi-info">
							<span class="wpfl-warmup-kpi-label"><?php esc_html_e( 'Disk Cache Size', 'fastlayer' ); ?></span>
							<strong class="wpfl-warmup-kpi-value" id="wpfl-kpi-size"><?php echo esc_html( size_format( $cache_size, 2 ) ); ?></strong>
							<span class="wpfl-warmup-kpi-hint"><?php esc_html_e( 'wp-content/cache/wp-fastlayer', 'fastlayer' ); ?></span>
						</div>
					</div>
				</div>

				<!-- Discovered URLs Real-Time Inspection Table -->
				<div class="wpfl-section wpfl-warmup-table-section">
					<div class="wpfl-warmup-table-header">
						<div>
							<h2><?php esc_html_e( 'Discovered URLs & Warming Status', 'fastlayer' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Live inspection of scanned website URLs, content types, and static cache files on disk.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-warmup-search-wrap">
							<input type="search" id="wpfl-warmup-filter" placeholder="<?php esc_attr_e( 'Filter URLs by title or path...', 'fastlayer' ); ?>" class="regular-text">
						</div>
					</div>

					<div class="wpfl-table-responsive">
						<table class="wp-list-table widefat fixed striped wpfl-warmup-table" id="wpfl-warmup-table">
							<thead>
								<tr>
									<th scope="col" class="manage-column column-title"><?php esc_html_e( 'Page / URL', 'fastlayer' ); ?></th>
									<th scope="col" class="manage-column column-type" style="width: 120px;"><?php esc_html_e( 'Type', 'fastlayer' ); ?></th>
									<th scope="col" class="manage-column column-status" style="width: 150px;"><?php esc_html_e( 'Cache Status', 'fastlayer' ); ?></th>
									<th scope="col" class="manage-column column-modified" style="width: 160px;"><?php esc_html_e( 'Last Updated', 'fastlayer' ); ?></th>
									<th scope="col" class="manage-column column-actions" style="width: 100px; text-align: right;"><?php esc_html_e( 'Link', 'fastlayer' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $discovered_items ) ) : ?>
									<tr>
										<td colspan="5"><?php esc_html_e( 'No published pages discovered yet.', 'fastlayer' ); ?></td>
									</tr>
								<?php else : ?>
									<?php foreach ( $discovered_items as $item ) : ?>
										<tr class="wpfl-warmup-row" data-search="<?php echo esc_attr( strtolower( $item['title'] . ' ' . $item['url'] ) ); ?>" data-url="<?php echo esc_url( $item['url'] ); ?>">
											<td class="column-title">
												<strong><?php echo esc_html( $item['title'] ); ?></strong>
												<div class="wpfl-warmup-url-sub">
													<code><?php echo esc_html( $item['relative_path'] ); ?></code>
												</div>
											</td>
											<td class="column-type">
												<span class="wpfl-type-pill"><?php echo esc_html( $item['type'] ); ?></span>
											</td>
											<td class="column-status" data-col="status">
												<?php if ( ! empty( $item['is_excluded'] ) ) : ?>
													<span class="wpfl-badge wpfl-badge-excluded">
														<span class="dashicons dashicons-minus" aria-hidden="true"></span>
														<?php esc_html_e( 'Excluded (never cached)', 'fastlayer' ); ?>
													</span>
												<?php elseif ( $item['is_cached'] ) : ?>
													<span class="wpfl-badge wpfl-badge-cached">
														<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
														<?php esc_html_e( 'Cached', 'fastlayer' ); ?>
													</span>
												<?php elseif ( $item['in_queue'] ) : ?>
													<span class="wpfl-badge wpfl-badge-queue">
														<span class="dashicons dashicons-clock" aria-hidden="true"></span>
														<?php esc_html_e( 'In Queue', 'fastlayer' ); ?>
													</span>
												<?php else : ?>
													<span class="wpfl-badge wpfl-badge-pending">
														<span class="dashicons dashicons-marker" aria-hidden="true"></span>
														<?php esc_html_e( 'Pending', 'fastlayer' ); ?>
													</span>
												<?php endif; ?>
											</td>
											<td class="column-modified">
												<?php echo esc_html( $item['modified_time'] ); ?>
											</td>
											<td class="column-actions" style="text-align: right;">
												<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small" title="<?php esc_attr_e( 'Open page in new tab', 'fastlayer' ); ?>">
													<span class="dashicons dashicons-external" aria-hidden="true"></span>
												</a>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
								<tr id="wpfl-warmup-no-match" style="display: none;">
									<td colspan="5" style="text-align: center; padding: 24px; color: #64748b;">
										<span class="dashicons dashicons-search" style="font-size: 20px; width: 20px; height: 20px; margin-right: 6px; vertical-align: middle;"></span>
										<?php esc_html_e( 'No matching URLs found for the current search filter.', 'fastlayer' ); ?>
									</td>
								</tr>
							</tbody>
						</table>
					</div>

					<div class="wpfl-warmup-pagination" id="wpfl-warmup-pagination">
						<div class="wpfl-pagination-info">
							<span id="wpfl-pagination-count"></span>
						</div>
						<div class="wpfl-pagination-controls">
							<div class="wpfl-pagination-pagesize">
								<label for="wpfl-pagesize-select"><?php esc_html_e( 'Per page:', 'fastlayer' ); ?></label>
								<select id="wpfl-pagesize-select" class="wpfl-select-sm">
									<option value="10"><?php esc_html_e( '10', 'fastlayer' ); ?></option>
									<option value="25" selected="selected"><?php esc_html_e( '25', 'fastlayer' ); ?></option>
									<option value="50"><?php esc_html_e( '50', 'fastlayer' ); ?></option>
									<option value="100"><?php esc_html_e( '100', 'fastlayer' ); ?></option>
								</select>
							</div>
							<div class="wpfl-pagination-nav" id="wpfl-pagination-nav"></div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Retrieves list of public URLs for the warmup table with their live cached status.
	 *
	 * @return array
	 */
	private function get_warmup_discovered_urls_list() {
		$items = array();

		$page_cache = Page_Cache::get_instance();
		$statuses   = Preload_Queue::statuses();

		// Homepage
		$home_url = trailingslashit( home_url( '/' ) );
		$items[]  = array(
			'title'         => __( 'Homepage', 'fastlayer' ),
			'url'           => $home_url,
			'relative_path' => '/',
			'type'          => __( 'Homepage', 'fastlayer' ),
			'is_cached'     => $page_cache->is_url_cached( $home_url ),
			'in_queue'      => 'pending' === ( $statuses[ $home_url ] ?? '' ),
			'modified_time' => __( 'Dynamic', 'fastlayer' ),
		);

		// Published Pages & Posts (fetched in 100-item batches up to 200 to stay within WPCS pagination limits).
		$posts = array();
		for ( $page_num = 1; $page_num <= 2; $page_num++ ) {
			$batch = get_posts(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'paged'          => $page_num,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);
			if ( empty( $batch ) ) {
				break;
			}
			$posts = array_merge( $posts, $batch );
			if ( count( $batch ) < 100 ) {
				break;
			}
		}

		foreach ( $posts as $post_id ) {
			$url = get_permalink( $post_id );
			if ( ! $url ) {
				continue;
			}

			$path      = wp_parse_url( $url, PHP_URL_PATH );
			$post_type = get_post_type( $post_id );
			$type      = ( 'page' === $post_type ) ? __( 'Page', 'fastlayer' ) : __( 'Post', 'fastlayer' );
			$modified  = get_post_modified_time( 'U', false, $post_id );
			$mod_str   = $modified ? human_time_diff( $modified, time() ) . ' ' . __( 'ago', 'fastlayer' ) : __( 'Unknown', 'fastlayer' );

			$items[] = array(
				'title'         => get_the_title( $post_id ) ? get_the_title( $post_id ) : __( '(No title)', 'fastlayer' ),
				'url'           => $url,
				'relative_path' => $path ? $path : '/',
				'type'          => $type,
				'is_cached'     => $page_cache->is_url_cached( $url ),
				'in_queue'      => 'pending' === ( $statuses[ $url ] ?? '' ),
				'modified_time' => $mod_str,
			);
		}

		// Categories (top 25)
		$categories = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'number'     => 25,
			)
		);

		if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) {
			foreach ( $categories as $cat ) {
				$cat_url = get_term_link( $cat );
				if ( is_wp_error( $cat_url ) || ! $cat_url ) {
					continue;
				}
				$path    = wp_parse_url( $cat_url, PHP_URL_PATH );
				$items[] = array(
					'title'         => $cat->name,
					'url'           => $cat_url,
					'relative_path' => $path ? $path : '/',
					'type'          => __( 'Category', 'fastlayer' ),
					'is_cached'     => $page_cache->is_url_cached( $cat_url ),
					'in_queue'      => 'pending' === ( $statuses[ $cat_url ] ?? '' ),
					'modified_time' => __( 'Archive', 'fastlayer' ),
				);
			}
		}

		foreach ( $items as &$item ) {
			$item['is_excluded'] = $page_cache->is_preload_path_excluded( $item['url'] );
		}
		unset( $item );

		return $items;
	}

	public function render_html_page() {
		$this->render_css_page();
	}

	public function render_css_page() {
		$options     = get_option( $this->option_name, array() );
		$rucss_stats = Optimizer::get_rucss_cache_stats();
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'HTML & CSS Optimization', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Minify HTML output, optimize CSS delivery, combine stylesheets, and manage Critical CSS.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['rucss_cleared'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$rucss_deleted = absint( wp_unslash( $_GET['rucss_cleared'] ) );
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
						sprintf(
							/* translators: %d: number of deleted RUCSS cache files. */
							__( 'Cleared %d cached RUCSS stylesheet(s).', 'fastlayer' ),
							$rucss_deleted
						)
					) . '</p></div>';
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				$critical_css_result = isset( $_GET['critical_css'] ) ? sanitize_key( wp_unslash( $_GET['critical_css'] ) ) : '';
				if ( 'generated' === $critical_css_result ) {
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html__( 'Critical CSS sample generated. You can review it under Custom Critical CSS.', 'fastlayer' ) . '</p></div>';
				} elseif ( 'error' === $critical_css_result ) {
					echo '<div class="notice notice-error wpfastlayer-notice"><p>' . esc_html__( 'Critical CSS could not be generated because no stylesheets were found on the homepage. Your server may be blocking requests to its own pages.', 'fastlayer' ) . '</p></div>';
				}
				?>
					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'HTML Optimization', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Minify HTML output, strip unnecessary comments, and collapse whitespace to reduce document transfer size.', 'fastlayer' ) ) ); ?></h2>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_minify', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_html_remove_whitespace', $options['enable_html_remove_whitespace'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Remove HTML Whitespace', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Collapse extra whitespace in HTML output to reduce page size.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_minify', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_html_preserve_gutenberg_comments', $options['enable_html_preserve_gutenberg_comments'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Preserve Gutenberg Block Comments', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Keep Gutenberg block comments like <!-- wp:paragraph --> so block markup remains intact.', 'fastlayer' ); ?></p>
						</div>
					</div>


					<div class="wpfl-section">
						<h2><?php esc_html_e( 'CSS File Optimization', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Optimize delivery, combine, and inline CSS while excluding files as needed for compatibility.', 'fastlayer' ) ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_smart_gutenberg_css_optimization', $options['enable_smart_gutenberg_css_optimization'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Skip unused block styles', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Unload unused Gutenberg block CSS on pages that do not use block editor styles.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_css_delivery', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_auto_critical_css', $options['enable_auto_critical_css'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Generate critical CSS automatically', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Generate styles for the first screen when no custom critical CSS is set.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_css_remove_unused', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_rucss_external', $options['enable_rucss_external'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Prune Local External Stylesheets (RUCSS)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Applies the conservative RUCSS pruner to local external stylesheets and caches pruned copies under uploads/wp-fastlayer-min/rucss/ (auto-cleaned after 7 days; sheets containing @media or @-rules stay untouched).', 'fastlayer' ); ?></p>
							<p class="description" style="margin-top:6px;">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: cached file count, 2: file cap, 3: formatted total size. */
										__( 'RUCSS Cache: %1$d / %2$d pruned stylesheets (%3$s)', 'fastlayer' ),
										(int) $rucss_stats['count'],
										(int) $rucss_stats['cap'],
										size_format( (int) $rucss_stats['bytes'] )
									)
								);
								?>
								<button type="button" class="wpfl-btn wpfl-btn-secondary" style="margin-left:10px;" onclick="document.getElementById('wp-fastlayer-clear-rucss-form').submit();"><?php esc_html_e( 'Clear RUCSS Cache', 'fastlayer' ); ?></button>
							</p>
						</div>
						<div class="wpfl-field">
							<label for="critical_css_custom"><?php esc_html_e( 'Custom Critical CSS', 'fastlayer' ); ?></label>
							<textarea id="critical_css_custom" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[critical_css_custom]" rows="8"><?php echo esc_textarea( $options['critical_css_custom'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Paste your critical CSS here. You can also generate a homepage sample to get started.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<button type="button" class="wpfl-btn wpfl-btn-secondary" onclick="document.getElementById('wp-fastlayer-generate-critical-css-form').submit();"><?php echo esc_html__( 'Generate Critical CSS Sample', 'fastlayer' ); ?></button>
						</div>
					</div>

				<form id="wp-fastlayer-generate-critical-css-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_generate_critical_css">
					<?php wp_nonce_field( 'fastlayer_generate_critical_css_nonce' ); ?>
				</form>
				<form id="wp-fastlayer-clear-rucss-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_clear_rucss_cache">
					<?php wp_nonce_field( 'fastlayer_clear_rucss_cache_nonce' ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public function render_fonts_page() {
		$options            = get_option( $this->option_name, array() );
		$preload_fonts_list = isset( $options['preload_fonts_list'] ) ? (string) $options['preload_fonts_list'] : '';
		$local_fonts_stats  = Optimizer::get_local_fonts_stats();
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Fonts & Typography', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Eliminate render-blocking webfont delays, preconnect Google Fonts, and enforce font-display: swap for Elementor & custom fonts.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['fonts_synced'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$synced_count = absint( wp_unslash( $_GET['fonts_synced'] ) );
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
						sprintf(
							/* translators: %d: number of Google Fonts stylesheets downloaded. */
							__( 'Downloaded %d pending Google Fonts stylesheet(s) locally.', 'fastlayer' ),
							$synced_count
						)
					) . '</p></div>';
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['fonts_cleared'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$fonts_deleted = absint( wp_unslash( $_GET['fonts_cleared'] ) );
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
						sprintf(
							/* translators: %d: number of local font cache files removed. */
							__( 'Removed %d cached local font file(s).', 'fastlayer' ),
							$fonts_deleted
						)
					) . '</p></div>';
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['fonts_scanned'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$scanned_count = absint( wp_unslash( $_GET['fonts_scanned'] ) );
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$added_count = isset( $_GET['fonts_added'] ) ? absint( wp_unslash( $_GET['fonts_added'] ) ) : 0;
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
						sprintf(
							/* translators: 1: total font URLs found on homepage, 2: newly added font URLs. */
							__( 'Scanned homepage: found %1$d font file(s), added %2$d new URL(s) to Preload list.', 'fastlayer' ),
							$scanned_count,
							$added_count
						)
					) . '</p></div>';
				}
				?>

					<!-- SECTION 1: Google Fonts Turbo-Engine -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-google"></span>
							<?php esc_html_e( 'Google Fonts Turbo-Engine', 'fastlayer' ); ?>
						</h2>



						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_google_fonts_display', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_combine', $options['enable_google_fonts_combine'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Combine Multiple Google Fonts Requests', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Merges multiple non-icon Google Fonts CSS2 stylesheets on a page into a single combined request.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_google_fonts_display', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_local', $options['enable_google_fonts_local'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Self-Host Google Fonts Locally', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Downloads Google Fonts (.woff2) in the background via WP-Cron into uploads/wp-fastlayer-fonts/ and serves them from your own domain with font-display: swap (zero TTFB blocking on first hit).', 'fastlayer' ); ?></p>
							<p class="description" style="margin-top:6px;">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: CSS file count, 2: font binary count, 3: formatted size, 4: pending queue count. */
										__( 'Local Fonts Cache: %1$d stylesheet(s), %2$d font file(s) (%3$s) | Pending Queue: %4$d', 'fastlayer' ),
										(int) $local_fonts_stats['stylesheets'],
										(int) $local_fonts_stats['font_files'],
										size_format( (int) $local_fonts_stats['bytes'] ),
										(int) $local_fonts_stats['pending']
									)
								);
								?>
								<button type="button" class="wpfl-btn wpfl-btn-secondary" style="margin-left:10px;" onclick="document.getElementById('wp-fastlayer-sync-fonts-form').submit();"><?php esc_html_e( 'Sync Pending Fonts Now', 'fastlayer' ); ?></button>
								<button type="button" class="wpfl-btn wpfl-btn-ghost" style="margin-left:6px;" onclick="document.getElementById('wp-fastlayer-clear-fonts-form').submit();"><?php esc_html_e( 'Clear Local Fonts', 'fastlayer' ); ?></button>
							</p>
						</div>

						<div class="wpfl-field">
							<label for="dns_prefetch_list"><?php esc_html_e( 'DNS Prefetch Domains (One domain per line)', 'fastlayer' ); ?></label>
							<textarea id="dns_prefetch_list" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[dns_prefetch_list]" rows="3" class="large-text code" placeholder="//cdn.example.com&#10;//www.googletagmanager.com"><?php echo esc_textarea( $options['dns_prefetch_list'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Pre-resolve third-party domains early with <link rel="dns-prefetch"> hints in <head>.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- SECTION 2: Elementor & Custom Webfonts Optimizer -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-art"></span>
							<?php esc_html_e( 'Elementor & Custom Webfonts Optimizer', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_elementor_icon_font_swap', $options['enable_elementor_icon_font_swap'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enforce font-display: swap on Elementor & Font Awesome Icons', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Injects swap mode directly into Font Awesome Solid (fa-solid-900.woff2), Brands (fa-brands-400.woff2), and eicons to eliminate Lighthouse "Ensure text remains visible during webfont load" warnings.', 'fastlayer' ); ?></p>
						</div>


						<div class="wpfl-notice-box wpfl-notice-info" style="margin-top: 15px;">
							<span class="dashicons dashicons-info"></span>
							<div>
								<strong><?php esc_html_e( 'Pro Tip for Elementor Sites:', 'fastlayer' ); ?></strong>
								<span><?php esc_html_e( 'In your WordPress Admin, go to Elementor ➔ Settings ➔ Features and set "Inline Font Icons" to Active. This renders icons as lightweight inline SVGs with zero .woff2 font downloads!', 'fastlayer' ); ?></span>
							</div>
						</div>
					</div>

					<!-- SECTION 3: Critical Webfonts Preload Hub -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Preload fonts', 'fastlayer' ); ?>
						</h2>


						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_preload_fonts', $options ); ?>>
							<label for="wpfl-preload-fonts-list"><?php esc_html_e( 'Font URLs to Preload (One URL per line):', 'fastlayer' ); ?></label>
							<textarea id="wpfl-preload-fonts-list" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[preload_fonts_list]" rows="5" class="large-text code" style="min-height: 120px; font-family: monospace; font-size: 13px;" placeholder="/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-solid-900.woff2&#10;/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-brands-400.woff2"><?php echo esc_textarea( $preload_fonts_list ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter root-relative paths (e.g. /wp-content/...) or full URLs to your .woff2 or .woff files. Supported formats: .woff2 (recommended), .woff, .ttf, .otf.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-font-quick-actions">
							<span class="wpfl-font-quick-label"><strong><?php esc_html_e( '1-Click Quick Presets:', 'fastlayer' ); ?></strong></span>
							<div class="wpfl-font-quick-buttons">
								<button type="button" class="wpfl-btn wpfl-btn-secondary wpfl-btn-sm" id="wpfl-preset-elementor-fa">
									<span class="dashicons dashicons-plus-alt2"></span>
									<span><?php esc_html_e( '+ Elementor Font Awesome (Solid & Brands)', 'fastlayer' ); ?></span>
								</button>
								<button type="button" class="wpfl-btn wpfl-btn-secondary wpfl-btn-sm" id="wpfl-preset-elementor-eicons">
									<span class="dashicons dashicons-plus-alt2"></span>
									<span><?php esc_html_e( '+ Elementor Eicons', 'fastlayer' ); ?></span>
								</button>
								<button type="button" class="wpfl-btn wpfl-btn-secondary wpfl-btn-sm" id="wpfl-scan-homepage-fonts" onclick="document.getElementById('wp-fastlayer-scan-fonts-form').submit();">
									<span class="dashicons dashicons-search"></span>
									<span><?php esc_html_e( 'Scan Homepage Fonts', 'fastlayer' ); ?></span>
								</button>
								<button type="button" class="wpfl-btn wpfl-btn-ghost wpfl-btn-sm" id="wpfl-clear-preload-fonts">
									<span class="dashicons dashicons-trash"></span>
									<span><?php esc_html_e( 'Clear List', 'fastlayer' ); ?></span>
								</button>
							</div>
						</div>
					</div>

					<!-- SECTION 4: Font Hygiene & Asset Cleanup -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-shield"></span>
							<?php esc_html_e( 'Font Hygiene & Unused Asset Cleanup', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_dashicons', $options['enable_disable_dashicons'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable Dashicons for Public Visitors', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Unloads WordPress admin Dashicons CSS and font files for visitors who are not logged in. Eliminates an unnecessary HTTP request and ~30KB of unneeded styles.', 'fastlayer' ); ?></p>
						</div>
					</div>

				<form id="wp-fastlayer-sync-fonts-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_sync_local_fonts">
					<?php wp_nonce_field( 'fastlayer_sync_local_fonts_nonce' ); ?>
				</form>
				<form id="wp-fastlayer-clear-fonts-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_clear_local_fonts">
					<?php wp_nonce_field( 'fastlayer_clear_local_fonts_nonce' ); ?>
				</form>
				<form id="wp-fastlayer-scan-fonts-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_scan_fonts">
					<?php wp_nonce_field( 'fastlayer_scan_fonts_nonce' ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public function render_js_page() {
		$options = get_option( $this->option_name, array() );
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'JavaScript Optimization', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Minify and defer/async JavaScript to reduce render-blocking.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'JavaScript Minification', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Minify JS by removing comments and whitespace to reduce file size and speed up page load.', 'fastlayer' ) ) ); ?></h2>
					</div>

					<div class="wpfl-section">
						<h2><?php esc_html_e( 'JavaScript File Optimization', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Control combination, defer, and exclusions for JavaScript files to avoid render-blocking and compatibility issues.', 'fastlayer' ) ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_async', $options['enable_js_async'] ?? 0, '', $this->is_js_setting_blocked( 'enable_js_async', $options ) ? 'disabled' : '' ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Load JavaScript Asynchronously', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Use async loading for eligible scripts to improve execution speed. Safe mode and exclusions are still respected.', 'fastlayer' ); ?></p>
							<?php $this->render_js_blocked_note( 'enable_js_async', $options ); ?>
							<?php if ( '1' === (string) ( $options['enable_js_safe_mode'] ?? '0' ) ) : ?>
								<?php $this->render_safe_mode_pause_note(); ?>
							<?php endif; ?>
							<p class="description" style="color: #b45309; font-weight: 500;">&#9888; <strong>Notice:</strong> Asynchronous loading runs scripts out of order as soon as they download. Core jQuery and page builders are automatically protected.</p>
							<?php $this->render_layout_caution(); ?>
						</div>
						<div class="wpfl-field" id="wpfl-safe-mode-control" tabindex="-1">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_safe_mode', $options['enable_js_safe_mode'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Safe Mode', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Safe Mode prevents all internal scripts from being delayed.', 'fastlayer' ); ?></p>
							<?php if ( '1' === (string) ( $options['enable_js_safe_mode'] ?? '0' ) ) : ?>
								<p class="description wpfl-safe-mode-note"><?php esc_html_e( 'CSS/JS Combine, Defer, Async, and Smart Delay are bypassed. Minification remains active.', 'fastlayer' ); ?></p>
							<?php endif; ?>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_js_smart_delay', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_delay_inline', $options['enable_js_delay_inline'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Delay Raw HTML Third-Party Scripts (GTM, GA4, Pixels, Chat)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Extends Smart JS Delay to raw inline and hardcoded <script> tags matching safe analytics/marketing patterns. Cookie consent scripts, JSON-LD, and document.write() scripts are strictly protected.', 'fastlayer' ); ?></p>
							<?php $this->render_layout_caution(); ?>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_js_smart_delay', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_delay_click_replay', $options['enable_js_delay_click_replay'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Replay First Non-Link Click After Delayed Scripts Load', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Captures the first click on interactive buttons/menus while delayed scripts initialize and replays it cleanly once loaded. Standard links and form submissions always execute immediately.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_js_smart_delay', $options ); ?>>
							<label for="smart_js_delay_inline_patterns"><?php esc_html_e( 'Additional Raw Script Delay Patterns', 'fastlayer' ); ?></label>
							<textarea id="smart_js_delay_inline_patterns" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_inline_patterns]" rows="3"><?php echo esc_textarea( $options['smart_js_delay_inline_patterns'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Optional additional substrings (one per line) for raw HTML <script> tags you want delayed until user interaction.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_js_smart_delay', $options ); ?>>
							<label for="smart_js_delay_timeout"><?php esc_html_e( 'Run delayed scripts after (ms)', 'fastlayer' ); ?></label>
							<input type="number" id="smart_js_delay_timeout" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_timeout]" value="<?php echo esc_attr( $options['smart_js_delay_timeout'] ?? '6000' ); ?>" min="1000" max="15000" step="100">
							<p class="description"><?php esc_html_e( 'If no interaction happens, delayed scripts are restored automatically after this timeout.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<p class="description"><?php esc_html_e( 'One-click exclusions: When using the Delay JavaScript feature, you might notice some elements in the viewport take time to appear. If needed, add keywords or URLs for plugins, themes, analytics, payment processors, or other services below to ensure they are not delayed.', 'fastlayer' ); ?></p>
						</div>
					</div>

			</div>
		</div>
		<?php
	}

	public function render_media_page() {
		$options           = get_option( $this->option_name, array() );
		$bulk_webp_enabled = $this->is_bulk_webp_generation_enabled( $options );
		$webp_bulk         = isset( $_GET['webp_bulk'] ) ? sanitize_text_field( wp_unslash( $_GET['webp_bulk'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$webp_count        = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$webp_summary      = Webp::get_instance()->get_conversion_summary();
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Media Optimization', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Configure WebP conversion and lazy-loading for images and media.', 'fastlayer' ); ?></p>
			</div>

			<?php $webp_support = Webp::get_instance()->get_webp_support_details(); ?>
			<?php if ( 'no' === $webp_support['supported'] ) : ?>
				<div class="notice notice-error wpfastlayer-notice is-dismissible">
					<p><?php echo esc_html__( 'WebP conversion is currently unavailable on this server. Please enable GD with WebP support or install/configure Imagick with WebP support.', 'fastlayer' ); ?></p>
					<p>
						<?php echo esc_html__( 'Detected support details:', 'fastlayer' ); ?>
						<br>
						<?php
						echo esc_html(
							sprintf(
							/* translators: 1: GD library status, 2: GD WebP support status, 3: Imagick installed status, 4: Imagick WebP support status. */
								__( 'GD installed: %1$s, GD WebP support: %2$s, Imagick installed: %3$s, Imagick WebP support: %4$s.', 'fastlayer' ),
								$webp_support['gd_installed'],
								$webp_support['gd_webp'],
								$webp_support['imagick_installed'],
								$webp_support['imagick_webp']
							)
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( 'success' === $webp_bulk ) : ?>
				<div class="notice notice-success wpfastlayer-notice is-dismissible">
					<p><?php echo esc_html__( 'WebP generation completed successfully.', 'fastlayer' ); ?>
					<?php
					echo esc_html(
						sprintf(
						/* translators: %d: number of images processed. */
							__( '%d image(s) processed.', 'fastlayer' ),
							$webp_count
						)
					);
					?>
					</p>
				</div>
			<?php elseif ( 'unsupported' === $webp_bulk ) : ?>
				<div class="notice notice-error wpfastlayer-notice is-dismissible">
					<?php $webp_details = Webp::get_instance()->get_webp_support_details(); ?>
					<p><?php echo esc_html__( 'WebP conversion is not supported on this server. Please enable GD WebP or Imagick.', 'fastlayer' ); ?></p>
					<p>
						<?php echo esc_html__( 'Server WebP support details:', 'fastlayer' ); ?>
						<br>
						<?php
						echo esc_html(
							sprintf(
							/* translators: 1: GD library status, 2: GD WebP support status, 3: Imagick installed status, 4: Imagick WebP support status. */
								__( 'GD installed: %1$s, GD WebP support: %2$s, Imagick installed: %3$s, Imagick WebP support: %4$s.', 'fastlayer' ),
								$webp_details['gd_installed'],
								$webp_details['gd_webp'],
								$webp_details['imagick_installed'],
								$webp_details['imagick_webp']
							)
						);
						?>
					</p>
				</div>
			<?php elseif ( 'error' === $webp_bulk ) : ?>
				<div class="notice notice-warning wpfastlayer-notice is-dismissible">
					<p><?php echo esc_html__( 'No WebP images were generated. Verify that JPEG/PNG attachments exist and that the server supports WebP.', 'fastlayer' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="wpfl-tab-content">
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Image Optimization', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_image_delivery', $options['enable_image_delivery'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Improve Image Delivery', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Serve optimized responsive image sizes and WebP variants based on frontend display dimensions.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label for="webp_quality"><?php esc_html_e( 'WebP Quality', 'fastlayer' ); ?></label>
							<input type="number" id="webp_quality" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[webp_quality]" value="<?php echo esc_attr( $options['webp_quality'] ?? 80 ); ?>" min="50" max="100">
							<p class="description"><?php esc_html_e( 'Choose the WebP quality level for new image conversions. Higher values preserve more detail.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lqip_placeholders', $options['enable_lqip_placeholders'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Generate LQIP Placeholders', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Create tiny blurred WebP placeholders for local images during upload and bulk conversion.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lqip_placeholders', $options ); ?>>
							<label for="lqip_width"><?php esc_html_e( 'LQIP Width', 'fastlayer' ); ?></label>
							<input type="number" id="lqip_width" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_width]" value="<?php echo esc_attr( $options['lqip_width'] ?? 40 ); ?>" min="20" max="80">
							<p class="description"><?php esc_html_e( 'Set the placeholder width in pixels for low-resolution blurred previews.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lqip_placeholders', $options ); ?>>
							<label for="lqip_quality"><?php esc_html_e( 'LQIP Quality', 'fastlayer' ); ?></label>
							<input type="number" id="lqip_quality" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_quality]" value="<?php echo esc_attr( $options['lqip_quality'] ?? 25 ); ?>" min="1" max="50">
							<p class="description"><?php esc_html_e( 'Lower values reduce placeholder file size while preserving basic blur shapes.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lqip_placeholders', $options ); ?>>
							<label for="lqip_blur_intensity"><?php esc_html_e( 'Placeholder Blur Strength', 'fastlayer' ); ?></label>
							<input type="number" id="lqip_blur_intensity" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_blur_intensity]" value="<?php echo esc_attr( $options['lqip_blur_intensity'] ?? 20 ); ?>" min="0" max="50">
							<p class="description"><?php esc_html_e( 'Control the blur effect applied to the low-quality placeholder background.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lqip_placeholders', $options ); ?>>
							<label for="lqip_fade_duration"><?php esc_html_e( 'Placeholder Fade Duration (ms)', 'fastlayer' ); ?></label>
							<input type="number" id="lqip_fade_duration" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_fade_duration]" value="<?php echo esc_attr( $options['lqip_fade_duration'] ?? 250 ); ?>" min="0" max="1000">
							<p class="description"><?php esc_html_e( 'Define the transition duration used for image loading placeholders.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_smart_lcp_optimization', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lcp_hero_background', $options['enable_lcp_hero_background'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Hero Background LCP Support', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Allow hero and Elementor background-image sections near the top to be considered for single-image LCP preload.', 'fastlayer' ); ?></p>
						</div>
						<?php $lcp_report = get_transient( 'fastlayer_lcp_last_report' ); ?>
						<?php if ( is_array( $lcp_report ) && ! empty( $lcp_report ) ) : ?>
							<div class="wpfl-field">
								<strong><?php echo esc_html__( 'Smart LCP Last Detection Report', 'fastlayer' ); ?></strong>
								<table class="form-table" role="presentation">
									<tbody>
										<tr>
											<th><?php echo esc_html__( 'Detected LCP Asset', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( (string) ( $lcp_report['detected_lcp_asset'] ?? '' ) ); ?></code></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Preload URL', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( (string) ( $lcp_report['preload_url'] ?? '' ) ); ?></code></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Preload Applied', 'fastlayer' ); ?></th>
											<td><?php echo esc_html( ! empty( $lcp_report['preload_applied'] ) ? 'yes' : 'no' ); ?></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Eager Loading Applied', 'fastlayer' ); ?></th>
											<td><?php echo esc_html( ! empty( $lcp_report['eager_loading_applied'] ) ? 'yes' : 'no' ); ?></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Background Detected', 'fastlayer' ); ?></th>
											<td><?php echo esc_html( ! empty( $lcp_report['background_detection'] ) ? 'yes' : 'no' ); ?></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Final ImageKit URL', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( (string) ( $lcp_report['final_imagekit_url'] ?? '' ) ); ?></code></td>
										</tr>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>

				<div class="wpfl-section">
					<h2><?php esc_html_e( 'Bulk WebP Generation', 'fastlayer' ); ?></h2>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_bulk_webp_generation', $bulk_webp_enabled ? 1 : 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Bulk WebP Generation', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Disable bulk WebP generation if your hosting environment, storage limits, or third-party image/CDN setup already handles optimization.', 'fastlayer' ); ?></p>
					</div>

					<?php if ( ! $bulk_webp_enabled ) : ?>
						<div class="notice notice-warning wpfastlayer-notice is-dismissible">
							<p><?php echo esc_html__( 'Bulk WebP generation is currently disabled. Existing generated WebP files will continue working normally.', 'fastlayer' ); ?></p>
						</div>
					<?php else : ?>
					<div class="wpfl-field">
						<div class="wpfl-webp-summary-box" id="wpfl-webp-summary-box" data-total="<?php echo esc_attr( $webp_summary['total'] ); ?>" data-converted="<?php echo esc_attr( $webp_summary['converted'] ); ?>" data-remaining="<?php echo esc_attr( $webp_summary['remaining'] ); ?>" data-percentage="<?php echo esc_attr( $webp_summary['percentage'] ); ?>" data-last-run-at="<?php echo esc_attr( $webp_summary['last_run_at'] ); ?>" data-last-run-duration="<?php echo esc_attr( $webp_summary['last_run_duration'] ); ?>" data-last-run-status="<?php echo esc_attr( $webp_summary['last_run_status'] ); ?>">
							<div class="wpfl-webp-summary-header">
								<div>
									<strong class="wpfl-webp-summary-title"><?php echo esc_html__( 'Current conversion summary', 'fastlayer' ); ?></strong>
									<p class="wpfl-webp-summary-description" id="wpfl-webp-summary-description"><?php echo esc_html( $webp_summary['resume_message'] ); ?></p>
								</div>
								<span class="wpfl-webp-summary-refresh" id="wpfl-webp-summary-refresh"><?php echo esc_html__( 'Loading conversion summary...', 'fastlayer' ); ?></span>
							</div>
							<div class="wpfl-webp-summary-grid">
								<span class="wpfl-webp-summary-card"><small><?php echo esc_html__( 'Eligible images', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-total"><?php echo esc_html( $webp_summary['total'] ); ?></strong></span>
								<span class="wpfl-webp-summary-card"><small><?php echo esc_html__( 'Already converted', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-converted"><?php echo esc_html( $webp_summary['converted'] ); ?></strong></span>
								<span class="wpfl-webp-summary-card"><small><?php echo esc_html__( 'Still pending', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-remaining"><?php echo esc_html( $webp_summary['remaining'] ); ?></strong></span>
								<span class="wpfl-webp-summary-card"><small><?php echo esc_html__( 'Coverage', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-percentage"><?php echo esc_html( $webp_summary['percentage'] ); ?>%</strong></span>
							</div>
							<div class="wpfl-webp-summary-meta">
								<span class="wpfl-webp-summary-meta-item"><small><?php echo esc_html__( 'Last run', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-last-run"><?php echo esc_html( $webp_summary['last_run_at'] ); ?></strong></span>
								<span class="wpfl-webp-summary-meta-item"><small><?php echo esc_html__( 'Last duration', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-last-duration"><?php echo esc_html( $webp_summary['last_run_duration'] ); ?></strong></span>
								<span class="wpfl-webp-summary-meta-item"><small><?php echo esc_html__( 'Last status', 'fastlayer' ); ?></small><strong id="wpfl-webp-summary-last-status"><?php echo esc_html( $webp_summary['last_run_status'] ); ?></strong></span>
							</div>
						</div>
					</div>
					<div class="wpfl-field">
						<div class="wpfl-webp-action-row">
							<button type="button" id="wp-fastlayer-bulk-webp-start" class="wpfl-btn wpfl-btn-secondary" data-batch-size="20"<?php echo 'yes' !== $webp_support['supported'] ? ' disabled="disabled"' : ''; ?>>Generate WebP for Existing Images</button>
							<button type="button" id="wp-fastlayer-bulk-webp-pause" class="wpfl-btn wpfl-btn-ghost" style="display:none;"><?php echo esc_html__( 'Pause Conversion', 'fastlayer' ); ?></button>
							<button type="button" id="wp-fastlayer-bulk-webp-cancel" class="wpfl-btn wpfl-btn-ghost" style="display:none;"><?php echo esc_html__( 'Cancel Conversion', 'fastlayer' ); ?></button>
						</div>
						<p class="description">
							<?php if ( 'yes' === $webp_support['supported'] ) : ?>
								<?php echo esc_html__( 'This will convert existing JPEG and PNG attachments to WebP in batches. The process can resume safely if interrupted.', 'fastlayer' ); ?>
							<?php else : ?>
								<?php echo esc_html__( 'WebP conversion is unavailable because the server does not currently support GD WebP or Imagick WebP. Enable one of those extensions to use bulk generation.', 'fastlayer' ); ?>
							<?php endif; ?>
						</p>
					</div>
					<div class="wpfl-field" id="wpfl-webp-bulk-progress" style="display:none;">
						<div class="wpfl-webp-progress-shell">
							<div class="wpfl-webp-progress-header">
								<div class="wpfl-webp-progress-title-group">
									<span class="wpfl-webp-status-badge wpfl-webp-status-idle" id="wpfl-webp-status-badge"><?php echo esc_html__( 'Ready', 'fastlayer' ); ?></span>
									<strong class="wpfl-webp-progress-title"><?php echo esc_html__( 'WebP conversion progress', 'fastlayer' ); ?></strong>
								</div>
								<div class="wpfl-webp-progress-meta">
									<span class="wpfl-webp-progress-percentage" id="wpfl-webp-progress-percentage"><?php esc_html_e( '0%', 'fastlayer' ); ?></span>
									<span class="wpfl-webp-spinner" id="wpfl-webp-spinner" aria-hidden="true"></span>
								</div>
							</div>
							<div class="wpfl-webp-bulk-notice" id="wpfl-webp-bulk-notice" style="display:none;"></div>
							<div class="wpfl-progress-bar-wrapper">
								<div id="wpfl-webp-bulk-bar" class="wpfl-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="0% complete"></div>
							</div>
							<div class="wpfl-webp-progress-details">
								<span class="wpfl-webp-progress-count" id="wpfl-webp-progress-count"><?php echo esc_html__( '0 / 0 converted', 'fastlayer' ); ?></span>
							</div>
							<div class="wpfl-webp-bulk-status-line">
								<span class="wpfl-webp-bulk-message" id="wpfl-webp-bulk-message"><?php echo esc_html__( 'Waiting to start WebP conversion.', 'fastlayer' ); ?></span>
								<span class="wpfl-webp-bulk-summary" id="wpfl-webp-bulk-summary"><?php echo esc_html__( '0 converted, 0 failed, 0 remaining.', 'fastlayer' ); ?></span>
							</div>
							<div class="wpfl-webp-batch-progress-line">
								<span class="wpfl-webp-batch-progress" id="wpfl-webp-batch-progress"><?php echo esc_html__( 'Batch progress will appear here when conversion starts.', 'fastlayer' ); ?></span>
								<span class="wpfl-webp-eta" id="wpfl-webp-eta"><?php echo esc_html__( 'ETA unavailable until conversion starts.', 'fastlayer' ); ?></span>
								<button type="button" class="wpfl-btn wpfl-btn-link" id="wpfl-webp-toggle-logs"><?php echo esc_html__( 'View Detailed Logs', 'fastlayer' ); ?></button>
							</div>
							<div class="wpfl-webp-bulk-log" id="wpfl-webp-bulk-log" style="display:none;"></div>
							<div class="wpfl-webp-bulk-stats">
								<span class="wpfl-webp-stat-card" data-type="total"><small><?php echo esc_html__( 'Total images', 'fastlayer' ); ?></small><strong id="wpfl-webp-total">0</strong></span>
								<span class="wpfl-webp-stat-card" data-type="converted"><small><?php echo esc_html__( 'Converted', 'fastlayer' ); ?></small><strong id="wpfl-webp-converted">0</strong></span>
								<span class="wpfl-webp-stat-card" data-type="remaining"><small><?php echo esc_html__( 'Remaining', 'fastlayer' ); ?></small><strong id="wpfl-webp-remaining">0</strong></span>
								<span class="wpfl-webp-stat-card" data-type="processed"><small><?php echo esc_html__( 'Processed', 'fastlayer' ); ?></small><strong id="wpfl-webp-processed">0</strong></span>
								<span class="wpfl-webp-stat-card" data-type="batch"><small><?php echo esc_html__( 'Current batch', 'fastlayer' ); ?></small><strong id="wpfl-webp-current-batch">0</strong></span>
								<span class="wpfl-webp-stat-card" data-type="failed"><small><?php echo esc_html__( 'Failed', 'fastlayer' ); ?></small><strong id="wpfl-webp-failed">0</strong></span>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<div class="wpfl-section">
					<h2><?php esc_html_e( 'Lazy Load Images', 'fastlayer' ); ?></h2>
					<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lazyload', $options ); ?>>
						<label for="lazyload_mode"><?php esc_html_e( 'Image Lazy Load Mode', 'fastlayer' ); ?></label>
						<select id="lazyload_mode" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_mode]">
							<option value="native" <?php selected( $options['lazyload_mode'] ?? 'native', 'native' ); ?>><?php esc_html_e( 'Native Browser Lazy Load (Recommended — Best LCP & SEO)', 'fastlayer' ); ?></option>
							<option value="js" <?php selected( $options['lazyload_mode'] ?? 'native', 'js' ); ?>><?php esc_html_e( 'JavaScript IntersectionObserver (Legacy data-src / data-srcset)', 'fastlayer' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Native mode keeps real image src attributes intact for crawlers and no-JS browsers while deferring below-the-fold images.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lazyload', $options ); ?>>
						<label for="lazyload_skip_first"><?php esc_html_e( 'Skip First Above-the-Fold Images', 'fastlayer' ); ?></label>
						<input type="number" id="lazyload_skip_first" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_skip_first]" value="<?php echo esc_attr( $options['lazyload_skip_first'] ?? 2 ); ?>" min="0" max="10">
						<p class="description"><?php esc_html_e( 'Keep the first N eligible images eager so above-the-fold hero visuals paint immediately without harming LCP.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lazyload', $options ); ?>>
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_lazyload_bg_images', $options['enable_lazyload_bg_images'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Lazy Load CSS Background Images', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Defers off-screen inline background-image styles until scrolled into view while keeping LCP hero backgrounds eager.', 'fastlayer' ); ?></p>
					</div>
				</div>

				<div class="wpfl-section">
					<h2><?php esc_html_e( 'Lazy Load Iframes & Videos', 'fastlayer' ); ?></h2>
				</div>


			</div>
		</div>
		<?php
	}

	public function render_cdn_page() {
		$options            = get_option( $this->option_name, array() );
		$imagekit_endpoint  = isset( $options['imagekit_endpoint'] ) ? trim( (string) $options['imagekit_endpoint'] ) : '';
		$imagekit_enabled   = ! empty( $options['enable_imagekit_cdn'] );
		$max_oversize_ratio = isset( $options['imagekit_max_oversize_ratio'] ) ? (float) $options['imagekit_max_oversize_ratio'] : 1.5;
		$image_debug_report = get_transient( 'fastlayer_image_debug_report_payload' );
		$imagekit_mode      = $this->get_imagekit_origin_path_mode( $options );
		$preview_original   = $this->get_imagekit_preview_original_url();
		$preview_rewritten  = $this->build_imagekit_rewritten_url( $imagekit_endpoint, $preview_original, $options );
		$preview_rewritten  = $this->append_imagekit_transform( $preview_rewritten, 400, $options );
		$imagekit_debug     = $this->get_imagekit_debug_data( $preview_rewritten );
		$imagekit_valid     = '' !== $imagekit_endpoint && $this->is_valid_imagekit_endpoint( $imagekit_endpoint );
		$status_label       = __( 'Not Configured', 'fastlayer' );
		$status_class       = 'wpfl-imagekit-status-not-configured';

		if ( '' !== $imagekit_endpoint && ! $imagekit_valid ) {
			$status_label = __( 'Invalid Endpoint', 'fastlayer' );
			$status_class = 'wpfl-imagekit-status-invalid';
		} elseif ( $imagekit_valid ) {
			$status_label = __( 'Connected', 'fastlayer' );
			$status_class = 'wpfl-imagekit-status-connected';
		}

		$test_url                  = wp_nonce_url(
			admin_url( 'admin-post.php?action=fastlayer_test_imagekit' ),
			'fastlayer_test_imagekit_nonce'
		);
		$generate_debug_report_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=fastlayer_generate_image_debug_report' ),
			'fastlayer_generate_image_debug_report_nonce'
		);
		$download_debug_report_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=fastlayer_download_image_debug_report' ),
			'fastlayer_download_image_debug_report_nonce'
		);
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'CDN & Media Delivery', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Accelerate global asset delivery and real-time image optimization with CDN and ImageKit.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">

					<!-- SECTION 1: Standard Static Asset CDN -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-cloud"></span>
							<?php echo esc_html__( 'Global CDN Integration (Static Assets)', 'fastlayer' ); ?>
						</h2>


						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_cdn', $options ); ?>>
							<label for="cdn_cname"><?php echo esc_html__( 'CDN Hostname / CNAME', 'fastlayer' ); ?></label>
							<input type="text" id="cdn_cname" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[cdn_cname]" value="<?php echo esc_attr( $options['cdn_cname'] ?? '' ); ?>" placeholder="https://cdn.yourdomain.com">
							<p class="description"><?php echo esc_html__( 'Enter your CDN domain, for example https://cdn.example.com. FastLayer rewrites supported internal asset URLs automatically.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- SECTION 2: ImageKit CDN & Real-time Optimization -->
					<div class="wpfl-section">
						<div class="wpfl-section-header-flex">
							<h2>
								<span class="dashicons dashicons-format-image"></span>
								<?php echo esc_html__( 'ImageKit CDN (Images & Next-Gen Media)', 'fastlayer' ); ?>
							</h2>
							<span class="wpfl-imagekit-status-badge <?php echo esc_attr( $status_class ); ?>">
								<?php echo esc_html( $status_label ); ?>
							</span>
						</div>

						<?php if ( $imagekit_enabled ) : ?>
							<div class="wpfl-status-pills-bar">
								<span class="wpfl-optimization-status-badge wpfl-optimization-status-cdn-active">
									<span class="dashicons dashicons-yes-alt"></span>
									<?php echo esc_html__( 'CDN Delivery: Active', 'fastlayer' ); ?>
								</span>
								<span class="wpfl-optimization-status-badge wpfl-optimization-status-local-paused">
									<span class="dashicons dashicons-shield"></span>
									<?php echo esc_html__( 'Local Optimization: Compatible', 'fastlayer' ); ?>
								</span>
								<span class="wpfl-optimization-status-badge wpfl-optimization-status-webp-bypassed">
									<span class="dashicons dashicons-images-alt2"></span>
									<?php echo esc_html__( 'Auto WebP/AVIF: Enabled', 'fastlayer' ); ?>
								</span>
							</div>
						<?php endif; ?>

						<!-- Quick Setup Helper Banner -->
						<div class="wpfl-cdn-setup-guide">
							<div class="wpfl-cdn-guide-step">
								<div class="wpfl-cdn-step-top">
									<div class="wpfl-cdn-step-badge">1</div>
									<div class="wpfl-cdn-step-body">
										<h3><?php echo esc_html__( 'Get ImageKit Account', 'fastlayer' ); ?></h3>
										<p><?php echo esc_html__( 'Sign up for a free ImageKit account (includes 20GB free monthly bandwidth).', 'fastlayer' ); ?></p>
									</div>
								</div>
								<div class="wpfl-cdn-step-action">
									<a class="wpfl-btn wpfl-btn-secondary wpfl-btn-guide" href="https://imagekit.io/" target="_blank" rel="noopener noreferrer">
										<span><?php echo esc_html__( 'Create Free Account', 'fastlayer' ); ?></span>
										<span class="dashicons dashicons-external" aria-hidden="true"></span>
									</a>
								</div>
							</div>

							<div class="wpfl-cdn-guide-step">
								<div class="wpfl-cdn-step-top">
									<div class="wpfl-cdn-step-badge">2</div>
									<div class="wpfl-cdn-step-body">
										<h3><?php echo esc_html__( 'Copy URL Endpoint', 'fastlayer' ); ?></h3>
										<p><?php echo esc_html__( 'Copy your unique endpoint from ImageKit Dashboard -> URL Endpoint.', 'fastlayer' ); ?></p>
										<div class="wpfl-cdn-step-code-preview">
											<code>https://ik.imagekit.io/demo</code>
										</div>
									</div>
								</div>
								<div class="wpfl-cdn-step-action">
									<button type="button" class="wpfl-btn wpfl-btn-ghost wpfl-btn-guide wpfl-copy-example-btn" data-copy-text="https://ik.imagekit.io/demo">
										<span class="dashicons dashicons-admin-page"></span>
										<span><?php echo esc_html__( 'Copy Example', 'fastlayer' ); ?></span>
									</button>
								</div>
							</div>

							<div class="wpfl-cdn-guide-step">
								<div class="wpfl-cdn-step-top">
									<div class="wpfl-cdn-step-badge">3</div>
									<div class="wpfl-cdn-step-body">
										<h3><?php echo esc_html__( 'Test Connection', 'fastlayer' ); ?></h3>
										<p><?php echo esc_html__( 'Enter endpoint below, save settings, and test connectivity.', 'fastlayer' ); ?></p>
									</div>
								</div>
								<div class="wpfl-cdn-step-action">
									<a class="wpfl-btn wpfl-btn-primary wpfl-btn-guide" href="<?php echo esc_url( $test_url ); ?>">
										<span class="dashicons dashicons-update"></span>
										<span><?php echo esc_html__( 'Test CDN URL', 'fastlayer' ); ?></span>
									</a>
								</div>
							</div>
						</div>

						<!-- Core Settings Fields -->

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label for="imagekit_endpoint"><?php echo esc_html__( 'ImageKit URL Endpoint', 'fastlayer' ); ?></label>
							<input type="text" id="imagekit_endpoint" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_endpoint]" value="<?php echo esc_attr( $options['imagekit_endpoint'] ?? '' ); ?>" placeholder="https://ik.imagekit.io/your_endpoint" class="wpfl-imagekit-endpoint-input">
							<p class="description"><?php echo esc_html__( 'Found in your ImageKit Dashboard under "URL Endpoints" (e.g. https://ik.imagekit.io/your_name).', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label for="imagekit_origin_path_mode"><?php echo esc_html__( 'ImageKit Origin Path Mode', 'fastlayer' ); ?></label>
							<select id="imagekit_origin_path_mode" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_origin_path_mode]" class="wpfl-imagekit-origin-mode-select">
								<option value="full_uploads_path" <?php selected( $imagekit_mode, 'full_uploads_path' ); ?>><?php echo esc_html__( 'Full Uploads Path (/wp-content/uploads/...) - Recommended', 'fastlayer' ); ?></option>
								<option value="uploads_relative_path" <?php selected( $imagekit_mode, 'uploads_relative_path' ); ?>><?php echo esc_html__( 'Uploads Relative Path (/YYYY/MM/file.jpg)', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php echo esc_html__( 'Standard WordPress origins should use "Full Uploads Path". Use "Uploads Relative Path" only if your ImageKit origin mapping already points directly to /wp-content/uploads.', 'fastlayer' ); ?></p>
						</div>

						<!-- Live URL Preview Box -->
						<div class="wpfl-preview-container" id="wpfl-imagekit-preview" data-original-url="<?php echo esc_attr( $preview_original ); ?>" data-endpoint="<?php echo esc_attr( $imagekit_endpoint ); ?>" data-mode="<?php echo esc_attr( $imagekit_mode ); ?>">
							<div class="wpfl-preview-header">
								<span class="dashicons dashicons-visibility"></span>
								<h4><?php echo esc_html__( 'Live URL Transformation Preview', 'fastlayer' ); ?></h4>
								<span class="wpfl-preview-live-tag"><?php echo esc_html__( 'Real-time', 'fastlayer' ); ?></span>
							</div>
							<div class="wpfl-preview-box">
								<div class="wpfl-preview-item">
									<div class="wpfl-preview-badge wpfl-badge-orig"><?php echo esc_html__( 'Original URL', 'fastlayer' ); ?></div>
									<code id="wpfl-imagekit-preview-original" class="wpfl-preview-code-block"><?php echo esc_html( $preview_original ); ?></code>
								</div>
								<div class="wpfl-preview-divider">
									<span class="dashicons dashicons-arrow-down-alt2"></span>
								</div>
								<div class="wpfl-preview-item">
									<div class="wpfl-preview-badge wpfl-badge-cdn"><?php echo esc_html__( 'Rewritten ImageKit CDN URL', 'fastlayer' ); ?></div>
									<code id="wpfl-imagekit-preview-rewritten" class="wpfl-preview-code-block wpfl-code-highlight"><?php echo esc_html( $preview_rewritten ); ?></code>
								</div>
							</div>
						</div>

						<?php if ( $imagekit_enabled && '' === $imagekit_endpoint ) : ?>
							<div class="wpfl-imagekit-inline-warning">
								<span class="dashicons dashicons-warning"></span>
								<span><?php echo esc_html__( 'ImageKit is enabled, but the URL Endpoint is missing. Images cannot be rewritten until you provide your endpoint.', 'fastlayer' ); ?></span>
							</div>
						<?php endif; ?>
					</div>

					<!-- SECTION 3: Smart Image Transformations -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-admin-generic"></span>
							<?php echo esc_html__( 'Image Optimization & Transformations', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_auto_quality', $options['imagekit_auto_quality'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Auto Quality Compression (q-auto)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Automatically optimizes image compression for minimal byte size while preserving visual quality.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_auto_format', $options['imagekit_auto_format'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Auto Format Delivery (WebP / AVIF)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Delivers next-gen WebP or AVIF formats automatically based on client browser support.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label for="imagekit_auto_format_mode"><?php echo esc_html__( 'Auto Format Mode', 'fastlayer' ); ?></label>
							<select id="imagekit_auto_format_mode" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_auto_format_mode]" class="wpfl-imagekit-origin-mode-select">
								<option value="f-auto" <?php selected( $options['imagekit_auto_format_mode'] ?? 'f-auto', 'f-auto' ); ?>><?php echo esc_html__( 'Standard Auto Format (f-auto)', 'fastlayer' ); ?></option>
								<option value="fm-auto" <?php selected( $options['imagekit_auto_format_mode'] ?? 'f-auto', 'fm-auto' ); ?>><?php echo esc_html__( 'Modern Format Negotiation (fm-auto) - Recommended', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php echo esc_html__( 'fm-auto provides advanced format negotiation with AVIF priority when supported by the visiting browser.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label for="imagekit_max_oversize_ratio"><?php echo esc_html__( 'Max Oversize Ratio', 'fastlayer' ); ?></label>
							<input type="number" id="imagekit_max_oversize_ratio" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_max_oversize_ratio]" value="<?php echo esc_attr( $max_oversize_ratio ); ?>" min="1" max="3" step="0.1" style="max-width: 140px;">
							<p class="description"><?php echo esc_html__( 'Capped transform width multiple compared to rendered display width. Prevents loading needlessly large images. Recommended: 1.5', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- SECTION 4: Diagnostics & Developer Tools -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-admin-tools"></span>
							<?php echo esc_html__( 'Diagnostics & Developer Tools', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_imagekit_cdn', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_runtime_correction', $options['imagekit_runtime_correction'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Runtime Width Correction (WP_DEBUG)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'When WP_DEBUG is enabled, dynamically adjusts oversized ImageKit URLs before loading based on container dimensions.', 'fastlayer' ); ?></p>
						</div>


						<div class="wpfl-diagnostic-links-card">
							<div class="wpfl-diag-header">
								<h3><?php echo esc_html__( 'External Tools & Quick Actions', 'fastlayer' ); ?></h3>
							</div>
							<div class="wpfl-diag-buttons">
								<a class="wpfl-btn wpfl-btn-secondary" href="https://imagekit.io/dashboard" target="_blank" rel="noopener noreferrer">
									<span class="dashicons dashicons-external"></span>
									<span><?php echo esc_html__( 'ImageKit Dashboard', 'fastlayer' ); ?></span>
								</a>
								<a class="wpfl-btn wpfl-btn-secondary" href="https://imagekit.io/docs" target="_blank" rel="noopener noreferrer">
									<span class="dashicons dashicons-book"></span>
									<span><?php echo esc_html__( 'Documentation', 'fastlayer' ); ?></span>
								</a>
								<a class="wpfl-btn wpfl-btn-primary" href="<?php echo esc_url( $test_url ); ?>">
									<span class="dashicons dashicons-update"></span>
									<span><?php echo esc_html__( 'Test CDN Connectivity', 'fastlayer' ); ?></span>
								</a>
								<?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>
									<a class="wpfl-btn wpfl-btn-secondary" href="<?php echo esc_url( $generate_debug_report_url ); ?>">
										<span class="dashicons dashicons-chart-pie"></span>
										<span><?php echo esc_html__( 'Generate Debug Report', 'fastlayer' ); ?></span>
									</a>
								<?php endif; ?>
							</div>
						</div>

						<?php if ( $imagekit_enabled ) : ?>
							<div class="wpfl-debug-panel">
								<h4>
									<span class="dashicons dashicons-networking"></span>
									<?php echo esc_html__( 'Live ImageKit Edge Response Details', 'fastlayer' ); ?>
								</h4>
								<table class="widefat striped">
									<tbody>
										<tr>
											<th><?php echo esc_html__( 'HTTP Status', 'fastlayer' ); ?></th>
											<td><span class="wpfl-status-tag <?php echo ( 200 === (int) $imagekit_debug['http_code'] ) ? 'wpfl-status-tag-ok' : 'wpfl-status-tag-warn'; ?>"><?php echo esc_html( $imagekit_debug['http_code'] ? $imagekit_debug['http_code'] : '—' ); ?></span></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Content-Type', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( $imagekit_debug['content_type'] ? $imagekit_debug['content_type'] : '—' ); ?></code></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Cache Status', 'fastlayer' ); ?></th>
											<td><span class="wpfl-status-tag wpfl-status-tag-ok"><?php echo esc_html( $imagekit_debug['cache_status'] ? $imagekit_debug['cache_status'] : '—' ); ?></span></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Modern Format Delivered', 'fastlayer' ); ?></th>
											<td><?php echo $imagekit_debug['modern_format_detected'] ? '<span class="wpfl-badge-green">' . esc_html__( 'Yes (Next-Gen)', 'fastlayer' ) . '</span>' : '<span class="wpfl-badge-gray">' . esc_html__( 'Standard', 'fastlayer' ) . '</span>'; ?></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Detected Format', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( $imagekit_debug['detected_format'] ? $imagekit_debug['detected_format'] : '—' ); ?></code></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Cache-Control Header', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( $imagekit_debug['cache_control'] ? $imagekit_debug['cache_control'] : '—' ); ?></code></td>
										</tr>
										<tr>
											<th><?php echo esc_html__( 'Normalized Path', 'fastlayer' ); ?></th>
											<td><code><?php echo esc_html( $imagekit_debug['normalized_path'] ? $imagekit_debug['normalized_path'] : '—' ); ?></code></td>
										</tr>
										<?php if ( ! empty( $imagekit_debug['path_warning'] ) ) : ?>
											<tr>
												<th><?php echo esc_html__( 'Path Warning', 'fastlayer' ); ?></th>
												<td class="wpfl-text-warning"><?php echo esc_html( $imagekit_debug['path_warning'] ); ?></td>
											</tr>
										<?php endif; ?>
										<?php if ( ! empty( $imagekit_debug['error'] ) ) : ?>
											<tr>
												<th><?php echo esc_html__( 'Debug Error', 'fastlayer' ); ?></th>
												<td class="wpfl-text-danger"><?php echo esc_html( $imagekit_debug['error'] ); ?></td>
											</tr>
										<?php endif; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>

						<?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG && is_array( $image_debug_report ) ) : ?>
							<div class="wpfl-debug-panel" style="margin-top: 20px;">
								<div class="wpfl-row-between wpfl-row-wrap">
									<h4><?php echo esc_html__( 'Responsive Image Debug JSON Report', 'fastlayer' ); ?></h4>
									<a class="wpfl-btn wpfl-btn-secondary wpfl-btn-sm" href="<?php echo esc_url( $download_debug_report_url ); ?>">
										<span class="dashicons dashicons-download"></span>
										<?php echo esc_html__( 'Download JSON', 'fastlayer' ); ?>
									</a>
								</div>
								<textarea rows="10" class="large-text code" readonly style="font-size: 12px;"><?php echo esc_textarea( wp_json_encode( $image_debug_report, JSON_PRETTY_PRINT ) ); ?></textarea>
							</div>
						<?php endif; ?>
					</div>

					<!-- How It Works Card -->
					<div class="wpfl-cdn-how-it-works">
						<h3><span class="dashicons dashicons-info"></span><?php echo esc_html__( 'How ImageKit CDN Works With FastLayer', 'fastlayer' ); ?></h3>
						<div class="wpfl-how-grid">
							<div class="wpfl-how-item">
								<div class="wpfl-how-num">1</div>
								<h4><?php echo esc_html__( 'Images Stay on Your Server', 'fastlayer' ); ?></h4>
								<p><?php echo esc_html__( 'Your original images remain safely hosted on your WordPress server. Nothing is deleted or modified.', 'fastlayer' ); ?></p>
							</div>
							<div class="wpfl-how-item">
								<div class="wpfl-how-num">2</div>
								<h4><?php echo esc_html__( 'Automatic Edge Rewriting', 'fastlayer' ); ?></h4>
								<p><?php echo esc_html__( 'FastLayer seamlessly converts image URLs in your HTML to point to your ImageKit endpoint during page generation.', 'fastlayer' ); ?></p>
							</div>
							<div class="wpfl-how-item">
								<div class="wpfl-how-num">3</div>
								<h4><?php echo esc_html__( 'Global CDN & Optimization', 'fastlayer' ); ?></h4>
								<p><?php echo esc_html__( 'ImageKit pulls the image once, optimizes it, converts to WebP/AVIF on the fly, and caches it globally on edge servers.', 'fastlayer' ); ?></p>
							</div>
						</div>
					</div>

			</div>
		</div>
		<?php
	}

	private function get_imagekit_preview_original_url() {
		$attachment = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'post_status'    => 'inherit',
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $attachment ) ) {
			$attachment_url = $this->get_local_upload_attachment_url( (int) $attachment[0] );
			if ( is_string( $attachment_url ) && '' !== $attachment_url ) {
				return $attachment_url;
			}
		}

		$uploads = wp_upload_dir();
		$baseurl = isset( $uploads['baseurl'] ) && is_string( $uploads['baseurl'] ) ? untrailingslashit( $uploads['baseurl'] ) : '';
		if ( '' !== $baseurl ) {
			return $baseurl . '/demo.jpg';
		}

		return content_url( 'uploads' ) . '/demo.jpg';
	}

	private function get_local_upload_attachment_url( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$relative_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
		if ( ! is_string( $relative_file ) || '' === $relative_file ) {
			return '';
		}

		$relative_file = ltrim( (string) preg_replace( '#/+#', '/', $relative_file ), '/' );
		$uploads       = wp_upload_dir();
		$basedir       = isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? untrailingslashit( $uploads['basedir'] ) : '';
		$baseurl       = isset( $uploads['baseurl'] ) && is_string( $uploads['baseurl'] ) ? untrailingslashit( $uploads['baseurl'] ) : '';

		if ( '' === $baseurl || '' === $basedir ) {
			return '';
		}

		$candidate_file = $basedir . '/' . $relative_file;
		if ( ! file_exists( $candidate_file ) ) {
			return '';
		}

		return $baseurl . '/' . $relative_file;
	}

	private function build_imagekit_endpoint_url( $endpoint, $rewritten_path ) {
		$endpoint          = untrailingslashit( (string) $endpoint );
		$endpoint_path     = wp_parse_url( $endpoint, PHP_URL_PATH );
		$endpoint_segments = is_string( $endpoint_path ) ? array_values( array_filter( explode( '/', trim( $endpoint_path, '/' ) ) ) ) : array();
		$path_segments     = array_values( array_filter( explode( '/', trim( (string) $rewritten_path, '/' ) ) ) );

		if ( ! empty( $endpoint_segments ) && count( $path_segments ) >= count( $endpoint_segments ) ) {
			$prefix = array_slice( $path_segments, 0, count( $endpoint_segments ) );
			if ( implode( '/', $prefix ) === implode( '/', $endpoint_segments ) ) {
				$path_segments = array_slice( $path_segments, count( $endpoint_segments ) );
			}
		}

		return $endpoint . '/' . implode( '/', $path_segments );
	}

	private function normalize_imagekit_rewritten_path( $rewritten_path, $mode ) {
		$path = preg_replace( '#/+#', '/', (string) $rewritten_path );
		$path = is_string( $path ) ? $path : (string) $rewritten_path;
		$path = ltrim( $path, '/' );

		if ( 'uploads_relative_path' === $mode ) {
			$path = preg_replace( '#^wp-content/uploads/#i', '', $path );
			$path = preg_replace( '#^uploads/#i', '', $path );
		}

		return trim( (string) preg_replace( '#(^|/)uploads/uploads(/|$)#i', '$1uploads$2', $path ), '/' );
	}

	private function strip_endpoint_prefix_from_rewritten_path( $endpoint, $rewritten_path ) {
		$endpoint_path = wp_parse_url( (string) $endpoint, PHP_URL_PATH );
		if ( ! is_string( $endpoint_path ) || '' === $endpoint_path || '/' === $endpoint_path ) {
			return trim( (string) $rewritten_path, '/' );
		}

		$endpoint_segments = array_values( array_filter( explode( '/', trim( $endpoint_path, '/' ) ) ) );
		$path_segments     = array_values( array_filter( explode( '/', trim( (string) $rewritten_path, '/' ) ) ) );

		if ( empty( $endpoint_segments ) || count( $path_segments ) < count( $endpoint_segments ) ) {
			return trim( (string) $rewritten_path, '/' );
		}

		$prefix = array_slice( $path_segments, 0, count( $endpoint_segments ) );
		if ( implode( '/', $prefix ) === implode( '/', $endpoint_segments ) ) {
			$path_segments = array_slice( $path_segments, count( $endpoint_segments ) );
		}

		return implode( '/', $path_segments );
	}

	private function detect_duplicate_path_segments( $path ) {
		$segments   = array_values( array_filter( explode( '/', trim( (string) $path, '/' ) ) ) );
		$duplicates = array();

		for ( $i = 1, $count = count( $segments ); $i < $count; $i++ ) {
			if ( strtolower( $segments[ $i ] ) === strtolower( $segments[ $i - 1 ] ) ) {
				$duplicates[] = $segments[ $i ];
			}
		}

		return array_values( array_unique( $duplicates ) );
	}

	public function render_advanced_page() {
		$options = get_option( $this->option_name, array() );
		?>
		<div class="wpfl-rules-grid">
			<section class="wpfl-card">
				<h2><?php esc_html_e( 'Never cache these', 'fastlayer' ); ?></h2>
					<div class="wpfl-section">
						<div class="wpfl-field">
							<label for="exclude_urls"><?php echo esc_html__( 'URLs to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_urls" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_urls]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_urls'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter URLs that should never be cached. One URL per line. You can use wildcards like /category/*', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<div class="wpfl-field">
							<label for="exclude_cookies"><?php echo esc_html__( 'Cookies to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_cookies" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_cookies]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_cookies'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter cookie names that should prevent caching when present. One cookie per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<div class="wpfl-field">
							<label for="exclude_user_agents"><?php echo esc_html__( 'User agents to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_user_agents" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_user_agents]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_user_agents'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter user agent strings that should never be cached. One user agent per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'Always Purge URLs', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label for="always_purge_urls"><?php echo esc_html__( 'URLs to purge on every post update (one per line)', 'fastlayer' ); ?></label>
							<textarea id="always_purge_urls" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[always_purge_urls]" rows="5" class="large-text"><?php echo esc_textarea( $options['always_purge_urls'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'These URLs are purged whenever a post is saved. One URL or wildcard pattern (for example /blog/*) per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'Cache Query Strings', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label for="cache_query_strings"><?php echo esc_html__( 'Query string names that are safe to cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="cache_query_strings" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[cache_query_strings]" rows="5" class="large-text"><?php echo esc_textarea( $options['cache_query_strings'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Requests containing any other query string are not cached. Enter argument names only, without values.', 'fastlayer' ); ?></p>
						</div>
					</div>



			</section>
			<section class="wpfl-card">
				<h2><?php esc_html_e( 'Never optimize these', 'fastlayer' ); ?></h2>
				<div class="wpfl-field">
					<label for="exclude_css_files"><?php esc_html_e( 'Excluded CSS Files', 'fastlayer' ); ?></label>
					<textarea id="exclude_css_files" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_css_files]" rows="5"><?php echo esc_textarea( $options['exclude_css_files'] ?? '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Enter one stylesheet URL, domain, or pattern per line to leave it unminified.', 'fastlayer' ); ?></p>
				</div>
				<div class="wpfl-field">
					<label for="exclude_js_files"><?php esc_html_e( 'Excluded JavaScript Files (From Minify & Combine)', 'fastlayer' ); ?></label>
					<textarea id="exclude_js_files" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_js_files]" rows="5"><?php echo esc_textarea( $options['exclude_js_files'] ?? '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Enter one script URL, domain, or pattern per line to leave it unchanged.', 'fastlayer' ); ?></p>
				</div>
				<div class="wpfl-field">
					<label for="exclude_js_defer"><?php esc_html_e( 'Excluded JavaScript Files (From Defer / Async)', 'fastlayer' ); ?></label>
					<textarea id="exclude_js_defer" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_js_defer]" rows="5"><?php echo esc_textarea( $options['exclude_js_defer'] ?? '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Specify URLs or keywords of JavaScript files to be excluded from defer (one per line). Click &ldquo;Details & Examples&rdquo; below for ready-to-use compatibility exclusions.', 'fastlayer' ); ?></p>
				</div>
				<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_lazyload', $options ); ?>>
					<label for="lazyload_exclusions"><?php esc_html_e( 'Lazy Load Exclusions (One keyword or filename per line)', 'fastlayer' ); ?></label>
					<textarea id="lazyload_exclusions" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_exclusions]" rows="3"><?php echo esc_textarea( $options['lazyload_exclusions'] ?? '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Images, iframes, videos, or backgrounds matching any keyword here are never lazy-loaded or replaced.', 'fastlayer' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer&tab=tools#wpfl-script-manager' ) ); ?>"><?php esc_html_e( 'Open script manager', 'fastlayer' ); ?></a>
			</section>
		</div>
		<?php
	}

	/**
	 * Renders the script manager and the existing safe reset action.
	 */
	public function render_tools_page() {
		$options           = get_option( $this->option_name, array() );
		$discovered_assets = get_option( 'fastlayer_discovered_assets', array() );
		$discovered_js     = ( is_array( $discovered_assets ) && ! empty( $discovered_assets['scripts'] ) && is_array( $discovered_assets['scripts'] ) ) ? $discovered_assets['scripts'] : array();
		$discovered_css    = ( is_array( $discovered_assets ) && ! empty( $discovered_assets['styles'] ) && is_array( $discovered_assets['styles'] ) ) ? $discovered_assets['styles'] : array();
		$disabled_scripts  = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $options['disabled_scripts_list'] ?? '' ) ) ) );
		$disabled_styles   = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $options['disabled_styles_list'] ?? '' ) ) ) );
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Script manager', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Choose scripts and styles to prevent from loading.', 'fastlayer' ); ?></p>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to restore default safe settings? This will resolve any frontend script or styling conflicts.', 'fastlayer' ) ); ?>');">
				<input type="hidden" name="action" value="fastlayer_reset_safe_mode">
				<?php wp_nonce_field( 'fastlayer_reset_safe_mode_nonce' ); ?>
				<button type="submit" class="button">
					<span class="dashicons dashicons-shield"></span>
					<?php esc_html_e( 'Restore safe settings', 'fastlayer' ); ?>
				</button>
			</form>

			<div class="wpfl-tab-content">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['assets_scanned'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$assets_found = absint( wp_unslash( $_GET['assets_scanned'] ) );
					if ( 0 === $assets_found ) {
						echo '<div class="notice notice-warning wpfastlayer-notice"><p>' . esc_html__( 'No scripts or styles were found on the homepage. Your server may be blocking requests to its own pages.', 'fastlayer' ) . '</p></div>';
					} else {
						echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
							sprintf(
								/* translators: %d: number of discovered script and style handles. */
								__( 'Scanned homepage and discovered %d enqueued script/style handle(s). Check handles below to mark them for dequeue.', 'fastlayer' ),
								$assets_found
							)
						) . '</p></div>';
					}
				}
				?>

					<!-- Script & Style Dequeue Manager Section -->
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Asset CleanUp & Script Manager', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Disable bloated JavaScript files or unused stylesheets from loading across the entire frontend to instantly improve page load speed and Lighthouse score.', 'fastlayer' ) ) ); ?></h2>

						<?php $this->render_option_row( 'enable_script_manager', $options['enable_script_manager'] ?? '0', array( __( 'Script manager', 'fastlayer' ), __( 'Use the lists to stop selected scripts or styles from loading.', 'fastlayer' ) ) ); ?>

						<p>
							<button type="submit" form="wp-fastlayer-scan-assets-form" class="button">
								<span class="dashicons dashicons-search" aria-hidden="true"></span>
								<?php esc_html_e( 'Scan homepage scripts and styles', 'fastlayer' ); ?>
							</button>
						</p>

						<?php if ( ! empty( $discovered_js ) || ! empty( $discovered_css ) ) : ?>
							<div class="wpfl-field" style="background:rgba(148,163,184,0.08);padding:12px 14px;border-radius:8px;">
								<strong><?php esc_html_e( 'Discovered Homepage Handles (check to disable on frontend):', 'fastlayer' ); ?></strong>
								<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:10px;">
									<div>
										<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'Scripts', 'fastlayer' ); ?></p>
										<?php foreach ( $discovered_js as $handle => $src ) : ?>
											<label style="display:block;margin-bottom:4px;font-size:12px;">
												<input type="checkbox" class="wpfl-asset-handle-cb" data-target="disabled_scripts_list" value="<?php echo esc_attr( $handle ); ?>" <?php checked( in_array( $handle, $disabled_scripts, true ) ); ?>>
												<code><?php echo esc_html( $handle ); ?></code>
											</label>
										<?php endforeach; ?>
									</div>
									<div>
										<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'Stylesheets', 'fastlayer' ); ?></p>
										<?php foreach ( $discovered_css as $handle => $href ) : ?>
											<label style="display:block;margin-bottom:4px;font-size:12px;">
												<input type="checkbox" class="wpfl-asset-handle-cb" data-target="disabled_styles_list" value="<?php echo esc_attr( $handle ); ?>" <?php checked( in_array( $handle, $disabled_styles, true ) ); ?>>
												<code><?php echo esc_html( $handle ); ?></code>
											</label>
										<?php endforeach; ?>
									</div>
								</div>
								<script>
								(function(){
									document.querySelectorAll('.wpfl-asset-handle-cb').forEach(function(cb){
										cb.addEventListener('change', function(){
											var area = document.getElementById(cb.getAttribute('data-target'));
											if (!area) return;
											var lines = area.value.split(/\r?\n/).map(function(s){return s.trim();}).filter(Boolean);
											var val = cb.value;
											var idx = lines.indexOf(val);
											if (cb.checked && idx === -1) lines.push(val);
											if (!cb.checked && idx !== -1) lines.splice(idx, 1);
											area.value = lines.join('\n');
										});
									});
								})();
								</script>
							</div>
						<?php endif; ?>

						<div class="wpfl-field">
							<label for="disabled_scripts_list"><?php esc_html_e( 'Disabled Script Handles (one per line)', 'fastlayer' ); ?></label>
							<textarea id="disabled_scripts_list" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[disabled_scripts_list]" rows="5" class="large-text" placeholder="e.g. contact-form-7&#10;wp-embed&#10;regenerator-runtime"><?php echo esc_textarea( $options['disabled_scripts_list'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter WordPress script handles to completely dequeue from frontend page loads.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="disabled_styles_list"><?php esc_html_e( 'Disabled Style Handles (one per line)', 'fastlayer' ); ?></label>
							<textarea id="disabled_styles_list" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[disabled_styles_list]" rows="5" class="large-text" placeholder="e.g. contact-form-7&#10;classic-theme-styles&#10;wp-block-library-theme"><?php echo esc_textarea( $options['disabled_styles_list'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter WordPress stylesheet handles to completely dequeue from frontend page loads.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- WordPress Security & Bloat Hardening Section -->

				<form id="wp-fastlayer-scan-assets-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fastlayer_scan_assets">
					<?php wp_nonce_field( 'fastlayer_scan_assets_nonce' ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the WooCommerce Turbo Engine page.
	 */
	public function render_woocommerce_page() {
		$options      = get_option( $this->option_name, array() );
		$is_wc_active = class_exists( 'WooCommerce' );
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'WooCommerce Turbo Engine', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Accelerate WooCommerce stores, disable heavy cart fragments on non-shop pages, and optimize eCommerce assets.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">
				<?php if ( ! $is_wc_active ) : ?>
					<div class="notice notice-info inline wpfl-notice-inline">
						<p><strong><?php esc_html_e( 'WooCommerce is not currently active.', 'fastlayer' ); ?></strong> <?php esc_html_e( 'These optimizations will automatically take effect whenever WooCommerce is installed and activated.', 'fastlayer' ); ?></p>
					</div>
				<?php endif; ?>


					<div class="wpfl-section">
						<h2><?php esc_html_e( 'E-Commerce Turbo Features', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'WooCommerce default settings load heavy cart scripts and stylesheets on EVERY page of your blog or site. FastLayer prevents this bloat.', 'fastlayer' ) ) ); ?></h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_woocommerce_turbo', $options['enable_woocommerce_turbo'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable WooCommerce Turbo Engine', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Master toggle for WooCommerce-specific speed and caching optimizations.', 'fastlayer' ); ?></p>
						</div>


						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_woocommerce_turbo', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'wc_dequeue_styles_non_shop', $options['wc_dequeue_styles_non_shop'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Dequeue WooCommerce Styles on Non-Shop Pages', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Unloads woocommerce-general, woocommerce-layout, and smallscreen styles on pages that do not contain products or store layouts.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field" <?php $this->render_option_dependency( 'enable_woocommerce_turbo', $options ); ?>>
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'wc_defer_scripts', $options['wc_defer_scripts'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Defer WooCommerce Scripts on Shop Pages', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Adds defer attribute to heavy eCommerce scripts (add-to-cart, zoom, flexslider, photoswipe) to prevent them from blocking the initial page render.', 'fastlayer' ); ?></p>
						</div>
					</div>

			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Import / Export Settings page.
	 *
	 * This page allows users to export their current FastLayer settings as a JSON file
	 * and import settings from a previously exported JSON file.
	 */
	public function render_import_export_page() {
		$options = get_option( $this->option_name, array() );
		?>
		<div class="wpfl-settings-panel">
			<div class="wpfl-settings-section-heading">
				<h2><?php esc_html_e( 'Import / Export Settings', 'fastlayer' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Back up your FastLayer configuration as a JSON file, or restore it on another site.', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-tab-content">

				<?php
				// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only notice flags rendered after a redirect; nothing is saved from them.
				$import_error   = isset( $_GET['import_error'] ) ? sanitize_key( wp_unslash( $_GET['import_error'] ) ) : '';
				$import_success = isset( $_GET['import_success'] ) ? sanitize_key( wp_unslash( $_GET['import_success'] ) ) : '';
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				?>

				<?php if ( '1' === $import_success ) : ?>
					<div class="notice notice-success wpfastlayer-notice is-dismissible wpfl-import-notice">
						<p><span class="dashicons dashicons-yes" aria-hidden="true"></span> <?php echo esc_html__( 'FastLayer settings imported successfully! Your configuration has been restored and the cache has been cleared.', 'fastlayer' ); ?></p>
					</div>
				<?php endif; ?>

				<?php if ( $import_error ) : ?>
					<div class="notice notice-error wpfastlayer-notice wpfl-import-notice">
						<p><span class="dashicons dashicons-warning" aria-hidden="true"></span> 
						<?php
							$error_messages = array(
								'invalid_json'      => __( 'The uploaded file is not valid JSON.', 'fastlayer' ),
								'invalid_type'      => __( 'The uploaded file is not a valid .json file.', 'fastlayer' ),
								'upload_failed'     => __( 'The settings file could not be uploaded.', 'fastlayer' ),
								'read_failed'       => __( 'The settings file could not be read.', 'fastlayer' ),
								'invalid_settings'  => __( 'The settings file does not contain valid FastLayer settings.', 'fastlayer' ),
								'checksum_mismatch' => __( 'The settings file failed the SHA-256 integrity check and may be corrupted or modified.', 'fastlayer' ),
								'save_failed'       => __( 'The imported settings could not be saved.', 'fastlayer' ),
								'missing'           => __( 'No settings file was provided.', 'fastlayer' ),
								'too_large'         => __( 'The settings file is larger than 2 MB. A FastLayer export is only a few kilobytes, so the file is probably not an export.', 'fastlayer' ),
							);
							echo esc_html( $error_messages[ $import_error ] ?? __( 'There was an error importing the settings file.', 'fastlayer' ) );
							?>
							</p>
					</div>
				<?php endif; ?>

				<!-- Import/Export Hero Status Banner -->
				<div class="wpfl-ie-hero-banner">
					<div class="wpfl-ie-hero-text">
						<h2><span class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Configuration Backup & Migration Hub', 'fastlayer' ); ?></h2>
						<p><?php esc_html_e( 'Seamlessly transfer all your speed configurations, cache TTLs, minification rules, and CDN mappings between staging and production sites with zero manual setup.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-ie-hero-meta">
						<span class="wpfl-ie-meta-badge"><span class="dashicons dashicons-admin-settings"></span> <?php echo esc_html( count( $options ) ); ?> <?php esc_html_e( 'Options Managed', 'fastlayer' ); ?></span>
						<span class="wpfl-ie-meta-badge"><span class="dashicons dashicons-lock"></span> <?php esc_html_e( 'JSON Validated & Sanitized', 'fastlayer' ); ?></span>
					</div>
				</div>

				<div class="wpfl-import-export-grid">

					<!-- Export Card -->
					<div class="wpfl-import-export-card wpfl-card-export">
						<div class="wpfl-card-header">
							<span class="wpfl-card-icon dashicons dashicons-download" aria-hidden="true"></span>
							<div class="wpfl-card-title-wrap">
								<h3><?php esc_html_e( 'Export Configuration', 'fastlayer' ); ?></h3>
								<span class="wpfl-card-version">
									<?php echo esc_html__( 'Release v', 'fastlayer' ) . esc_html( FASTLAYER_VERSION ); ?>
								</span>
							</div>
						</div>
						<p class="wpfl-card-description">
							<?php esc_html_e( 'Download a structured JSON snapshot containing your entire FastLayer optimization profile — page cache rules, CSS/JS pipeline, and ImageKit endpoints.', 'fastlayer' ); ?>
						</p>

						<div class="wpfl-ie-feature-checklist">
							<div class="wpfl-ie-check-item"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Page Cache & Preload Settings', 'fastlayer' ); ?></div>
							<div class="wpfl-ie-check-item"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'HTML/CSS/JS Minification & Smart Delay Rules', 'fastlayer' ); ?></div>
							<div class="wpfl-ie-check-item"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Media, WebP & CDN Optimization Rules', 'fastlayer' ); ?></div>
						</div>

						<div class="wpfl-card-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-card-form">
								<input type="hidden" name="action" value="fastlayer_export_settings">
								<?php wp_nonce_field( 'fastlayer_export_settings_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-primary wpfl-btn-block wpfl-btn-export-download">
									<span class="dashicons dashicons-download" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Download JSON Snapshot', 'fastlayer' ); ?></span>
								</button>
							</form>
						</div>

						<div class="wpfl-card-footer">
							<span class="dashicons dashicons-media-document"></span>
							<span><strong><?php esc_html_e( 'Format:', 'fastlayer' ); ?></strong> fastlayer-settings-<?php echo esc_html( gmdate( 'Ymd' ) ); ?>.json</span>
						</div>
					</div>

					<!-- Import Card -->
					<div class="wpfl-import-export-card wpfl-card-import">
						<div class="wpfl-card-header">
							<span class="wpfl-card-icon dashicons dashicons-upload" aria-hidden="true"></span>
							<div class="wpfl-card-title-wrap">
								<h3><?php esc_html_e( 'Import Configuration', 'fastlayer' ); ?></h3>
								<span class="wpfl-card-version wpfl-card-version-import">
									<?php esc_html_e( 'Safe Restore', 'fastlayer' ); ?>
								</span>
							</div>
						</div>
						<p class="wpfl-card-description">
							<?php esc_html_e( 'Restore your performance settings from a previously saved JSON snapshot. All values are strictly sanitized against the current plugin schema.', 'fastlayer' ); ?>
						</p>

						<div class="wpfl-card-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-card-form" enctype="multipart/form-data">
								<input type="hidden" name="action" value="fastlayer_import_settings">
								<?php wp_nonce_field( 'fastlayer_import_settings_nonce' ); ?>

								<div class="wpfl-file-zone">
									<input type="file" name="fastlayer_settings_file" id="fastlayer_settings_file_import" class="wpfl-file-input-screen" accept=".json">
									<label for="fastlayer_settings_file_import" class="wpfl-file-label">
										<div class="wpfl-file-label-icon">
											<span class="dashicons dashicons-cloud-upload" aria-hidden="true"></span>
										</div>
										<div class="wpfl-file-label-content">
											<strong class="wpfl-file-label-title" id="fastlayer_settings_file_label_import"><?php esc_html_e( 'Choose or Drag JSON File', 'fastlayer' ); ?></strong>
											<span class="wpfl-file-hint"><?php esc_html_e( 'Only .json files exported from FastLayer are accepted.', 'fastlayer' ); ?></span>
										</div>
									</label>
								</div>

								<button type="submit" class="wpfl-btn wpfl-btn-secondary wpfl-btn-block" id="wpfl-import-settings-page-btn" disabled>
									<span class="dashicons dashicons-update" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Restore & Apply Snapshot', 'fastlayer' ); ?></span>
								</button>
							</form>
						</div>

						<div class="wpfl-card-footer">
							<span class="dashicons dashicons-saved"></span>
							<span><?php esc_html_e( 'Auto-updates config.json and immediately purges stale cache upon restore.', 'fastlayer' ); ?></span>
						</div>
					</div>

				</div>

				<!-- Info Panels -->
				<div class="wpfl-import-export-info">
					<div class="wpfl-info-card">
						<div class="wpfl-info-header">
							<span class="dashicons dashicons-randomize" aria-hidden="true"></span>
							<h3><?php esc_html_e( '3-Step Migration Workflow', 'fastlayer' ); ?></h3>
						</div>
						<ul class="wpfl-info-list">
							<li>
								<span class="wpfl-info-step"><?php esc_html_e( '1', 'fastlayer' ); ?></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Download Snapshot', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Export your configuration into a secure JSON backup with single click.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step"><?php esc_html_e( '2', 'fastlayer' ); ?></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Switch Site / Server', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Log into target environment where FastLayer is active.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step"><?php esc_html_e( '3', 'fastlayer' ); ?></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Instant Restore', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Select the JSON file. Settings are validated, saved, and caches auto-refreshed.', 'fastlayer' ); ?></span>
								</div>
							</li>
						</ul>
					</div>

					<div class="wpfl-info-card wpfl-info-card-safety">
						<div class="wpfl-info-header">
							<span class="dashicons dashicons-shield" aria-hidden="true"></span>
							<h3><?php esc_html_e( 'Security & Reliability Guarantees', 'fastlayer' ); ?></h3>
						</div>
						<ul class="wpfl-info-list wpfl-info-list-safety">
							<li>
								<span class="wpfl-info-step dashicons dashicons-yes wpfl-color-success" aria-hidden="true"></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Strict Role & Capability Barrier', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Only verified administrators (manage_options) can access import/export routines.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step dashicons dashicons-yes wpfl-color-success" aria-hidden="true"></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Anti-CSRF Nonce Protection', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'All upload and download requests are strictly verified against forged attacks.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step dashicons dashicons-yes wpfl-color-success" aria-hidden="true"></span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Atomic Schema Validation', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Every JSON key is matched against official FastLayer option definitions.', 'fastlayer' ); ?></span>
								</div>
							</li>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_database_page() {
		$options             = get_option( $this->option_name, array() );
		$db_optimization     = Database_Optimization::get_instance();
		$db_size             = $db_optimization->get_database_size();
		$table_count         = $db_optimization->get_table_count();
		$cleanup_stats       = $db_optimization->get_cleanup_statistics();
		$cleanup_counts      = isset( $cleanup_stats['counts'] ) && is_array( $cleanup_stats['counts'] ) ? $cleanup_stats['counts'] : array();
		$transient_breakdown = isset( $cleanup_stats['transients'] ) && is_array( $cleanup_stats['transients'] )
			? $cleanup_stats['transients']
			: $db_optimization->get_transient_count_breakdown();

		/**
		 * Resolves the current count of a single cleanup item from the shared
		 * statistics snapshot so the page and the post-cleanup AJAX refresh
		 * always use exactly the same queries.
		 */
		$cleanup_item_count = static function ( $item_id ) use ( $cleanup_counts, $db_optimization ) {
			if ( isset( $cleanup_counts[ $item_id ] ) ) {
				return (int) $cleanup_counts[ $item_id ];
			}

			return 0;
		};

		$cleanup_notice        = array();
		$cleanup_notice_key    = 'fastlayer_db_cleanup_notice_' . get_current_user_id();
		$stored_cleanup_notice = get_transient( $cleanup_notice_key );
		if ( is_array( $stored_cleanup_notice ) ) {
			$cleanup_notice = $stored_cleanup_notice;
			delete_transient( $cleanup_notice_key );
		}

		$db_optimized = isset( $_GET['db_optimized'] ) ? sanitize_text_field( wp_unslash( $_GET['db_optimized'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.

		$cleanup_items       = array(
			array(
				'id'          => 'db_clean_post_revisions',
				'label'       => __( 'Post Revisions', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_post_revisions' ),
				'description' => __( 'Remove old post revisions', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_trashed_posts',
				'label'       => __( 'Trashed Posts', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_trashed_posts' ),
				'description' => __( 'Remove posts currently in trash', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_spam_comments',
				'label'       => __( 'Spam Comments', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_spam_comments' ),
				'description' => __( 'Remove comments marked as spam', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_auto_drafts',
				'label'       => __( 'Auto Drafts', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_auto_drafts' ),
				'description' => __( 'Remove auto-draft posts created by WordPress', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_all_transients',
				'label'       => __( 'All Transients', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_all_transients' ),
				/* translators: %timeout%: timeout rows; %active%: active runtime rows; %expired%: expired timeout rows; %no_timeout%: runtime rows without a timeout; %orphans%: orphaned timeout rows. These are client-side JavaScript template tokens, not PHP sprintf placeholders. */
				'description' => __( 'Removable candidates only. Timeout rows: %timeout%, Active runtime: %active%, Expired timeout rows: %expired%, Runtime no-timeout rows: %no_timeout%, Orphan timeout rows: %orphans%', 'fastlayer' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- client-side JavaScript template tokens; reordering them as sprintf placeholders would break the JS substitution.
			),
			array(
				'id'          => 'db_clean_duplicated_postmeta',
				'label'       => __( 'Duplicated Posts metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_duplicated_postmeta' ),
				'description' => __( 'Remove duplicate post metadata', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_duplicated_commentmeta',
				'label'       => __( 'Duplicated Comments metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_duplicated_commentmeta' ),
				'description' => __( 'Remove duplicate comment metadata', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_duplicated_usermeta',
				'label'       => __( 'Duplicated User metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_duplicated_usermeta' ),
				'description' => __( 'Remove duplicate user metadata', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_duplicated_termmeta',
				'label'       => __( 'Duplicated Term metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_duplicated_termmeta' ),
				'description' => __( 'Remove duplicate term metadata', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_expired_transients',
				'label'       => __( 'Expired Transients', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_expired_transients' ),
				'description' => __( 'Remove expired transient options', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_oembed_cache',
				'label'       => __( 'oEmbed in Posts metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_oembed_cache' ),
				'description' => __( 'Clean oEmbed cache in post metadata', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_orphaned_postmeta',
				'label'       => __( 'Orphaned Posts metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_orphaned_postmeta' ),
				'description' => __( 'Remove metadata for deleted posts', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_orphaned_usermeta',
				'label'       => __( 'Orphan User metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_orphaned_usermeta' ),
				'description' => __( 'Remove metadata for deleted users', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_orphaned_termmeta',
				'label'       => __( 'Orphan Term metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_orphaned_termmeta' ),
				'description' => __( 'Remove metadata for deleted terms', 'fastlayer' ),
			),
			array(
				'id'          => 'db_clean_orphaned_commentmeta',
				'label'       => __( 'Orphaned Comments metadata', 'fastlayer' ),
				'count'       => $cleanup_item_count( 'db_clean_orphaned_commentmeta' ),
				'description' => __( 'Remove metadata for deleted comments', 'fastlayer' ),
			),
		);
		$primary_cleanup_ids = array(
			'db_clean_post_revisions',
			'db_clean_auto_drafts',
			'db_clean_trashed_posts',
			'db_clean_spam_comments',
			'db_clean_all_transients',
		);
		?>
		<div class="wpfl-settings-panel">
			<?php if ( ! empty( $cleanup_notice ) ) : ?>
				<?php $notice_class = ! empty( $cleanup_notice['success'] ) ? 'notice-success' : 'notice-error'; ?>
				<div class="notice <?php echo esc_attr( $notice_class ); ?> wpfastlayer-notice is-dismissible">
					<?php if ( ! empty( $cleanup_notice['success'] ) ) : ?>
						<p><strong><?php echo esc_html__( 'Database cleanup completed successfully.', 'fastlayer' ); ?></strong></p>
						<?php if ( isset( $cleanup_notice['rows_removed'] ) ) : ?>
							<p>
							<?php
							echo esc_html(
								sprintf(
								/* translators: %d: number of database rows removed. */
									__( 'Total rows removed: %d', 'fastlayer' ),
									absint( $cleanup_notice['rows_removed'] )
								)
							);
							?>
							</p>
						<?php endif; ?>
					<?php else : ?>
						<?php if ( isset( $cleanup_notice['rows_removed'] ) && 0 === absint( $cleanup_notice['rows_removed'] ) ) : ?>
							<p><strong><?php echo esc_html__( 'Database cleanup ran, but no matching records were removed.', 'fastlayer' ); ?></strong></p>
						<?php else : ?>
							<p><strong><?php echo esc_html__( 'Database cleanup completed with errors.', 'fastlayer' ); ?></strong></p>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( ! empty( $cleanup_notice['stats'] ) && is_array( $cleanup_notice['stats'] ) ) : ?>
						<?php foreach ( $cleanup_notice['stats'] as $stat_item ) : ?>
							<?php
							$label = isset( $stat_item['label'] ) ? sanitize_text_field( $stat_item['label'] ) : '';
							$count = isset( $stat_item['count'] ) ? absint( $stat_item['count'] ) : 0;
							if ( '' === $label ) {
								continue;
							}
							?>
							<p><?php echo esc_html( sprintf( '%s: %d', $label, $count ) ); ?></p>
						<?php endforeach; ?>
					<?php endif; ?>

					<?php if ( ! empty( $cleanup_notice['errors'] ) && is_array( $cleanup_notice['errors'] ) ) : ?>
						<?php foreach ( $cleanup_notice['errors'] as $error_item ) : ?>
							<?php if ( ! empty( $error_item ) ) : ?>
								<p><?php echo esc_html( $error_item ); ?></p>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $cleanup_notice['diagnostics'] ) && is_array( $cleanup_notice['diagnostics'] ) ) : ?>
					<div class="notice notice-info wpfastlayer-notice">
						<p><strong><?php echo esc_html__( 'Temporary Cleanup Diagnostics', 'fastlayer' ); ?></strong></p>
						<table class="widefat striped" style="margin-top: 8px;">
							<thead>
								<tr>
									<th><?php echo esc_html__( 'Cleanup Type', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'Before', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'IDs Detected', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'Delete Attempts', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'Successful Deletions', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'Failed Deletions', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'After', 'fastlayer' ); ?></th>
									<th><?php echo esc_html__( 'Validation', 'fastlayer' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $cleanup_notice['diagnostics'] as $diag_item ) : ?>
									<?php
									$diag_label = isset( $diag_item['label'] ) ? sanitize_text_field( $diag_item['label'] ) : '';
									if ( '' === $diag_label ) {
										continue;
									}

									$before       = isset( $diag_item['before_count'] ) && null !== $diag_item['before_count'] ? absint( $diag_item['before_count'] ) : '-';
									$ids_detected = isset( $diag_item['ids_detected'] ) && null !== $diag_item['ids_detected'] ? absint( $diag_item['ids_detected'] ) : '-';
									$attempts     = isset( $diag_item['delete_attempts'] ) && null !== $diag_item['delete_attempts'] ? absint( $diag_item['delete_attempts'] ) : '-';
									$successes    = isset( $diag_item['successful_deletions'] ) && null !== $diag_item['successful_deletions'] ? absint( $diag_item['successful_deletions'] ) : '-';
									$failures     = isset( $diag_item['failed_deletions'] ) && null !== $diag_item['failed_deletions'] ? absint( $diag_item['failed_deletions'] ) : '-';
									$after        = isset( $diag_item['after_count'] ) && null !== $diag_item['after_count'] ? absint( $diag_item['after_count'] ) : '-';
									$validation   = isset( $diag_item['validation'] ) ? sanitize_text_field( $diag_item['validation'] ) : 'unknown';
									?>
									<tr>
										<td><?php echo esc_html( $diag_label ); ?></td>
										<td><?php echo esc_html( (string) $before ); ?></td>
										<td><?php echo esc_html( (string) $ids_detected ); ?></td>
										<td><?php echo esc_html( (string) $attempts ); ?></td>
										<td><?php echo esc_html( (string) $successes ); ?></td>
										<td><?php echo esc_html( (string) $failures ); ?></td>
										<td><?php echo esc_html( (string) $after ); ?></td>
										<td><?php echo esc_html( $validation ); ?></td>
									</tr>
									<?php if ( ! empty( $diag_item['notes'] ) && is_array( $diag_item['notes'] ) ) : ?>
										<tr>
											<td colspan="8">
												<?php foreach ( $diag_item['notes'] as $diag_note ) : ?>
													<?php if ( ! empty( $diag_note ) ) : ?>
														<div><?php echo esc_html( $diag_note ); ?></div>
													<?php endif; ?>
												<?php endforeach; ?>
											</td>
										</tr>
									<?php endif; ?>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php elseif ( 'success' === $db_optimized ) : ?>
				<div class="notice notice-success wpfastlayer-notice is-dismissible">
					<p><?php echo esc_html__( 'Database optimized successfully!', 'fastlayer' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( 'error' === $db_optimized ) : ?>
				<div class="notice notice-error wpfastlayer-notice is-dismissible">
					<p><?php echo esc_html__( 'Database optimization failed. Please try again.', 'fastlayer' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="wpfl-tab-content">
				<?php
				$current_db_schedule = isset( $options['db_cleanup_schedule'] ) ? sanitize_key( (string) $options['db_cleanup_schedule'] ) : 'disabled';
				$next_db_cron        = wp_next_scheduled( Database_Optimization::SCHEDULED_HOOK );
				$last_db_cron        = get_option( 'fastlayer_db_last_scheduled_run', array() );
				?>
				<div class="wpfl-essentials">
					<div class="wpfl-db-header">
						<div class="wpfl-db-header-left">
							<h2><?php esc_html_e( 'Essentials', 'fastlayer' ); ?></h2>
							<label for="wpfl-clean-all-toggle"><?php esc_html_e( 'Clean All', 'fastlayer' ); ?></label>
							<p class="description"><?php esc_html_e( 'Select every cleanup option, including the additional options below.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-db-header-right">
							<label class="wpfl-toggle" for="wpfl-clean-all-toggle">
								<input type="checkbox" id="wpfl-clean-all-toggle">
								<span class="wpfl-toggle-slider"></span>
							</label>
						</div>
					</div>

					<div class="wpfl-db-cards-grid">
						<?php foreach ( $cleanup_items as $item ) : ?>
							<?php if ( in_array( $item['id'], $primary_cleanup_ids, true ) ) : ?>
								<?php $this->render_database_cleanup_card( $item, $options, $transient_breakdown ); ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>

					<div class="wpfl-db-actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form wpfl-db-cleanup-form" id="wpfl-db-cleanup-form">
							<input type="hidden" name="action" value="fastlayer_optimize_database">
							<input type="hidden" name="redirect_page" value="wp-fastlayer">
							<?php if ( isset( $_GET['section'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep-link flag; no state changes. ?>
								<input type="hidden" name="redirect_section" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['section'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep-link flag; no state changes. ?>">
							<?php endif; ?>
							<?php
							/*
							 * Server rendered mirror of the cleanup toggles. The
							 * database cleanup form posts to admin-post.php while the
							 * toggles live in the settings form, so the selection is
							 * mirrored here to keep the non JavaScript fallback
							 * submitting the items that are actually enabled. The
							 * inline script keeps these values in sync.
							 */
							foreach ( $cleanup_items as $item ) :
								?>
								<input
									type="hidden"
									class="wpfl-db-cleanup-fallback"
									name="cleanup_items[<?php echo esc_attr( $item['id'] ); ?>]"
									value="<?php echo empty( $options[ $item['id'] ] ) ? '0' : '1'; ?>"
									data-cleanup-key="<?php echo esc_attr( $item['id'] ); ?>"
								>
							<?php endforeach; ?>
							<?php wp_nonce_field( 'fastlayer_optimize_database_nonce' ); ?>
							<button type="submit" class="wpfl-btn wpfl-btn-danger" id="wpfl-db-cleanup-submit">
								<span class="dashicons dashicons-trash"></span>
								<span class="wpfl-db-cleanup-btn-text"><?php echo esc_html__( 'Clean now', 'fastlayer' ); ?></span>
								<span class="wpfl-db-cleanup-spinner" aria-hidden="true"></span>
							</button>
						</form>
					</div>
				</div>

				<?php $this->open_more_options(); ?>
				<div class="wpfl-section wpfl-db-schedule-card">
					<div class="wpfl-db-schedule-row">
						<div class="wpfl-db-schedule-info">
							<h2><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> <?php esc_html_e( 'Automatic Scheduled Database Cleanup', 'fastlayer' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Automatically clean up selected database bloat (or safe defaults: post revisions, auto-drafts, trashed posts, spam comments, and expired transients) in the background on a recurring schedule.', 'fastlayer' ); ?></p>
							<div class="wpfl-db-schedule-meta">
								<?php if ( $next_db_cron && 'disabled' !== $current_db_schedule && (int) $next_db_cron < time() - HOUR_IN_SECONDS ) : ?>
									<span class="wpfl-db-schedule-pill">
										<span class="dashicons dashicons-warning" aria-hidden="true"></span>
										<?php
										printf(
											/* translators: %s: human-readable time since the run was due */
											esc_html__( 'Overdue by %s: WP-Cron is not running on this site', 'fastlayer' ),
											esc_html( human_time_diff( (int) $next_db_cron, time() ) )
										);
										?>
									</span>
								<?php elseif ( $next_db_cron && 'disabled' !== $current_db_schedule ) : ?>
									<span class="wpfl-db-schedule-pill wpfl-db-schedule-pill-active">
										<span class="dashicons dashicons-clock" aria-hidden="true"></span>
										<?php
										printf(
											/* translators: %s: human-readable time until next run */
											esc_html__( 'Next automated run in %s', 'fastlayer' ),
											esc_html( human_time_diff( time(), (int) $next_db_cron ) )
										);
										?>
									</span>
								<?php else : ?>
									<span class="wpfl-db-schedule-pill">
										<span class="dashicons dashicons-minus" aria-hidden="true"></span>
										<?php esc_html_e( 'Automatic schedule is currently disabled', 'fastlayer' ); ?>
									</span>
								<?php endif; ?>
								<?php if ( is_array( $last_db_cron ) && ! empty( $last_db_cron['timestamp'] ) ) : ?>
									<span class="wpfl-db-schedule-pill">
										<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
										<?php
										printf(
											/* translators: 1: relative time ago, 2: number of rows removed */
											esc_html__( 'Last automated run: %1$s ago (%2$d rows cleaned)', 'fastlayer' ),
											esc_html( human_time_diff( (int) $last_db_cron['timestamp'], time() ) ),
											isset( $last_db_cron['rows_removed'] ) ? absint( $last_db_cron['rows_removed'] ) : 0
										);
										?>
									</span>
								<?php endif; ?>
							</div>
						</div>
						<div class="wpfl-db-schedule-control">
							<label for="db_cleanup_schedule" class="screen-reader-text"><?php esc_html_e( 'Automatic Cleanup Schedule', 'fastlayer' ); ?></label>
							<select id="db_cleanup_schedule" form="wpfl-tab-settings" name="<?php echo esc_attr( $this->option_name ); ?>[db_cleanup_schedule]">
								<option value="disabled" <?php selected( $current_db_schedule, 'disabled' ); ?>><?php esc_html_e( 'Disabled (Manual Cleanup Only)', 'fastlayer' ); ?></option>
								<option value="daily" <?php selected( $current_db_schedule, 'daily' ); ?>><?php esc_html_e( 'Daily Automatic Cleanup', 'fastlayer' ); ?></option>
								<option value="weekly" <?php selected( $current_db_schedule, 'weekly' ); ?>><?php esc_html_e( 'Weekly Automatic Cleanup (Recommended)', 'fastlayer' ); ?></option>
								<option value="monthly" <?php selected( $current_db_schedule, 'monthly' ); ?>><?php esc_html_e( 'Monthly Automatic Cleanup', 'fastlayer' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<h3><?php esc_html_e( 'Additional cleanup options', 'fastlayer' ); ?></h3>
				<div class="wpfl-db-cards-grid">
					<?php foreach ( $cleanup_items as $item ) : ?>
						<?php if ( ! in_array( $item['id'], $primary_cleanup_ids, true ) ) : ?>
							<?php $this->render_database_cleanup_card( $item, $options, $transient_breakdown ); ?>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				</details>
			</div>

			<?php $this->render_database_cleanup_modal(); ?>
		</div>
		<?php
	}

	/**
	 * Renders one database cleanup option card.
	 *
	 * @param array $item Cleanup item data.
	 * @param array $options Saved plugin options.
	 * @param array $transient_breakdown Transient statistics.
	 */
	private function render_database_cleanup_card( $item, $options, $transient_breakdown ) {
		?>
		<div class="wpfl-db-card" data-cleanup-key="<?php echo esc_attr( $item['id'] ); ?>">
			<div class="wpfl-db-card-header">
				<h3><?php echo esc_html( $item['label'] ); ?></h3>
				<span class="wpfl-db-count"><?php echo esc_html( number_format_i18n( $item['count'] ) ); ?></span>
			</div>
			<p class="wpfl-db-description">
				<?php if ( 'db_clean_all_transients' === $item['id'] ) : ?>
					<span
						class="wpfl-db-description-breakdown"
						data-transient-breakdown="<?php echo esc_attr( $item['description'] ); ?>"
					><?php echo esc_html( $this->format_transient_breakdown( $item['description'], $transient_breakdown ) ); ?></span>
				<?php else : ?>
					<?php echo esc_html( $item['description'] ); ?>
				<?php endif; ?>
			</p>
			<label class="wpfl-toggle wpfl-toggle-small" for="wpfl-option-<?php echo esc_attr( $item['id'] ); ?>">
				<?php $this->render_toggle_input( $item['id'], $options[ $item['id'] ] ?? 0, 'wpfl-db-cleanup-toggle', 'data-cleanup-key="' . esc_attr( $item['id'] ) . '"' ); ?>
				<span class="wpfl-toggle-slider"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Fills the named placeholders of the transient breakdown template with the
	 * current counts, keeping the server rendered text identical to the text
	 * the admin script writes after a cleanup finishes.
	 */
	private function format_transient_breakdown( $template, $transient_breakdown ) {
		$map = array(
			'%timeout%'    => isset( $transient_breakdown['timeout_rows'] ) ? (int) $transient_breakdown['timeout_rows'] : 0,
			'%active%'     => isset( $transient_breakdown['active_runtime_rows'] ) ? (int) $transient_breakdown['active_runtime_rows'] : 0,
			'%expired%'    => isset( $transient_breakdown['expired_timeout_rows'] ) ? (int) $transient_breakdown['expired_timeout_rows'] : 0,
			'%no_timeout%' => isset( $transient_breakdown['runtime_no_timeout_rows'] ) ? (int) $transient_breakdown['runtime_no_timeout_rows'] : 0,
			'%orphans%'    => isset( $transient_breakdown['orphan_timeout_rows'] ) ? (int) $transient_breakdown['orphan_timeout_rows'] : 0,
		);

		return str_replace( array_keys( $map ), array_map( 'number_format_i18n', array_values( $map ) ), (string) $template );
	}

	/**
	 * Progress overlay shown while the database cleanup request is running.
	 *
	 * The cleanup runs as a single synchronous request, so the progress bar is
	 * intentionally indeterminate: it communicates that work is in progress
	 * without reporting a percentage that the backend cannot provide.
	 */
	private function render_database_cleanup_modal() {
		?>
		<div class="wpfl-db-cleanup-modal" id="wpfl-db-cleanup-modal" role="dialog" aria-modal="true" aria-labelledby="wpfl-db-cleanup-modal-title" aria-describedby="wpfl-db-cleanup-modal-status" hidden>
			<div class="wpfl-db-cleanup-modal-backdrop"></div>
			<div class="wpfl-db-cleanup-modal-dialog" role="document">
				<h2 class="wpfl-db-cleanup-modal-title" id="wpfl-db-cleanup-modal-title"><?php echo esc_html__( 'Database cleanup in progress', 'fastlayer' ); ?></h2>
				<p class="wpfl-db-cleanup-modal-status" id="wpfl-db-cleanup-modal-status" role="status" aria-live="polite"><?php echo esc_html__( 'Starting database cleanup...', 'fastlayer' ); ?></p>

				<div class="wpfl-db-cleanup-modal-progress" data-state="running">
					<div class="wpfl-db-cleanup-modal-progress-bar"><span></span></div>
				</div>

				<p class="wpfl-db-cleanup-modal-rows-removed" hidden></p>

				<div class="wpfl-db-cleanup-modal-results" hidden>
					<p class="wpfl-db-cleanup-modal-results-header"><?php echo esc_html__( 'Cleanup results', 'fastlayer' ); ?></p>
					<ul></ul>
				</div>

				<div class="wpfl-db-cleanup-modal-errors" hidden></div>

				<div class="wpfl-db-cleanup-modal-footer">
					<button type="button" class="button wpfl-db-cleanup-modal-close" hidden><?php echo esc_html__( 'Close', 'fastlayer' ); ?></button>
					<button type="button" class="button button-primary wpfl-db-cleanup-modal-retry" hidden><?php echo esc_html__( 'Try Again', 'fastlayer' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the interactive modal for Applying Performance Presets.
	 */
	private function render_preset_modal() {
		?>
		<div class="wpfl-preset-modal" id="wpfl-preset-modal" role="dialog" aria-modal="true" aria-labelledby="wpfl-preset-modal-title" aria-describedby="wpfl-preset-modal-status" hidden>
			<div class="wpfl-preset-modal-backdrop"></div>
			<div class="wpfl-preset-modal-dialog" role="document">
				<div class="wpfl-preset-modal-header">
					<div class="wpfl-preset-modal-icon-badge" id="wpfl-preset-modal-icon-badge">
						<span class="dashicons dashicons-superhero"></span>
					</div>
					<div class="wpfl-preset-modal-titles">
						<h2 class="wpfl-preset-modal-title" id="wpfl-preset-modal-title"><?php echo esc_html__( 'Apply Performance Preset', 'fastlayer' ); ?></h2>
						<span class="wpfl-preset-modal-subtitle" id="wpfl-preset-modal-subtitle"></span>
					</div>
					<button type="button" class="wpfl-preset-modal-close-btn" id="wpfl-preset-modal-close-x" aria-label="<?php esc_attr_e( 'Close', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-no-alt"></span>
					</button>
				</div>

				<div class="wpfl-preset-modal-body">
					<p class="wpfl-preset-modal-desc" id="wpfl-preset-modal-desc"><?php echo esc_html__( 'This will optimize caching, CSS/JS delivery, and script execution tailored for this profile. Any custom exclusions and CDN settings will be preserved.', 'fastlayer' ); ?></p>

					<div class="wpfl-preset-modal-features-wrap" id="wpfl-preset-modal-features-wrap">
						<h3 class="wpfl-preset-modal-features-title"><?php echo esc_html__( 'What will be configured:', 'fastlayer' ); ?></h3>
						<ul class="wpfl-preset-modal-features-list" id="wpfl-preset-modal-features-list"></ul>
					</div>

					<div class="wpfl-preset-modal-progress" id="wpfl-preset-modal-progress" style="display:none;" data-state="running">
						<div class="wpfl-preset-modal-progress-bar"><span></span></div>
					</div>

					<div class="wpfl-preset-modal-status" id="wpfl-preset-modal-status" role="status" aria-live="polite" style="display:none;"></div>

					<div class="wpfl-preset-modal-steps" id="wpfl-preset-modal-steps" style="display:none;">
						<div class="wpfl-preset-step" data-step="settings">
							<span class="dashicons dashicons-marker"></span>
							<span><?php echo esc_html__( 'Applying optimized configuration profile', 'fastlayer' ); ?></span>
						</div>
						<div class="wpfl-preset-step" data-step="config">
							<span class="dashicons dashicons-marker"></span>
							<span><?php echo esc_html__( 'Writing static drop-in configuration (config.json)', 'fastlayer' ); ?></span>
						</div>
						<div class="wpfl-preset-step" data-step="cache">
							<span class="dashicons dashicons-marker"></span>
							<span><?php echo esc_html__( 'Purging static page cache and minified assets', 'fastlayer' ); ?></span>
						</div>
					</div>

					<div class="wpfl-preset-modal-feedback wpfl-preset-modal-success" id="wpfl-preset-modal-success" style="display:none;">
						<span class="dashicons dashicons-yes-alt"></span>
						<div class="wpfl-preset-modal-feedback-text"></div>
					</div>

					<div class="wpfl-preset-modal-feedback wpfl-preset-modal-error" id="wpfl-preset-modal-error" style="display:none;">
						<span class="dashicons dashicons-warning"></span>
						<div class="wpfl-preset-modal-feedback-text"></div>
					</div>
				</div>

				<div class="wpfl-preset-modal-footer">
					<button type="button" class="wpfl-btn wpfl-btn-secondary" id="wpfl-preset-modal-cancel"><?php echo esc_html__( 'Cancel', 'fastlayer' ); ?></button>
					<button type="button" class="wpfl-btn wpfl-btn-primary" id="wpfl-preset-modal-confirm">
						<span class="dashicons dashicons-performance"></span>
						<?php echo esc_html__( 'Confirm & Apply', 'fastlayer' ); ?>
					</button>
					<button type="button" class="wpfl-btn wpfl-btn-primary" id="wpfl-preset-modal-close" hidden><?php echo esc_html__( 'Done', 'fastlayer' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the interactive Option Details & Examples modal.
	 */
	private function render_option_guide_modal() {
		?>
		<div class="wpfl-guide-modal" id="wpfl-option-guide-modal" role="dialog" aria-modal="true" aria-labelledby="wpfl-guide-modal-title" aria-describedby="wpfl-guide-modal-overview" hidden>
			<div class="wpfl-guide-modal-backdrop" data-wpfl-guide-close></div>
			<div class="wpfl-guide-modal-dialog" role="document">
				<div class="wpfl-guide-modal-header">
					<div class="wpfl-guide-modal-icon" id="wpfl-guide-modal-icon">
						<span class="dashicons dashicons-book-alt" aria-hidden="true"></span>
					</div>
					<div class="wpfl-guide-modal-heading">
						<div class="wpfl-guide-modal-badges">
							<span class="wpfl-guide-badge-category" id="wpfl-guide-modal-category"></span>
							<span class="wpfl-guide-badge-impact" id="wpfl-guide-modal-impact"></span>
						</div>
						<h2 class="wpfl-guide-modal-title" id="wpfl-guide-modal-title"></h2>
					</div>
					<button type="button" class="wpfl-guide-modal-close-x" id="wpfl-guide-modal-close-x" data-wpfl-guide-close aria-label="<?php esc_attr_e( 'Close guide', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>

				<div class="wpfl-guide-modal-body">
					<div class="wpfl-guide-section">
						<h3 class="wpfl-guide-section-title">
							<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
							<span><?php esc_html_e( 'How This Option Works', 'fastlayer' ); ?></span>
						</h3>
						<p class="wpfl-guide-overview" id="wpfl-guide-modal-overview"></p>
					</div>

					<div class="wpfl-guide-section wpfl-guide-recommendation-box" id="wpfl-guide-recommendation-box">
						<div class="wpfl-guide-rec-icon">
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						</div>
						<div class="wpfl-guide-rec-content">
							<strong><?php esc_html_e( 'Recommended Best Practice', 'fastlayer' ); ?></strong>
							<p id="wpfl-guide-modal-recommendation"></p>
						</div>
					</div>

					<div class="wpfl-guide-section" id="wpfl-guide-examples-section">
						<div class="wpfl-guide-examples-header">
							<h3 class="wpfl-guide-section-title">
								<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
								<span id="wpfl-guide-examples-heading"><?php esc_html_e( 'Ready-to-Use Examples & Patterns', 'fastlayer' ); ?></span>
							</h3>
							<span class="wpfl-guide-examples-hint" id="wpfl-guide-examples-hint"></span>
						</div>
						<div class="wpfl-guide-examples-list" id="wpfl-guide-modal-examples"></div>
					</div>

					<div class="wpfl-guide-protip" id="wpfl-guide-protip-box">
						<span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
						<div class="wpfl-guide-protip-text">
							<strong><?php esc_html_e( 'Compatibility & Troubleshooting Tip:', 'fastlayer' ); ?></strong>
							<span id="wpfl-guide-modal-tip"></span>
						</div>
					</div>
				</div>

				<div class="wpfl-guide-modal-footer">
					<span class="wpfl-guide-footer-note">
						<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
						<span><?php esc_html_e( 'FastLayer Built-in Documentation Hub', 'fastlayer' ); ?></span>
					</span>
					<button type="button" class="wpfl-btn wpfl-btn-primary" data-wpfl-guide-close>
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Got It', 'fastlayer' ); ?></span>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Ctrl+K Quick Search & Command Palette modal across FastLayer screens.
	 */
	private function render_command_palette_modal() {
		?>
		<div class="wpfl-cmd-modal" id="wpfl-command-palette-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Search settings', 'fastlayer' ); ?>" hidden>
			<div class="wpfl-cmd-backdrop" data-wpfl-cmd-close></div>
			<div class="wpfl-cmd-dialog" role="document">
				<div class="wpfl-cmd-search-bar">
					<span class="dashicons dashicons-search wpfl-cmd-search-icon" aria-hidden="true"></span>
					<input
						type="search"
						id="wpfl-cmd-input"
						class="wpfl-cmd-input"
						aria-label="<?php esc_attr_e( 'Search settings', 'fastlayer' ); ?>"
						placeholder="<?php esc_attr_e( 'Search any FastLayer setting (e.g., Delay JS, Exclude URL, WebP, Heartbeat) or run an action...', 'fastlayer' ); ?>"
						autocomplete="off"
					/>
					<button type="button" class="wpfl-cmd-esc-btn" data-wpfl-cmd-close><?php esc_html_e( 'ESC', 'fastlayer' ); ?></button>
				</div>
				<div class="wpfl-cmd-results" id="wpfl-cmd-results" role="listbox"></div>
				<div class="wpfl-cmd-footer">
					<span class="wpfl-cmd-hint"><kbd>↑</kbd><kbd>↓</kbd> <?php esc_html_e( 'Navigate', 'fastlayer' ); ?></span>
					<span class="wpfl-cmd-hint"><kbd>↵</kbd> <?php esc_html_e( 'Jump to Setting / Run Action', 'fastlayer' ); ?></span>
					<span class="wpfl-cmd-hint"><kbd>ESC</kbd> <?php esc_html_e( 'Close', 'fastlayer' ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Computes live Optimization Health Score & 6-pillar states from current options.
	 *
	 * @param array $options Current FastLayer options.
	 * @return array
	 */
	private function get_optimization_health_data( $options ) {
		$pillars = array(
			array(
				'id'    => 'cache',
				'label' => __( 'Page Cache & Preload', 'fastlayer' ),
				'done'  => ! empty( $options['enable_cache'] ) && '1' === (string) $options['enable_cache'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=overview#wpfl-cache-overview' ),
			),
			array(
				'id'    => 'instant_click',
				'label' => __( 'Instant Click (0ms Nav)', 'fastlayer' ),
				'done'  => ! empty( $options['enable_instant_click'] ) && '1' === (string) $options['enable_instant_click'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=overview' ),
			),
			array(
				'id'    => 'css',
				'label' => __( 'CSS & Font Swap', 'fastlayer' ),
				'done'  => ! empty( $options['enable_minify_css'] ) && '1' === (string) $options['enable_minify_css'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
			),
			array(
				'id'    => 'js',
				'label' => __( 'JS Defer / Smart Delay', 'fastlayer' ),
				'done'  => ( ! empty( $options['enable_js_defer'] ) && '1' === (string) $options['enable_js_defer'] ) || ( ! empty( $options['enable_js_smart_delay'] ) && '1' === (string) $options['enable_js_smart_delay'] ),
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
			),
			array(
				'id'    => 'media',
				'label' => __( 'WebP & Lazy Loading', 'fastlayer' ),
				'done'  => ! empty( $options['enable_webp'] ) && '1' === (string) $options['enable_webp'] && ! empty( $options['enable_lazyload'] ) && '1' === (string) $options['enable_lazyload'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=boost' ),
			),
			array(
				'id'    => 'db',
				'label' => __( 'Auto DB Cleanup', 'fastlayer' ),
				'done'  => ! empty( $options['db_cleanup_schedule'] ) && 'disabled' !== (string) $options['db_cleanup_schedule'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer&tab=tools&wpfl_focus=db_cleanup_schedule' ),
			),
		);

		$done_count = 0;
		foreach ( $pillars as $p ) {
			if ( $p['done'] ) {
				++$done_count;
			}
		}

		$total      = count( $pillars );
		$score      = (int) round( ( $done_count / $total ) * 100 );
		$ring_class = $score >= 80 ? 'is-excellent' : ( $score >= 50 ? 'is-good' : 'is-low' );

		return array(
			'pillars'     => $pillars,
			'done_count'  => $done_count,
			'total_count' => $total,
			'score'       => $score,
			'ring_class'  => $ring_class,
			'count_label' => sprintf(
				/* translators: 1: completed count, 2: total pillars */
				__( '%1$d of %2$d Core Pillars Active', 'fastlayer' ),
				absint( $done_count ),
				absint( $total )
			),
			'headline'    => $score >= 85
				? __( 'Your Site Optimization is in Great Shape!', 'fastlayer' )
				: __( 'Complete Your Site Optimization in 60 Seconds', 'fastlayer' ),
		);
	}

	/**
	 * Renders the beginner-friendly Optimization Health Score & Checklist card on the Dashboard.
	 *
	 * @param array $options Current FastLayer options.
	 */
	private function render_optimization_health_card( $options ) {
		$health       = $this->get_optimization_health_data( $options );
		$pillars      = $health['pillars'];
		$score        = $health['score'];
		$pillar_nonce = wp_create_nonce( 'fastlayer_health_pillar_nonce' );
		?>
		<div class="wpfl-health-card" id="wpfl-health-card" data-nonce="<?php echo esc_attr( $pillar_nonce ); ?>">
			<div class="wpfl-health-top">
				<div class="wpfl-health-score-wrap">
					<div class="wpfl-health-ring <?php echo esc_attr( $health['ring_class'] ); ?>" id="wpfl-health-ring">
						<span id="wpfl-health-score-val"><?php echo esc_html( $score . '%' ); ?></span>
					</div>
					<div class="wpfl-health-titles">
						<div class="wpfl-health-badge-row">
							<span class="wpfl-health-tag"><?php esc_html_e( 'Beginner Guided Health Check', 'fastlayer' ); ?></span>
							<span class="wpfl-health-count" id="wpfl-health-count-label">
								<?php echo esc_html( $health['count_label'] ); ?>
							</span>
						</div>
						<h3 id="wpfl-health-headline"><?php echo esc_html( $health['headline'] ); ?></h3>
						<p><?php esc_html_e( 'Click any pillar below to toggle it live in 1 click, or use the gear icon to customize its settings tab.', 'fastlayer' ); ?></p>
					</div>
				</div>
			</div>
			<div class="wpfl-health-pillars">
				<?php foreach ( $pillars as $pillar ) : ?>
					<div class="wpfl-health-pillar <?php echo $pillar['done'] ? 'is-done' : 'is-pending'; ?>" data-pillar-id="<?php echo esc_attr( $pillar['id'] ); ?>">
						<button type="button" class="wpfl-health-pillar-toggle" data-wpfl-pillar-toggle="<?php echo esc_attr( $pillar['id'] ); ?>">
							<span class="dashicons wpfl-health-pillar-icon <?php echo $pillar['done'] ? 'dashicons-yes-alt' : 'dashicons-plus-alt2'; ?>" aria-hidden="true"></span>
							<span class="wpfl-health-pillar-name"><?php echo esc_html( $pillar['label'] ); ?></span>
							<span class="wpfl-health-pillar-state"><?php echo $pillar['done'] ? esc_html__( 'Active', 'fastlayer' ) : esc_html__( 'Enable →', 'fastlayer' ); ?></span>
						</button>
						<a href="<?php echo esc_url( $pillar['url'] ); ?>" class="wpfl-health-pillar-gear" title="<?php esc_attr_e( 'Open settings tab', 'fastlayer' ); ?>" aria-label="<?php esc_attr_e( 'Open settings tab', 'fastlayer' ); ?>">
							<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Deactivation Feedback & Safe-Mode Rescue modal on plugins.php.
	 */
	public function render_deactivation_feedback_modal() {
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$feedback_nonce  = wp_create_nonce( 'fastlayer_deactivation_feedback_nonce' );
		$safe_mode_nonce = wp_create_nonce( 'fastlayer_apply_preset_nonce' );
		$settings_url    = admin_url( 'admin.php?page=wp-fastlayer' );
		?>
		<style id="fastlayer-deactivation-feedback-css">
			.wpfl-deact-modal {
				position: fixed;
				inset: 0;
				z-index: 160000;
				display: flex;
				align-items: center;
				justify-content: center;
				padding: 20px;
				font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			}
			.wpfl-deact-modal[hidden] {
				display: none;
			}
			.wpfl-deact-backdrop {
				position: fixed;
				inset: 0;
				background: rgba(15, 23, 42, 0.62);
				backdrop-filter: blur(4px);
			}
			.wpfl-deact-dialog {
				position: relative;
				z-index: 1;
				width: 100%;
				max-width: 560px;
				max-height: calc(100vh - 40px);
				display: flex;
				flex-direction: column;
				background: #ffffff;
				border-radius: 16px;
				border: 1px solid #e2e8f0;
				box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.28), 0 0 0 1px rgba(15, 23, 42, 0.05);
				overflow: hidden;
				color: #0f172a;
				animation: wpflDeactPop 0.18s cubic-bezier(0.16, 1, 0.3, 1);
			}
			@keyframes wpflDeactPop {
				from {
					opacity: 0;
					transform: translateY(8px) scale(0.98);
				}
				to {
					opacity: 1;
					transform: translateY(0) scale(1);
				}
			}
			.wpfl-deact-header {
				display: flex;
				align-items: flex-start;
				justify-content: space-between;
				gap: 14px;
				padding: 20px 24px 16px;
				background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%);
				border-bottom: 1px solid #e2e8f0;
			}
			.wpfl-deact-header-left {
				display: flex;
				align-items: center;
				gap: 12px;
			}
			.wpfl-deact-brand-icon {
				width: 40px;
				height: 40px;
				border-radius: 11px;
				background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
				color: #ffffff;
				display: inline-flex;
				align-items: center;
				justify-content: center;
				flex-shrink: 0;
				box-shadow: 0 6px 14px rgba(37, 99, 235, 0.25);
			}
			.wpfl-deact-brand-icon .dashicons {
				font-size: 22px;
				width: 22px;
				height: 22px;
			}
			.wpfl-deact-title {
				margin: 0;
				font-size: 17px;
				font-weight: 700;
				line-height: 1.3;
				color: #0f172a;
			}
			.wpfl-deact-subtitle {
				margin: 3px 0 0;
				font-size: 13px;
				line-height: 1.4;
				color: #475569;
			}
			.wpfl-deact-close {
				appearance: none;
				border: 1px solid transparent;
				background: transparent;
				color: #64748b;
				width: 32px;
				height: 32px;
				border-radius: 8px;
				display: inline-flex;
				align-items: center;
				justify-content: center;
				cursor: pointer;
				transition: all 0.15s ease;
			}
			.wpfl-deact-close:hover {
				background: #e2e8f0;
				color: #0f172a;
			}
			.wpfl-deact-body {
				padding: 18px 24px;
				overflow-y: auto;
			}
			.wpfl-deact-reasons {
				display: flex;
				flex-direction: column;
				gap: 8px;
				margin: 0;
				padding: 0;
				border: 0;
			}
			.wpfl-deact-option {
				display: flex;
				align-items: center;
				gap: 11px;
				padding: 10px 13px;
				border: 1px solid #e2e8f0;
				border-radius: 10px;
				background: #ffffff;
				cursor: pointer;
				transition: all 0.15s ease;
				margin: 0;
			}
			.wpfl-deact-option:hover {
				border-color: #cbd5e1;
				background: #f8fafc;
			}
			.wpfl-deact-option.is-selected {
				border-color: #2563eb;
				background: #eff6ff;
				box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.18);
			}
			.wpfl-deact-option input[type="radio"] {
				margin: 0;
				accent-color: #2563eb;
				flex-shrink: 0;
			}
			.wpfl-deact-option-icon {
				color: #64748b;
				font-size: 18px;
				width: 18px;
				height: 18px;
				flex-shrink: 0;
			}
			.wpfl-deact-option.is-selected .wpfl-deact-option-icon {
				color: #2563eb;
			}
			.wpfl-deact-option-label {
				font-size: 13.5px;
				font-weight: 500;
				color: #1e293b;
				line-height: 1.35;
			}
			.wpfl-deact-rescue {
				margin-top: 12px;
				padding: 13px 15px;
				border-radius: 11px;
				background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
				border: 1px solid #fde68a;
				color: #78350f;
			}
			.wpfl-deact-rescue[hidden] {
				display: none;
			}
			.wpfl-deact-rescue-head {
				display: flex;
				align-items: center;
				gap: 8px;
				font-size: 13px;
				font-weight: 700;
				color: #92400e;
				margin-bottom: 5px;
			}
			.wpfl-deact-rescue-head .dashicons {
				color: #d97706;
				font-size: 18px;
				width: 18px;
				height: 18px;
			}
			.wpfl-deact-rescue-text {
				margin: 0 0 10px;
				font-size: 12.5px;
				line-height: 1.45;
				color: #78350f;
			}
			.wpfl-deact-rescue-actions {
				display: flex;
				align-items: center;
				flex-wrap: wrap;
				gap: 10px;
			}
			.wpfl-deact-safe-btn {
				appearance: none;
				border: 1px solid #d97706;
				background: #d97706;
				color: #ffffff;
				font-size: 12.5px;
				font-weight: 600;
				padding: 7px 13px;
				border-radius: 8px;
				cursor: pointer;
				display: inline-flex;
				align-items: center;
				gap: 6px;
				transition: all 0.15s ease;
			}
			.wpfl-deact-safe-btn:hover:not(:disabled) {
				background: #b45309;
				border-color: #b45309;
			}
			.wpfl-deact-safe-btn:disabled {
				opacity: 0.65;
				cursor: wait;
			}
			.wpfl-deact-safe-btn .dashicons {
				font-size: 16px;
				width: 16px;
				height: 16px;
			}
			.wpfl-deact-settings-link {
				font-size: 12.5px;
				font-weight: 600;
				color: #92400e;
				text-decoration: underline;
			}
			.wpfl-deact-details-wrap {
				margin-top: 12px;
			}
			.wpfl-deact-details-wrap[hidden] {
				display: none;
			}
			.wpfl-deact-details-label {
				display: block;
				font-size: 12.5px;
				font-weight: 600;
				color: #334155;
				margin-bottom: 6px;
			}
			.wpfl-deact-textarea {
				width: 100%;
				min-height: 70px;
				padding: 9px 11px;
				border-radius: 9px;
				border: 1px solid #cbd5e1;
				font-size: 13px;
				line-height: 1.45;
				color: #0f172a;
				resize: vertical;
				box-sizing: border-box;
			}
			.wpfl-deact-textarea:focus {
				outline: none;
				border-color: #2563eb;
				box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
			}
			.wpfl-deact-privacy {
				margin: 12px 0 0;
				font-size: 11.5px;
				line-height: 1.45;
				color: #64748b;
			}
			.wpfl-deact-status {
				margin-top: 10px;
				padding: 9px 12px;
				border-radius: 8px;
				font-size: 12.5px;
				font-weight: 600;
				background: #ecfdf5;
				border: 1px solid #a7f3d0;
				color: #065f46;
			}
			.wpfl-deact-status[hidden] {
				display: none;
			}
			.wpfl-deact-footer {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 12px;
				padding: 14px 24px;
				background: #f8fafc;
				border-top: 1px solid #e2e8f0;
				flex-wrap: wrap;
			}
			.wpfl-deact-skip {
				appearance: none;
				border: 0;
				background: transparent;
				color: #64748b;
				font-size: 12.5px;
				font-weight: 500;
				text-decoration: underline;
				cursor: pointer;
				padding: 6px 4px;
			}
			.wpfl-deact-skip:hover {
				color: #0f172a;
			}
			.wpfl-deact-footer-right {
				display: flex;
				align-items: center;
				gap: 8px;
			}
			.wpfl-deact-cancel {
				appearance: none;
				border: 1px solid #cbd5e1;
				background: #ffffff;
				color: #334155;
				font-size: 13px;
				font-weight: 600;
				padding: 8px 14px;
				border-radius: 8px;
				cursor: pointer;
				transition: all 0.15s ease;
			}
			.wpfl-deact-cancel:hover {
				background: #f1f5f9;
				border-color: #94a3b8;
			}
			.wpfl-deact-submit {
				appearance: none;
				border: 1px solid #2563eb;
				background: #2563eb;
				color: #ffffff;
				font-size: 13px;
				font-weight: 600;
				padding: 8px 16px;
				border-radius: 8px;
				cursor: pointer;
				display: inline-flex;
				align-items: center;
				gap: 6px;
				transition: all 0.15s ease;
			}
			.wpfl-deact-submit:hover:not(:disabled) {
				background: #1d4ed8;
				border-color: #1d4ed8;
			}
			.wpfl-deact-submit:disabled {
				opacity: 0.65;
				cursor: wait;
			}
			@media (max-width: 600px) {
				.wpfl-deact-dialog {
					max-height: calc(100vh - 20px);
				}
				.wpfl-deact-header,
				.wpfl-deact-body,
				.wpfl-deact-footer {
					padding-left: 16px;
					padding-right: 16px;
				}
				.wpfl-deact-footer {
					flex-direction: column-reverse;
					align-items: stretch;
				}
				.wpfl-deact-footer-right {
					width: 100%;
					justify-content: flex-end;
				}
				.wpfl-deact-skip {
					text-align: center;
				}
			}
		</style>

		<div id="wpfl-deactivate-modal" class="wpfl-deact-modal" role="dialog" aria-modal="true" aria-labelledby="wpfl-deact-title" hidden>
			<div class="wpfl-deact-backdrop" data-wpfl-deact-close></div>
			<div class="wpfl-deact-dialog">
				<div class="wpfl-deact-header">
					<div class="wpfl-deact-header-left">
						<span class="wpfl-deact-brand-icon" aria-hidden="true">
							<span class="dashicons dashicons-performance"></span>
						</span>
						<div>
							<h2 id="wpfl-deact-title" class="wpfl-deact-title"><?php esc_html_e( 'Quick Feedback Before You Deactivate', 'fastlayer' ); ?></h2>
							<p class="wpfl-deact-subtitle"><?php esc_html_e( 'If you have a moment, please let us know why you are deactivating FastLayer.', 'fastlayer' ); ?></p>
						</div>
					</div>
					<button type="button" class="wpfl-deact-close" data-wpfl-deact-close aria-label="<?php esc_attr_e( 'Close modal', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>

				<div class="wpfl-deact-body">
					<fieldset class="wpfl-deact-reasons">
						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="broke_layout" data-placeholder="<?php esc_attr_e( 'Which page, theme, or plugin had a layout or script issue? (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-warning wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'It broke my site layout, styling, or scripts', 'fastlayer' ); ?></span>
						</label>

						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="not_faster" data-placeholder="<?php esc_attr_e( 'What PageSpeed score or load-time issue did you notice? (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-chart-line wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'I did not see the speed / PageSpeed improvement I expected', 'fastlayer' ); ?></span>
						</label>

						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="found_another" data-placeholder="<?php esc_attr_e( 'Which caching or optimization plugin did you switch to? (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-admin-plugins wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'I switched to another optimization / caching plugin', 'fastlayer' ); ?></span>
						</label>

						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="temporary" data-placeholder="<?php esc_attr_e( 'Any note on what you are testing or troubleshooting? (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-clock wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'It is a temporary deactivation (debugging / testing)', 'fastlayer' ); ?></span>
						</label>

						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="missing_feature" data-placeholder="<?php esc_attr_e( 'Which feature or integration would make FastLayer better for you? (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-lightbulb wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'It is missing a specific feature I need', 'fastlayer' ); ?></span>
						</label>

						<label class="wpfl-deact-option">
							<input type="radio" name="wpfl_deact_reason" value="other" data-placeholder="<?php esc_attr_e( 'Please share any thoughts or feedback so we can improve FastLayer (Optional)', 'fastlayer' ); ?>" />
							<span class="dashicons dashicons-format-chat wpfl-deact-option-icon" aria-hidden="true"></span>
							<span class="wpfl-deact-option-label"><?php esc_html_e( 'Other reason', 'fastlayer' ); ?></span>
						</label>
					</fieldset>

					<div id="wpfl-deact-rescue" class="wpfl-deact-rescue" hidden>
						<div class="wpfl-deact-rescue-head">
							<span class="dashicons dashicons-shield" aria-hidden="true"></span>
							<span><?php esc_html_e( 'Try Safe Mode Instead of Deactivating!', 'fastlayer' ); ?></span>
						</div>
						<p class="wpfl-deact-rescue-text">
							<?php esc_html_e( 'Layout or script issues usually happen when JS Delay or CSS Combine conflicts with a page builder. Switching to Safe Mode keeps Page Caching & WebP active while disabling risky CSS/JS rewrites and clearing the cache.', 'fastlayer' ); ?>
						</p>
						<div class="wpfl-deact-rescue-actions">
							<button type="button" id="wpfl-deact-safe-btn" class="wpfl-deact-safe-btn">
								<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Switch to Safe Mode (Keep Active)', 'fastlayer' ); ?></span>
							</button>
							<a href="<?php echo esc_url( $settings_url ); ?>" class="wpfl-deact-settings-link"><?php esc_html_e( 'Open FastLayer Settings', 'fastlayer' ); ?></a>
						</div>
					</div>

					<div id="wpfl-deact-details-wrap" class="wpfl-deact-details-wrap" hidden>
						<label for="wpfl-deact-details" class="wpfl-deact-details-label"><?php esc_html_e( 'Additional details (optional):', 'fastlayer' ); ?></label>
						<textarea id="wpfl-deact-details" class="wpfl-deact-textarea" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'Share any extra details (optional)...', 'fastlayer' ); ?>"></textarea>
					</div>

					<div id="wpfl-deact-status" class="wpfl-deact-status" role="status" aria-live="polite" hidden></div>

					<p class="wpfl-deact-privacy">
						<?php esc_html_e( 'Clicking "Submit & Deactivate" sends your selected reason, optional note, site URL, and WP/PHP/plugin versions to the FastLayer team. Or click "Skip & Deactivate" to deactivate immediately without sending anything.', 'fastlayer' ); ?>
					</p>
				</div>

				<div class="wpfl-deact-footer">
					<button type="button" id="wpfl-deact-skip" class="wpfl-deact-skip"><?php esc_html_e( 'Skip & Deactivate', 'fastlayer' ); ?></button>
					<div class="wpfl-deact-footer-right">
						<button type="button" class="wpfl-deact-cancel" data-wpfl-deact-close><?php esc_html_e( 'Cancel', 'fastlayer' ); ?></button>
						<button type="button" id="wpfl-deact-submit" class="wpfl-deact-submit">
							<span><?php esc_html_e( 'Submit & Deactivate', 'fastlayer' ); ?></span>
						</button>
					</div>
				</div>
			</div>
		</div>

		<script id="fastlayer-deactivation-feedback-js">
			(function () {
				var modal = document.getElementById('wpfl-deactivate-modal');
				if (!modal) {
					return;
				}
				var ajaxEndpoint = typeof window.ajaxurl === 'string' ? window.ajaxurl : '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
				var feedbackNonce = '<?php echo esc_js( $feedback_nonce ); ?>';
				var safeModeNonce = '<?php echo esc_js( $safe_mode_nonce ); ?>';
				var deactivateUrl = '';

				var options = modal.querySelectorAll('.wpfl-deact-option');
				var radios = modal.querySelectorAll('input[name="wpfl_deact_reason"]');
				var rescueBox = document.getElementById('wpfl-deact-rescue');
				var detailsWrap = document.getElementById('wpfl-deact-details-wrap');
				var detailsInput = document.getElementById('wpfl-deact-details');
				var statusBox = document.getElementById('wpfl-deact-status');
				var skipBtn = document.getElementById('wpfl-deact-skip');
				var submitBtn = document.getElementById('wpfl-deact-submit');
				var safeBtn = document.getElementById('wpfl-deact-safe-btn');

				function findDeactivateLink() {
					return document.querySelector(
						'tr[data-slug="fastlayer"] span.deactivate a, ' +
						'tr[data-plugin*="wp-fastlayer.php"] span.deactivate a, ' +
						'a#deactivate-fastlayer'
					);
				}

				function openModal(href) {
					deactivateUrl = href;
					modal.hidden = false;
					if (statusBox) {
						statusBox.hidden = true;
						statusBox.textContent = '';
					}
				}

				function closeModal() {
					modal.hidden = true;
				}

				var deactLink = findDeactivateLink();
				if (deactLink) {
					deactLink.addEventListener('click', function (e) {
						var href = deactLink.getAttribute('href');
						if (!href) {
							return;
						}
						e.preventDefault();
						openModal(href);
					});
				}

				modal.querySelectorAll('[data-wpfl-deact-close]').forEach(function (el) {
					el.addEventListener('click', closeModal);
				});

				document.addEventListener('keydown', function (e) {
					if (e.key === 'Escape' && !modal.hidden) {
						closeModal();
					}
				});

				radios.forEach(function (radio) {
					radio.addEventListener('change', function () {
						options.forEach(function (opt) {
							opt.classList.remove('is-selected');
						});
						var parentLabel = radio.closest('.wpfl-deact-option');
						if (parentLabel) {
							parentLabel.classList.add('is-selected');
						}
						if (rescueBox) {
							rescueBox.hidden = radio.value !== 'broke_layout';
						}
						if (detailsWrap && detailsInput) {
							detailsWrap.hidden = false;
							var ph = radio.getAttribute('data-placeholder');
							if (ph) {
								detailsInput.setAttribute('placeholder', ph);
							}
						}
					});
				});

				if (skipBtn) {
					skipBtn.addEventListener('click', function () {
						if (deactivateUrl) {
							window.location.href = deactivateUrl;
						}
					});
				}

				if (submitBtn) {
					submitBtn.addEventListener('click', function () {
						if (!deactivateUrl) {
							return;
						}
						var selected = modal.querySelector('input[name="wpfl_deact_reason"]:checked');
						if (!selected) {
							window.location.href = deactivateUrl;
							return;
						}

						submitBtn.disabled = true;
						submitBtn.innerHTML = '<span><?php echo esc_js( __( 'Submitting...', 'fastlayer' ) ); ?></span>';

						var body = new URLSearchParams();
						body.append('action', 'fastlayer_deactivation_feedback');
						body.append('nonce', feedbackNonce);
						body.append('reason', selected.value);
						body.append('details', detailsInput ? detailsInput.value : '');

						var navigated = false;
						function proceedDeactivate() {
							if (!navigated) {
								navigated = true;
								window.location.href = deactivateUrl;
							}
						}

						var fallbackTimer = setTimeout(proceedDeactivate, 2500);

						fetch(ajaxEndpoint, {
							method: 'POST',
							credentials: 'same-origin',
							headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
							body: body.toString()
						})
							.then(function () {
								clearTimeout(fallbackTimer);
								proceedDeactivate();
							})
							.catch(function () {
								clearTimeout(fallbackTimer);
								proceedDeactivate();
							});
					});
				}

				if (safeBtn) {
					safeBtn.addEventListener('click', function () {
						safeBtn.disabled = true;
						var body = new URLSearchParams();
						body.append('action', 'fastlayer_apply_preset_ajax');
						body.append('nonce', safeModeNonce);
						body.append('preset', 'safe');

						fetch(ajaxEndpoint, {
							method: 'POST',
							credentials: 'same-origin',
							headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
							body: body.toString()
						})
							.then(function (r) { return r.json(); })
							.then(function (res) {
								safeBtn.disabled = false;
								if (res && res.success && statusBox) {
									statusBox.hidden = false;
									statusBox.textContent = '<?php echo esc_js( __( 'Safe Mode activated and cache cleared! FastLayer remains active in Safe Mode.', 'fastlayer' ) ); ?>';
									setTimeout(closeModal, 1400);
								}
							})
							.catch(function () {
								safeBtn.disabled = false;
							});
					});
				}
			})();
		</script>
		<?php
	}

	/**
	 * Registers the FastLayer Page Optimization meta box on public post types.
	 */
	public function register_page_optimization_meta_box() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		if ( ! is_array( $post_types ) ) {
			return;
		}
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'fastlayer-page-optimization',
				__( 'FastLayer — Page Optimization', 'fastlayer' ),
				array( $this, 'render_page_optimization_meta_box' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Renders the FastLayer Page Optimization sidebar meta box in the Post/Page Editor.
	 *
	 * @param \WP_Post $post Current post object.
	 */
	public function render_page_optimization_meta_box( $post ) {
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$meta = get_post_meta( $post->ID, '_fastlayer_page_settings', true );
		$meta = is_array( $meta ) ? $meta : array();

		$disable_cache    = ! empty( $meta['disable_cache'] ) && '1' === (string) $meta['disable_cache'];
		$disable_lazyload = ! empty( $meta['disable_lazyload'] ) && '1' === (string) $meta['disable_lazyload'];
		$disable_vpi      = ! empty( $meta['disable_vpi'] ) && '1' === (string) $meta['disable_vpi'];
		$disable_js_defer = ! empty( $meta['disable_js_defer'] ) && '1' === (string) $meta['disable_js_defer'];
		$vpi_desktop      = isset( $meta['viewport_images'] ) ? (string) $meta['viewport_images'] : '';
		$vpi_mobile       = isset( $meta['viewport_images_mobile'] ) ? (string) $meta['viewport_images_mobile'] : '';

		wp_nonce_field( 'fastlayer_save_page_meta', 'fastlayer_page_meta_nonce' );
		?>
		<style>
			.wpfl-pmeta-wrap {
				font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
				color: #1e293b;
				padding-top: 4px;
			}
			.wpfl-pmeta-header {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 8px;
				padding: 8px 10px;
				margin-bottom: 12px;
				background: linear-gradient(135deg, #f0fdfa 0%, #f8fafc 100%);
				border: 1px solid #ccfbf1;
				border-radius: 8px;
			}
			.wpfl-pmeta-brand {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				font-size: 12px;
				font-weight: 700;
				color: #0f766e;
			}
			.wpfl-pmeta-status {
				font-size: 10.5px;
				font-weight: 700;
				padding: 2px 7px;
				border-radius: 999px;
				text-transform: uppercase;
				letter-spacing: 0.03em;
			}
			.wpfl-pmeta-status--active {
				background: #dcfce7;
				color: #15803d;
			}
			.wpfl-pmeta-status--bypassed {
				background: #fef3c7;
				color: #b45309;
			}
			.wpfl-pmeta-toggles {
				display: flex;
				flex-direction: column;
				gap: 8px;
				margin-bottom: 14px;
			}
			.wpfl-pmeta-toggle-row {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 10px;
				padding: 8px 10px;
				background: #f8fafc;
				border: 1px solid #e2e8f0;
				border-radius: 8px;
				cursor: pointer;
				transition: border-color 0.15s ease, background 0.15s ease;
			}
			.wpfl-pmeta-toggle-row:hover {
				border-color: #cbd5e1;
				background: #f1f5f9;
			}
			.wpfl-pmeta-toggle-text {
				display: flex;
				flex-direction: column;
				gap: 1px;
			}
			.wpfl-pmeta-toggle-title {
				font-size: 12.5px;
				font-weight: 600;
				color: #0f172a;
				line-height: 1.3;
			}
			.wpfl-pmeta-toggle-sub {
				font-size: 11px;
				color: #64748b;
				line-height: 1.3;
			}
			.wpfl-pmeta-switch {
				position: relative;
				display: inline-block;
				width: 36px;
				height: 20px;
				flex-shrink: 0;
			}
			.wpfl-pmeta-switch input {
				opacity: 0;
				width: 0;
				height: 0;
			}
			.wpfl-pmeta-slider {
				position: absolute;
				inset: 0;
				background-color: #cbd5e1;
				border-radius: 999px;
				transition: 0.2s;
			}
			.wpfl-pmeta-slider::before {
				position: absolute;
				content: "";
				height: 14px;
				width: 14px;
				left: 3px;
				bottom: 3px;
				background-color: #ffffff;
				border-radius: 50%;
				transition: 0.2s;
				box-shadow: 0 1px 2px rgba(0, 0, 0, 0.15);
			}
			.wpfl-pmeta-switch input:checked + .wpfl-pmeta-slider {
				background-color: #0d9488;
			}
			.wpfl-pmeta-switch input:checked + .wpfl-pmeta-slider::before {
				transform: translateX(16px);
			}
			.wpfl-pmeta-field {
				margin-bottom: 12px;
			}
			.wpfl-pmeta-label {
				display: flex;
				align-items: center;
				justify-content: space-between;
				font-size: 12px;
				font-weight: 600;
				color: #1e293b;
				margin-bottom: 4px;
			}
			.wpfl-pmeta-badge {
				font-size: 10px;
				font-weight: 600;
				color: #0f766e;
				background: #ccfbf1;
				padding: 1px 6px;
				border-radius: 4px;
			}
			.wpfl-pmeta-textarea {
				width: 100%;
				min-height: 64px;
				font-size: 11.5px;
				font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
				padding: 6px 8px;
				border: 1px solid #cbd5e1;
				border-radius: 6px;
				background: #ffffff;
				color: #0f172a;
				resize: vertical;
			}
			.wpfl-pmeta-textarea:focus {
				border-color: #0d9488;
				box-shadow: 0 0 0 1px #0d9488;
				outline: none;
			}
			.wpfl-pmeta-help {
				font-size: 11px;
				color: #64748b;
				margin: 3px 0 0;
				line-height: 1.35;
			}
			.wpfl-pmeta-footer {
				margin-top: 12px;
				padding-top: 10px;
				border-top: 1px solid #e2e8f0;
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 8px;
			}
			.wpfl-pmeta-purge-btn {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				gap: 5px;
				width: 100%;
				padding: 6px 10px;
				font-size: 12px;
				font-weight: 600;
				color: #0f766e;
				background: #f0fdfa;
				border: 1px solid #99f6e4;
				border-radius: 6px;
				text-decoration: none;
				transition: background 0.15s ease, border-color 0.15s ease;
			}
			.wpfl-pmeta-purge-btn:hover,
			.wpfl-pmeta-purge-btn:focus {
				background: #ccfbf1;
				border-color: #5eead4;
				color: #115e59;
			}
		</style>

		<div class="wpfl-pmeta-wrap">
			<div class="wpfl-pmeta-header">
				<span class="wpfl-pmeta-brand">
					<span class="dashicons dashicons-performance" style="font-size:16px;width:16px;height:16px;"></span>
					<?php esc_html_e( 'Per-Page Controls', 'fastlayer' ); ?>
				</span>
				<?php if ( $disable_cache ) : ?>
					<span class="wpfl-pmeta-status wpfl-pmeta-status--bypassed"><?php esc_html_e( 'Cache Bypassed', 'fastlayer' ); ?></span>
				<?php else : ?>
					<span class="wpfl-pmeta-status wpfl-pmeta-status--active"><?php esc_html_e( 'Optimized', 'fastlayer' ); ?></span>
				<?php endif; ?>
			</div>

			<div class="wpfl-pmeta-toggles">
				<label class="wpfl-pmeta-toggle-row">
					<span class="wpfl-pmeta-toggle-text">
						<span class="wpfl-pmeta-toggle-title"><?php esc_html_e( 'Disable Cache', 'fastlayer' ); ?></span>
						<span class="wpfl-pmeta-toggle-sub"><?php esc_html_e( 'Do not cache this page', 'fastlayer' ); ?></span>
					</span>
					<span class="wpfl-pmeta-switch">
						<input type="checkbox" name="fastlayer_page_meta[disable_cache]" value="1" <?php checked( $disable_cache ); ?> />
						<span class="wpfl-pmeta-slider"></span>
					</span>
				</label>

				<label class="wpfl-pmeta-toggle-row">
					<span class="wpfl-pmeta-toggle-text">
						<span class="wpfl-pmeta-toggle-title"><?php esc_html_e( 'Disable Image Lazyload', 'fastlayer' ); ?></span>
						<span class="wpfl-pmeta-toggle-sub"><?php esc_html_e( 'Load all images & media eagerly', 'fastlayer' ); ?></span>
					</span>
					<span class="wpfl-pmeta-switch">
						<input type="checkbox" name="fastlayer_page_meta[disable_lazyload]" value="1" <?php checked( $disable_lazyload ); ?> />
						<span class="wpfl-pmeta-slider"></span>
					</span>
				</label>

				<label class="wpfl-pmeta-toggle-row">
					<span class="wpfl-pmeta-toggle-text">
						<span class="wpfl-pmeta-toggle-title"><?php esc_html_e( 'Disable VPI', 'fastlayer' ); ?></span>
						<span class="wpfl-pmeta-toggle-sub"><?php esc_html_e( 'Skip Viewport Images & Smart LCP', 'fastlayer' ); ?></span>
					</span>
					<span class="wpfl-pmeta-switch">
						<input type="checkbox" name="fastlayer_page_meta[disable_vpi]" value="1" <?php checked( $disable_vpi ); ?> />
						<span class="wpfl-pmeta-slider"></span>
					</span>
				</label>

				<label class="wpfl-pmeta-toggle-row">
					<span class="wpfl-pmeta-toggle-text">
						<span class="wpfl-pmeta-toggle-title"><?php esc_html_e( 'Disable JS Defer / Delay', 'fastlayer' ); ?></span>
						<span class="wpfl-pmeta-toggle-sub"><?php esc_html_e( 'Keep scripts un-delayed on this page', 'fastlayer' ); ?></span>
					</span>
					<span class="wpfl-pmeta-switch">
						<input type="checkbox" name="fastlayer_page_meta[disable_js_defer]" value="1" <?php checked( $disable_js_defer ); ?> />
						<span class="wpfl-pmeta-slider"></span>
					</span>
				</label>
			</div>

			<div class="wpfl-pmeta-field">
				<label class="wpfl-pmeta-label" for="wpfl-pmeta-vpi-desktop">
					<span><?php esc_html_e( 'Viewport Images', 'fastlayer' ); ?></span>
					<span class="wpfl-pmeta-badge"><?php esc_html_e( 'Desktop / LCP', 'fastlayer' ); ?></span>
				</label>
				<textarea
					id="wpfl-pmeta-vpi-desktop"
					name="fastlayer_page_meta[viewport_images]"
					class="wpfl-pmeta-textarea"
					rows="3"
					placeholder="/wp-content/uploads/hero-desktop.webp"
				><?php echo esc_textarea( $vpi_desktop ); ?></textarea>
				<p class="wpfl-pmeta-help"><?php esc_html_e( 'Above-the-fold images to preload & exclude from lazyload (one URL or /path per line).', 'fastlayer' ); ?></p>
			</div>

			<div class="wpfl-pmeta-field" style="margin-bottom:0;">
				<label class="wpfl-pmeta-label" for="wpfl-pmeta-vpi-mobile">
					<span><?php esc_html_e( 'Viewport Images - Mobile', 'fastlayer' ); ?></span>
					<span class="wpfl-pmeta-badge"><?php esc_html_e( 'Mobile ≤767px', 'fastlayer' ); ?></span>
				</label>
				<textarea
					id="wpfl-pmeta-vpi-mobile"
					name="fastlayer_page_meta[viewport_images_mobile]"
					class="wpfl-pmeta-textarea"
					rows="3"
					placeholder="/wp-content/uploads/hero-mobile.webp"
				><?php echo esc_textarea( $vpi_mobile ); ?></textarea>
				<p class="wpfl-pmeta-help"><?php esc_html_e( 'Mobile viewport images to preload on screens ≤767px (one URL or /path per line).', 'fastlayer' ); ?></p>
			</div>

			<?php
			if ( 'publish' === $post->post_status ) :
				$permalink = get_permalink( $post );
				if ( is_string( $permalink ) && '' !== $permalink ) :
					$edit_link = get_edit_post_link( $post->ID, 'raw' );
					$purge_url = wp_nonce_url(
						add_query_arg(
							array(
								'fastlayer_admin_bar_action' => 'purge_current_url',
								'target_url'  => $permalink,
								'redirect_to' => is_string( $edit_link ) && '' !== $edit_link ? $edit_link : admin_url( 'edit.php' ),
							),
							admin_url( 'admin-post.php' )
						),
						'fastlayer_admin_bar_nonce_purge_current_url'
					);
					?>
					<div class="wpfl-pmeta-footer">
						<a href="<?php echo esc_url( $purge_url ); ?>" class="wpfl-pmeta-purge-btn">
							<span class="dashicons dashicons-update" style="font-size:15px;width:15px;height:15px;"></span>
							<?php esc_html_e( 'Purge This Page Cache', 'fastlayer' ); ?>
						</a>
					</div>
					<?php
				endif;
			endif;
			?>
		</div>
		<?php
	}

	/**
	 * Saves the FastLayer Page Optimization meta box fields and purges the post's cache.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public function save_page_optimization_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['fastlayer_page_meta_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['fastlayer_page_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'fastlayer_save_page_meta' ) ) {
			return;
		}

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each sub-key is sanitized individually below.
		$raw_meta = ( isset( $_POST['fastlayer_page_meta'] ) && is_array( $_POST['fastlayer_page_meta'] ) ) ? wp_unslash( $_POST['fastlayer_page_meta'] ) : array();

		$clean_meta = array(
			'disable_cache'          => ! empty( $raw_meta['disable_cache'] ) ? '1' : '0',
			'disable_lazyload'       => ! empty( $raw_meta['disable_lazyload'] ) ? '1' : '0',
			'disable_vpi'            => ! empty( $raw_meta['disable_vpi'] ) ? '1' : '0',
			'disable_js_defer'       => ! empty( $raw_meta['disable_js_defer'] ) ? '1' : '0',
			'viewport_images'        => isset( $raw_meta['viewport_images'] ) ? $this->sanitize_viewport_images_textarea( (string) $raw_meta['viewport_images'] ) : '',
			'viewport_images_mobile' => isset( $raw_meta['viewport_images_mobile'] ) ? $this->sanitize_viewport_images_textarea( (string) $raw_meta['viewport_images_mobile'] ) : '',
		);

		$has_any_override = (
			'1' === $clean_meta['disable_cache']
			|| '1' === $clean_meta['disable_lazyload']
			|| '1' === $clean_meta['disable_vpi']
			|| '1' === $clean_meta['disable_js_defer']
			|| '' !== $clean_meta['viewport_images']
			|| '' !== $clean_meta['viewport_images_mobile']
		);

		if ( $has_any_override ) {
			update_post_meta( $post_id, '_fastlayer_page_settings', $clean_meta );
		} else {
			delete_post_meta( $post_id, '_fastlayer_page_settings' );
		}

		if ( $post instanceof \WP_Post && 'publish' === $post->post_status && class_exists( 'FastLayer\\Page_Cache' ) ) {
			$permalink = get_permalink( $post );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				Page_Cache::get_instance()->clear_cache_by_url( $permalink );
			}
		}
	}

	/**
	 * Sanitizes a newline-separated list of viewport image URLs or relative paths.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string
	 */
	private function sanitize_viewport_images_textarea( $raw ) {
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return '';
		}

		$cleaned = array();
		foreach ( $lines as $line ) {
			$line = trim( wp_strip_all_tags( (string) $line ) );
			if ( '' === $line ) {
				continue;
			}

			if ( 0 === strpos( $line, '/' ) && 0 !== strpos( $line, '//' ) ) {
				$cleaned[] = sanitize_text_field( $line );
			} else {
				$url = esc_url_raw( $line );
				if ( '' !== $url ) {
					$cleaned[] = $url;
				}
			}

			if ( count( $cleaned ) >= 10 ) {
				break;
			}
		}

		return implode( "\n", array_values( array_unique( $cleaned ) ) );
	}

	/**
	 * Sanitizes custom Critical CSS input by stripping HTML tags and script injection vectors.
	 *
	 * @param string $raw Raw CSS string.
	 * @return string
	 */
	private function sanitize_critical_css_field( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}

		$css = wp_strip_all_tags( (string) $raw );
		$css = str_ireplace( array( '</style', '<style', '<script', '</script', 'javascript:', 'vbscript:', 'expression(' ), '', $css );

		return trim( $css );
	}

	/**
	 * Registers the "FastLayer" status column on All Posts / All Pages list tables.
	 */
	public function register_post_list_optimization_columns() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_fastlayer_post_list_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_fastlayer_post_list_column' ), 10, 2 );
		}
	}

	/**
	 * Adds the FastLayer column header to the posts/pages list table.
	 *
	 * @param array $columns Existing table columns.
	 * @return array
	 */
	public function add_fastlayer_post_list_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		$columns['fastlayer_status'] = __( 'FastLayer', 'fastlayer' );
		return $columns;
	}

	/**
	 * Renders the per-page FastLayer status badges in the posts/pages list table.
	 *
	 * @param string $column_name Column key.
	 * @param int    $post_id     Post ID.
	 */
	public function render_fastlayer_post_list_column( $column_name, $post_id ) {
		if ( 'fastlayer_status' !== $column_name ) {
			return;
		}

		$meta = get_post_meta( (int) $post_id, '_fastlayer_page_settings', true );
		$meta = is_array( $meta ) ? $meta : array();

		$disable_cache    = ! empty( $meta['disable_cache'] ) && '1' === (string) $meta['disable_cache'];
		$disable_lazyload = ! empty( $meta['disable_lazyload'] ) && '1' === (string) $meta['disable_lazyload'];
		$disable_vpi      = ! empty( $meta['disable_vpi'] ) && '1' === (string) $meta['disable_vpi'];
		$disable_js_defer = ! empty( $meta['disable_js_defer'] ) && '1' === (string) $meta['disable_js_defer'];

		$vpi_desktop = isset( $meta['viewport_images'] ) && '' !== trim( (string) $meta['viewport_images'] )
			? count( array_filter( preg_split( '/\r\n|\r|\n/', trim( (string) $meta['viewport_images'] ) ) ) )
			: 0;
		$vpi_mobile  = isset( $meta['viewport_images_mobile'] ) && '' !== trim( (string) $meta['viewport_images_mobile'] )
			? count( array_filter( preg_split( '/\r\n|\r|\n/', trim( (string) $meta['viewport_images_mobile'] ) ) ) )
			: 0;
		$vpi_total   = $vpi_desktop + $vpi_mobile;

		echo '<div class="wpfl-col-badges">';
		if ( $disable_cache ) {
			echo '<span class="wpfl-col-pill wpfl-col-pill--warn">' . esc_html__( 'Cache Off', 'fastlayer' ) . '</span>';
		} else {
			echo '<span class="wpfl-col-pill wpfl-col-pill--ok">' . esc_html__( 'Optimized', 'fastlayer' ) . '</span>';
		}

		if ( $disable_lazyload ) {
			echo '<span class="wpfl-col-pill wpfl-col-pill--muted">' . esc_html__( 'No Lazyload', 'fastlayer' ) . '</span>';
		}
		if ( $disable_vpi ) {
			echo '<span class="wpfl-col-pill wpfl-col-pill--muted">' . esc_html__( 'No VPI', 'fastlayer' ) . '</span>';
		} elseif ( $vpi_total > 0 ) {
			/* translators: %d: number of configured Viewport Images on this post/page */
			echo '<span class="wpfl-col-pill wpfl-col-pill--info">' . esc_html( sprintf( __( 'VPI: %d', 'fastlayer' ), $vpi_total ) ) . '</span>';
		}
		if ( $disable_js_defer ) {
			echo '<span class="wpfl-col-pill wpfl-col-pill--muted">' . esc_html__( 'No JS Defer', 'fastlayer' ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Prints compact styling for the FastLayer status column on edit.php.
	 */
	public function print_post_list_column_css() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<style id="fastlayer-post-list-col-css">
			.fixed .column-fastlayer_status { width: 138px; }
			.wpfl-col-badges { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
			.wpfl-col-pill {
				display: inline-flex;
				align-items: center;
				padding: 2px 7px;
				border-radius: 999px;
				font-size: 11px;
				font-weight: 600;
				line-height: 1.4;
				white-space: nowrap;
			}
			.wpfl-col-pill--ok { background: #dcfce7; color: #15803d; }
			.wpfl-col-pill--warn { background: #fef3c7; color: #b45309; }
			.wpfl-col-pill--info { background: #e0f2fe; color: #0369a1; }
			.wpfl-col-pill--muted { background: #f1f5f9; color: #475569; }
		</style>
		<?php
	}
}
