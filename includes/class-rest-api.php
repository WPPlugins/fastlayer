<?php
/**
 * REST API endpoints for cache operations.
 *
 * @package FastLayer
 */

namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the `fastlayer/v1` REST API.
 *
 * Every route requires `manage_options`; the endpoints exist for trusted
 * automation (deploy hooks, external dashboards) and deliberately do not
 * expose a public purge surface.
 */
class Rest_Api {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'fastlayer/v1';

	/**
	 * Singleton instance.
	 *
	 * @var Rest_Api|null
	 */
	private static $instance = null;

	/**
	 * Returns the shared instance.
	 *
	 * @return Rest_Api
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers the REST routes on `rest_api_init`.
	 */
	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the three FastLayer routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/purge',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_purge' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'url'     => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'esc_url_raw',
						'validate_callback' => array( $this, 'validate_site_url' ),
					),
					'post_id' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
						'validate_callback' => array( $this, 'validate_post_id' ),
					),
					'all'     => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => array( $this, 'validate_boolean' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/preload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_preload' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_status' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);
	}

	/**
	 * Requires the plugin's settings capability.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Validates that a URL belongs to this site.
	 *
	 * @param mixed           $value   Candidate URL.
	 * @param WP_REST_Request $request Request object.
	 * @param string          $param   Parameter name.
	 * @return true|\WP_Error
	 */
	public function validate_site_url( $value, $request, $param ) {
		unset( $request, $param );

		$url = esc_url_raw( (string) $value );
		if ( '' === $url ) {
			return new \WP_Error(
				'fastlayer_rest_invalid_url',
				__( 'Provide a valid URL.', 'fastlayer' ),
				array( 'status' => 400 )
			);
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) || ! is_string( $host ) ) {
			return new \WP_Error(
				'fastlayer_rest_invalid_url',
				__( 'Provide an absolute URL on this site.', 'fastlayer' ),
				array( 'status' => 400 )
			);
		}

		$hosts = Bootstrap::get_expected_hosts();
		if ( ! in_array( strtolower( $host ), $hosts, true ) ) {
			return new \WP_Error(
				'fastlayer_rest_foreign_url',
				__( 'The URL must belong to this site.', 'fastlayer' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Validates that a post exists.
	 *
	 * @param mixed           $value   Candidate post ID.
	 * @param WP_REST_Request $request Request object.
	 * @param string          $param   Parameter name.
	 * @return true|\WP_Error
	 */
	public function validate_post_id( $value, $request, $param ) {
		unset( $request, $param );

		$post_id = absint( $value );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new \WP_Error(
				'fastlayer_rest_invalid_post_id',
				__( 'Provide a post ID that exists.', 'fastlayer' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Validates a boolean route argument.
	 *
	 * @param mixed           $value   Candidate value.
	 * @param WP_REST_Request $request Request object.
	 * @param string          $param   Parameter name.
	 * @return true|\WP_Error
	 */
	public function validate_boolean( $value, $request, $param ) {
		unset( $request, $param );

		if ( is_bool( $value ) || in_array( $value, array( 0, 1, '0', '1', 'true', 'false' ), true ) ) {
			return true;
		}

		return new \WP_Error(
			'fastlayer_rest_invalid_boolean',
			__( 'Provide a boolean value.', 'fastlayer' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Handles `POST /fastlayer/v1/purge`.
	 *
	 * Accepts exactly one of `url`, `post_id`, or `all`.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle_purge( $request ) {
		$url     = (string) $request->get_param( 'url' );
		$post_id = absint( $request->get_param( 'post_id' ) );
		$all     = rest_sanitize_boolean( $request->get_param( 'all' ) );

		$selected  = 0;
		$selected += '' !== $url ? 1 : 0;
		$selected += $post_id > 0 ? 1 : 0;
		$selected += $all ? 1 : 0;

		if ( 1 !== $selected ) {
			return $this->error_response(
				__( 'Provide exactly one of url, post_id, or all.', 'fastlayer' )
			);
		}

		$cache = Page_Cache::get_instance();

		if ( '' !== $url ) {
			$cache->clear_cache_by_url( $url );

			return $this->success_response(
				__( 'The URL cache was purged.', 'fastlayer' ),
				array( 'url' => $url )
			);
		}

		if ( $post_id > 0 ) {
			$permalink = get_permalink( $post_id );
			if ( ! is_string( $permalink ) || '' === $permalink ) {
				return $this->error_response( __( 'The post does not have a permalink to purge.', 'fastlayer' ) );
			}

			$cache->clear_cache_by_url( $permalink );

			return $this->success_response(
				__( 'The post cache was purged.', 'fastlayer' ),
				array(
					'post_id' => $post_id,
					'url'     => $permalink,
				)
			);
		}

		$cache->clear_all_cache();

		return $this->success_response( __( 'The whole cache was purged.', 'fastlayer' ) );
	}

	/**
	 * Handles `POST /fastlayer/v1/preload`.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle_preload( $request ) {
		unset( $request );

		$status = Page_Cache::get_instance()->preload_cache( 'rest' );

		if ( in_array( $status, array( 'started', 'queued' ), true ) ) {
			return $this->success_response(
				__( 'The preload job was queued.', 'fastlayer' ),
				array( 'status' => $status )
			);
		}

		if ( 'busy' === $status ) {
			return $this->error_response( __( 'A preload job is already running.', 'fastlayer' ), array(), 409 );
		}

		if ( 'disabled' === $status ) {
			return $this->error_response( __( 'Preloading is disabled.', 'fastlayer' ), array(), 409 );
		}

		return $this->error_response( __( 'The preload job could not be queued.', 'fastlayer' ), array(), 500 );
	}

	/**
	 * Handles `GET /fastlayer/v1/status`.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle_status( $request ) {
		unset( $request );

		$options = get_option( 'fastlayer_options', array() );
		$options = is_array( $options ) ? $options : array();
		$totals  = $this->cache_totals();
		$state   = Page_Cache::get_instance()->get_preload_state();

		return $this->success_response(
			__( 'FastLayer status.', 'fastlayer' ),
			array(
				'cache_enabled'    => isset( $options['enable_cache'] ) && '1' === (string) $options['enable_cache'],
				'cached_files'     => (int) $totals['files'],
				'gzip_files'       => (int) $totals['gzip_files'],
				'cache_size'       => (int) $totals['bytes'],
				'cache_size_human' => size_format( (int) $totals['bytes'] ),
				'preload_enabled'  => isset( $options['enable_preload'] ) && '1' === (string) $options['enable_preload'],
				'preload'          => array(
					'status'    => isset( $state['status'] ) ? (string) $state['status'] : 'idle',
					'source'    => isset( $state['source'] ) ? (string) $state['source'] : '',
					'total'     => isset( $state['total'] ) ? (int) $state['total'] : 0,
					'processed' => isset( $state['processed'] ) ? (int) $state['processed'] : 0,
				),
			)
		);
	}

	/**
	 * Counts page-cache files and bytes exactly like `wp fastlayer cache stats`.
	 *
	 * @return array{files:int,gzip_files:int,bytes:int}
	 */
	private function cache_totals() {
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

			$extension = strtolower( $file->getExtension() );
			if ( 'html' === $extension ) {
				++$totals['files'];
				$totals['bytes'] += (int) $file->getSize();
			} elseif ( 'gz' === $extension ) {
				++$totals['gzip_files'];
				$totals['bytes'] += (int) $file->getSize();
			}
		}

		return $totals;
	}

	/**
	 * Builds the shared success envelope.
	 *
	 * @param string $message Human-readable result.
	 * @param array  $data    Route-specific payload.
	 * @param int    $status  HTTP status code.
	 * @return \WP_REST_Response
	 */
	private function success_response( $message, $data = array(), $status = 200 ) {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => $message,
				'data'    => is_array( $data ) ? $data : array(),
			),
			$status
		);
	}

	/**
	 * Builds the shared error envelope.
	 *
	 * @param string $message Human-readable error.
	 * @param array  $data    Route-specific payload.
	 * @param int    $status  HTTP status code.
	 * @return \WP_REST_Response
	 */
	private function error_response( $message, $data = array(), $status = 400 ) {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
				'data'    => is_array( $data ) ? $data : array(),
			),
			$status
		);
	}
}
