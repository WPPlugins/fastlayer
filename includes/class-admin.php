<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {
	private static $instance = null;
	private $option_name     = 'fastlayer_options';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FASTLAYER_FILE ), array( $this, 'add_plugin_action_links' ) );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: Admin constructor running, admin_menu hook added.' );
		}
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

	public function add_menu_page() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: add_menu_page called.' );
		}
		$menu_title = defined( 'FASTLAYER_WHITE_LABEL' ) && FASTLAYER_WHITE_LABEL ? __( 'Performance', 'fastlayer' ) : __( 'FastLayer', 'fastlayer' );
		add_menu_page( $menu_title, $menu_title, 'manage_options', 'wp-fastlayer', array( $this, 'render_dashboard' ), 'dashicons-performance', 100 );
		add_submenu_page( 'wp-fastlayer', __( 'Dashboard', 'fastlayer' ), __( 'Dashboard', 'fastlayer' ), 'manage_options', 'wp-fastlayer', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Cache', 'fastlayer' ), __( 'Cache', 'fastlayer' ), 'manage_options', 'wp-fastlayer-cache', array( $this, 'render_cache_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Cache Analytics & Warming', 'fastlayer' ), __( 'Cache Analytics', 'fastlayer' ), 'manage_options', 'wp-fastlayer-warmup', array( $this, 'render_cache_warmup_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'HTML & CSS Optimization', 'fastlayer' ), __( 'HTML & CSS', 'fastlayer' ), 'manage_options', 'wp-fastlayer-css', array( $this, 'render_css_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Fonts Optimization', 'fastlayer' ), __( 'Fonts', 'fastlayer' ), 'manage_options', 'wp-fastlayer-fonts', array( $this, 'render_fonts_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'JS Optimization', 'fastlayer' ), __( 'JS Optimization', 'fastlayer' ), 'manage_options', 'wp-fastlayer-js', array( $this, 'render_js_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Media', 'fastlayer' ), __( 'Media', 'fastlayer' ), 'manage_options', 'wp-fastlayer-media', array( $this, 'render_media_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'CDN', 'fastlayer' ), __( 'CDN', 'fastlayer' ), 'manage_options', 'wp-fastlayer-cdn', array( $this, 'render_cdn_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Add-ons', 'fastlayer' ), __( 'Add-ons', 'fastlayer' ), 'manage_options', 'wp-fastlayer-addons', array( $this, 'render_addons_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Database', 'fastlayer' ), __( 'Database', 'fastlayer' ), 'manage_options', 'wp-fastlayer-database', array( $this, 'render_database_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Script Manager & Heartbeat', 'fastlayer' ), __( 'Script Manager', 'fastlayer' ), 'manage_options', 'wp-fastlayer-tools', array( $this, 'render_tools_page' ) );
		if ( class_exists( 'WooCommerce' ) ) {
			add_submenu_page( 'wp-fastlayer', __( 'WooCommerce Turbo', 'fastlayer' ), __( 'WooCommerce', 'fastlayer' ), 'manage_options', 'wp-fastlayer-woocommerce', array( $this, 'render_woocommerce_page' ) );
		}
		add_submenu_page( 'wp-fastlayer', __( 'Import / Export', 'fastlayer' ), __( 'Import / Export', 'fastlayer' ), 'manage_options', 'wp-fastlayer-import-export', array( $this, 'render_import_export_page' ) );
		add_submenu_page( 'wp-fastlayer', __( 'Advanced Rules', 'fastlayer' ), __( 'Advanced Rules', 'fastlayer' ), 'manage_options', 'wp-fastlayer-advanced', array( $this, 'render_advanced_page' ) );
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
			$screen = get_current_screen();
		}

		if ( ! $screen || empty( $screen->id ) ) {
			return false;
		}

		$screen_id   = (string) $screen->id;
		$screen_base = isset( $screen->base ) ? (string) $screen->base : '';

		return false !== strpos( $screen_id, 'wp-fastlayer' ) || false !== strpos( $screen_base, 'wp-fastlayer' );
	}

	/**
	 * Matches the admin_enqueue_scripts hook suffix used by the FastLayer screens.
	 *
	 * WordPress derives the hook suffix of a submenu page from the sanitized
	 * menu title of its parent (wp-admin/menu.php), so a page registered under
	 * the "wp-fastlayer" slug but titled "FastLayer" resolves to
	 * "fastlayer_page_<slug>" rather than "wp-fastlayer_page_<slug>". Both the
	 * legacy and the current forms are accepted so the localized admin script
	 * data is always emitted on FastLayer screens.
	 */
	private function is_fastlayer_admin_hook( $hook ) {
		$hook = is_string( $hook ) ? $hook : '';

		if ( '' === $hook ) {
			return false;
		}

		$accepted_prefixes = array(
			'toplevel_page_wp-fastlayer',
			'wp-fastlayer_page_',
			'toplevel_page_fastlayer',
			'fastlayer_page_',
		);

		foreach ( $accepted_prefixes as $prefix ) {
			if ( 0 === strpos( $hook, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolves the colour scheme before the stylesheet paints.
	 *
	 * The admin stylesheet ships a dark variant under `[data-wpfl-theme="dark"]`,
	 * but nothing ever set that attribute, so the dark theme was unreachable.
	 * The preference is stored per browser (localStorage) and defaults to the
	 * operating-system setting; this prints early enough to avoid a flash of the
	 * light theme on a dark-mode machine.
	 *
	 * @return void
	 */
	public function print_admin_theme_bootstrap() {
		if ( ! $this->is_fastlayer_admin_screen( null ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$script = "(function(){try{var p=localStorage.getItem('fastlayer-admin-theme');"
			. "if(p!=='dark'&&p!=='light'){p='auto';}"
			. "var d=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches;"
			. "var t=p==='auto'?(d?'dark':'light'):p;"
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

		$redirect_url = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wp-fastlayer-cache' );
		$redirect_url = add_query_arg( 'cache_debug_test', '1', $redirect_url );
		wp_safe_redirect( $redirect_url );
		exit;
	}

	public function sanitize_options( $input ) {
		$defaults         = Bootstrap::get_default_options();
		$existing_options = wp_parse_args( get_option( $this->option_name, array() ), $defaults );
		$sanitized        = $existing_options;
		$input            = is_array( $input ) ? $input : array();

		$checkbox_fields = array(
			'enable_cache',
			'enable_cache_gzip',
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

		$keys_to_compare = array(
			'enable_minify',
			'enable_html_remove_comments',
			'enable_html_remove_whitespace',
			'enable_html_preserve_gutenberg_comments',
			'enable_minify_css',
			'enable_css_remove_comments',
			'enable_css_remove_unused',
			'enable_google_fonts_display',
			'enable_google_fonts_preconnect',
			'enable_google_fonts_combine',
			'enable_google_fonts_local',
			'enable_local_font_display_swap',
			'enable_elementor_icon_font_swap',
			'enable_preload_fonts',
			'preload_fonts_list',
			'enable_disable_dashicons',
			'enable_css_inline',
			'enable_css_delivery',
			'enable_critical_css',
			'enable_auto_critical_css',
			'enable_rucss',
			'enable_rucss_external',
			'rucss_exclusions',
			'heartbeat_control',
			'heartbeat_frontend_behavior',
			'heartbeat_frequency',
			'enable_script_manager',
			'disabled_scripts_list',
			'disabled_styles_list',
			'enable_woocommerce_turbo',
			'wc_disable_cart_fragments',
			'wc_dequeue_styles_non_shop',
			'wc_defer_scripts',
			'enable_disable_xmlrpc',
			'enable_hide_wp_version',
			'enable_disable_self_pingbacks',
			'enable_security_headers',
			'enable_instant_click',
			'enable_js_defer',
			'enable_js_smart_delay',
			'enable_js_delay_inline',
			'enable_js_delay_click_replay',
			'smart_js_delay_inline_patterns',
			'enable_js_async',
			'enable_js_combine',
			'enable_cache',
			'enable_cache_gzip',
			'enable_mobile_cache',
			'ignore_php_session_cache_block',
			'enable_cdn',
			'enable_webp',
			'enable_lazyload',
			'lazyload_mode',
			'lazyload_skip_first',
			'lazyload_exclusions',
			'enable_lazyload_iframes',
			'enable_lazyload_videos',
			'enable_lazyload_bg_images',
			'enable_youtube_facade',
			'enable_vimeo_facade',
			'enable_image_dimensions',
			'dns_prefetch_list',
			'enable_speculation_rules',
			'speculation_mode',
			'enable_image_delivery',
			'enable_progressive_image_loading',
			'enable_lqip_placeholders',
			'lqip_quality',
			'lqip_width',
			'lqip_blur_intensity',
			'lqip_fade_duration',
			'enable_smart_lcp_optimization',
			'enable_lcp_preload',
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

		if ( $this->should_clear_cache_on_option_change( $existing_options, $sanitized, $keys_to_compare ) ) {
			Page_Cache::get_instance()->clear_all_cache();
		}

		// Debug logging: capture sanitized array before returning (only when WP_DEBUG is enabled).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'CSS OPTION SANITIZED: ' . wp_json_encode( $sanitized ) );
		}

		Bootstrap::write_static_config( $sanitized );

		return $sanitized;
	}

	private function should_clear_cache_on_option_change( $existing_options, $new_options, $keys ) {
		foreach ( $keys as $key ) {
			$old_value = isset( $existing_options[ $key ] ) ? $existing_options[ $key ] : '0';
			$new_value = isset( $new_options[ $key ] ) ? $new_options[ $key ] : '0';
			if ( (string) $old_value !== (string) $new_value ) {
				return true;
			}
		}

		return false;
	}

	private function render_toggle_input( $field, $value, $class = '', $attributes = '' ) {
		$name      = sprintf( '%s[%s]', $this->option_name, $field );
		$high_risk = $this->is_high_risk_setting( $field );
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
		<input type="checkbox"
			name="<?php echo esc_attr( $name ); ?>"
			value="1"
			<?php checked( $value ); ?>
			data-high-risk="<?php echo esc_attr( $high_risk ? '1' : '0' ); ?>"
			data-high-risk-field="<?php echo esc_attr( $field ); ?>"
			data-high-risk-label="<?php echo esc_attr( $high_risk ? $this->get_high_risk_feature_map()[ $field ]['label'] : '' ); ?>"
			data-high-risk-summary="<?php echo esc_attr( $high_risk ? $this->get_high_risk_feature_map()[ $field ]['summary'] : '' ); ?>"
			data-original-value="<?php echo esc_attr( $value ? '1' : '0' ); ?>"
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

	private function get_admin_tabs() {
		$tabs = array(
			'wp-fastlayer'          => array( __( 'Dashboard', 'fastlayer' ), 'dashicons-dashboard' ),
			'wp-fastlayer-cache'    => array( __( 'Cache', 'fastlayer' ), 'dashicons-image-filter' ),
			'wp-fastlayer-warmup'   => array( __( 'Cache Analytics', 'fastlayer' ), 'dashicons-chart-area' ),
			'wp-fastlayer-css'      => array( __( 'HTML & CSS', 'fastlayer' ), 'dashicons-editor-code' ),
			'wp-fastlayer-fonts'    => array( __( 'Fonts', 'fastlayer' ), 'dashicons-editor-textcolor' ),
			'wp-fastlayer-js'       => array( __( 'JS', 'fastlayer' ), 'dashicons-admin-page' ),
			'wp-fastlayer-media'    => array( __( 'Media', 'fastlayer' ), 'dashicons-format-image' ),
			'wp-fastlayer-cdn'      => array( __( 'CDN', 'fastlayer' ), 'dashicons-cloud' ),
			'wp-fastlayer-addons'   => array( __( 'Add-ons', 'fastlayer' ), 'dashicons-admin-plugins' ),
			'wp-fastlayer-database' => array( __( 'Database', 'fastlayer' ), 'dashicons-database' ),
			'wp-fastlayer-tools'    => array( __( 'Script Manager', 'fastlayer' ), 'dashicons-admin-settings' ),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$tabs['wp-fastlayer-woocommerce'] = array( __( 'WooCommerce', 'fastlayer' ), 'dashicons-cart' );
		}

		$tabs['wp-fastlayer-import-export'] = array( __( 'Import / Export', 'fastlayer' ), 'dashicons-admin-tools' );
		$tabs['wp-fastlayer-advanced']      = array( __( 'Advanced', 'fastlayer' ), 'dashicons-admin-generic' );

		return array(
			'' => $tabs,
		);
	}

	private function render_page_navigation() {
		$current = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'wp-fastlayer'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		if ( 'wp-fastlayer-html' === $current ) {
			$current = 'wp-fastlayer-css';
		}
		$groups = $this->get_admin_tabs();

		echo '<nav class="wpfl-page-navigation" aria-label="' . esc_attr__( 'FastLayer navigation', 'fastlayer' ) . '">';
		foreach ( $groups as $group_label => $tabs ) {
			echo '<div class="wpfl-nav-group">';
			echo '<div class="wpfl-nav-group-title">' . esc_html( $group_label ) . '</div>';
			foreach ( $tabs as $slug => $tab_data ) {
				$label = isset( $tab_data[0] ) ? $tab_data[0] : '';
				$icon  = isset( $tab_data[1] ) ? $tab_data[1] : 'dashicons-admin-generic';
				$class = $slug === $current ? ' wpfl-page-navigation-item-active' : '';
				echo '<a class="wpfl-page-navigation-item' . esc_attr( $class ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">';
				echo '<span class="wpfl-nav-icon dashicons ' . esc_attr( $icon ) . '"></span>';
				echo '<span class="wpfl-nav-label">' . esc_html( $label ) . '</span>';
				echo '</a>';
			}
			echo '</div>';
		}
		echo '</nav>';
	}

	private function render_save_bar() {
		$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.

		echo '<div class="wpfl-savebar">';
		if ( 'true' === $settings_updated ) {
			echo '<div class="wpfl-save-success-pill" id="wpfl-save-success-pill" role="status" aria-live="polite">';
			echo '<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>';
			echo '<span class="wpfl-save-success-text">' . esc_html__( 'Settings saved successfully.', 'fastlayer' ) . '</span>';
			echo '</div>';
		}
		submit_button( __( 'Save Changes', 'fastlayer' ), 'primary', 'submit', true, array( 'class' => 'wpfl-submit-btn' ) );
		echo '</div>';
	}

	private function render_page_header( $title, $description = '', $help_url = '' ) {
		?>
		<div class="wpfl-header">
			<div class="wpfl-logo">
				<span class="dashicons dashicons-performance"></span>
				<div class="wpfl-logo-text">
					<div class="wpfl-title-wrap">
						<h1><?php echo esc_html( $title ); ?></h1>
						<?php if ( defined( 'FASTLAYER_VERSION' ) ) : ?>
							<span class="wpfl-version-pill"><?php echo esc_html__( 'v', 'fastlayer' ) . esc_html( FASTLAYER_VERSION ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $description ) : ?>
						<p class="wpfl-page-description"><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="wpfl-header-actions">
				<div class="wpfl-view-mode-switch" id="wpfl-view-mode-switch" role="group" aria-label="<?php esc_attr_e( 'Interface complexity mode', 'fastlayer' ); ?>">
					<button type="button" class="wpfl-view-mode-btn is-active" data-wpfl-view-mode="beginner" title="<?php esc_attr_e( 'Beginner View: Hides complex code/regex fields for a clean, easy setup', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-smiley" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Beginner', 'fastlayer' ); ?></span>
					</button>
					<button type="button" class="wpfl-view-mode-btn" data-wpfl-view-mode="pro" title="<?php esc_attr_e( 'Pro View: Shows all advanced exclusion and fine-tuning controls', 'fastlayer' ); ?>">
						<span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Pro', 'fastlayer' ); ?></span>
					</button>
				</div>
				<button type="button" class="wpfl-cmd-trigger" id="wpfl-cmd-trigger" data-wpfl-cmd-open aria-label="<?php esc_attr_e( 'Quick Search & Command Palette (Ctrl+K)', 'fastlayer' ); ?>">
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
						<button type="submit" class="wpfl-header-action wpfl-header-undo-btn" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: relative time ago */ __( 'Undo Last Change (Restore snapshot from %s ago)', 'fastlayer' ), $backup_age ) ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: relative time ago */ __( 'Undo Last Change (Restore snapshot from %s ago)', 'fastlayer' ), $backup_age ) ); ?>">
							<span class="dashicons dashicons-backup" aria-hidden="true"></span>
						</button>
					</form>
				<?php endif; ?>
				<button type="button" class="wpfl-header-action wpfl-theme-toggle" data-wpfl-theme-toggle aria-label="<?php esc_attr_e( 'Switch colour scheme', 'fastlayer' ); ?>" title="<?php esc_attr_e( 'Colour scheme', 'fastlayer' ); ?>">
					<span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span>
				</button>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer-advanced' ) ); ?>" class="wpfl-header-action" title="<?php esc_attr_e( 'Quick settings', 'fastlayer' ); ?>">
					<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
				</a>
			</div>
		</div>
		<?php
		$this->render_conflict_detector_banner();
		$this->render_page_navigation();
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
						'action_url'   => admin_url( 'admin.php?page=wp-fastlayer-cache' ),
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
						'action_url'   => admin_url( 'admin.php?page=wp-fastlayer-cache' ),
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
					'action_url'   => admin_url( 'admin.php?page=wp-fastlayer-cache' ),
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
				'message'      => __( 'Safe Mode is enabled, so FastLayer skips JS Defer, Async, Smart Delay, and CSS/JS Combine for all local theme and plugin files. Turn Safe Mode OFF in JS Settings and only exclude individual scripts if needed.', 'fastlayer' ),
				'action_url'   => admin_url( 'admin.php?page=wp-fastlayer-js' ),
				'action_label' => __( 'Open JS Settings', 'fastlayer' ),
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
				'action_url'   => admin_url( 'admin.php?page=wp-fastlayer-css' ),
				'action_label' => __( 'Open CSS Settings', 'fastlayer' ),
				'action_icon'  => 'dashicons-editor-code',
			);
		}

		return $conflicts;
	}

	/**
	 * Scans active plugins, runtime cache blockers, and conflicting settings and displays top banners.
	 */
	private function render_conflict_detector_banner() {
		$conflicts = self::get_detected_conflicts();
		if ( empty( $conflicts ) ) {
			return;
		}

		foreach ( $conflicts as $conflict ) :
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
				'label'       => __( 'Safe Mode (Balanced)', 'fastlayer' ),
				'badge'       => __( '100% Theme Compatible', 'fastlayer' ),
				'description' => __( 'Page caching, preloading, Instant Click (0ms), HTML/CSS/JS minification, Safe JS Defer, Font Swap & Preconnect, Heartbeat throttling, and WebP without aggressive script delaying.', 'fastlayer' ),
				'highlights'  => array(
					__( 'Page Cache + Preload + Instant Click (0ms)', 'fastlayer' ),
					__( 'HTML/CSS/JS Minify + Safe JS Defer + WebP', 'fastlayer' ),
					__( 'Font Swap & Preconnect + Heartbeat Control (60s)', 'fastlayer' ),
				),
				'settings'    => $safe,
			),
			'recommended' => array(
				'label'       => __( 'Aggressive (Recommended)', 'fastlayer' ),
				'badge'       => __( '★ Best for 95+ PageSpeed', 'fastlayer' ),
				'description' => __( 'Golden configuration: Page Cache, Smart JS Delay (interaction trigger), Non-Blocking CSS Delivery, Auto Critical CSS, Smart LCP Preload, Typography Engine, and WooCommerce Turbo.', 'fastlayer' ),
				'highlights'  => array(
					__( 'Smart JS Delay + Non-Blocking CSS + Auto Critical CSS', 'fastlayer' ),
					__( 'Smart LCP Preload + Google/Elementor Font Swap', 'fastlayer' ),
					__( 'WooCommerce Turbo (Disable Cart Fragments & Bloat)', 'fastlayer' ),
				),
				'settings'    => $recommended,
			),
			'extreme'     => array(
				'label'       => __( 'Extreme Turbo (Max 100/100)', 'fastlayer' ),
				'badge'       => __( 'Maximum Acceleration', 'fastlayer' ),
				'description' => __( 'All Recommended optimizations plus Smart Unused CSS Engine (RUCSS), CSS Combination, Inline Critical CSS, and Progressive LQIP Blur Image Placeholders for maximum Core Web Vitals scores.', 'fastlayer' ),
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
			wp_safe_redirect( add_query_arg( 'import_error', 'missing', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- $_FILES is an upload descriptor, not request text; every field used below is validated (error code, extension, is_uploaded_file(), size cap).
		$file = $_FILES['fastlayer_settings_file'];

		if ( ! is_array( $file ) || ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		// Only a genuine upload is read: a request that forges the $_FILES
		// array must not be able to point the importer at an arbitrary path.
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'upload_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		// A settings export is a few kilobytes. The cap keeps a large upload
		// from being read into memory by an admin request.
		if ( (int) $file['size'] > 2 * MB_IN_BYTES ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'too_large', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		$mime_type = wp_check_filetype( $file['name'] );
		if ( 'json' !== $mime_type['ext'] ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_type', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'read_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		$content = file_get_contents( $file['tmp_name'] );
		if ( false === $content ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'read_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		$decoded = json_decode( $content, true, 16 );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $decoded ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_json', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		// Accept both wrapper format { plugin, version, settings } and raw settings array.
		$imported_settings = isset( $decoded['settings'] ) && is_array( $decoded['settings'] )
			? $decoded['settings']
			: $decoded;

		if ( ! is_array( $imported_settings ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 'invalid_settings', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		// Verify SHA-256 integrity checksum when present in the export wrapper.
		if ( isset( $decoded['checksum'] ) && is_string( $decoded['checksum'] ) && '' !== $decoded['checksum'] ) {
			$settings_json     = wp_json_encode( $imported_settings );
			$expected_checksum = is_string( $settings_json ) ? hash( 'sha256', 'fastlayer-export-v1|' . $settings_json ) : '';
			if ( '' === $expected_checksum || ! hash_equals( $expected_checksum, $decoded['checksum'] ) ) {
				wp_safe_redirect( add_query_arg( 'import_error', 'checksum_mismatch', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
				exit;
			}
		}

		$defaults  = Bootstrap::get_default_options();
		$sanitized = $defaults;

		$checkbox_fields = array(
			'enable_cache',
			'enable_cache_gzip',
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
			wp_safe_redirect( add_query_arg( 'import_error', 'save_failed', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
			exit;
		}

		Bootstrap::write_static_config( $sanitized );
		Page_Cache::get_instance()->clear_all_cache();

		wp_safe_redirect( add_query_arg( 'import_success', '1', admin_url( 'admin.php?page=wp-fastlayer-import-export' ) ) );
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

		$api_endpoint = add_query_arg(
			array(
				'url'      => rawurlencode( $site_url ),
				'strategy' => $strategy,
				'category' => 'performance',
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);

		$response = wp_remote_get(
			$api_endpoint,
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
			$api_error = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Unable to retrieve audit score from Google.', 'fastlayer' );
			wp_send_json_error( array( 'message' => $api_error ), 500 );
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

		wp_send_json_success( $cached_result );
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
				'url'       => $item['url'],
				'is_cached' => $item['is_cached'],
				'in_queue'  => $item['in_queue'],
			);
		}

		$queue_remaining = max( 0, $discovered_total - $actual_cached );

		// If all discovered URLs are cached on disk, mark preload job as fully completed.
		if ( $discovered_total > 0 && $actual_cached >= $discovered_total ) {
			$percent         = 100;
			$queue_remaining = 0;
			if ( isset( $state['status'] ) && in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
				$state['status']      = 'completed';
				$state['processed']   = $discovered_total;
				$state['total']       = $discovered_total;
				$state['queue']       = array();
				$state['finished_at'] = time();
				$state['message']     = __( 'All discovered pages are fully warmed and cached in high-speed static HTML.', 'fastlayer' );
				update_option( 'fastlayer_preload_state', $state );
			}
		} else {
			$percent = ( $discovered_total > 0 ) ? min( 100, round( ( $actual_cached / $discovered_total ) * 100 ) ) : 0;
		}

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

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-cdn' ) );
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

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-cdn' ) );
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

			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-cdn' ) );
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

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-cdn' ) );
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

		wp_safe_redirect( add_query_arg( 'image_debug_report', 'generated', admin_url( 'admin.php?page=wp-fastlayer-cdn' ) ) );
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
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-css&critical_css=generated' ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-css&critical_css=error' ) );
		exit;
	}

	public function bulk_generate_webp() {
		check_admin_referer( 'fastlayer_bulk_webp_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		if ( ! $this->is_bulk_webp_generation_enabled() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-media' ) );
			exit;
		}

		$webp = Webp::get_instance();
		if ( ! $webp->is_webp_supported() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-media&webp_bulk=unsupported' ) );
			exit;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- large bulk operation legitimately needs the default time limit lifted; guarded by function_exists( 'set_time_limit' ).
		}

		$count = $webp->bulk_generate_webp();
		if ( $count > 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-media&webp_bulk=success&count=' . absint( $count ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-media&webp_bulk=error' ) );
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
		$home_url = home_url( '/' );
		$response = wp_safe_remote_get( $home_url, array( 'timeout' => 30 ) );

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$body = wp_remote_retrieve_body( $response );
		if ( empty( $body ) ) {
			return '';
		}

		preg_match_all( '/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $body, $matches );
		if ( empty( $matches[0] ) ) {
			return '';
		}

		$raw_css = '';
		foreach ( $matches[0] as $link_tag ) {
			if ( preg_match( '/href=["\']([^"\']+)["\']/', $link_tag, $href_match ) ) {
				$stylesheet_url = esc_url_raw( $href_match[1] );
				if ( $this->is_internal_url( $stylesheet_url ) ) {
					$path = $this->url_to_path( $stylesheet_url );
					if ( $path && is_file( $path ) && is_readable( $path ) && 'css' === strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
						$raw_css .= file_get_contents( $path ) . "\n";
					}
				}
			}

			if ( strlen( $raw_css ) > 80000 ) {
				break;
			}
		}

		// Also check inline style blocks on home page
		preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $body, $inline_matches );
		if ( ! empty( $inline_matches[1] ) ) {
			foreach ( $inline_matches[1] as $inline_block ) {
				$raw_css .= $inline_block . "\n";
			}
		}

		if ( empty( $raw_css ) ) {
			return '';
		}

		// Strip comments
		$raw_css = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $raw_css );

		// Extract prioritized above-the-fold selectors (reset, header, nav, hero, typography, layout, page builders)
		$critical_rules    = array();
		$critical_patterns = array(
			'/@font-face\s*\{[^}]+\}/i',
			'/@keyframes\s+[a-zA-Z0-9_-]+\s*\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/i',
			'/:root\s*\{[^}]+\}/i',
			'/(?:html|body|\*)\s*\{[^}]+\}/i',
			'/(?:header|\.site-header|\.header|nav|\.nav|\.navigation|\.navbar|#site-navigation|\.main-navigation|\.site-branding|\.custom-logo)[^{]*\{[^}]+\}/i',
			'/(?:\.hero|#hero|\.banner|\.featured|\.container|\.site-content|\.main-content|#main|\.wrap|\.content-area)[^{]*\{[^}]+\}/i',
			'/(?:h1|h2|h3|\.entry-title|\.page-title|\.post-title)[^{]*\{[^}]+\}/i',
			'/(?:\.elementor-section|\.elementor-container|\.elementor-row|\.elementor-column|\.elementor-widget|\.elementor-top-section|\.elementor-section-wrap|\.elementor-heading-title|\.elementor-widget-heading|\.elementor-widget-image|\.elementor-nav-menu|\.elementor-button|\.e-con|\.e-con-inner|\.e-con-boxed|\.e-con-full)[^{]*\{[^}]+\}/i',
			'/(?:\.wp-block-columns|\.wp-block-column|\.wp-block-cover|\.wp-block-group|\.wp-block-heading|\.wp-block-image|\.wp-block-navigation|\.wp-block-buttons|\.wp-site-blocks|\.is-layout-flow|\.is-layout-flex|\.is-layout-constrained|\.wp-block-post-title|\.wp-block-site-logo|\.wp-block-site-title)[^{]*\{[^}]+\}/i',
			'/(?:\.et_pb_section|\.et_pb_row|\.et_pb_column|\.et_pb_text|\.et_pb_fullwidth_header|\.et_pb_image|\.et_pb_button|\.et_pb_module|\.et_pb_section_first|\.et_pb_row_inner|#main-header|#top-header|\.et_header_style_left|\.et_header_style_centered)[^{]*\{[^}]+\}/i',
			'/(?:\.vc_row|\.wpb_row|\.vc_column|\.vc_column_container|\.vc_column-inner|\.vc_row-fluid|\.vc_row-has-fill|\.vc_custom_[0-9]+|\.wpb_wrapper|\.wpb_heading|\.wpb_single_image|\.vc_btn|\.vc_custom_heading)[^{]*\{[^}]+\}/i',
			'/(?:\.fl-row|\.fl-row-content|\.fl-col|\.fl-col-group|\.fl-module|\.fl-heading|\.fl-photo|\.fl-page-header|\.fl-node-[a-z0-9]+)[^{]*\{[^}]+\}/i',
			'/(?:\.brx-section|\.brx-container|\.brxe-heading|\.brxe-text-basic|\.brxe-image|\.brxe-nav-menu|\.ct-section|\.ct-section-inner-wrap|\.ct-headline|\.oxy-header|\.oxy-nav-menu)[^{]*\{[^}]+\}/i',
			'/(?:\.uagb-container|\.uagb-columns|\.uagb-column|\.kt-blocks-row|\.kt-row-layout|\.kt-row-column|\.kt-blocks-header|\.gb-container|\.gb-grid-wrapper|\.gb-grid-column|\.gb-headline|\.ast-container|\.ast-builder-header)[^{]*\{[^}]+\}/i',
		);

		foreach ( $critical_patterns as $pattern ) {
			if ( preg_match_all( $pattern, $raw_css, $extracted ) ) {
				foreach ( $extracted[0] as $rule ) {
					$rule = trim( $rule );
					if ( ! empty( $rule ) && ! in_array( $rule, $critical_rules, true ) ) {
						$critical_rules[] = $rule;
					}
				}
			}
		}

		$final_css = implode( "\n", $critical_rules );

		// If specific patterns matched less than 1500 chars, append foundational rules from raw CSS
		if ( strlen( $final_css ) < 1500 ) {
			$final_css .= "\n" . substr( $raw_css, 0, 15000 );
		}

		$final_css = preg_replace( '/\s+/', ' ', $final_css );
		return trim( substr( $final_css, 0, 35000 ) );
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
				'db_cleanup_default'                   => __( 'Clean Now', 'fastlayer' ),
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
		$state = Page_Cache::get_instance()->get_preload_state();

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
				<div id="wpfl-preload-progress-fill" style="background:linear-gradient(90deg, #4f46e5, #06b6d4);height:100%;width:<?php echo esc_attr( $percentage ); ?>%;transition:width 0.4s ease;border-radius:10px;"></div>
			</div>
			<?php if ( '' !== $message ) : ?>
				<p data-wpfl-preload-message><?php echo esc_html( $message ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $errors ) ) : ?>
				<details data-wpfl-preload-errors>
					<summary><?php esc_html_e( 'Pages that could not be warmed', 'fastlayer' ); ?></summary>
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

	public function render_dashboard() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			\fastlayer_debug_log( 'WP FastLayer: render_dashboard called.' );
		}
		$options             = get_option( $this->option_name, array() );
		$cache_stats         = $this->get_cache_stats();
		$cache_notice        = isset( $_GET['cache'] ) ? sanitize_text_field( wp_unslash( $_GET['cache'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$css_js_cache_notice = isset( $_GET['css_js_cache'] ) ? sanitize_text_field( wp_unslash( $_GET['css_js_cache'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$preset_notice       = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$presets             = $this->get_performance_presets();
		$active_preset       = $this->detect_active_preset( $options );
		?>
		<div class="wrap wpfl-wrap">
			<?php $this->render_preload_result_notice(); ?>
			<?php $this->render_preload_status_panel(); ?>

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

			<?php $this->render_page_header( 'FastLayer', '', '' ); ?>


			<div class="wpfl-dashboard">
				<div class="wpfl-dashboard-main">
					<div class="wpfl-stats-grid">
						<div class="wpfl-stat-card">
							<div class="wpfl-stat-icon wpfl-stat-icon-primary">
								<span class="dashicons dashicons-admin-page"></span>
							</div>
							<div class="wpfl-stat-content">
								<div class="wpfl-stat-value" id="wpfl-stat-cached-pages-count"><?php echo esc_html( number_format( $cache_stats['files'] ) ); ?></div>
								<p><?php esc_html_e( 'Cached Pages', 'fastlayer' ); ?></p>
								<span class="wpfl-stat-subtext"><?php esc_html_e( 'Static HTML Cache', 'fastlayer' ); ?></span>
							</div>
						</div>
						<div class="wpfl-stat-card">
							<div class="wpfl-stat-icon wpfl-stat-icon-info">
								<span class="dashicons dashicons-database"></span>
							</div>
							<div class="wpfl-stat-content">
								<div class="wpfl-stat-value" id="wpfl-stat-cache-size-val"><?php echo esc_html( size_format( $cache_stats['size'] ) ); ?></div>
								<p><?php esc_html_e( 'Cache Storage', 'fastlayer' ); ?></p>
								<span class="wpfl-stat-subtext"><?php esc_html_e( 'Disk space used', 'fastlayer' ); ?></span>
							</div>
						</div>
						<div class="wpfl-stat-card">
							<div class="wpfl-stat-icon wpfl-stat-icon-warning">
								<span class="dashicons dashicons-clock"></span>
							</div>
							<div class="wpfl-stat-content">
								<div class="wpfl-stat-value"><?php echo esc_html( $options['cache_expiration'] ?? 10 ); ?>h</div>
								<p><?php esc_html_e( 'Cache Lifetime', 'fastlayer' ); ?></p>
								<span class="wpfl-stat-subtext"><?php esc_html_e( 'Auto-clears after TTL', 'fastlayer' ); ?></span>
							</div>
						</div>
						<div class="wpfl-stat-card">
							<div class="wpfl-stat-icon wpfl-stat-icon-success">
								<span class="dashicons dashicons-shield-alt"></span>
							</div>
							<div class="wpfl-stat-content">
								<div class="wpfl-stat-value"><?php echo isset( $options['enable_cache'] ) && '1' === (string) $options['enable_cache'] ? esc_html__( 'Active', 'fastlayer' ) : esc_html__( 'Inactive', 'fastlayer' ); ?></div>
								<p><?php esc_html_e( 'Engine Status', 'fastlayer' ); ?></p>
								<span class="wpfl-stat-subtext"><?php echo isset( $options['enable_cache'] ) && '1' === (string) $options['enable_cache'] ? esc_html__( 'Serving static hits', 'fastlayer' ) : esc_html__( 'Bypassing cache', 'fastlayer' ); ?></span>
							</div>
						</div>
					</div>

					<?php $this->render_optimization_health_card( $options ); ?>

					<div class="wpfl-presets-section" id="wpfl-presets-section">
						<div class="wpfl-presets-header">
							<div class="wpfl-presets-header-title">
								<span class="dashicons dashicons-superhero"></span>
								<h2><?php esc_html_e( 'One-Click Performance Presets', 'fastlayer' ); ?></h2>
							</div>
							<p><?php esc_html_e( 'Instantly activate tailored performance profiles. Your custom exclusions, CDN, and ImageKit endpoints remain safely untouched.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-presets-grid">
							<?php foreach ( $presets as $preset_key => $preset_data ) : ?>
								<?php $is_active_preset = ( $active_preset === $preset_key ); ?>
								<div class="wpfl-preset-card <?php echo 'recommended' === $preset_key ? 'wpfl-preset-card-featured' : ''; ?> <?php echo $is_active_preset ? 'wpfl-preset-card-active' : ''; ?>">
									<div class="wpfl-preset-top">
										<span class="wpfl-preset-badge"><?php echo esc_html( $preset_data['badge'] ); ?></span>
										<?php if ( $is_active_preset ) : ?>
											<span class="wpfl-preset-active-pill"><span class="dashicons dashicons-yes"></span></span>
										<?php endif; ?>
									</div>
									<h3><?php echo esc_html( $preset_data['label'] ); ?></h3>
									<p class="wpfl-preset-desc"><?php echo esc_html( $preset_data['description'] ); ?></p>
									<ul class="wpfl-preset-highlights">
										<?php foreach ( $preset_data['highlights'] as $highlight ) : ?>
											<li><span class="dashicons dashicons-saved"></span> <?php echo esc_html( $highlight ); ?></li>
										<?php endforeach; ?>
									</ul>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-preset-form">
										<input type="hidden" name="action" value="fastlayer_apply_preset">
										<input type="hidden" name="preset" value="<?php echo esc_attr( $preset_key ); ?>">
										<?php wp_nonce_field( 'fastlayer_apply_preset_nonce' ); ?>
										<button type="submit" class="wpfl-btn <?php echo 'recommended' === $preset_key ? 'wpfl-btn-primary' : 'wpfl-btn-secondary'; ?> wpfl-preset-btn" data-preset="<?php echo esc_attr( $preset_key ); ?>" data-preset-name="<?php echo esc_attr( $preset_data['label'] ); ?>" data-preset-desc="<?php echo esc_attr( $preset_data['description'] ); ?>" data-preset-highlights="<?php echo esc_attr( wp_json_encode( $preset_data['highlights'] ) ); ?>" data-is-active="<?php echo $is_active_preset ? '1' : '0'; ?>">
											<span class="dashicons dashicons-performance"></span>
											<?php echo $is_active_preset ? esc_html__( 'Re-apply Preset', 'fastlayer' ) : esc_html__( 'Apply Preset', 'fastlayer' ); ?>
										</button>
									</form>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<div class="wpfl-dashboard-sidebar">
					<?php
					$site_url_for_test = home_url( '/' );
					$pagespeed_url     = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $site_url_for_test );
					$gtmetrix_url      = 'https://gtmetrix.com/';
					?>
					<!-- Google PageSpeed Insights Real-Time Card -->
					<div class="wpfl-sidebar-card wpfl-pagespeed-card">
						<div class="wpfl-sidebar-card-header">
							<svg class="wpfl-btn-icon-svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
									<path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
									<path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
									<path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
									<path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
								</svg>
							<h3><?php esc_html_e( 'Google PageSpeed Insights', 'fastlayer' ); ?></h3>
						</div>
						<p class="wpfl-sidebar-subtext"><?php esc_html_e( 'Audit real-world Core Web Vitals and mobile/desktop performance directly from Google.', 'fastlayer' ); ?></p>

						<?php
						$last_audit_mobile  = get_option( 'fastlayer_pagespeed_last_audit_mobile', array() );
						$last_audit_desktop = get_option( 'fastlayer_pagespeed_last_audit_desktop', array() );
						$has_audit          = ! empty( $last_audit_mobile['score'] ) || ! empty( $last_audit_desktop['score'] );
						$active_score       = ! empty( $last_audit_mobile['score'] ) ? (int) $last_audit_mobile['score'] : ( ! empty( $last_audit_desktop['score'] ) ? (int) $last_audit_desktop['score'] : null );
						$checked_time       = ! empty( $last_audit_mobile['checked_at'] ) ? $last_audit_mobile['checked_at'] : ( ! empty( $last_audit_desktop['checked_at'] ) ? $last_audit_desktop['checked_at'] : '' );
						?>

						<div class="wpfl-pagespeed-display" id="wpfl-pagespeed-display">
							<div class="wpfl-pagespeed-score-box">
								<div class="wpfl-pagespeed-ring" id="wpfl-pagespeed-ring">
									<svg viewBox="0 0 36 36" class="wpfl-pagespeed-ring-svg">
										<path class="wpfl-pagespeed-ring-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
										<path class="wpfl-pagespeed-ring-fill" id="wpfl-pagespeed-ring-fill" stroke-dasharray="<?php echo $active_score ? esc_attr( $active_score . ', 100' ) : '0, 100'; ?>" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
										<text x="18" y="20.5" class="wpfl-pagespeed-ring-text" id="wpfl-pagespeed-ring-text"><?php echo $active_score ? esc_html( $active_score ) : '--'; ?></text>
									</svg>
								</div>
								<div class="wpfl-pagespeed-score-meta">
									<strong id="wpfl-pagespeed-status-label"><?php echo $active_score ? ( $active_score >= 90 ? esc_html__( 'Good Performance', 'fastlayer' ) : esc_html__( 'Needs Optimization', 'fastlayer' ) ) : esc_html__( 'No Audit Yet', 'fastlayer' ); ?></strong>
									<span id="wpfl-pagespeed-strategy-label"><?php echo $checked_time ? sprintf( /* translators: %s: date/time */ esc_html__( 'Last tested: %s', 'fastlayer' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $checked_time ) ) ) ) : esc_html__( 'Official Google API (Free)', 'fastlayer' ); ?></span>
								</div>
							</div>

							<div class="wpfl-pagespeed-metrics" id="wpfl-pagespeed-metrics" <?php echo ! $has_audit ? 'style="display:none;"' : ''; ?>>
								<div class="wpfl-metric-pill">
									<small>FCP</small>
									<span id="wpfl-metric-fcp"><?php echo esc_html( $last_audit_mobile['fcp'] ?? '--' ); ?></span>
								</div>
								<div class="wpfl-metric-pill">
									<small>LCP</small>
									<span id="wpfl-metric-lcp"><?php echo esc_html( $last_audit_mobile['lcp'] ?? '--' ); ?></span>
								</div>
								<div class="wpfl-metric-pill">
									<small>CLS</small>
									<span id="wpfl-metric-cls"><?php echo esc_html( $last_audit_mobile['cls'] ?? '--' ); ?></span>
								</div>
							</div>
						</div>

						<div class="wpfl-pagespeed-actions">
							<button type="button" class="wpfl-btn wpfl-btn-primary wpfl-btn-block" id="wpfl-run-pagespeed-btn">
								<svg class="wpfl-btn-icon-svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
									<path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
									<path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
									<path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
									<path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
								</svg>
								<span><?php esc_html_e( 'Run Live PageSpeed Audit', 'fastlayer' ); ?></span>
							</button>
							<a href="<?php echo esc_url( 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( '/' ) ) ); ?>" target="_blank" rel="noopener noreferrer" class="wpfl-btn wpfl-btn-ghost wpfl-btn-block">
								<span class="dashicons dashicons-external"></span>
								<span><?php esc_html_e( 'Google Insights Report', 'fastlayer' ); ?></span>
							</a>
						</div>
					</div><div class="wpfl-sidebar-card">
						<div class="wpfl-sidebar-card-header">
							<span class="dashicons dashicons-performance"></span>
							<h3><?php esc_html_e( 'Cache Engine Details', 'fastlayer' ); ?></h3>
						</div>
						<div class="wpfl-pagespeed-metrics">
							<div class="wpfl-metric-pill">
								<small><?php esc_html_e( 'HTML', 'fastlayer' ); ?></small>
								<span><?php echo esc_html( number_format_i18n( (int) ( $cache_stats['html_files'] ?? 0 ) ) ); ?></span>
							</div>
							<div class="wpfl-metric-pill">
								<small><?php esc_html_e( 'Gzip (.gz)', 'fastlayer' ); ?></small>
								<span><?php echo esc_html( number_format_i18n( (int) ( $cache_stats['gzip_files'] ?? 0 ) ) ); ?></span>
							</div>
							<div class="wpfl-metric-pill">
								<small><?php esc_html_e( 'Mobile Split', 'fastlayer' ); ?></small>
								<span><?php echo ( ! empty( $options['enable_mobile_cache'] ) && '1' === (string) $options['enable_mobile_cache'] ) ? esc_html__( 'On', 'fastlayer' ) : esc_html__( 'Off', 'fastlayer' ); ?></span>
							</div>
						</div>
						<p class="wpfl-sidebar-subtext" style="margin-top:10px;">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: Pre-compressed gzip state, 2: Browser cache state. */
									__( 'Pre-compressed Gzip: %1$s | Browser Cache Rules: %2$s', 'fastlayer' ),
									( ! empty( $options['enable_cache_gzip'] ) && '1' === (string) $options['enable_cache_gzip'] ) ? __( 'Enabled', 'fastlayer' ) : __( 'Disabled', 'fastlayer' ),
									( ! empty( $options['enable_browser_cache'] ) && '1' === (string) $options['enable_browser_cache'] ) ? __( 'Enabled', 'fastlayer' ) : __( 'Disabled', 'fastlayer' )
								)
							);
							?>
						</p>
					</div><div class="wpfl-quick-actions">
						<div class="wpfl-sidebar-card-header">
							<span class="dashicons dashicons-flash"></span>
							<h2><?php esc_html_e( 'Quick Actions', 'fastlayer' ); ?></h2>
						</div>
						<p class="wpfl-sidebar-subtext"><?php esc_html_e( 'Instantly purge cached files or prime page discovery.', 'fastlayer' ); ?></p>
						<div class="wpfl-action-buttons">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" id="wpfl-purge-cache-form">
								<input type="hidden" name="action" value="fastlayer_clear_cache">
								<?php wp_nonce_field( 'fastlayer_clear_cache_nonce', 'fastlayer_clear_cache_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-danger wpfl-btn-block wpfl-btn-animated-action wpfl-btn-purge-action" id="wpfl-btn-purge-cache" data-default-text="<?php esc_attr_e( 'Purge All Cache', 'fastlayer' ); ?>">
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
										<span class="wpfl-btn-label"><?php esc_html_e( 'Purge All Cache', 'fastlayer' ); ?></span>
									</span>
									<span class="wpfl-particle-stage"></span>
								</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" id="wpfl-preload-cache-form">
								<input type="hidden" name="action" value="fastlayer_manual_preload">
								<?php wp_nonce_field( 'fastlayer_preload_nonce', 'fastlayer_preload_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-secondary wpfl-btn-block wpfl-btn-animated-action wpfl-btn-preload-action" id="wpfl-btn-preload-cache" data-default-text="<?php esc_attr_e( 'Warm Cache (Preload)', 'fastlayer' ); ?>">
									<span class="wpfl-btn-progress-track"><span class="wpfl-btn-progress-bar"></span></span>
									<span class="wpfl-btn-content">
										<span class="wpfl-preload-icon-wrap">
											<svg class="wpfl-preload-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
												<polyline points="23 4 23 10 17 10"></polyline>
												<polyline points="1 20 1 14 7 14"></polyline>
												<path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
											</svg>
										</span>
										<span class="wpfl-btn-label"><?php esc_html_e( 'Warm Cache (Preload)', 'fastlayer' ); ?></span>
									</span>
									<span class="wpfl-particle-stage"></span>
								</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to restore default safe settings? This will resolve any frontend script or styling conflicts.', 'fastlayer' ) ); ?>');">
								<input type="hidden" name="action" value="fastlayer_reset_safe_mode">
								<?php wp_nonce_field( 'fastlayer_reset_safe_mode_nonce' ); ?>
								<button type="submit" class="wpfl-btn wpfl-btn-ghost wpfl-btn-block">
									<span class="dashicons dashicons-shield"></span>
									<?php esc_html_e( 'Restore Safe Settings', 'fastlayer' ); ?>
								</button>
							</form>
						</div>
					</div>
				</div>
			</div>
			<?php $this->render_preset_modal(); ?>
			<?php $this->render_onboarding_modal(); ?>
		</div>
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
					'page'       => 'wp-fastlayer-addons',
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

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-addons' ) );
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

		wp_safe_redirect( admin_url( 'admin.php?page=wp-fastlayer-addons' ) );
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
					'page'         => 'wp-fastlayer-fonts',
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
					'page'          => 'wp-fastlayer-fonts',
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
					'page'          => 'wp-fastlayer-css',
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
					'page'          => 'wp-fastlayer-fonts',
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
					'page'           => 'wp-fastlayer-tools',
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Add-ons & Proxy Integrations', 'fastlayer' ), __( 'Connect Cloudflare, Varnish reverse proxy purging, and browser Speculation Rules.', 'fastlayer' ) ); ?>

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

				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>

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
							<input type="text" id="cloudflare_zone_id" name="<?php echo esc_attr( $this->option_name ); ?>[cloudflare_zone_id]" value="<?php echo esc_attr( $options['cloudflare_zone_id'] ?? '' ); ?>" class="regular-text code" placeholder="32-character hex Zone ID">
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
							<input type="text" id="varnish_host" name="<?php echo esc_attr( $this->option_name ); ?>[varnish_host]" value="<?php echo esc_attr( $options['varnish_host'] ?? '127.0.0.1' ); ?>" class="regular-text code" placeholder="127.0.0.1">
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
							<select id="speculation_mode" name="<?php echo esc_attr( $this->option_name ); ?>[speculation_mode]">
								<option value="prefetch" <?php selected( $options['speculation_mode'] ?? 'prefetch', 'prefetch' ); ?>><?php esc_html_e( 'Prefetch — Conservative (Recommended, zero analytics side effects)', 'fastlayer' ); ?></option>
								<option value="prerender" <?php selected( $options['speculation_mode'] ?? 'prefetch', 'prerender' ); ?>><?php esc_html_e( 'Prerender — Conservative (Opt-in, instant navigation)', 'fastlayer' ); ?></option>
							</select>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>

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
		<div id="wpfl-onboarding-modal" class="wpfl-preset-modal is-open" role="dialog" aria-modal="true" aria-labelledby="wpfl-onboarding-title">
			<div class="wpfl-preset-modal-backdrop" data-wpfl-onboarding-dismiss="1"></div>
			<div class="wpfl-preset-modal-dialog" style="max-width:560px;">
				<div class="wpfl-preset-modal-header">
					<h3 id="wpfl-onboarding-title"><?php esc_html_e( 'Welcome to FastLayer — Quick Setup', 'fastlayer' ); ?></h3>
					<button type="button" class="wpfl-modal-close" data-wpfl-onboarding-dismiss="1" aria-label="<?php esc_attr_e( 'Close setup wizard', 'fastlayer' ); ?>">&times;</button>
				</div>
				<div class="wpfl-preset-modal-body">
					<div class="wpfl-onboarding-step" data-step="1">
						<p><?php esc_html_e( 'Every optimization in FastLayer starts off by default so nothing surprises your site. Choose a starting profile (you can undo with 1 click at any time):', 'fastlayer' ); ?></p>
						<div style="display:grid;gap:10px;margin-top:14px;">
							<button type="button" class="wpfl-btn wpfl-btn-secondary wpfl-onboarding-choose" data-preset="safe">
								<strong><?php esc_html_e( 'Safe Mode', 'fastlayer' ); ?></strong> — <?php esc_html_e( 'Page Cache + Minify + Safe Defer (zero layout risk)', 'fastlayer' ); ?>
							</button>
							<button type="button" class="wpfl-btn wpfl-btn-primary wpfl-onboarding-choose" data-preset="recommended">
								<strong><?php esc_html_e( 'Recommended Mode', 'fastlayer' ); ?></strong> — <?php esc_html_e( 'Page Cache + Preload + Smart JS Delay + WebP + Lazy Load', 'fastlayer' ); ?>
							</button>
							<button type="button" class="wpfl-btn wpfl-btn-ghost" data-wpfl-onboarding-dismiss="1">
								<?php esc_html_e( 'Skip — I will configure options manually', 'fastlayer' ); ?>
							</button>
						</div>
					</div>
					<div class="wpfl-onboarding-step" data-step="2" style="display:none;">
						<p id="wpfl-onboarding-status"><?php esc_html_e( 'Applying your selected performance profile and priming the cache...', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-onboarding-step" data-step="3" style="display:none;">
						<p><strong><?php esc_html_e( 'All set!', 'fastlayer' ); ?></strong> <?php esc_html_e( 'Open your homepage in a private/logged-out browser window and check the Network tab for X-Cache-Status: HIT.', 'fastlayer' ); ?></p>
						<div style="display:flex;gap:10px;margin-top:14px;">
							<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer" class="wpfl-btn wpfl-btn-primary"><?php esc_html_e( 'Verify Homepage Cache HIT', 'fastlayer' ); ?></a>
							<button type="button" class="wpfl-btn wpfl-btn-secondary" data-wpfl-onboarding-dismiss="1"><?php esc_html_e( 'Go to Dashboard', 'fastlayer' ); ?></button>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Cache Settings', 'fastlayer' ), __( 'Manage page caching and preload behavior for your site.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
					<div class="wpfl-section">
						<h2>Page Cache</h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_cache', $options['enable_cache'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Page Caching</span>
							</label>
							<p class="description">Cache your pages to serve static HTML files to your visitors, reducing the load on your server.</p>
						</div>
						<div class="wpfl-field">
							<label for="cache_expiration">Cache Expiration (hours)</label>
							<input type="number" id="cache_expiration" name="<?php echo esc_attr( $this->option_name ); ?>[cache_expiration]" value="<?php echo esc_attr( $options['cache_expiration'] ?? 10 ); ?>" min="1" max="720">
							<p class="description">How long the cache files should be kept before being automatically cleared.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_cache_gzip', $options['enable_cache_gzip'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Pre-Compressed Gzip Cache (.html.gz)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Store a pre-compressed .html.gz copy alongside each cached page so supported browsers receive compressed HTML with zero on-the-fly CPU overhead.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_mobile_cache', $options['enable_mobile_cache'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Separate Cache Files for Mobile Devices', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Create dedicated cache entries for mobile visitors (automatically active when ImageKit CDN is enabled). Emits Vary: User-Agent and s-maxage=0 so edge proxies never mix mobile and desktop HTML.', 'fastlayer' ); ?></p>
						</div>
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
									<?php $this->render_toggle_input( 'enable_browser_cache', $options['enable_browser_cache'] ?? 0 ); ?>
									<span class="wpfl-toggle-slider"></span>
									<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Browser Caching (.htaccess Expires & Cache-Control)', 'fastlayer' ); ?></span>
								</label>
								<p class="description"><?php esc_html_e( 'Adds safe <IfModule mod_expires.c> and Cache-Control headers for static CSS, JS, images, and fonts (1 year) while keeping HTML uncached in browsers (0 seconds). Removed automatically on deactivation.', 'fastlayer' ); ?></p>
							</div>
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
						<h2>Cache Preloading</h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_preload', $options['enable_preload'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Cache Preloading</span>
							</label>
							<p class="description">Automatically preload the cache after it's been cleared. This simulates a visit to your site to create the cache files.</p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>Instant Click / Speculative Loading <?php echo wp_kses_post( $this->render_help_icon( 'Prefetches pages in background when users hover over internal links, resulting in 0ms instant page loads.' ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_instant_click', $options['enable_instant_click'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Instant Click (0ms Navigation)</span>
							</label>
							<p class="description">Intelligently pre-fetches internal pages when a visitor hovers over or touches a link. Admin, checkout, and logout links are automatically bypassed for safety.</p>
						</div>
					</div>

					<?php $this->render_preload_result_notice(); ?>
					<?php $this->render_preload_status_panel(); ?>

					<?php $this->render_save_bar(); ?>
				</form>

				<?php
				$debug_trace        = get_transient( 'fastlayer_cache_debug_trace' );
				$debug_test         = get_transient( 'fastlayer_cache_debug_test_result' );
				$cache_dir          = Bootstrap::resolve_cache_dir( FASTLAYER_CACHE_DIR );
				$cache_dir_writable = is_dir( $cache_dir ) && wp_is_writable( $cache_dir );
				?>

				<div class="wpfl-section wpfl-debug-panel" style="margin-top:15px; padding-bottom:40px;">
					<h2>Temporary Cache Debug</h2>
					<p>This panel is for temporary diagnostics only. It displays the last cache flow trace and allows a direct filesystem test.</p>
					<?php if ( ! is_array( $debug_trace ) ) : ?>
						<p class="description wpfl-text-danger">
							<strong>Cache decision tracing is currently off.</strong>
							That is the default: tracing writes a row on every single page view, so it stays disabled until you need it.
							Enable <em>Debug Mode</em> under <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-fastlayer-advanced' ) ); ?>">Advanced Rules</a>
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
								<td><?php echo $cache_dir_writable ? '<span class="wpfl-text-success">Yes</span>' : '<span class="wpfl-text-danger">No</span>'; ?></td>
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
	 * Renders the dedicated Cache Analytics & Real-Time Warming page (NitroPack style).
	 */
	public function render_cache_warmup_page() {
		$cache_stats = $this->get_cache_stats();
		$preload     = Page_Cache::get_instance();
		$state       = $preload->sync_stale_preload_state();

		$status    = isset( $state['status'] ) ? sanitize_key( $state['status'] ) : 'idle';
		$total     = isset( $state['total'] ) ? (int) $state['total'] : 0;
		$processed = isset( $state['processed'] ) ? (int) $state['processed'] : 0;
		$failed    = isset( $state['failed'] ) ? (int) $state['failed'] : 0;
		$is_active = $preload->is_preload_job_active( $state );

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
		$queue_remaining = max( 0, $discovered - $actual_cached );

		// Calculate progress / coverage strictly based on actual cached status
		if ( $discovered > 0 && $actual_cached >= $discovered ) {
			$progress_pct    = 100;
			$queue_remaining = 0;
			$is_active       = false;
			$status          = 'completed';
		} elseif ( $is_active && $total > 0 ) {
			$progress_pct = ( $discovered > 0 ) ? min( 100, round( ( $actual_cached / $discovered ) * 100 ) ) : 0;
		} else {
			$progress_pct = ( $discovered > 0 ) ? min( 100, round( ( $actual_cached / $discovered ) * 100 ) ) : 0;
		}

		if ( $is_active ) {
			$status_badge_text  = ( 'queued' === $status ) ? __( 'Queue Starting...', 'fastlayer' ) : __( 'Warming Pages Live...', 'fastlayer' );
			$status_badge_class = 'is-warming';
		} elseif ( $progress_pct >= 90 ) {
			$status_badge_text  = __( 'Fully Optimized & Warm', 'fastlayer' );
			$status_badge_class = 'is-optimal';
		} elseif ( $cached_count > 0 ) {
			$status_badge_text  = __( 'Partially Warmed', 'fastlayer' );
			$status_badge_class = 'is-partial';
		} elseif ( in_array( $status, array( 'failed', 'stopped', 'completed_with_errors' ), true ) ) {
			$status_badge_text  = ( 'stopped' === $status ) ? __( 'Warming Paused / Stopped', 'fastlayer' ) : __( 'Caching Blocked / Errors', 'fastlayer' );
			$status_badge_class = 'is-partial';
		} else {
			$status_badge_text  = __( 'Idle / Ready to Warm', 'fastlayer' );
			$status_badge_class = 'is-idle';
		}

		$discovered_urls = $this->get_warmup_discovered_urls_list();
		?>
		<div class="wrap wpfl-wrap" id="wpfl-warmup-dashboard" data-is-active="<?php echo $is_active ? '1' : '0'; ?>">
			<?php $this->render_page_header( __( 'Cache Analytics & Real-Time Warming', 'fastlayer' ), __( 'Real-time static cache inspection, discovered URL coverage, and background cache warming engine.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<!-- Live Real-Time Warming Controller Card -->
				<div class="wpfl-warmup-hero-card">
					<div class="wpfl-warmup-hero-header">
						<div class="wpfl-warmup-hero-titles">
							<div class="wpfl-warmup-badge-wrap">
								<span class="wpfl-warmup-status-badge <?php echo esc_attr( $status_badge_class ); ?>" id="wpfl-warmup-badge">
									<span class="wpfl-warmup-pulse-dot"></span>
									<span id="wpfl-warmup-status-text"><?php echo esc_html( $status_badge_text ); ?></span>
								</span>
								<span class="wpfl-warmup-coverage-label" id="wpfl-warmup-coverage-label">
									<?php
									/* translators: %s: percentage */
									printf( esc_html__( '%s%% Cache Coverage', 'fastlayer' ), esc_html( (string) $progress_pct ) );
									?>
								</span>
							</div>
							<h2 id="wpfl-warmup-hero-headline">
								<?php
								if ( $is_active ) {
									esc_html_e( 'Background Preload Warming In Progress', 'fastlayer' );
								} else {
									esc_html_e( 'Static HTML Cache & Speed Delivery', 'fastlayer' );
								}
								?>
							</h2>
							<p id="wpfl-warmup-hero-desc">
								<?php
								if ( $is_active ) {
									if ( $failed > 0 && 0 === $actual_cached ) {
										/* translators: 1: processed count, 2: total count, 3: failed count */
										printf( esc_html__( 'Processed %1$s of %2$s URLs (0 cached on disk, %3$s blocked/failed).', 'fastlayer' ), esc_html( (string) $processed ), esc_html( (string) $total ), esc_html( (string) $failed ) );
									} else {
										/* translators: 1: cached count, 2: discovered count, 3: processed count, 4: total count */
										printf( esc_html__( 'Warmed %1$s of %2$s discovered URLs (%3$s of %4$s processed). Continuing in background.', 'fastlayer' ), esc_html( (string) $actual_cached ), esc_html( (string) $discovered ), esc_html( (string) $processed ), esc_html( (string) $total ) );
									}
								} elseif ( ! empty( $state['message'] ) && in_array( $status, array( 'failed', 'stopped', 'completed_with_errors' ), true ) ) {
									echo esc_html( (string) $state['message'] );
									if ( ! empty( $state['errors'][0]['reason'] ) ) {
										echo ' (' . esc_html( (string) $state['errors'][0]['reason'] ) . ')';
									}
								} else {
									/* translators: 1: cached count, 2: discovered count */
									printf( esc_html__( '%1$s of %2$s public pages are cached in high-speed static HTML ready for instant delivery.', 'fastlayer' ), esc_html( (string) $cached_count ), esc_html( (string) $discovered ) );
								}
								?>
							</p>
						</div>

						<div class="wpfl-warmup-hero-actions">
							<button type="button" class="wpfl-btn wpfl-btn-primary" id="wpfl-warmup-start-btn" <?php disabled( $is_active ); ?>>
								<span class="dashicons dashicons-update" aria-hidden="true"></span>
								<span id="wpfl-warmup-start-text"><?php echo $is_active ? esc_html__( 'Warming in Progress...', 'fastlayer' ) : esc_html__( 'Start Cache Warming', 'fastlayer' ); ?></span>
							</button>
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
						<span id="wpfl-warmup-queue-msg">
							<?php
							if ( $is_active ) {
								/* translators: %s: pending count */
								printf( esc_html__( '%s URLs queued for warming', 'fastlayer' ), esc_html( (string) $queue_remaining ) );
							} else {
								/* translators: %s: pending count */
								printf( esc_html__( '%s pages pending warm-up', 'fastlayer' ), esc_html( (string) $queue_remaining ) );
							}
							?>
						</span>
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
							<span class="wpfl-warmup-kpi-hint"><?php esc_html_e( 'Serving 0ms static HTML', 'fastlayer' ); ?></span>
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
								<?php if ( empty( $discovered_urls ) ) : ?>
									<tr>
										<td colspan="5"><?php esc_html_e( 'No published pages discovered yet.', 'fastlayer' ); ?></td>
									</tr>
								<?php else : ?>
									<?php foreach ( $discovered_urls as $item ) : ?>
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
												<?php if ( $item['is_cached'] ) : ?>
													<span class="wpfl-badge wpfl-badge-cached">
														<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
														<?php esc_html_e( 'Cached (0ms)', 'fastlayer' ); ?>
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
									<option value="10">10</option>
									<option value="25" selected="selected">25</option>
									<option value="50">50</option>
									<option value="100">100</option>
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

		$page_cache    = Page_Cache::get_instance();
		$preload_state = $page_cache->get_preload_state();
		$queue         = ( isset( $preload_state['queue'] ) && is_array( $preload_state['queue'] ) ) ? $preload_state['queue'] : array();

		// Homepage
		$home_url  = trailingslashit( home_url( '/' ) );
		$is_cached = $page_cache->is_url_cached( $home_url );
		$items[]   = array(
			'title'         => __( 'Homepage', 'fastlayer' ),
			'url'           => $home_url,
			'relative_path' => '/',
			'type'          => __( 'Homepage', 'fastlayer' ),
			'is_cached'     => $is_cached,
			'in_queue'      => in_array( $home_url, $queue, true ),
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
				'in_queue'      => in_array( $url, $queue, true ),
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
					'in_queue'      => in_array( $cat_url, $queue, true ),
					'modified_time' => __( 'Archive', 'fastlayer' ),
				);
			}
		}

		return $items;
	}

	public function render_html_page() {
		$this->render_css_page();
	}

	public function render_css_page() {
		$options     = get_option( $this->option_name, array() );
		$rucss_stats = Optimizer::get_rucss_cache_stats();
		?>
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'HTML & CSS Optimization', 'fastlayer' ), __( 'Minify HTML output, optimize CSS delivery, combine stylesheets, and manage Critical CSS.', 'fastlayer' ), '#' ); ?>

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
				?>
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'HTML Optimization', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( __( 'Minify HTML output, strip unnecessary comments, and collapse whitespace to reduce document transfer size.', 'fastlayer' ) ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_minify', $options['enable_minify'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Enable HTML Minification', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Minify HTML output by removing comments and whitespace from HTML pages.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_html_remove_comments', $options['enable_html_remove_comments'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Remove HTML Comments', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Remove HTML comments from the page output. This includes comments that are not critical for site rendering.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_html_remove_whitespace', $options['enable_html_remove_whitespace'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Remove HTML Whitespace', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Collapse extra whitespace in HTML output to reduce page size.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_html_preserve_gutenberg_comments', $options['enable_html_preserve_gutenberg_comments'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Preserve Gutenberg Block Comments', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Keep Gutenberg block comments like <!-- wp:paragraph --> so block markup remains intact.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>CSS Minification <?php echo wp_kses_post( $this->render_help_icon( 'Minify CSS removes whitespace and comments to reduce file size and speed up CSS delivery.' ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_minify_css', $options['enable_minify_css'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Minify CSS Files</span>
							</label>
							<p class="description">Minify CSS files to reduce their size and improve page load time.</p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>CSS File Optimization <?php echo wp_kses_post( $this->render_help_icon( 'Optimize delivery, combine, and inline CSS while excluding files as needed for compatibility.' ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_css_delivery', $options['enable_css_delivery'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Optimize CSS Delivery</span>
							</label>
							<p class="description">Optimize CSS delivery by preloading styles and loading them non-blocking. This improves rendering while keeping compatibility with dynamic CSS.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_css_remove_unused', $options['enable_css_remove_unused'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Remove Unused CSS</span>
							</label>
							<p class="description">Attempt to reduce unused CSS by using critical CSS and optimized delivery. Keep this enabled only if you have custom critical CSS in place.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_smart_gutenberg_css_optimization', $options['enable_smart_gutenberg_css_optimization'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Smart Gutenberg CSS Optimization</span>
							</label>
							<p class="description">Unload unused Gutenberg block CSS on pages that do not use block editor styles.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_display', $options['enable_google_fonts_display'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Optimize Google Fonts Display</span>
							</label>
							<p class="description">Append display=swap to Google Fonts URLs for safe text font loading, while skipping Material Icons and symbols.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_css_combine', $options['enable_css_combine'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Combine CSS Files</span>
							</label>
							<p class="description">Combine multiple CSS files into a single file to reduce HTTP requests while preserving media-specific styles.</p>
							<p class="description" style="color: #b45309; font-weight: 500;">&#9888; <strong>High Risk / Advanced:</strong> On modern HTTP/2 and HTTP/3 hosts, combining CSS is not recommended and can break page builder layouts (Elementor, Divi). Elementor post styles and icon fonts are automatically protected.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_css_remove_comments', $options['enable_css_remove_comments'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Remove CSS Comments</span>
							</label>
							<p class="description">Remove comments from CSS files to further reduce file size.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_css_inline', $options['enable_css_inline'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Inline Critical CSS</span>
							</label>
							<p class="description">Inline critical CSS above the fold for faster perceived page load time.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_critical_css', $options['enable_critical_css'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Critical CSS</span>
							</label>
							<p class="description">Inline the critical CSS needed for above-the-fold rendering to speed up the first paint.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_auto_critical_css', $options['enable_auto_critical_css'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Auto Critical CSS Generator (Lighthouse 100)</span>
							</label>
							<p class="description">Automatically generates and optimizes above-the-fold critical CSS across all page builders (Gutenberg, Elementor, Divi, WPBakery, Beaver Builder, Bricks, Oxygen, Spectra, Kadence) if no custom CSS is provided, eliminating render-blocking resources.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_rucss', $options['enable_rucss'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Smart Unused CSS Engine (RUCSS)</span>
							</label>
							<p class="description">Scan rendered HTML output in real time and automatically prune unused CSS rules, reducing overall stylesheet size by up to 80%.</p>
						</div>
						<div class="wpfl-field">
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
							<label for="rucss_exclusions">RUCSS Exclusions</label>
							<textarea id="rucss_exclusions" name="<?php echo esc_attr( $this->option_name ); ?>[rucss_exclusions]" rows="3"><?php echo esc_textarea( $options['rucss_exclusions'] ?? '' ); ?></textarea>
							<p class="description">Specify selectors, class fragments or keywords to keep exempt from unused CSS pruning (one per line, e.g. .is-active, .modal-open).</p>
						</div>
						<div class="wpfl-field">
							<label for="critical_css_custom">Custom Critical CSS</label>
							<textarea id="critical_css_custom" name="<?php echo esc_attr( $this->option_name ); ?>[critical_css_custom]" rows="8"><?php echo esc_textarea( $options['critical_css_custom'] ?? '' ); ?></textarea>
							<p class="description">Paste your critical CSS here. You can also generate a homepage sample to get started.</p>
						</div>
						<div class="wpfl-field">
							<button type="button" class="wpfl-btn wpfl-btn-secondary" onclick="document.getElementById('wp-fastlayer-generate-critical-css-form').submit();"><?php echo esc_html__( 'Generate Critical CSS Sample', 'fastlayer' ); ?></button>
						</div>
						<div class="wpfl-field">
							<label for="exclude_css_files">Excluded CSS Files</label>
							<textarea id="exclude_css_files" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_css_files]" rows="5"><?php echo esc_textarea( $options['exclude_css_files'] ?? '' ); ?></textarea>
							<p class="description">Specify URLs of CSS files to be excluded from minification (one per line).<br>Internal: The domain part of the URL will be stripped automatically. Use (.*).css wildcards to exclude all CSS files located at a specific path.<br>3rd Party: Use either the full URL path or only the domain name, to exclude external CSS.</p>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>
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
		$font_count         = ! empty( trim( $preload_fonts_list ) ) ? count( array_filter( array_map( 'trim', explode( "\n", $preload_fonts_list ) ) ) ) : 0;
		$local_fonts_stats  = Optimizer::get_local_fonts_stats();
		?>
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Fonts & Typography', 'fastlayer' ), __( 'Eliminate render-blocking webfont delays, preconnect Google Fonts, and enforce font-display: swap for Elementor & custom fonts.', 'fastlayer' ), '#' ); ?>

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
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>

					<!-- FastLayer typography status banner -->
					<div class="wpfl-fonts-hero-banner">
						<div class="wpfl-fonts-hero-content">
							<div class="wpfl-fonts-hero-badge">
								<span class="dashicons dashicons-editor-textcolor"></span>
								<span><?php esc_html_e( 'FastLayer Typography Engine', 'fastlayer' ); ?></span>
							</div>
							<h2><?php esc_html_e( 'Zero Webfont Latency & Instant Text Rendering', 'fastlayer' ); ?></h2>
							<p><?php esc_html_e( 'Webfonts often cause up to 1,100ms+ of render delay and layout shifts (CLS). FastLayer loads fonts in parallel with HTML, auto-injects font-display: swap, and preconnects font CDNs for instantaneous First Contentful Paint.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-fonts-hero-stats">
							<div class="wpfl-fonts-stat-card">
								<span class="wpfl-fonts-stat-val">1,100ms+</span>
								<span class="wpfl-fonts-stat-label"><?php esc_html_e( 'Est. Speed Savings', 'fastlayer' ); ?></span>
							</div>
							<div class="wpfl-fonts-stat-card">
								<span class="wpfl-fonts-stat-val"><?php echo esc_html( (string) $font_count ); ?></span>
								<span class="wpfl-fonts-stat-label"><?php esc_html_e( 'Preloaded Fonts', 'fastlayer' ); ?></span>
							</div>
						</div>
					</div>

					<!-- SECTION 1: Google Fonts Turbo-Engine -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-google"></span>
							<?php esc_html_e( 'Google Fonts Turbo-Engine', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_display', $options['enable_google_fonts_display'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enforce font-display: swap on Google Fonts', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Appends display=swap to Google Fonts requests so the browser displays fallback text immediately while the custom webfont downloads in the background.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_preconnect', $options['enable_google_fonts_preconnect'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Preconnect to Google Fonts (fonts.gstatic.com)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Performs early DNS lookups, TLS negotiation, and TCP handshakes to Google Fonts CDNs ahead of stylesheet discovery, saving 100ms–300ms on mobile devices.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_google_fonts_combine', $options['enable_google_fonts_combine'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Combine Multiple Google Fonts Requests', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Merges multiple non-icon Google Fonts CSS2 stylesheets on a page into a single combined request.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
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
							<textarea id="dns_prefetch_list" name="<?php echo esc_attr( $this->option_name ); ?>[dns_prefetch_list]" rows="3" class="large-text code" placeholder="//cdn.example.com&#10;//www.googletagmanager.com"><?php echo esc_textarea( $options['dns_prefetch_list'] ?? '' ); ?></textarea>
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

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_local_font_display_swap', $options['enable_local_font_display_swap'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Auto-Inject font-display: swap for All @font-face Rules', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Scans all inline style blocks and processed CSS files to guarantee that any theme or plugin @font-face declaration without font-display automatically receives font-display: swap.', 'fastlayer' ); ?></p>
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
							<?php esc_html_e( 'Critical Webfonts Preload Hub (Eliminates 1,110ms Delay)', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_preload_fonts', $options['enable_preload_fonts'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Critical Webfont Preloading', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Injects <link rel="preload" as="font" crossorigin> into the document <head>. Fonts are downloaded in parallel with initial HTML, ensuring they are ready before first paint.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="wpfl-preload-fonts-list"><?php esc_html_e( 'Font URLs to Preload (One URL per line):', 'fastlayer' ); ?></label>
							<textarea id="wpfl-preload-fonts-list" name="<?php echo esc_attr( $this->option_name ); ?>[preload_fonts_list]" rows="5" class="large-text code" style="min-height: 120px; font-family: monospace; font-size: 13px;" placeholder="/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-solid-900.woff2&#10;/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-brands-400.woff2"><?php echo esc_textarea( $preload_fonts_list ); ?></textarea>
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

					<?php $this->render_save_bar(); ?>
				</form>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'JavaScript Optimization', 'fastlayer' ), __( 'Minify and defer/async JavaScript to reduce render-blocking.', 'fastlayer' ), '#' ); ?>

			<div class="wpfl-tab-content">
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
					<div class="wpfl-section">
						<h2>JavaScript Minification <?php echo wp_kses_post( $this->render_help_icon( 'Minify JS by removing comments and whitespace to reduce file size and speed up page load.' ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_minify_js', $options['enable_minify_js'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Minify JavaScript Files</span>
							</label>
							<p class="description">Minify JavaScript files to reduce their size and improve page load time.</p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>JavaScript File Optimization <?php echo wp_kses_post( $this->render_help_icon( 'Control combination, defer, and exclusions for JavaScript files to avoid render-blocking and compatibility issues.' ) ); ?></h2>
						<div class="wpfl-field">
							<label for="exclude_js_files">Excluded JavaScript Files</label>
							<textarea id="exclude_js_files" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_js_files]" rows="5"><?php echo esc_textarea( $options['exclude_js_files'] ?? '' ); ?></textarea>
							<p class="description">Specify URLs of JavaScript files to be excluded from minification and concatenation (one per line).<br>/wp-content/themes/some-theme/(.*).js<br>Internal: The domain part of the URL will be stripped automatically. Use (.*).js wildcards to exclude all JS files located at a specific path.<br>3rd Party: Use either the full URL path or only the domain name, to exclude external JS.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_combine', $options['enable_js_combine'] ?? 0, '', isset( $options['enable_js_defer'] ) && '1' === (string) $options['enable_js_defer'] ? 'disabled' : '' ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Combine JavaScript Files</span>
							</label>
							<p class="description">Combine multiple JavaScript files into a single file to reduce HTTP requests. For compatibility and best results, this option is disabled when delay javascript execution is enabled.</p>
							<p class="description" style="color: #b45309; font-weight: 500;">&#9888; <strong>High Risk / Advanced:</strong> On modern HTTP/2 and HTTP/3 hosts, combining JS is not needed and may cause script execution timing errors. Core jQuery and Elementor are automatically excluded.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_remove_comments', $options['enable_js_remove_comments'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Remove JavaScript Comments</span>
							</label>
							<p class="description">Remove comments from JavaScript files to further reduce file size.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_defer', $options['enable_js_defer'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Defer JavaScript Loading</span>
							</label>
							<p class="description">Load JavaScript deferred eliminates render-blocking JS on your site and can improve load time.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_async', $options['enable_js_async'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Load JavaScript Asynchronously</span>
							</label>
							<p class="description">Use async loading for eligible scripts to improve execution speed. Safe mode and exclusions are still respected.</p>
							<p class="description" style="color: #b45309; font-weight: 500;">&#9888; <strong>Notice:</strong> Asynchronous loading runs scripts out of order as soon as they download. Core jQuery and page builders are automatically protected.</p>
						</div>
						<div class="wpfl-field">
							<label for="exclude_js_defer">Excluded JavaScript Files</label>
							<textarea id="exclude_js_defer" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_js_defer]" rows="5"><?php echo esc_textarea( $options['exclude_js_defer'] ?? '' ); ?></textarea>
							<p class="description">Specify URLs or keywords of JavaScript files to be excluded from defer (one per line). Click &ldquo;Details &amp; Examples&rdquo; below for ready-to-use compatibility exclusions.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_safe_mode', $options['enable_js_safe_mode'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Safe Mode</span>
							</label>
							<p class="description">Safe Mode prevents all internal scripts from being delayed.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_smart_delay', $options['enable_js_smart_delay'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Smart JS Delay</span>
							</label>
							<p class="description">Delay only eligible non-critical scripts until the first user interaction. This mode keeps critical dependencies, Elementor, WooCommerce checkout/cart, and navigation scripts running immediately.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_delay_inline', $options['enable_js_delay_inline'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Delay Raw HTML Third-Party Scripts (GTM, GA4, Pixels, Chat)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Extends Smart JS Delay to raw inline and hardcoded <script> tags matching safe analytics/marketing patterns. Cookie consent scripts, JSON-LD, and document.write() scripts are strictly protected.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_delay_click_replay', $options['enable_js_delay_click_replay'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Replay First Non-Link Click After Delayed Scripts Load', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Captures the first click on interactive buttons/menus while delayed scripts initialize and replays it cleanly once loaded. Standard links and form submissions always execute immediately.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label for="smart_js_delay_inline_patterns"><?php esc_html_e( 'Additional Raw Script Delay Patterns', 'fastlayer' ); ?></label>
							<textarea id="smart_js_delay_inline_patterns" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_inline_patterns]" rows="3"><?php echo esc_textarea( $options['smart_js_delay_inline_patterns'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Optional additional substrings (one per line) for raw HTML <script> tags you want delayed until user interaction.', 'fastlayer' ); ?></p>
						</div>
						<div class="wpfl-field">
							<label for="smart_js_delay_timeout">Smart Delay Timeout Fallback (ms)</label>
							<input type="number" id="smart_js_delay_timeout" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_timeout]" value="<?php echo esc_attr( $options['smart_js_delay_timeout'] ?? '6000' ); ?>" min="1000" max="15000" step="100">
							<p class="description">If no interaction happens, delayed scripts are restored automatically after this timeout.</p>
						</div>
						<div class="wpfl-field">
							<label for="smart_js_delay_exclusions">Smart Delay Exclusions</label>
							<textarea id="smart_js_delay_exclusions" name="<?php echo esc_attr( $this->option_name ); ?>[smart_js_delay_exclusions]" rows="5"><?php echo esc_textarea( $options['smart_js_delay_exclusions'] ?? '' ); ?></textarea>
							<p class="description">One pattern per line. Supports handle-based exclusions with handle:keyword, URL keywords, and regex patterns (for example /gtag|analytics/i or regex:/hotjar|clarity/i).</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_js_smart_delay_debug', $options['enable_js_smart_delay_debug'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Smart JS Delay Debug Mode</span>
							</label>
							<p class="description">Log delayed, excluded, and restored scripts with timing details in the browser console using the [WP FastLayer Delay] prefix.</p>
						</div>
						<div class="wpfl-field">
							<p class="description">One-click exclusions: When using the Delay JavaScript feature, you might notice some elements in the viewport take time to appear. If needed, add keywords or URLs for plugins, themes, analytics, payment processors, or other services below to ensure they are not delayed.</p>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Media Optimization', 'fastlayer' ), __( 'Configure WebP conversion and lazy-loading for images and media.', 'fastlayer' ) ); ?>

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
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
					<div class="wpfl-section">
						<h2>Image Optimization</h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_webp', $options['enable_webp'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Convert Images to WebP Format</span>
							</label>
							<p class="description">Automatically convert JPEG and PNG images to WebP format for better compression and faster loading.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_image_delivery', $options['enable_image_delivery'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Improve Image Delivery</span>
							</label>
							<p class="description">Serve optimized responsive image sizes and WebP variants based on frontend display dimensions.</p>
						</div>
						<div class="wpfl-field">
							<label for="webp_quality">WebP Quality</label>
							<input type="number" id="webp_quality" name="<?php echo esc_attr( $this->option_name ); ?>[webp_quality]" value="<?php echo esc_attr( $options['webp_quality'] ?? 80 ); ?>" min="50" max="100">
							<p class="description">Choose the WebP quality level for new image conversions. Higher values preserve more detail.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_progressive_image_loading', $options['enable_progressive_image_loading'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Progressive Image Loading</span>
							</label>
							<p class="description">Use local LQIP placeholders for smoother transitions while optimized images load.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lqip_placeholders', $options['enable_lqip_placeholders'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Generate LQIP Placeholders</span>
							</label>
							<p class="description">Create tiny blurred WebP placeholders for local images during upload and bulk conversion.</p>
						</div>
						<div class="wpfl-field">
							<label for="lqip_width">LQIP Width</label>
							<input type="number" id="lqip_width" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_width]" value="<?php echo esc_attr( $options['lqip_width'] ?? 40 ); ?>" min="20" max="80">
							<p class="description">Set the placeholder width in pixels for low-resolution blurred previews.</p>
						</div>
						<div class="wpfl-field">
							<label for="lqip_quality">LQIP Quality</label>
							<input type="number" id="lqip_quality" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_quality]" value="<?php echo esc_attr( $options['lqip_quality'] ?? 25 ); ?>" min="1" max="50">
							<p class="description">Lower values reduce placeholder file size while preserving basic blur shapes.</p>
						</div>
						<div class="wpfl-field">
							<label for="lqip_blur_intensity">Placeholder Blur Strength</label>
							<input type="number" id="lqip_blur_intensity" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_blur_intensity]" value="<?php echo esc_attr( $options['lqip_blur_intensity'] ?? 20 ); ?>" min="0" max="50">
							<p class="description">Control the blur effect applied to the low-quality placeholder background.</p>
						</div>
						<div class="wpfl-field">
							<label for="lqip_fade_duration">Placeholder Fade Duration (ms)</label>
							<input type="number" id="lqip_fade_duration" name="<?php echo esc_attr( $this->option_name ); ?>[lqip_fade_duration]" value="<?php echo esc_attr( $options['lqip_fade_duration'] ?? 250 ); ?>" min="0" max="1000">
							<p class="description">Define the transition duration used for image loading placeholders.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_smart_lcp_optimization', $options['enable_smart_lcp_optimization'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Smart LCP Optimization</span>
							</label>
							<p class="description">Detect one primary above-the-fold LCP image or hero background and prioritize it safely without disabling lazyload globally.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lcp_preload', $options['enable_lcp_preload'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable LCP Preload Hint</span>
							</label>
							<p class="description">Add one preload hint only for the detected primary LCP image/background to improve discovery timing.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lcp_hero_background', $options['enable_lcp_hero_background'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Enable Hero Background LCP Support</span>
							</label>
							<p class="description">Allow hero and Elementor background-image sections near the top to be considered for single-image LCP preload.</p>
						</div>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_lcp_debug_mode', $options['enable_lcp_debug_mode'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label">Smart LCP Debug Mode</span>
							</label>
							<p class="description">Log detected LCP element, preload URL, and attribute decisions with the [WP FastLayer LCP] prefix.</p>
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
					<h2>Bulk WebP Generation</h2>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_bulk_webp_generation', $bulk_webp_enabled ? 1 : 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label">Enable Bulk WebP Generation</span>
						</label>
						<p class="description">Disable bulk WebP generation if your hosting environment, storage limits, or third-party image/CDN setup already handles optimization.</p>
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
									<span class="wpfl-webp-progress-percentage" id="wpfl-webp-progress-percentage">0%</span>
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
					<h2>Lazy Load Images</h2>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_lazyload', $options['enable_lazyload'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label">Enable Lazy Loading for Images</span>
						</label>
						<p class="description">Lazy load images across the entire page to improve load time by only loading off-screen images when they approach the viewport.</p>
					</div>
					<div class="wpfl-field">
						<label for="lazyload_mode"><?php esc_html_e( 'Image Lazy Load Mode', 'fastlayer' ); ?></label>
						<select id="lazyload_mode" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_mode]">
							<option value="native" <?php selected( $options['lazyload_mode'] ?? 'native', 'native' ); ?>><?php esc_html_e( 'Native Browser Lazy Load (Recommended — Best LCP & SEO)', 'fastlayer' ); ?></option>
							<option value="js" <?php selected( $options['lazyload_mode'] ?? 'native', 'js' ); ?>><?php esc_html_e( 'JavaScript IntersectionObserver (Legacy data-src / data-srcset)', 'fastlayer' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Native mode keeps real image src attributes intact for crawlers and no-JS browsers while deferring below-the-fold images.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label for="lazyload_skip_first"><?php esc_html_e( 'Skip First Above-the-Fold Images', 'fastlayer' ); ?></label>
						<input type="number" id="lazyload_skip_first" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_skip_first]" value="<?php echo esc_attr( $options['lazyload_skip_first'] ?? 2 ); ?>" min="0" max="10">
						<p class="description"><?php esc_html_e( 'Keep the first N eligible images eager so above-the-fold hero visuals paint immediately without harming LCP.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_lazyload_bg_images', $options['enable_lazyload_bg_images'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Lazy Load CSS Background Images', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Defers off-screen inline background-image styles until scrolled into view while keeping LCP hero backgrounds eager.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_image_dimensions', $options['enable_image_dimensions'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Add Missing Image Dimensions (Zero CLS)', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Automatically injects intrinsic width and height attributes onto local images missing dimensions to prevent Cumulative Layout Shift.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label for="lazyload_exclusions"><?php esc_html_e( 'Lazy Load Exclusions (One keyword or filename per line)', 'fastlayer' ); ?></label>
						<textarea id="lazyload_exclusions" name="<?php echo esc_attr( $this->option_name ); ?>[lazyload_exclusions]" rows="3"><?php echo esc_textarea( $options['lazyload_exclusions'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Images, iframes, videos, or backgrounds matching any keyword here are never lazy-loaded or replaced.', 'fastlayer' ); ?></p>
					</div>
				</div>

				<div class="wpfl-section">
					<h2>Lazy Load Iframes & Videos</h2>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_youtube_facade', $options['enable_youtube_facade'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Replace YouTube Iframes with Preview Facade', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Replaces heavy YouTube embeds with a lightweight thumbnail and play button; loads the real player iframe only when clicked.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_vimeo_facade', $options['enable_vimeo_facade'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label"><?php esc_html_e( 'Replace Vimeo Iframes with Preview Facade', 'fastlayer' ); ?></span>
						</label>
						<p class="description"><?php esc_html_e( 'Replaces Vimeo player embeds with a zero-request click-to-load facade until a visitor clicks Play.', 'fastlayer' ); ?></p>
					</div>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_lazyload_iframes', $options['enable_lazyload_iframes'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label">Enable Lazy Loading for Iframes</span>
						</label>
						<p class="description">Lazy load iframes (YouTube, Vimeo, etc.) to improve initial page load time.</p>
					</div>
					<div class="wpfl-field">
						<label class="wpfl-toggle">
							<?php $this->render_toggle_input( 'enable_lazyload_videos', $options['enable_lazyload_videos'] ?? 0 ); ?>
							<span class="wpfl-toggle-slider"></span>
							<span class="wpfl-toggle-label">Enable Lazy Loading for Videos</span>
						</label>
						<p class="description">Lazy load HTML5 videos to improve initial page load time.</p>
					</div>
				</div>

				<?php $this->render_save_bar(); ?>
			</form>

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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'CDN & Media Delivery', 'fastlayer' ), __( 'Accelerate global asset delivery and real-time image optimization with CDN and ImageKit.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>

					<!-- SECTION 1: Standard Static Asset CDN -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-cloud"></span>
							<?php echo esc_html__( 'Global CDN Integration (Static Assets)', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_cdn', $options['enable_cdn'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Enable CDN Replacement', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Automatically rewrite internal CSS, JavaScript, and font URLs to your external CDN hostname for reduced server load and faster global delivery.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="cdn_cname"><?php echo esc_html__( 'CDN Hostname / CNAME', 'fastlayer' ); ?></label>
							<input type="text" id="cdn_cname" name="<?php echo esc_attr( $this->option_name ); ?>[cdn_cname]" value="<?php echo esc_attr( $options['cdn_cname'] ?? '' ); ?>" placeholder="https://cdn.yourdomain.com">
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
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_imagekit_cdn', $options['enable_imagekit_cdn'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Enable ImageKit for Image Delivery', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Serve all your WordPress media uploads through ImageKit edge nodes with automatic compression and next-gen format conversion.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="imagekit_endpoint"><?php echo esc_html__( 'ImageKit URL Endpoint', 'fastlayer' ); ?></label>
							<input type="text" id="imagekit_endpoint" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_endpoint]" value="<?php echo esc_attr( $options['imagekit_endpoint'] ?? '' ); ?>" placeholder="https://ik.imagekit.io/your_endpoint" class="wpfl-imagekit-endpoint-input">
							<p class="description"><?php echo esc_html__( 'Found in your ImageKit Dashboard under "URL Endpoints" (e.g. https://ik.imagekit.io/your_name).', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="imagekit_origin_path_mode"><?php echo esc_html__( 'ImageKit Origin Path Mode', 'fastlayer' ); ?></label>
							<select id="imagekit_origin_path_mode" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_origin_path_mode]" class="wpfl-imagekit-origin-mode-select">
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

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_auto_quality', $options['imagekit_auto_quality'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Auto Quality Compression (q-auto)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Automatically optimizes image compression for minimal byte size while preserving visual quality.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_auto_format', $options['imagekit_auto_format'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Auto Format Delivery (WebP / AVIF)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Delivers next-gen WebP or AVIF formats automatically based on client browser support.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="imagekit_auto_format_mode"><?php echo esc_html__( 'Auto Format Mode', 'fastlayer' ); ?></label>
							<select id="imagekit_auto_format_mode" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_auto_format_mode]" class="wpfl-imagekit-origin-mode-select">
								<option value="f-auto" <?php selected( $options['imagekit_auto_format_mode'] ?? 'f-auto', 'f-auto' ); ?>><?php echo esc_html__( 'Standard Auto Format (f-auto)', 'fastlayer' ); ?></option>
								<option value="fm-auto" <?php selected( $options['imagekit_auto_format_mode'] ?? 'f-auto', 'fm-auto' ); ?>><?php echo esc_html__( 'Modern Format Negotiation (fm-auto) - Recommended', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php echo esc_html__( 'fm-auto provides advanced format negotiation with AVIF priority when supported by the visiting browser.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="imagekit_max_oversize_ratio"><?php echo esc_html__( 'Max Oversize Ratio', 'fastlayer' ); ?></label>
							<input type="number" id="imagekit_max_oversize_ratio" name="<?php echo esc_attr( $this->option_name ); ?>[imagekit_max_oversize_ratio]" value="<?php echo esc_attr( $max_oversize_ratio ); ?>" min="1" max="3" step="0.1" style="max-width: 140px;">
							<p class="description"><?php echo esc_html__( 'Capped transform width multiple compared to rendered display width. Prevents loading needlessly large images. Recommended: 1.5', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- SECTION 4: Diagnostics & Developer Tools -->
					<div class="wpfl-section">
						<h2>
							<span class="dashicons dashicons-admin-tools"></span>
							<?php echo esc_html__( 'Diagnostics & Developer Tools', 'fastlayer' ); ?>
						</h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_runtime_correction', $options['imagekit_runtime_correction'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Runtime Width Correction (WP_DEBUG)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'When WP_DEBUG is enabled, dynamically adjusts oversized ImageKit URLs before loading based on container dimensions.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'imagekit_debug_overlay', $options['imagekit_debug_overlay'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Frontend Image Inspection HUD Overlay (WP_DEBUG)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Displays an admin-only HUD over front-end images showing rendered width, transform width, and oversize factor.', 'fastlayer' ); ?></p>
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

					<?php $this->render_save_bar(); ?>
				</form>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Advanced Rules', 'fastlayer' ), __( 'Exclude URLs, cookies and user agents from caching for compatibility.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
					<div class="wpfl-section">
						<h2>Never Cache URLs</h2>
						<div class="wpfl-field">
							<label for="exclude_urls"><?php echo esc_html__( 'URLs to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_urls" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_urls]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_urls'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter URLs that should never be cached. One URL per line. You can use wildcards like /category/*', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>Never Cache Cookies</h2>
						<div class="wpfl-field">
							<label for="exclude_cookies"><?php echo esc_html__( 'Cookies to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_cookies" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_cookies]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_cookies'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter cookie names that should prevent caching when present. One cookie per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>Never Cache User Agents</h2>
						<div class="wpfl-field">
							<label for="exclude_user_agents"><?php echo esc_html__( 'User agents to never cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="exclude_user_agents" name="<?php echo esc_attr( $this->option_name ); ?>[exclude_user_agents]" rows="5" class="large-text"><?php echo esc_textarea( $options['exclude_user_agents'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Enter user agent strings that should never be cached. One user agent per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'Always Purge URLs', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label for="always_purge_urls"><?php echo esc_html__( 'URLs to purge on every post update (one per line)', 'fastlayer' ); ?></label>
							<textarea id="always_purge_urls" name="<?php echo esc_attr( $this->option_name ); ?>[always_purge_urls]" rows="5" class="large-text"><?php echo esc_textarea( $options['always_purge_urls'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'These URLs are purged whenever a post is saved. One URL or wildcard pattern (for example /blog/*) per line.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2><?php echo esc_html__( 'Cache Query Strings', 'fastlayer' ); ?></h2>
						<div class="wpfl-field">
							<label for="cache_query_strings"><?php echo esc_html__( 'Query string names that are safe to cache (one per line)', 'fastlayer' ); ?></label>
							<textarea id="cache_query_strings" name="<?php echo esc_attr( $this->option_name ); ?>[cache_query_strings]" rows="5" class="large-text"><?php echo esc_textarea( $options['cache_query_strings'] ?? '' ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Requests containing any other query string are not cached. Enter argument names only, without values.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<div class="wpfl-section">
						<h2>Debug Mode</h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'debug_mode', $options['debug_mode'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php echo esc_html__( 'Enable Debug Mode', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php echo esc_html__( 'Enable debug logging to troubleshoot caching issues. When enabled, the last cache decision (hit, miss, and the exact skip reason) is recorded for the Dashboard debug panel, and diagnostic events are written to the standard WordPress debug log.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Script Manager & Heartbeat Optimization page.
	 */
	public function render_tools_page() {
		$options           = get_option( $this->option_name, array() );
		$discovered_assets = get_option( 'fastlayer_discovered_assets', array() );
		$discovered_js     = ( is_array( $discovered_assets ) && ! empty( $discovered_assets['scripts'] ) && is_array( $discovered_assets['scripts'] ) ) ? $discovered_assets['scripts'] : array();
		$discovered_css    = ( is_array( $discovered_assets ) && ! empty( $discovered_assets['styles'] ) && is_array( $discovered_assets['styles'] ) ) ? $discovered_assets['styles'] : array();
		$disabled_scripts  = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $options['disabled_scripts_list'] ?? '' ) ) ) );
		$disabled_styles   = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) ( $options['disabled_styles_list'] ?? '' ) ) ) );
		?>
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Script Manager & Heartbeat', 'fastlayer' ), __( 'Asset CleanUp style script dequeueing and WordPress Heartbeat API frequency control.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
				if ( isset( $_GET['assets_scanned'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect notice flag from our own admin-post handler.
					$assets_found = absint( wp_unslash( $_GET['assets_scanned'] ) );
					echo '<div class="notice notice-success wpfastlayer-notice"><p>' . esc_html(
						sprintf(
							/* translators: %d: number of discovered script and style handles. */
							__( 'Scanned homepage and discovered %d enqueued script/style handle(s). Check handles below to mark them for dequeue.', 'fastlayer' ),
							$assets_found
						)
					) . '</p></div>';
				}
				?>
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>

					<!-- Heartbeat Control Section -->
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'WordPress Heartbeat Control', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( 'The WordPress Heartbeat API uses AJAX requests to keep admin sessions alive and sync post locks, but creates unnecessary server load on the frontend.' ) ); ?></h2>
						<div class="wpfl-field">
							<label for="heartbeat_control"><?php esc_html_e( 'Heartbeat Behavior', 'fastlayer' ); ?></label>
							<select id="heartbeat_control" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_control]">
								<option value="modify" <?php selected( $options['heartbeat_control'] ?? 'modify', 'modify' ); ?>><?php esc_html_e( 'Reduce Frequency (Recommended - 60s)', 'fastlayer' ); ?></option>
								<option value="disable" <?php selected( $options['heartbeat_control'] ?? '', 'disable' ); ?>><?php esc_html_e( 'Disable Completely', 'fastlayer' ); ?></option>
								<option value="default" <?php selected( $options['heartbeat_control'] ?? '', 'default' ); ?>><?php esc_html_e( 'Default WordPress Behavior (15s)', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Slow down or disable WordPress background AJAX polling to dramatically reduce CPU usage on your web server.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="heartbeat_frontend_behavior"><?php esc_html_e( 'Frontend Heartbeat', 'fastlayer' ); ?></label>
							<select id="heartbeat_frontend_behavior" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_frontend_behavior]">
								<option value="disable" <?php selected( $options['heartbeat_frontend_behavior'] ?? 'disable', 'disable' ); ?>><?php esc_html_e( 'Disable on Frontend (Recommended)', 'fastlayer' ); ?></option>
								<option value="modify" <?php selected( $options['heartbeat_frontend_behavior'] ?? '', 'modify' ); ?>><?php esc_html_e( 'Follow Global Frequency', 'fastlayer' ); ?></option>
								<option value="default" <?php selected( $options['heartbeat_frontend_behavior'] ?? '', 'default' ); ?>><?php esc_html_e( 'Default WordPress Behavior', 'fastlayer' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Frontend visitors rarely need the Heartbeat API. Disabling it on public pages frees server resources for actual page generation.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="heartbeat_frequency"><?php esc_html_e( 'Heartbeat Interval (Seconds)', 'fastlayer' ); ?></label>
							<input type="number" id="heartbeat_frequency" name="<?php echo esc_attr( $this->option_name ); ?>[heartbeat_frequency]" value="<?php echo esc_attr( $options['heartbeat_frequency'] ?? '60' ); ?>" min="15" max="120" step="5" class="small-text">
							<p class="description"><?php esc_html_e( 'Heartbeat tick interval in seconds (default WordPress interval is 15s; 60s is recommended to save 75% server queries).', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- Script & Style Dequeue Manager Section -->
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'Asset CleanUp & Script Manager', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( 'Disable bloated JavaScript files or unused stylesheets from loading across the entire frontend to instantly improve page load speed and Lighthouse score.' ) ); ?></h2>
						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_script_manager', $options['enable_script_manager'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable Asset Script Manager', 'fastlayer' ); ?></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Allows selective unloading of unused script and style handles.', 'fastlayer' ); ?>
								<button type="button" class="wpfl-btn wpfl-btn-secondary" style="margin-left:10px;" onclick="document.getElementById('wp-fastlayer-scan-assets-form').submit();"><?php esc_html_e( 'Scan Homepage Assets', 'fastlayer' ); ?></button>
							</p>
						</div>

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
							<textarea id="disabled_scripts_list" name="<?php echo esc_attr( $this->option_name ); ?>[disabled_scripts_list]" rows="5" class="large-text" placeholder="e.g. contact-form-7&#10;wp-embed&#10;regenerator-runtime"><?php echo esc_textarea( $options['disabled_scripts_list'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter WordPress script handles to completely dequeue from frontend page loads.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label for="disabled_styles_list"><?php esc_html_e( 'Disabled Style Handles (one per line)', 'fastlayer' ); ?></label>
							<textarea id="disabled_styles_list" name="<?php echo esc_attr( $this->option_name ); ?>[disabled_styles_list]" rows="5" class="large-text" placeholder="e.g. contact-form-7&#10;classic-theme-styles&#10;wp-block-library-theme"><?php echo esc_textarea( $options['disabled_styles_list'] ?? '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter WordPress stylesheet handles to completely dequeue from frontend page loads.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<!-- WordPress Security & Bloat Hardening Section -->
					<div class="wpfl-section">
						<h2><?php esc_html_e( 'WordPress Security & Bloat Hardening', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( 'Zero-overhead WordPress security and bloat controls that block common bot attack vectors and add browser security headers.' ) ); ?></h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_xmlrpc', $options['enable_disable_xmlrpc'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable XML-RPC & Pingback Headers (Recommended)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Disables XML-RPC authentication endpoints, removes the X-Pingback HTTP header, and strips the RSD link from <head> to prevent brute-force and DDoS amplification attacks.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_hide_wp_version', $options['enable_hide_wp_version'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Hide WordPress Version (wp_generator)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Removes the <meta name="generator"> version tag from HTML source and RSS feeds so automated scanners cannot fingerprint your WordPress version.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_self_pingbacks', $options['enable_disable_self_pingbacks'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable Self-Pingbacks', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Prevents WordPress from sending pingback notifications and comment bloat to your own posts when linking internally.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_security_headers', $options['enable_security_headers'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Send Safe HTTP Security Headers', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Adds X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN, and Referrer-Policy: strict-origin-when-cross-origin to frontend and cached responses.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_permissions_policy_header', $options['enable_permissions_policy_header'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Permissions-Policy Header', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Sends Permissions-Policy: camera=(), microphone=(), geolocation=() to prevent rogue third-party scripts from unauthorized hardware access.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_block_bad_queries', $options['enable_block_bad_queries'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Block Malicious Exploit Query Strings', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Intercepts and blocks common SQL injection, remote code execution (eval, base64_encode), and path traversal probing with zero server overhead before WordPress queries run.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_block_user_enumeration', $options['enable_block_user_enumeration'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Block Author Scanning & User Enumeration', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Redirects /?author=N scans to the homepage and restricts public unauthenticated REST API /wp/v2/users endpoints to prevent bot harvesting of admin usernames.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_application_passwords', $options['enable_disable_application_passwords'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable Application Passwords', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Disables WordPress Application Passwords for sites that do not use remote REST API mobile apps, closing an unnecessary authentication attack vector.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_emojis', $options['enable_disable_emojis'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable WordPress Emojis', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Removes WordPress emoji scripts, inline emoji styles, and emoji CDN DNS prefetch hints on frontend pages.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_oembeds', $options['enable_disable_oembeds'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable WordPress oEmbeds', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Removes oEmbed discovery links, REST oEmbed routes, and the wp-embed frontend script.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_disable_jquery_migrate', $options['enable_disable_jquery_migrate'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Remove jQuery Migrate on Frontend', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Removes jquery-migrate.min.js from frontend page loads while keeping it active inside wp-admin.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_clean_wp_head', $options['enable_clean_wp_head'] ?? 0 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Clean Extra <head> Bloat Links', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Removes wlwmanifest, shortlink, REST API discovery link, and extra RSS feed tags from <head>.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'WooCommerce Turbo Engine', 'fastlayer' ), __( 'Accelerate WooCommerce stores, disable heavy cart fragments on non-shop pages, and optimize eCommerce assets.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<?php if ( ! $is_wc_active ) : ?>
					<div class="notice notice-info inline wpfl-notice-inline">
						<p><strong><?php esc_html_e( 'WooCommerce is not currently active.', 'fastlayer' ); ?></strong> <?php esc_html_e( 'These optimizations will automatically take effect whenever WooCommerce is installed and activated.', 'fastlayer' ); ?></p>
					</div>
				<?php endif; ?>

				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>

					<div class="wpfl-section">
						<h2><?php esc_html_e( 'E-Commerce Turbo Features', 'fastlayer' ); ?> <?php echo wp_kses_post( $this->render_help_icon( 'WooCommerce default settings load heavy cart scripts and stylesheets on EVERY page of your blog or site. FastLayer prevents this bloat.' ) ); ?></h2>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'enable_woocommerce_turbo', $options['enable_woocommerce_turbo'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Enable WooCommerce Turbo Engine', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Master toggle for WooCommerce-specific speed and caching optimizations.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'wc_disable_cart_fragments', $options['wc_disable_cart_fragments'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Disable Cart Fragments on Non-Shop Pages (Huge Speedup)', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'By default, WooCommerce triggers an uncacheable /?wc-ajax=get_refreshed_fragments AJAX request on every single page load. Disabling it on regular blog posts and landing pages eliminates this server bottleneck.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'wc_dequeue_styles_non_shop', $options['wc_dequeue_styles_non_shop'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Dequeue WooCommerce Styles on Non-Shop Pages', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Unloads woocommerce-general, woocommerce-layout, and smallscreen styles on pages that do not contain products or store layouts.', 'fastlayer' ); ?></p>
						</div>

						<div class="wpfl-field">
							<label class="wpfl-toggle">
								<?php $this->render_toggle_input( 'wc_defer_scripts', $options['wc_defer_scripts'] ?? 1 ); ?>
								<span class="wpfl-toggle-slider"></span>
								<span class="wpfl-toggle-label"><?php esc_html_e( 'Defer WooCommerce Scripts on Shop Pages', 'fastlayer' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'Adds defer attribute to heavy eCommerce scripts (add-to-cart, zoom, flexslider, photoswipe) to prevent them from blocking the initial page render.', 'fastlayer' ); ?></p>
						</div>
					</div>

					<?php $this->render_save_bar(); ?>
				</form>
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
		<div class="wrap wpfl-wrap">
			<?php $this->render_page_header( __( 'Import / Export Settings', 'fastlayer' ), __( 'Back up your FastLayer configuration as a JSON file, or restore it on another site.', 'fastlayer' ) ); ?>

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
								<span class="wpfl-info-step">1</span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Download Snapshot', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Export your configuration into a secure JSON backup with single click.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step">2</span>
								<div class="wpfl-info-content">
									<strong><?php esc_html_e( 'Switch Site / Server', 'fastlayer' ); ?></strong>
									<span><?php esc_html_e( 'Log into target environment where FastLayer is active.', 'fastlayer' ); ?></span>
								</div>
							</li>
							<li>
								<span class="wpfl-info-step">3</span>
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

		$cleanup_items = array(
			array(
				'id'          => 'db_clean_post_revisions',
				'label'       => 'Post Revisions',
				'count'       => $cleanup_item_count( 'db_clean_post_revisions' ),
				'description' => 'Remove old post revisions',
			),
			array(
				'id'          => 'db_clean_trashed_posts',
				'label'       => 'Trashed Posts',
				'count'       => $cleanup_item_count( 'db_clean_trashed_posts' ),
				'description' => 'Remove posts currently in trash',
			),
			array(
				'id'          => 'db_clean_spam_comments',
				'label'       => 'Spam Comments',
				'count'       => $cleanup_item_count( 'db_clean_spam_comments' ),
				'description' => 'Remove comments marked as spam',
			),
			array(
				'id'          => 'db_clean_auto_drafts',
				'label'       => 'Auto Drafts',
				'count'       => $cleanup_item_count( 'db_clean_auto_drafts' ),
				'description' => 'Remove auto-draft posts created by WordPress',
			),
			array(
				'id'          => 'db_clean_all_transients',
				'label'       => 'All Transients',
				'count'       => $cleanup_item_count( 'db_clean_all_transients' ),
				/* translators: %timeout%: timeout rows; %active%: active runtime rows; %expired%: expired timeout rows; %no_timeout%: runtime rows without a timeout; %orphans%: orphaned timeout rows. These are client-side JavaScript template tokens, not PHP sprintf placeholders. */
				'description' => __( 'Removable candidates only. Timeout rows: %timeout%, Active runtime: %active%, Expired timeout rows: %expired%, Runtime no-timeout rows: %no_timeout%, Orphan timeout rows: %orphans%', 'fastlayer' ), // phpcs:ignore WordPress.WP.I18n.UnorderedPlaceholdersText -- client-side JavaScript template tokens; reordering them as sprintf placeholders would break the JS substitution.
			),
			array(
				'id'          => 'db_clean_duplicated_postmeta',
				'label'       => 'Duplicated Posts metadata',
				'count'       => $cleanup_item_count( 'db_clean_duplicated_postmeta' ),
				'description' => 'Remove duplicate post metadata',
			),
			array(
				'id'          => 'db_clean_duplicated_commentmeta',
				'label'       => 'Duplicated Comments metadata',
				'count'       => $cleanup_item_count( 'db_clean_duplicated_commentmeta' ),
				'description' => 'Remove duplicate comment metadata',
			),
			array(
				'id'          => 'db_clean_duplicated_usermeta',
				'label'       => 'Duplicated User metadata',
				'count'       => $cleanup_item_count( 'db_clean_duplicated_usermeta' ),
				'description' => 'Remove duplicate user metadata',
			),
			array(
				'id'          => 'db_clean_duplicated_termmeta',
				'label'       => 'Duplicated Term metadata',
				'count'       => $cleanup_item_count( 'db_clean_duplicated_termmeta' ),
				'description' => 'Remove duplicate term metadata',
			),
			array(
				'id'          => 'db_clean_expired_transients',
				'label'       => 'Expired Transients',
				'count'       => $cleanup_item_count( 'db_clean_expired_transients' ),
				'description' => 'Remove expired transient options',
			),
			array(
				'id'          => 'db_clean_oembed_cache',
				'label'       => 'oEmbed in Posts metadata',
				'count'       => $cleanup_item_count( 'db_clean_oembed_cache' ),
				'description' => 'Clean oEmbed cache in post metadata',
			),
			array(
				'id'          => 'db_clean_orphaned_postmeta',
				'label'       => 'Orphaned Posts metadata',
				'count'       => $cleanup_item_count( 'db_clean_orphaned_postmeta' ),
				'description' => 'Remove metadata for deleted posts',
			),
			array(
				'id'          => 'db_clean_orphaned_usermeta',
				'label'       => 'Orphan User metadata',
				'count'       => $cleanup_item_count( 'db_clean_orphaned_usermeta' ),
				'description' => 'Remove metadata for deleted users',
			),
			array(
				'id'          => 'db_clean_orphaned_termmeta',
				'label'       => 'Orphan Term metadata',
				'count'       => $cleanup_item_count( 'db_clean_orphaned_termmeta' ),
				'description' => 'Remove metadata for deleted terms',
			),
			array(
				'id'          => 'db_clean_orphaned_commentmeta',
				'label'       => 'Orphaned Comments metadata',
				'count'       => $cleanup_item_count( 'db_clean_orphaned_commentmeta' ),
				'description' => 'Remove metadata for deleted comments',
			),
		);
		?>
		<div class="wrap wpfl-wrap">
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

			<?php $this->render_page_header( __( 'Database Options', 'fastlayer' ), __( 'Optimize your database and clean up unused items safely.', 'fastlayer' ) ); ?>

			<div class="wpfl-tab-content">
				<form method="post" action="options.php">
					<?php settings_fields( $this->option_name ); ?>
				<?php
				$current_db_schedule = isset( $options['db_cleanup_schedule'] ) ? sanitize_key( (string) $options['db_cleanup_schedule'] ) : 'disabled';
				$next_db_cron        = wp_next_scheduled( Database_Optimization::SCHEDULED_HOOK );
				$last_db_cron        = get_option( 'fastlayer_db_last_scheduled_run', array() );
				?>
				<div class="wpfl-section wpfl-db-schedule-card">
					<div class="wpfl-db-schedule-row">
						<div class="wpfl-db-schedule-info">
							<h2><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> <?php esc_html_e( 'Automatic Scheduled Database Cleanup', 'fastlayer' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Automatically clean up selected database bloat (or safe defaults: post revisions, auto-drafts, trashed posts, spam comments, and expired transients) in the background on a recurring schedule.', 'fastlayer' ); ?></p>
							<div class="wpfl-db-schedule-meta">
								<?php if ( $next_db_cron && 'disabled' !== $current_db_schedule ) : ?>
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
							<select id="db_cleanup_schedule" name="<?php echo esc_attr( $this->option_name ); ?>[db_cleanup_schedule]">
								<option value="disabled" <?php selected( $current_db_schedule, 'disabled' ); ?>><?php esc_html_e( 'Disabled (Manual Cleanup Only)', 'fastlayer' ); ?></option>
								<option value="daily" <?php selected( $current_db_schedule, 'daily' ); ?>><?php esc_html_e( 'Daily Automatic Cleanup', 'fastlayer' ); ?></option>
								<option value="weekly" <?php selected( $current_db_schedule, 'weekly' ); ?>><?php esc_html_e( 'Weekly Automatic Cleanup (Recommended)', 'fastlayer' ); ?></option>
								<option value="monthly" <?php selected( $current_db_schedule, 'monthly' ); ?>><?php esc_html_e( 'Monthly Automatic Cleanup', 'fastlayer' ); ?></option>
							</select>
						</div>
					</div>
				</div>

				<div class="wpfl-db-header">
					<div class="wpfl-db-header-left">
						<h2>Clean All</h2>
						<p class="description">Enable all cleanup options at once</p>
					</div>
					<div class="wpfl-db-header-right">
						<label class="wpfl-toggle">
							<input type="checkbox" id="wpfl-clean-all-toggle">
							<span class="wpfl-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="wpfl-db-cards-grid">
					<?php foreach ( $cleanup_items as $item ) : ?>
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
							<label class="wpfl-toggle wpfl-toggle-small">
								<?php $this->render_toggle_input( $item['id'], $options[ $item['id'] ] ?? 0, 'wpfl-db-cleanup-toggle', 'data-cleanup-key="' . esc_attr( $item['id'] ) . '"' ); ?>
								<span class="wpfl-toggle-slider"></span>
							</label>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="wpfl-db-actions">
					<?php $this->render_save_bar(); ?>
				</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfl-action-form wpfl-db-cleanup-form" id="wpfl-db-cleanup-form">
						<input type="hidden" name="action" value="fastlayer_optimize_database">
						<input type="hidden" name="redirect_page" value="wp-fastlayer-database">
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
							<span class="wpfl-db-cleanup-btn-text"><?php echo esc_html__( 'Clean Now', 'fastlayer' ); ?></span>
							<span class="wpfl-db-cleanup-spinner" aria-hidden="true"></span>
						</button>
					</form>
				</div>
			</div>

			<?php $this->render_database_cleanup_modal(); ?>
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
		<div class="wpfl-cmd-modal" id="wpfl-command-palette-modal" role="dialog" aria-modal="true" aria-labelledby="wpfl-cmd-input" hidden>
			<div class="wpfl-cmd-backdrop" data-wpfl-cmd-close></div>
			<div class="wpfl-cmd-dialog" role="document">
				<div class="wpfl-cmd-search-bar">
					<span class="dashicons dashicons-search wpfl-cmd-search-icon" aria-hidden="true"></span>
					<input
						type="search"
						id="wpfl-cmd-input"
						class="wpfl-cmd-input"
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
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-cache' ),
			),
			array(
				'id'    => 'instant_click',
				'label' => __( 'Instant Click (0ms Nav)', 'fastlayer' ),
				'done'  => ! empty( $options['enable_instant_click'] ) && '1' === (string) $options['enable_instant_click'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-cache&wpfl_focus=enable_instant_click' ),
			),
			array(
				'id'    => 'css',
				'label' => __( 'CSS & Font Swap', 'fastlayer' ),
				'done'  => ! empty( $options['enable_minify_css'] ) && '1' === (string) $options['enable_minify_css'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-css' ),
			),
			array(
				'id'    => 'js',
				'label' => __( 'JS Defer / Smart Delay', 'fastlayer' ),
				'done'  => ( ! empty( $options['enable_js_defer'] ) && '1' === (string) $options['enable_js_defer'] ) || ( ! empty( $options['enable_js_smart_delay'] ) && '1' === (string) $options['enable_js_smart_delay'] ),
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-js' ),
			),
			array(
				'id'    => 'media',
				'label' => __( 'WebP & Lazy Loading', 'fastlayer' ),
				'done'  => ! empty( $options['enable_webp'] ) && '1' === (string) $options['enable_webp'] && ! empty( $options['enable_lazyload'] ) && '1' === (string) $options['enable_lazyload'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-media' ),
			),
			array(
				'id'    => 'db',
				'label' => __( 'Auto DB Cleanup', 'fastlayer' ),
				'done'  => ! empty( $options['db_cleanup_schedule'] ) && 'disabled' !== (string) $options['db_cleanup_schedule'],
				'url'   => admin_url( 'admin.php?page=wp-fastlayer-database&wpfl_focus=db_cleanup_schedule' ),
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
