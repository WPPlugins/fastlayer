<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Bar {
	private static $instance     = null;
	private $action_key          = 'fastlayer_admin_bar_action';
	private $nonce_action_prefix = 'fastlayer_admin_bar_nonce';
	private $allowed_actions     = array(
		'clear_all_cache',
		'clear_css_js_cache',
		'preload_cache',
		'purge_current_url',
	);

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'register_admin_bar_menu' ), 100 );
		add_action( 'admin_bar_menu', array( $this, 'add_settings_admin_bar_node' ), 999 );
		add_action( 'admin_init', array( $this, 'handle_action_request' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_toolbar_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_toolbar_assets' ) );
		add_action( 'admin_notices', array( $this, 'display_success_notice' ) );
		add_filter( 'post_row_actions', array( $this, 'add_post_row_purge_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_post_row_purge_action' ), 10, 2 );
	}

	public function register_admin_bar_menu( $wp_admin_bar ) {
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! is_object( $wp_admin_bar ) ) {
			return;
		}

		$root_id = 'wp-fastlayer-admin-bar';

		// Real-time Cache Status Badge on Frontend for logged-in admin.
		$status_badge = '';
		$current_url  = '';
		if ( ! is_admin() ) {
			$current_url = $this->get_current_frontend_url();
			if ( Bootstrap::is_frontend_bypass_request() ) {
				$status_badge = ' <span style="background:#ef4444;color:#fff;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;margin-left:5px;letter-spacing:0.04em;">BYPASS PREVIEW</span>';
			} elseif ( Bootstrap::is_frontend_safe_preview_request() ) {
				$status_badge = ' <span style="background:#f59e0b;color:#fff;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;margin-left:5px;letter-spacing:0.04em;">SAFE PREVIEW</span>';
			} elseif ( $this->is_current_page_cached() ) {
				$status_badge = ' <span style="background:#10b981;color:#fff;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;margin-left:5px;letter-spacing:0.04em;">HIT</span>';
			} else {
				$status_badge = ' <span style="background:#64748b;color:#fff;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;margin-left:5px;letter-spacing:0.04em;">BYPASS</span>';
			}
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => $root_id,
				'title' => esc_html__( 'FastLayer', 'fastlayer' ) . $status_badge,
				'href'  => admin_url( 'admin.php?page=wp-fastlayer' ),
				'meta'  => array(
					'class' => 'wp-fastlayer-admin-bar-root',
				),
			)
		);

		if ( ! is_admin() && '' !== $current_url ) {
			$clean_url = remove_query_arg( array( 'fastlayer_bypass', 'fastlayer_safe_preview', 'fastlayer_admin_bar_message' ), $current_url );

			$wp_admin_bar->add_node(
				array(
					'id'     => 'wp-fastlayer-purge-current-url',
					'title'  => esc_html__( 'Purge This Page Cache', 'fastlayer' ),
					'href'   => $this->build_purge_url_action( $clean_url ),
					'parent' => $root_id,
				)
			);

			if ( Bootstrap::is_frontend_bypass_request() || Bootstrap::is_frontend_safe_preview_request() ) {
				$wp_admin_bar->add_node(
					array(
						'id'     => 'wp-fastlayer-normal-view',
						'title'  => esc_html__( 'Return to Normal Optimized View', 'fastlayer' ),
						'href'   => $clean_url,
						'parent' => $root_id,
					)
				);
			}

			if ( ! Bootstrap::is_frontend_bypass_request() ) {
				$wp_admin_bar->add_node(
					array(
						'id'     => 'wp-fastlayer-bypass-preview',
						'title'  => esc_html__( 'Test Page Without FastLayer (Bypass)', 'fastlayer' ),
						'href'   => add_query_arg( 'fastlayer_bypass', '1', $clean_url ),
						'parent' => $root_id,
					)
				);
			}

			if ( ! Bootstrap::is_frontend_safe_preview_request() ) {
				$wp_admin_bar->add_node(
					array(
						'id'     => 'wp-fastlayer-safe-preview',
						'title'  => esc_html__( 'Test Page in Safe Mode (Live Preview)', 'fastlayer' ),
						'href'   => add_query_arg( 'fastlayer_safe_preview', '1', $clean_url ),
						'parent' => $root_id,
					)
				);
			}
		}

		$wp_admin_bar->add_node(
			array(
				'id'     => 'wp-fastlayer-clear-all-cache',
				'title'  => esc_html__( 'Clear All Cache', 'fastlayer' ),
				'href'   => $this->build_action_url( 'clear_all_cache', 'cache_cleared' ),
				'parent' => $root_id,
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'wp-fastlayer-clear-css-js-cache',
				'title'  => esc_html__( 'Clear CSS/JS Cache', 'fastlayer' ),
				'href'   => $this->build_action_url( 'clear_css_js_cache', 'css_js_cleared' ),
				'parent' => $root_id,
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'wp-fastlayer-preload-cache',
				'title'  => esc_html__( 'Preload Cache', 'fastlayer' ),
				'href'   => $this->build_action_url( 'preload_cache', 'preload_started' ),
				'parent' => $root_id,
			)
		);
	}

	public function enqueue_toolbar_assets() {
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
	}

	/**
	 * Adds a 1-click "Purge Cache" row action link on published Posts and Pages.
	 *
	 * @param array    $actions Existing row action links.
	 * @param \WP_Post $post    Current post object.
	 * @return array
	 */
	public function add_post_row_purge_action( $actions, $post ) {
		if ( ! is_array( $actions ) || ! is_object( $post ) || empty( $post->ID ) || ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		if ( ! isset( $post->post_status ) || 'publish' !== $post->post_status ) {
			return $actions;
		}

		$permalink = get_permalink( $post->ID );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return $actions;
		}

		$post_type    = isset( $post->post_type ) ? sanitize_key( (string) $post->post_type ) : 'post';
		$redirect_url = add_query_arg(
			array(
				'post_type'                   => $post_type,
				'fastlayer_admin_bar_message' => 'url_purged',
			),
			admin_url( 'edit.php' )
		);

		$purge_url = $this->build_purge_url_action( $permalink, $redirect_url );

		$actions['fastlayer_purge_cache'] = sprintf(
			'<a href="%1$s" title="%2$s">%3$s</a>',
			esc_url( $purge_url ),
			esc_attr__( 'Purge FastLayer page cache for this URL', 'fastlayer' ),
			esc_html__( 'Purge Cache', 'fastlayer' )
		);

		return $actions;
	}

	public function handle_action_request() {
		if ( ! isset( $_GET[ $this->action_key ] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_GET[ $this->action_key ] ) );
		if ( ! in_array( $action, $this->allowed_actions, true ) ) {
			return;
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $this->get_nonce_action( $action ) ) ) {
			wp_die( esc_html__( 'Security check failed.', 'fastlayer' ), esc_html__( 'Error', 'fastlayer' ), array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'fastlayer' ), esc_html__( 'Error', 'fastlayer' ), array( 'response' => 403 ) );
		}

		$redirect_to = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
		$redirect_to = $this->sanitize_redirect_url( $redirect_to, admin_url( 'admin.php?page=wp-fastlayer' ) );

		switch ( $action ) {
			case 'clear_all_cache':
				$this->process_clear_all_cache( $redirect_to );
				break;
			case 'clear_css_js_cache':
				$this->process_clear_css_js_cache( $redirect_to );
				break;
			case 'preload_cache':
				$this->process_preload_cache( $redirect_to );
				break;
			case 'purge_current_url':
				$this->process_purge_current_url( $redirect_to );
				break;
		}

		exit;
	}

	public function display_success_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! isset( $_GET['fastlayer_admin_bar_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
			return;
		}

		$message = sanitize_text_field( wp_unslash( $_GET['fastlayer_admin_bar_message'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice/deep-link flag produced by the plugin's own wp_safe_redirect(); no state changes.
		$notice  = '';
		$type    = 'notice-success';

		switch ( $message ) {
			case 'cache_cleared':
				$notice = __( 'Cache cleared successfully via FastLayer admin bar.', 'fastlayer' );
				break;
			case 'url_purged':
				$notice = __( 'Page cache for the selected URL was purged successfully.', 'fastlayer' );
				break;
			case 'css_js_cleared':
				$notice = __( 'CSS/JS cache cleared successfully via FastLayer admin bar.', 'fastlayer' );
				break;
			case 'preload_started':
				// The job is still warming pages, so this is not a success
				// notice: it would report completion that has not happened.
				$type   = 'notice-info';
				$notice = __( 'Cache preload started in the background. You can keep working while pages are warmed.', 'fastlayer' );
				break;
			case 'preload_busy':
				$type   = 'notice-warning';
				$notice = __( 'A cache preload job is already running, so a second one was not started.', 'fastlayer' );
				break;
			case 'preload_disabled':
				$type   = 'notice-warning';
				$notice = __( 'Cache preloading is disabled, so nothing was queued.', 'fastlayer' );
				break;
			case 'preload_error':
				$type   = 'notice-error';
				$notice = __( 'The cache preload job could not be started. See the Cache page for details.', 'fastlayer' );
				break;
		}

		if ( $notice ) {
			// The message is plain text from the switch above, so a single
			// esc_html() at the point of output is the correct escaping. The
			// value is intentionally not escaped earlier to avoid escaping it
			// twice.
			printf(
				'<div class="notice %1$s wpfastlayer-notice is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				esc_html( $notice )
			);
		}
	}

	public function add_settings_admin_bar_node( $wp_admin_bar ) {
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! is_object( $wp_admin_bar ) ) {
			return;
		}

		$root_id = 'wp-fastlayer-admin-bar';
		if ( ! $wp_admin_bar->get_node( $root_id ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'     => 'wp-fastlayer-settings',
				'title'  => esc_html__( 'Settings', 'fastlayer' ),
				'href'   => admin_url( 'admin.php?page=wp-fastlayer' ),
				'parent' => $root_id,
			)
		);
	}

	private function build_action_url( $action, $message ) {
		$redirect_to = add_query_arg(
			array(
				'page'                        => 'wp-fastlayer',
				'fastlayer_admin_bar_message' => $message,
			),
			admin_url( 'admin.php' )
		);

		$redirect_to = $this->sanitize_redirect_url( $redirect_to, admin_url( 'admin.php?page=wp-fastlayer' ) );

		$url = add_query_arg(
			array(
				$this->action_key => $action,
				'redirect_to'     => $redirect_to,
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, $this->get_nonce_action( $action ) );
	}

	private function build_purge_url_action( $target_url, $redirect_to = '' ) {
		if ( '' === $redirect_to ) {
			$redirect_to = $target_url;
		}
		$redirect_to = $this->sanitize_redirect_url( $redirect_to, home_url( '/' ) );

		$url = add_query_arg(
			array(
				$this->action_key => 'purge_current_url',
				'target_url'      => $target_url,
				'redirect_to'     => $redirect_to,
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, $this->get_nonce_action( 'purge_current_url' ) );
	}

	private function get_current_frontend_url() {
		$protocol    = is_ssl() ? 'https' : 'http';
		$host        = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $host || '' === $request_uri ) {
			return '';
		}
		return $protocol . '://' . $host . $request_uri;
	}

	private function process_purge_current_url( $redirect_to ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in handle_action_request() before dispatching here.
		$target_url = isset( $_GET['target_url'] ) ? esc_url_raw( wp_unslash( $_GET['target_url'] ) ) : '';
		if ( '' !== $target_url && Bootstrap::url_host_is_internal( $target_url ) && defined( 'FASTLAYER_CACHE_DIR' ) ) {
			$cache_dir = trailingslashit( wp_normalize_path( FASTLAYER_CACHE_DIR ) );
			$variants  = array( 'accept-avif', 'accept-webp', 'accept-legacy' );
			foreach ( $variants as $variant ) {
				$key = md5( $target_url . '|' . $variant );
				foreach ( array( '.html', '.html.gz', '.html_gzip' ) as $ext ) {
					$candidate = $cache_dir . $key . $ext;
					if ( file_exists( $candidate ) ) {
						wp_delete_file( $candidate );
					}
				}
			}
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	private function sanitize_redirect_url( $redirect_to, $fallback ) {
		$redirect_to = trim( $redirect_to );
		$redirect_to = esc_url_raw( $redirect_to );
		$redirect_to = wp_validate_redirect( $redirect_to, $fallback );

		if ( empty( $redirect_to ) ) {
			return $fallback;
		}

		return $redirect_to;
	}

	private function get_nonce_action( $action ) {
		return $this->nonce_action_prefix . '_' . $action;
	}

	private function process_clear_all_cache( $redirect_to ) {
		$this->clear_preload_cache_artifacts();
		$this->clear_assets_cache();
		$this->clear_page_cache();

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	private function is_current_page_cached() {
		if ( ! defined( 'FASTLAYER_CACHE_DIR' ) ) {
			return false;
		}

		$protocol    = is_ssl() ? 'https' : 'http';
		$host        = isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( empty( $host ) || empty( $request_uri ) ) {
			return false;
		}

		$url = $protocol . '://' . $host . $request_uri;

		$accept  = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) )
			: '';
		$variant = 'accept-legacy';
		if ( false !== strpos( $accept, 'image/avif' ) ) {
			$variant = 'accept-avif';
		} elseif ( false !== strpos( $accept, 'image/webp' ) ) {
			$variant = 'accept-webp';
		}

		$cache_key  = md5( $url . '|' . $variant );
		$cache_file = trailingslashit( wp_normalize_path( FASTLAYER_CACHE_DIR ) ) . $cache_key . '.html';

		return file_exists( $cache_file );
	}

	private function process_clear_css_js_cache( $redirect_to ) {
		$this->clear_assets_cache();

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	private function process_preload_cache( $redirect_to ) {
		$status = 'error';

		if ( class_exists( 'FastLayer\Page_Cache' ) && method_exists( Page_Cache::get_instance(), 'preload_cache' ) ) {
			// The job is queued and returns immediately, so this request is not
			// held open while pages are warmed.
			$status = Page_Cache::get_instance()->preload_cache( 'manual' );
		}

		if ( function_exists( 'delete_transient' ) ) {
			\delete_transient( 'fastlayer_cache_debug_trace' );
		}

		$status = sanitize_key( $status );

		wp_safe_redirect( add_query_arg( 'fastlayer_admin_bar_message', 'preload_' . $status, $redirect_to ) );
		exit;
	}

	private function clear_page_cache() {
		if ( class_exists( 'FastLayer\Page_Cache' ) && method_exists( Page_Cache::get_instance(), 'clear_all_cache' ) ) {
			Page_Cache::get_instance()->clear_all_cache();
			return;
		}

		$this->delete_directory_recursive( FASTLAYER_CACHE_DIR );
	}

	private function clear_assets_cache() {
		if ( class_exists( 'FastLayer\\Bootstrap' ) ) {
			Bootstrap::flush_all_minified_assets();
			return;
		}
		$upload_dir = wp_upload_dir();
		$min_dir    = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-min/';

		$this->delete_directory_recursive( $min_dir );
		if ( class_exists( 'FastLayer\\Optimizer' ) ) {
			Optimizer::ensure_min_directory_protection( $min_dir );
		}
	}

	private function clear_preload_cache_artifacts() {
		$upload_dir  = wp_upload_dir();
		$preload_dir = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-preload/';

		$this->delete_directory_recursive( $preload_dir );
	}

	private function delete_directory_recursive( $directory ) {
		$directory = wp_normalize_path( (string) $directory );

		if ( ! is_dir( $directory ) ) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $item ) {
			if ( $item->isDir() ) {
				Bootstrap::delete_empty_directory( $item->getPathname() );
				continue;
			}

			if ( $item->isFile() || $item->isLink() ) {
				wp_delete_file( $item->getPathname() );
			}
		}

		Bootstrap::delete_empty_directory( $directory );
	}
}
