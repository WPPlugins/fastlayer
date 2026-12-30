<?php
namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Optimizer {
	/**
	 * Distance between two consecutive dependency depths in the Delay JS
	 * restore order. Must stay greater than the number of slots a single
	 * handle can use (translations, before, script, after).
	 */
	const SMART_DELAY_PRIORITY_STRIDE = 8;

	private static $instance                = null;
	private $combined_css_handles           = array();
	private $combined_css_runs              = 0;
	private $combined_js_handles            = array();
	private $combined_js_runs               = 0;
	private $dequeued_gutenberg_styles      = array();
	private $tracked_block_css_handles      = array( 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles' );
	private $block_css_console_report       = array(
		'registered' => array(),
		'enqueued'   => array(),
		'dequeued'   => array(),
		'finalState' => array(),
	);
	private $google_fonts_icon_family_cache = array();
	private $smart_delay_plan               = null;
	private $smart_delay_plan_queue         = null;
	private $smart_delay_printed            = array();

	/**
	 * Original URL of every script minify_js() replaced, by handle.
	 *
	 * The minified name is a hash, so path exclusions must match this URL too.
	 *
	 * @var array<string,string>
	 */
	private $original_js_src = array();

	/**
	 * Classes, ids and element names found in the document, used by the RUCSS
	 * engine. Collected before the <style> blocks are placeholdered out.
	 *
	 * @var array{classes: array<string,bool>, ids: array<string,bool>}
	 */
	private $rucss_used_selectors = array(
		'classes' => array(),
		'ids'     => array(),
	);

	/**
	 * Nesting level of FastLayer's own HTML output buffer.
	 *
	 * The optimizer is the *inner* buffer (the page cache starts first), so its
	 * level is stored at open time and the shutdown flusher only ever closes a
	 * buffer at that exact level. A foreign buffer opened on top is left alone.
	 *
	 * @var int
	 */
	private $buffer_level     = 0;
	private $allowed_js_types = array(
		'text/javascript',
		'module',
		'application/javascript',
		'application/ecmascript',
		'application/x-ecmascript',
		'application/x-javascript',
		'text/ecmascript',
		'text/javascript1.0',
		'text/javascript1.1',
		'text/javascript1.2',
		'text/javascript1.3',
		'text/javascript1.4',
		'text/javascript1.5',
		'text/jscript',
		'text/livescript',
		'text/x-ecmascript',
		'text/x-javascript',
	);

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		if ( ! $this->should_skip_optimization() ) {
			add_action( 'wp_default_styles', array( $this, 'debug_trace_block_css_registration' ), 1000 );
			add_action( 'wp_enqueue_scripts', array( $this, 'minify_css' ), 999 );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_optimize_gutenberg_block_css' ), 999 );
			add_action( 'wp_enqueue_scripts', array( $this, 'minify_js' ), 999 );
			add_action( 'wp_print_styles', array( $this, 'maybe_optimize_gutenberg_block_css_on_print_styles' ), 1 );
			add_action( 'wp_footer', array( $this, 'maybe_optimize_gutenberg_block_css_on_footer_fallback' ), 1 );
			add_action( 'wp_footer', array( $this, 'print_block_css_console_report' ), 10000 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_inline_critical_css' ), 999 );
			add_filter( 'style_loader_tag', array( $this, 'maybe_combine_css_tag' ), 1, 4 );
			add_filter( 'style_loader_tag', array( $this, 'maybe_add_css_preload' ), 10, 4 );
			add_filter( 'style_loader_src', array( $this, 'enforce_google_fonts_display_swap' ), 20, 2 );
			add_filter( 'wp_resource_hints', array( $this, 'add_performance_resource_hints' ), 10, 2 );
			add_action( 'wp_head', array( $this, 'print_font_preloads' ), 1 );
			add_action( 'wp_head', array( $this, 'print_font_display_overrides' ), 9 );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_dequeue_dashicons' ), 100 );
			add_filter( 'script_loader_tag', array( $this, 'maybe_combine_js_tag' ), 1, 3 );
			add_filter( 'script_loader_tag', array( $this, 'maybe_add_defer_attribute' ), 10, 3 );
			add_filter( 'script_loader_tag', array( $this, 'maybe_add_async_attribute' ), 20, 3 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_delay_js_loader' ), 9999 );
			add_action( 'template_redirect', array( $this, 'start_html_buffer' ), 1 );
			add_action( 'shutdown', array( $this, 'flush_html_buffer' ), 1 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_lazyload_scripts' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_instant_click_scripts' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'apply_script_manager' ), 99999 );
			add_action( 'wp_enqueue_scripts', array( $this, 'apply_woocommerce_turbo' ), 9999 );
			add_filter( 'the_content', array( $this, 'lazyload_images' ) );
		}

		add_filter( 'heartbeat_settings', array( $this, 'control_heartbeat_settings' ) );
		add_action( 'init', array( $this, 'maybe_deregister_frontend_heartbeat' ), 1 );
		add_action( 'fastlayer_download_local_fonts', array( $this, 'process_pending_local_fonts' ) );
		add_action( 'fastlayer_rucss_gc', array( $this, 'gc_rucss_cache' ) );
		$this->apply_security_and_bloat_hardening();
	}

	/**
	 * Whether this request opted out of every FastLayer optimization.
	 *
	 * The constant is checked at call time as well as when hooks are registered,
	 * so a value defined late by a theme or plugin still bypasses optimization
	 * instead of rewriting a page that explicitly asked not to be changed.
	 * Other modules call this instead of duplicating the constant check.
	 *
	 * @return bool
	 */
	public static function is_optimization_disabled() {
		return defined( 'FASTLAYER_DONOTOPTIMIZE' ) && \FASTLAYER_DONOTOPTIMIZE;
	}

	/**
	 * Per-instance wrapper around the shared optimization-disabled check.
	 *
	 * @return bool
	 */
	private function should_skip_optimization() {
		return self::is_optimization_disabled();
	}

	private function is_css_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_minify_css'] ) && '1' === (string) $options['enable_minify_css'];
	}

	private function is_js_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_minify_js'] ) && '1' === (string) $options['enable_minify_js'];
	}

	private function is_defer_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_defer'] ) && '1' === (string) $options['enable_js_defer'];
	}

	private function is_safe_mode_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_safe_mode'] ) && '1' === (string) $options['enable_js_safe_mode'];
	}

	private function is_async_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_async'] ) && '1' === (string) $options['enable_js_async'];
	}

	private function is_smart_delay_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_smart_delay'] ) && '1' === (string) $options['enable_js_smart_delay'];
	}

	private function is_smart_delay_debug_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_smart_delay_debug'] ) && '1' === (string) $options['enable_js_smart_delay_debug'];
	}

	private function get_smart_delay_timeout() {
		$options = get_option( 'fastlayer_options', array() );
		$timeout = isset( $options['smart_js_delay_timeout'] ) ? absint( $options['smart_js_delay_timeout'] ) : 6000;
		return max( 1000, min( 15000, $timeout ) );
	}

	private function get_smart_delay_exclusion_patterns() {
		$options  = get_option( 'fastlayer_options', array() );
		$patterns = isset( $options['smart_js_delay_exclusions'] ) ? preg_split( '/\r?\n/', trim( (string) $options['smart_js_delay_exclusions'] ) ) : array();
		if ( ! is_array( $patterns ) ) {
			$patterns = array();
		}
		if ( ! \function_exists( 'apply_filters' ) ) {
			return $patterns;
		}
		// Filter: allow external modification of Delay JS exclusion patterns.
		$filtered = \apply_filters( 'fastlayer_delay_js_exclusions', $patterns );
		if ( ! is_array( $filtered ) ) {
			return $patterns;
		}
		return array_values( array_filter( $filtered, 'is_string' ) );
	}

	private function get_smart_delay_critical_handles() {
		return array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'elementor-frontend',
			'elementor-pro-frontend',
			'divi-custom-script',
			'et-builder-modules-script',
			'et-builder-modules-global-functions-script',
			'et-shortcodes-js',
			'hfe-frontend-js',
			'swiper',
			'swiper-js',
			'gform_gravityforms',
			'gravityforms',
			'turnstile',
			'cf-turnstile',
			'wp-hooks',
			'wp-i18n',
			'wc-cart',
			'wc-checkout',
			'woocommerce',
			'wc-add-to-cart',
			'wc-cart-fragments',
			'fastlayer-imagekit-runtime-debug',
			'fastlayer-lazyload',
			'fastlayer-lqip',
			'fastlayer-delay-loader',
			'fastlayer-smart-delay-loader',
			'navigation',
			'menu',
			'webpack-runtime',
			'wp-interactivity',
			'@wordpress/interactivity',
			'wp-block-navigation',
		);
	}

	private function get_smart_delay_critical_keywords() {
		return array(
			'jquery',
			'elementor',
			'divi',
			'et_pb',
			'et-builder',
			'fl-builder',
			'fl_builder',
			'bricks',
			'oxygen',
			'ct_builder',
			'breakdance',
			'brizy',
			'js_composer',
			'wpb',
			'uagb',
			'kadence',
			'generateblocks',
			'siteorigin',
			'hfe',
			'header-footer',
			'swiper',
			'gravityforms',
			'gform',
			'turnstile',
			'recaptcha',
			'navigation',
			'menu',
			'interactivity',
			'webpack',
			'wp-hooks',
			'wp-i18n',
			'wc-checkout',
			'wc-cart',
			'woocommerce',
			'checkout',
			'cart',
			'login',
			'session',
			'lazyload',
			'wpfastlayerlazyload',
			'fastlayer-imagekit-runtime-debug',
		);
	}

	private function is_smart_delay_excluded( $handle, $src, $tag ) {
		$handle_lc = strtolower( (string) $handle );
		$src_lc    = strtolower( (string) $src );

		if ( in_array( $handle_lc, $this->get_smart_delay_critical_handles(), true ) ) {
			return true;
		}

		foreach ( $this->get_smart_delay_critical_keywords() as $keyword ) {
			if ( '' !== $keyword && ( false !== strpos( $handle_lc, $keyword ) || false !== strpos( $src_lc, $keyword ) ) ) {
				return true;
			}
		}

		$custom_patterns = $this->get_smart_delay_exclusion_patterns();
		$sources         = array_unique( array( (string) $src, $this->original_js_src[ (string) $handle ] ?? (string) $src ) );
		foreach ( $sources as $src ) {
			$src_lc = strtolower( $src );

			foreach ( $custom_patterns as $raw_pattern ) {
				$pattern = trim( (string) $raw_pattern );
				if ( '' === $pattern ) {
					continue;
				}

				if ( 0 === stripos( $pattern, 'handle:' ) ) {
					$needle = trim( substr( $pattern, 7 ) );
					if ( '' !== $needle && false !== strpos( $handle_lc, strtolower( $needle ) ) ) {
						return true;
					}
					continue;
				}

				if ( 0 === stripos( $pattern, 'regex:' ) ) {
					$regex = trim( substr( $pattern, 6 ) );
					if ( $this->is_valid_regex_pattern( $regex ) && ( preg_match( $regex, (string) $src ) === 1 || preg_match( $regex, (string) $handle ) === 1 || preg_match( $regex, (string) $tag ) === 1 ) ) {
						return true;
					}
					continue;
				}

				if ( $this->is_valid_regex_pattern( $pattern ) && ( preg_match( $pattern, (string) $src ) === 1 || preg_match( $pattern, (string) $handle ) === 1 || preg_match( $pattern, (string) $tag ) === 1 ) ) {
					return true;
				}

				if ( '' !== $src && $this->pattern_matches_url( $pattern, (string) $src ) ) {
					return true;
				}

				if ( false !== strpos( $handle_lc, strtolower( $pattern ) ) || false !== strpos( $src_lc, strtolower( $pattern ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	private function is_fastlayer_runtime_handle( $handle ) {
		return in_array(
			strtolower( (string) $handle ),
			array(
				'fastlayer-lqip',
				'fastlayer-delay-loader',
				'fastlayer-smart-delay-loader',
				'fastlayer-instant-click',
				'fastlayer-youtube-facade',
				'fastlayer-lazyload',
			),
			true
		);
	}

	private function is_valid_regex_pattern( $pattern ) {
		if ( '' === (string) $pattern ) {
			return false;
		}

		// The @ operator silences the warning PHP raises for a malformed
		// pattern; only the boolean result matters here.
		$result = @preg_match( $pattern, '' );

		return false !== $result;
	}

	/**
	 * Handles that can realistically be printed on the current request.
	 *
	 * WordPress registers hundreds of handles per request (admin-only, block
	 * assets, REST assets...) that never reach the page. Running the closure
	 * over the whole registry would let unrelated, never-printed handles
	 * retract otherwise safe delay candidates, so the closure is scoped to the
	 * enqueue queue plus everything it transitively depends on.
	 */
	private function get_smart_delay_active_handles() {
		global $wp_scripts;

		$active = array();

		if ( ! isset( $wp_scripts ) || ! is_object( $wp_scripts ) || ! isset( $wp_scripts->queue ) || ! is_array( $wp_scripts->queue ) ) {
			return $active;
		}

		$queue = $wp_scripts->queue;
		$stack = $queue;

		while ( $stack ) {
			$handle = (string) array_pop( $stack );

			if ( '' === $handle || isset( $active[ $handle ] ) ) {
				continue;
			}

			if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
				continue;
			}

			$active[ $handle ] = true;

			$deps = isset( $wp_scripts->registered[ $handle ]->deps ) && is_array( $wp_scripts->registered[ $handle ]->deps )
				? $wp_scripts->registered[ $handle ]->deps
				: array();

			foreach ( $deps as $dep ) {
				$dep = (string) $dep;
				if ( '' !== $dep && ! isset( $active[ $dep ] ) ) {
					$stack[] = $dep;
				}
			}
		}

		return $active;
	}

	/**
	 * Whether a handle is an acceptable delay candidate, ignoring the
	 * dependency graph entirely.
	 */
	private function is_smart_delay_candidate( $handle, $src, $tag ) {
		$handle = (string) $handle;

		if ( '' === $handle ) {
			return false;
		}

		if ( $this->is_fastlayer_runtime_handle( $handle ) ) {
			return false;
		}

		if ( $this->is_smart_delay_excluded( $handle, $src, $tag ) ) {
			return false;
		}

		if ( $this->is_excluded_js( $src ) || $this->is_excluded_js_defer( $src, $handle ) ) {
			return false;
		}

		if ( $this->is_safe_mode_enabled() && '' !== (string) $src && $this->is_internal_url( $src ) ) {
			return false;
		}

		// Nothing to restore: either no external source and no inline body.
		if ( '' === (string) $src && ! preg_match( '#<script[^>]*>\s*.+?\s*</script>#is', (string) $tag ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Builds the Delay JS execution plan from the WordPress dependency graph.
	 *
	 * The invariant enforced here is:
	 *
	 *   A handle may only be delayed when every script that depends on it,
	 *   directly or transitively, is delayed as well.
	 *
	 * WordPress prints dependencies before dependents. If a dependency is
	 * deferred to interaction time while a dependent still runs during
	 * parsing, the dependent observes a half-initialised global
	 * (for example `backbone` executing `_.extend` before a delayed
	 * `underscore` has defined `_`), which is a hard console error.
	 *
	 * The set is therefore closed upwards over the "depends on" relation:
	 *
	 *   - a delayed handle drags its eligible dependents into the set, so the
	 *     whole chain is restored together in dependency order;
	 *   - if a dependent cannot be delayed (a critical handle such as
	 *     `elementor-frontend`, or a user exclusion), the dependency is
	 *     retracted from the set instead, so the dependent still finds it
	 *     already executed.
	 *
	 * Nothing here forces a critical handle to be delayed, so Delay JS stays
	 * selective: jQuery, Elementor frontend, Swiper, wp-hooks and friends are
	 * never delayed, and only genuine non-critical tails end up in the set.
	 *
	 * @return array{delayed:array<string,bool>,priority:array<string,int>}
	 */
	private function get_smart_delay_plan() {
		global $wp_scripts;

		// Footer code (Elementor's admin-bar tools, for one) enqueues scripts after
		// the header was printed, so a plan built earlier would miss new dependents.
		$queue_signature = ( isset( $wp_scripts ) && is_object( $wp_scripts ) && isset( $wp_scripts->queue ) && is_array( $wp_scripts->queue ) )
			? implode( ',', $wp_scripts->queue )
			: '';

		if ( null !== $this->smart_delay_plan && $queue_signature === $this->smart_delay_plan_queue ) {
			return $this->smart_delay_plan;
		}

		$this->smart_delay_plan_queue = $queue_signature;

		$empty = array(
			'delayed'  => array(),
			'priority' => array(),
		);

		if ( ! isset( $wp_scripts ) || ! is_object( $wp_scripts ) || ! isset( $wp_scripts->registered ) || ! is_array( $wp_scripts->registered ) ) {
			$this->smart_delay_plan = $empty;
			return $this->smart_delay_plan;
		}

		$registered = $wp_scripts->registered;
		$active     = $this->get_smart_delay_active_handles();

		if ( empty( $active ) ) {
			$this->smart_delay_plan = $empty;
			return $this->smart_delay_plan;
		}

		$deps       = array();
		$dependents = array();
		$candidate  = array();

		foreach ( $active as $handle => $unused ) {
			if ( ! isset( $registered[ $handle ] ) ) {
				continue;
			}

			$script      = $registered[ $handle ];
			$handle_deps = ( isset( $script->deps ) && is_array( $script->deps ) ) ? $script->deps : array();
			$clean_deps  = array();

			foreach ( $handle_deps as $dep ) {
				$dep = (string) $dep;
				if ( '' === $dep || ! isset( $registered[ $dep ] ) ) {
					continue;
				}
				$clean_deps[]         = $dep;
				$dependents[ $dep ][] = $handle;
			}

			$deps[ $handle ] = $clean_deps;

			$candidate[ $handle ] = $this->is_smart_delay_candidate(
				$handle,
				isset( $script->src ) ? $script->src : '',
				''
			);
		}

		// Seed the set with every eligible handle.
		$delayed = array();
		foreach ( $candidate as $handle => $is_candidate ) {
			if ( $is_candidate ) {
				$delayed[ $handle ] = true;
			}
		}

		// A handle already printed as delayed cannot be taken back, so it stays
		// delayed and drags every dependent with it, eligible or not.
		$locked = array();
		foreach ( array_keys( $this->smart_delay_printed ) as $handle ) {
			if ( isset( $deps[ $handle ] ) ) {
				$delayed[ $handle ] = true;
				$locked[ $handle ]  = true;
			}
		}

		// Close upwards over dependents. Bounded so a malformed graph
		// (dependency cycle reported by third-party code) cannot spin.
		$max_passes = count( $delayed ) + 5;

		for ( $pass = 0; $pass < $max_passes; $pass++ ) {
			$changed = false;
			$retract = array();

			foreach ( array_keys( $delayed ) as $handle ) {
				if ( ! isset( $dependents[ $handle ] ) ) {
					continue;
				}

				foreach ( $dependents[ $handle ] as $dependent ) {
					if ( isset( $locked[ $handle ] ) ) {
						if ( ! isset( $locked[ $dependent ] ) ) {
							$delayed[ $dependent ] = true;
							$locked[ $dependent ]  = true;
							$changed               = true;
						}
						continue;
					}

					if ( isset( $delayed[ $dependent ] ) ) {
						continue;
					}

					if ( ! empty( $candidate[ $dependent ] ) ) {
						$delayed[ $dependent ] = true;
						$changed               = true;
						continue;
					}

					// The dependent must run eagerly and needs this handle,
					// so this handle has to stay eager too.
					$retract[ $handle ] = true;
				}
			}

			if ( ! empty( $retract ) ) {
				foreach ( array_keys( $retract ) as $handle ) {
					if ( isset( $delayed[ $handle ] ) && ! isset( $locked[ $handle ] ) ) {
						unset( $delayed[ $handle ] );
						// Without this its own dependency re-adds it next pass, so the
						// set flip-flops and the dependency is never retracted.
						$candidate[ $handle ] = false;
						$changed              = true;
					}
				}
			}

			if ( ! $changed ) {
				break;
			}
		}

		// Topological depth across the delayed sub-graph, so the runtime can
		// restore dependencies before dependents instead of trusting DOM order.
		$priority  = array();
		$resolving = array();

		$depth = function ( $handle ) use ( &$depth, &$priority, &$resolving, $deps, $delayed ) {
			if ( isset( $priority[ $handle ] ) ) {
				return $priority[ $handle ];
			}

			if ( isset( $resolving[ $handle ] ) ) {
				// Defensive: treat a cycle as depth 0 rather than recursing.
				return 0;
			}

			$resolving[ $handle ] = true;
			$max                  = 0;

			foreach ( $deps[ $handle ] as $dep ) {
				if ( ! isset( $delayed[ $dep ] ) ) {
					continue;
				}

				$dep_depth = $depth( $dep ) + 1;
				if ( $dep_depth > $max ) {
					$max = $dep_depth;
				}
			}

			unset( $resolving[ $handle ] );

			$priority[ $handle ] = $max;

			return $max;
		};

		foreach ( array_keys( $delayed ) as $handle ) {
			$depth( $handle );
		}

		$this->smart_delay_plan = array(
			'delayed'  => $delayed,
			'priority' => $priority,
		);

		return $this->smart_delay_plan;
	}

	/**
	 * Restore order for one block of a handle's delayed script group.
	 *
	 * The value is `<dependency depth> * <stride> + <slot>`, which keeps two
	 * guarantees at once:
	 *
	 *   - every block of a dependency sits below every block of its dependent,
	 *     because a dependency always has a strictly smaller depth;
	 *   - inside one handle the order WordPress printed is kept:
	 *     translations -> "before" -> file -> "after".
	 */
	private function get_smart_delay_priority( $handle, $slot = 'script' ) {
		$plan = $this->get_smart_delay_plan();

		$depth = isset( $plan['priority'][ $handle ] ) ? (int) $plan['priority'][ $handle ] : 0;
		$base  = $depth * self::SMART_DELAY_PRIORITY_STRIDE;

		$slots = array(
			'translations' => 0,
			'before'       => 0,
			'script'       => 1,
			'after'        => 2,
		);

		$offset = isset( $slots[ $slot ] ) ? (int) $slots[ $slot ] : 1;

		return $base + $offset;
	}

	private function is_smart_delay_handle_delayed( $handle ) {
		$plan = $this->get_smart_delay_plan();

		return isset( $plan['delayed'][ (string) $handle ] );
	}

	/**
	 * Final authority for whether a handle's script group is delayed.
	 *
	 * The dependency-closure plan is the only decision point: a handle is
	 * delayed when the whole chain of scripts depending on it is delayed too,
	 * so nothing can execute before one of its dependencies.
	 *
	 * The guard below only detects markup this plugin already produced, so a
	 * delayed sibling block can never veto the decision for the group it
	 * belongs to.
	 */
	private function should_apply_smart_delay( $tag, $handle, $src ) {
		if ( false !== strpos( $tag, 'data-wpfl-delayed=' ) || false !== stripos( $tag, 'wpfastlayerlazyloadscript' ) ) {
			return false;
		}

		if ( ! $this->is_smart_delay_handle_delayed( $handle ) ) {
			return false;
		}

		$this->smart_delay_printed[ (string) $handle ] = true;

		return true;
	}

	public function maybe_add_async_attribute( $tag, $handle, $src ) {
		if ( ! $this->is_async_enabled() || $this->is_defer_enabled() || $this->is_smart_delay_enabled() || is_admin() || empty( $src ) || false !== strpos( $tag, ' async' ) || false !== strpos( $tag, ' defer' ) || ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) ) {
			return $tag;
		}

		if ( $this->is_excluded_js( $src, $handle ) || $this->is_excluded_js_defer( $src, $handle ) ) {
			return $tag;
		}

		if ( $this->is_safe_mode_enabled() && $this->is_internal_url( $src ) ) {
			return $tag;
		}

		// Scripts outside a combined file can depend on its members, so it keeps its place.
		if ( 0 === strpos( (string) $handle, 'fastlayer-combined-js' ) || $this->must_remain_synchronous_for_defer( $handle ) || $this->has_registered_dependents( $handle ) ) {
			return $tag;
		}

		return str_replace( '<script ', '<script async ', $tag );
	}

	/**
	 * Async scripts run in any order, so one that others depend on must not be async.
	 *
	 * @param string $handle Script handle.
	 * @return bool
	 */
	private function has_registered_dependents( $handle ) {
		foreach ( wp_scripts()->registered as $script ) {
			if ( in_array( (string) $handle, (array) $script->deps, true ) ) {
				return true;
			}
		}

		return false;
	}

	public function maybe_add_defer_attribute( $tag, $handle, $src ) {
		if ( is_admin() || false !== strpos( $tag, ' defer' ) || false !== strpos( $tag, ' async' ) || false !== stripos( $tag, 'wpfastlayerlazyloadscript' ) || false !== strpos( $tag, 'data-wpfl-delayed=' ) || ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) ) {
			return $tag;
		}

		// FastLayer runtime scripts implement the defer/placeholder behaviour
		// itself, so they must never be converted into delayed scripts.
		if ( $this->is_fastlayer_runtime_handle( $handle ) ) {
			return $tag;
		}

		if ( $this->is_smart_delay_enabled() ) {
			if ( $this->should_apply_smart_delay( $tag, $handle, $src ) ) {
				if ( $this->is_smart_delay_debug_enabled() ) {
					$this->debug_log_smart_delay(
						'script_delayed',
						array(
							'handle' => $handle,
							'src'    => $src,
						)
					);
				}

				return $this->wrap_smart_delay_script( $tag, $handle );
			}

			if ( $this->is_smart_delay_debug_enabled() ) {
				$this->debug_log_smart_delay(
					'script_excluded',
					array(
						'handle' => $handle,
						'src'    => $src,
					)
				);
				if ( false === stripos( $tag, 'data-wpfl-delay-excluded=' ) ) {
					$tag = str_replace( '<script ', '<script data-wpfl-delay-excluded="1" data-wpfl-handle="' . esc_attr( (string) $handle ) . '" ', $tag );
				}
			}
			// A script that is not delayed can still be deferred below.
		}

		if ( ! $this->is_defer_enabled() ) {
			return $tag;
		}

		if ( empty( $src ) ) {
			return $tag;
		}

		if ( $this->is_excluded_js( $src, $handle ) || $this->is_excluded_js_defer( $src, $handle ) ) {
			return $tag;
		}

		if ( $this->is_safe_mode_enabled() && $this->is_internal_url( $src ) ) {
			return $tag;
		}

		if ( $this->must_remain_synchronous_for_defer( $handle ) ) {
			return $tag;
		}

		return str_replace( '<script ', '<script defer ', $tag );
	}

	private function must_remain_synchronous_for_defer( $handle ) {
		$sync_handles = $this->get_defer_synchronous_handles();

		return isset( $sync_handles[ (string) $handle ] );
	}

	/**
	 * Scripts that must stay synchronous for "defer" to remain safe:
	 * any enqueued script carrying inline "before"/"after"/"data" scripts
	 * (they would otherwise run before the deferred dependency), plus every
	 * dependency those scripts rely on.
	 */
	private function get_defer_synchronous_handles() {
		$sync = array();

		global $wp_scripts;

		if ( ! isset( $wp_scripts->registered ) || ! is_array( $wp_scripts->registered ) ) {
			return $sync;
		}

		// Any registered script that carries inline "before"/"after"/"data"
		// output must stay synchronous: inline scripts run during parsing, so a
		// deferred dependency would not exist yet when they execute.
		foreach ( $wp_scripts->registered as $handle => $script ) {
			if ( $this->script_has_inline_extras( $script ) ) {
				$sync[ (string) $handle ] = true;
			}
		}

		$changed = true;
		while ( $changed ) {
			$changed = false;

			foreach ( array_keys( $sync ) as $sync_handle ) {
				if ( ! isset( $wp_scripts->registered[ $sync_handle ] ) ) {
					continue;
				}

				$deps = ( isset( $wp_scripts->registered[ $sync_handle ]->deps ) && is_array( $wp_scripts->registered[ $sync_handle ]->deps ) )
					? $wp_scripts->registered[ $sync_handle ]->deps
					: array();

				foreach ( $deps as $dep ) {
					$dep = (string) $dep;

					if ( '' === $dep || isset( $sync[ $dep ] ) ) {
						continue;
					}

					$sync[ $dep ] = true;
					$changed      = true;
				}
			}
		}

		return $sync;
	}

	private function script_has_inline_extras( $script ) {
		if ( ! is_object( $script ) || ! isset( $script->extra ) || ! is_array( $script->extra ) ) {
			return false;
		}

		foreach ( array( 'data', 'before', 'after' ) as $key ) {
			if ( ! isset( $script->extra[ $key ] ) ) {
				continue;
			}

			$value = $script->extra[ $key ];

			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return true;
			}

			if ( is_array( $value ) && ! empty( $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Placeholder attributes for one block of a handle's script group.
	 *
	 * Block kinds, in the order WordPress prints them:
	 *
	 *   translations -> inline "before" -> external file -> inline "after"
	 *
	 * `translations` is treated like `before` because it is printed in front
	 * of the script and its localized strings are consumed by that script.
	 */
	private function get_smart_delay_block_slot( $block, $handle ) {
		$type_regex = '/\stype\s*=\s*("|\')(.*?)\1/i';

		if ( preg_match( $type_regex, (string) $block, $type_match ) && ! $this->is_allowed_js_type( trim( $type_match[2] ) ) ) {
			return null;
		}

		if ( preg_match( '/\ssrc\s*=\s*("|\')/i', (string) $block ) ) {
			return 'script';
		}

		if ( ! preg_match( '/\sid\s*=\s*("|\')(.*?)\1/i', (string) $block, $id_match ) ) {
			return null;
		}

		$id   = (string) $id_match[2];
		$stem = (string) $handle . '-js';

		if ( 0 === strpos( $id, $stem . '-translations' ) ) {
			return 'translations';
		}

		if ( 0 === strpos( $id, $stem . '-before' ) ) {
			return 'before';
		}

		if ( 0 === strpos( $id, $stem . '-after' ) ) {
			return 'after';
		}

		return null;
	}

	/**
	 * Rewrites one block of a handle's script group into a delayed
	 * placeholder that the runtime can restore later.
	 */
	private function delay_smart_delay_block( $block, $handle, $slot ) {
		$block = preg_replace( '/\stype\s*=\s*("|\')(.*?)\1/i', ' data-wpfl-type=$1$2$1', $block, 1 );
		$block = preg_replace( '/\ssrc\s*=\s*("|\')(.*?)\1/i', ' data-wpfl-src=$1$2$1', $block, 1 );

		$attributes = '<script type="text/wp-fastlayer-delay"'
			. ' data-wpfl-delayed="1"'
			. ' data-wpfl-handle="' . esc_attr( (string) $handle ) . '"'
			. ' data-wpfl-slot="' . esc_attr( (string) $slot ) . '"'
			. ' data-wpfl-priority="' . esc_attr( (string) $this->get_smart_delay_priority( $handle, $slot ) ) . '"';

		return preg_replace( '/^<script\b/i', $attributes, $block, 1 );
	}

	/**
	 * Turns the whole script group WordPress built for a handle into delayed
	 * placeholders, keeping the group's internal order intact.
	 *
	 * `WP_Scripts::do_item()` hands `script_loader_tag` one compound string:
	 *
	 *     [translations] [before] <script src> [after]
	 *
	 * Delaying must therefore be decided once for the whole group. Deciding
	 * the inline blocks separately (through `wp_inline_script_attributes`)
	 * leaves the group half delayed: a delayed inline "before" block in front
	 * of an eager script, or an eager dependent in front of a delayed
	 * dependency, both invert the order WordPress intended.
	 *
	 * Every block also carries the topological depth of its handle from the
	 * dependency graph, so the runtime restores dependencies before dependents
	 * instead of trusting DOM order.
	 */
	private function wrap_smart_delay_script( $tag, $handle ) {
		$pattern = '#<script\b[^>]*>.*?</script>#is';

		// WordPress prints an explicit closing tag, but a third-party filter may
		// hand over `<script ... />`. Normalizing it keeps the block matching
		// below from swallowing a sibling block while looking for `</script>`.
		$tag = preg_replace( '/(<script\b[^>]*?)\/>/i', '$1></script>', (string) $tag );

		if ( ! is_string( $tag ) || ! preg_match_all( $pattern, $tag, $matches ) ) {
			return $tag;
		}

		$slots = array();

		foreach ( $matches[0] as $block ) {
			$slot = $this->get_smart_delay_block_slot( $block, $handle );

			// Unknown or non-JavaScript block in the group: keep the group
			// eager so WordPress keeps printing it in its own order.
			if ( null === $slot ) {
				return $tag;
			}

			$slots[] = $slot;
		}

		if ( empty( $slots ) ) {
			return $tag;
		}

		$handle  = (string) $handle;
		$index   = 0;
		$wrapped = preg_replace_callback(
			$pattern,
			function ( $match ) use ( $handle, $slots, &$index ) {
				$slot = $slots[ $index ];
				$index++;

				return $this->delay_smart_delay_block( $match[0], $handle, $slot );
			},
			$tag
		);

		return null === $wrapped ? $tag : $wrapped;
	}

	private function is_allowed_js_type( $type ) {
		return in_array( trim( strtolower( $type ) ), $this->allowed_js_types, true );
	}

	public function enqueue_delay_js_loader() {
		if ( $this->should_skip_optimization() ) {
			return;
		}

		if ( is_admin() || ! $this->is_smart_delay_enabled() ) {
			return;
		}

		$this->enqueue_smart_delay_js_loader();
	}

	private function is_smart_delay_inline_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return $this->is_smart_delay_enabled()
			&& isset( $options['enable_js_delay_inline'] )
			&& '1' === (string) $options['enable_js_delay_inline'];
	}

	private function is_smart_delay_click_replay_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return ! isset( $options['enable_js_delay_click_replay'] ) || '1' === (string) $options['enable_js_delay_click_replay'];
	}

	private function enqueue_smart_delay_js_loader() {
		$config = array(
			'timeout'     => $this->get_smart_delay_timeout(),
			'debug'       => $this->is_smart_delay_debug_enabled(),
			'clickReplay' => $this->is_smart_delay_click_replay_enabled(),
			'events'      => array( 'scroll', 'mousemove', 'click', 'touchstart', 'keydown' ),
			'prefix'      => '[WP FastLayer Delay]',
		);

		$config_json = wp_json_encode( $config );
		if ( ! is_string( $config_json ) || '' === $config_json ) {
			return;
		}

		wp_register_script( 'fastlayer-smart-delay-loader', FASTLAYER_URL . 'assets/js/delay-js.js', array(), FASTLAYER_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'fastlayer-smart-delay-loader' );
		wp_add_inline_script( 'fastlayer-smart-delay-loader', 'window.fastLayerDelayConfig=' . $config_json . ';', 'before' );
	}

	/**
	 * Delays matching raw HTML <script> tags (third-party analytics, pixels, chat widgets)
	 * while strictly protecting GDPR consent scripts, non-JS script types, and document.write (R11).
	 *
	 * @param string $html Full HTML document.
	 * @return string
	 */
	private function delay_inline_html_scripts( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		if ( false === strpos( $html, '<script' ) && 1 !== preg_match( '/<script/i', $html ) ) {
			return $html;
		}

		if ( ! $this->is_smart_delay_inline_enabled() ) {
			return $html;
		}

		$options       = get_option( 'fastlayer_options', array() );
		$user_patterns = array();
		if ( ! empty( $options['smart_js_delay_inline_patterns'] ) && is_string( $options['smart_js_delay_inline_patterns'] ) ) {
			foreach ( (array) preg_split( '/\r?\n/', trim( $options['smart_js_delay_inline_patterns'] ) ) as $line ) {
				$line = trim( (string) $line );
				if ( '' !== $line ) {
					$user_patterns[] = $line;
				}
			}
		}

		$default_patterns = array(
			'googletagmanager.com/gtm.js',
			'googletagmanager.com/gtag/js',
			'google-analytics.com/analytics.js',
			'connect.facebook.net',
			'fbq(',
			'static.hotjar.com',
			'clarity.ms',
			'analytics.tiktok.com',
			'snap.licdn.com',
			's.pinimg.com',
			'doubleclick.net',
			'adsbygoogle.js',
			'crisp.chat',
			'tawk.to',
			'intercom.io',
			'js.hs-scripts.com',
		);

		/**
		 * Filters the patterns used by Delay JS v2 to identify delayable raw <script> tags.
		 *
		 * @param array<int,string> $patterns Substring patterns.
		 */
		$patterns = (array) apply_filters( 'fastlayer_delay_js_inline_patterns', array_merge( $default_patterns, $user_patterns ) );

		// Hard never-delay tokens (GDPR consent managers, consent mode defaults, FastLayer runtime).
		$never_delay = array(
			'cookiebot',
			'cookieyes',
			'complianz',
			'cmplz',
			'onetrust',
			'optanon',
			'borlabs',
			'iubenda',
			'cookie-law-info',
			'gdpr-cookie',
			'moove_gdpr',
			'termly.io',
			"gtag('consent'",
			'gtag("consent"',
			'document.write(',
			'fastlayerdelayconfig',
			'wp-fastlayer',
			'fastlayer-smart-delay-loader',
			'fastlayer-instant-click',
			'fastlayer-youtube-facade',
			'fastlayer-lazyload',
		);

		$raw_exclusions  = isset( $options['smart_js_delay_exclusions'] ) && is_string( $options['smart_js_delay_exclusions'] ) ? $options['smart_js_delay_exclusions'] : '';
		$user_exclusions = '' !== trim( $raw_exclusions ) ? (array) preg_split( '/\r?\n/', trim( $raw_exclusions ) ) : array();

		$result = preg_replace_callback(
			'/<script\b([^>]*)>([\s\S]*?)<\/script>/i',
			function ( $matches ) use ( $patterns, $never_delay, $user_exclusions ) {
				$full  = $matches[0];
				$attrs = $matches[1];
				$body  = $matches[2];

				// Already delayed or explicitly opted out.
				if ( false !== stripos( $attrs, 'data-wpfl-delayed' )
					|| false !== stripos( $attrs, 'text/wp-fastlayer-delay' )
					|| 1 === preg_match( '/\b(?:data-no-delay|data-no-optimize)\b/i', $attrs )
				) {
					return $full;
				}

				// Never touch non-JS script types (JSON-LD, speculationrules, importmap, templates).
				$orig_type = '';
				if ( preg_match( '/\btype\s*=\s*(["\'])(.*?)\1/i', $attrs, $type_match ) ) {
					$orig_type = trim( $type_match[2] );
					if ( '' !== $orig_type && ! $this->is_allowed_js_type( $orig_type ) ) {
						return $full;
					}
				}

				$haystack = strtolower( $attrs . "\n" . $body );

				// Hard GDPR / consent / document.write / runtime protection (R11).
				foreach ( $never_delay as $guard ) {
					if ( false !== strpos( $haystack, $guard ) ) {
						return $full;
					}
				}

				// Respect user smart_js_delay_exclusions.
				foreach ( $user_exclusions as $excl ) {
					$excl_clean = trim( (string) $excl );
					if ( '' !== $excl_clean && false !== stripos( $full, $excl_clean ) ) {
						return $full;
					}
				}

				// Only delay scripts matching the safe pattern allowlist.
				$matched = false;
				foreach ( $patterns as $pat ) {
					$pat = trim( (string) $pat );
					if ( '' !== $pat && false !== stripos( $full, $pat ) ) {
						$matched = true;
						break;
					}
				}
				if ( ! $matched ) {
					return $full;
				}

				// Rewrite tag while preserving nonce, integrity, id, async/defer removal at replay time.
				$new_attrs = $attrs;
				if ( '' !== $orig_type && isset( $type_match[0] ) ) {
					$new_attrs = str_replace( $type_match[0], 'data-wpfl-type="' . esc_attr( $orig_type ) . '"', $new_attrs );
				}
				if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $new_attrs, $src_match ) ) {
					$new_attrs = str_replace( $src_match[0], 'data-wpfl-src="' . esc_attr( $src_match[2] ) . '"', $new_attrs );
				}

				$prefix        = 'type="text/wp-fastlayer-delay" data-wpfl-delayed="1" data-wpfl-slot="inline-html" data-wpfl-priority="500"';
				$trimmed_attrs = trim( $new_attrs );

				return '<script ' . $prefix . ( '' !== $trimmed_attrs ? ' ' . $trimmed_attrs : '' ) . '>' . $body . '</script>';
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Default core scripts that must NEVER be combined, async'd, or deferred by default
	 * to prevent breaking inline scripts, page builders, and eCommerce carts.
	 *
	 * @return array
	 */
	private function get_default_js_exclusions() {
		return array(
			'jquery.js',
			'jquery.min.js',
			'jquery-core.js',
			'jquery-migrate',
			'wp-includes/js/jquery/',
			'elementor/assets/js/frontend',
			'elementor-pro/assets/js/frontend',
			'header-footer-elementor',
			'hfe-frontend-js',
			'themes/Divi/',
			'divi-custom-script',
			'et-builder',
			'et_pb',
			'custom.unified.js',
			'swiper',
			'gravityforms',
			'turnstile',
			'webpack.runtime',
			'wc-cart-fragments',
			'woocommerce.min.js',
		);
	}

	/**
	 * Default stylesheets that must NEVER be combined by default to prevent layout distortion.
	 *
	 * @return array
	 */
	private function get_default_css_exclusions() {
		return array(
			'uploads/elementor/css/post-',
			'elementor-frontend',
			'elementor-icons',
			'header-footer-elementor',
			'hfe-style',
			'hfe-widgets-style',
			'themes/Divi/',
			'divi-style',
			'et-builder',
			'et_pb',
			'et-core-unified',
			'swiper',
			'gravityforms',
			'turnstile',
			'dashicons',
			'admin-bar',
			'woocommerce-layout',
			'woocommerce-smallscreen',
		);
	}

	private function get_exclude_css_patterns() {
		$options       = get_option( 'fastlayer_options', array() );
		$user_patterns = isset( $options['exclude_css_files'] ) ? preg_split( '/\r?\n/', trim( (string) $options['exclude_css_files'] ) ) : array();
		$user_patterns = is_array( $user_patterns ) ? array_filter( array_map( 'trim', $user_patterns ) ) : array();
		return array_merge( $this->get_default_css_exclusions(), $user_patterns );
	}

	private function get_exclude_js_patterns() {
		$options       = get_option( 'fastlayer_options', array() );
		$user_patterns = isset( $options['exclude_js_files'] ) ? preg_split( '/\r?\n/', trim( (string) $options['exclude_js_files'] ) ) : array();
		$user_patterns = is_array( $user_patterns ) ? array_filter( array_map( 'trim', $user_patterns ) ) : array();
		return array_merge( $this->get_default_js_exclusions(), $user_patterns );
	}

	private function get_exclude_js_defer_patterns() {
		$options       = get_option( 'fastlayer_options', array() );
		$user_patterns = isset( $options['exclude_js_defer'] ) ? preg_split( '/\r?\n/', trim( (string) $options['exclude_js_defer'] ) ) : array();
		$user_patterns = is_array( $user_patterns ) ? array_filter( array_map( 'trim', $user_patterns ) ) : array();
		return array_merge( $this->get_default_js_exclusions(), $user_patterns );
	}

	private function is_excluded_css( $url, $handle = '' ) {
		$handle_lc        = strtolower( (string) $handle );
		$critical_handles = array(
			'admin-bar',
			'dashicons',
			'elementor-frontend',
			'elementor-icons',
			'elementor-pro',
			'hfe-style',
			'hfe-widgets-style',
			'divi-style',
			'divi-style-parent',
			'et-builder-modules-style',
			'et-shortcodes-css',
			'swiper',
			'swiper-css',
			'gform_gravityforms',
			'gravity_forms',
		);
		if ( '' !== $handle_lc ) {
			if ( in_array( $handle_lc, $critical_handles, true ) ) {
				return true;
			}
			foreach ( array( 'divi', 'et-builder', 'hfe', 'elementor', 'swiper', 'turnstile', 'gform' ) as $prefix ) {
				if ( false !== strpos( $handle_lc, $prefix ) ) {
					return true;
				}
			}
		}
		$patterns = array_merge( $this->get_exclude_css_patterns(), $this->get_icon_css_exclusion_patterns() );

		return $this->is_excluded_by_patterns( $url, $patterns );
	}

	private function is_excluded_js( $url, $handle = '' ) {
		$handle_lc        = strtolower( (string) $handle );
		$critical_handles = array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'elementor-frontend',
			'elementor-pro-frontend',
			'divi-custom-script',
			'et-builder-modules-script',
			'et-builder-modules-global-functions-script',
			'et-shortcodes-js',
			'hfe-frontend-js',
			'swiper',
			'swiper-js',
			'turnstile',
			'cf-turnstile',
			'gform_gravityforms',
		);
		if ( '' !== $handle_lc ) {
			if ( in_array( $handle_lc, $critical_handles, true ) ) {
				return true;
			}
			foreach ( array( 'divi', 'et-builder', 'hfe', 'swiper', 'turnstile', 'gform' ) as $prefix ) {
				if ( false !== strpos( $handle_lc, $prefix ) ) {
					return true;
				}
			}
		}
		return $this->is_excluded_by_patterns( $url, $this->get_exclude_js_patterns() );
	}

	private function is_excluded_js_defer( $url, $handle = '' ) {
		$handle_lc        = strtolower( (string) $handle );
		$critical_handles = array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'elementor-frontend',
			'elementor-pro-frontend',
			'divi-custom-script',
			'et-builder-modules-script',
			'et-builder-modules-global-functions-script',
			'et-shortcodes-js',
			'hfe-frontend-js',
			'swiper',
			'swiper-js',
			'turnstile',
			'cf-turnstile',
			'gform_gravityforms',
		);
		if ( '' !== $handle_lc ) {
			if ( in_array( $handle_lc, $critical_handles, true ) ) {
				return true;
			}
			foreach ( array( 'divi', 'et-builder', 'hfe', 'swiper', 'turnstile', 'gform' ) as $prefix ) {
				if ( false !== strpos( $handle_lc, $prefix ) ) {
					return true;
				}
			}
		}
		$patterns = $this->get_exclude_js_defer_patterns();

		return $this->is_excluded_by_patterns( $url, $patterns )
			|| $this->is_excluded_by_patterns( $this->original_js_src[ (string) $handle ] ?? '', $patterns );
	}

	private function is_css_combine_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_css_combine'] ) && '1' === (string) $options['enable_css_combine'];
	}

	private function is_js_combine_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_js_combine'] ) && '1' === (string) $options['enable_js_combine'];
	}

	public function maybe_combine_css_tag( $tag, $handle, $href, $media ) {
		if ( ! $this->is_css_combine_enabled() || is_admin() || empty( $href ) ) {
			return $tag;
		}

		// A later member of a bundle already printed with the run's first stylesheet.
		if ( isset( $this->combined_css_handles[ $handle ] ) ) {
			return '';
		}

		if ( $this->is_icon_stylesheet( $href ) ) {
			$this->debug_log(
				'icon_stylesheet_detected',
				array(
					'handle' => $handle,
					'url'    => $href,
					'source' => 'combine_tag',
				)
			);
			$this->debug_log(
				'stylesheet_excluded_from_unused_css',
				array(
					'handle' => $handle,
					'url'    => $href,
					'source' => 'combine_tag',
				)
			);
			return $tag;
		}

		if ( $this->is_safe_mode_enabled() || ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) || $this->is_excluded_css( $href, $handle ) || ! $this->is_internal_url( $href ) ) {
			return $tag;
		}

		$run = $this->get_combined_css_run( $handle );
		if ( count( $run ) < 2 ) {
			return $tag;
		}

		$url = $this->generate_combined_css_url( $run );
		if ( '' === $url ) {
			return $tag;
		}

		$printed = $this->render_registered_stylesheet_tag( $url, $this->get_css_group_key( $media ) . ( $this->combined_css_runs > 0 ? '-' . ( $this->combined_css_runs + 1 ) : '' ), $media, $tag );
		if ( $printed === $tag ) {
			return $tag;
		}

		++$this->combined_css_runs;
		foreach ( array_slice( $run, 1 ) as $member ) {
			$this->combined_css_handles[ $member ] = true;
		}

		return $this->add_combined_handles_attribute( $printed, $run );
	}

	/**
	 * Renders the combined stylesheet through WordPress's own style printer.
	 *
	 * The combined URL is registered with wp_register_style() and the tag is
	 * produced by WP_Styles::do_item(), so markup, media handling and escaping
	 * stay exactly in line with every other stylesheet WordPress prints. The
	 * <link> is still substituted in via the style_loader_tag filter: that
	 * filter is the point where the group order is already fixed and where a
	 * single combined request can replace its group of originals without
	 * duplicating or reordering anything.
	 */
	private function render_registered_stylesheet_tag( $combined_url, $handle_suffix, $media, $fallback_tag ) {
		$combined_handle = 'fastlayer-combined-css-' . $handle_suffix;

		if ( ! wp_style_is( $combined_handle, 'registered' ) ) {
			wp_register_style( $combined_handle, $combined_url, array(), FASTLAYER_VERSION, $media );
		}

		// WP_Styles::do_item() is the only supported way to print a stylesheet
		// tag. If the styles registry is unavailable, fall back to the original
		// uncombined tag rather than hand-building markup.
		global $wp_styles;
		if ( ! isset( $wp_styles ) || ! ( $wp_styles instanceof \WP_Styles ) ) {
			return $fallback_tag;
		}

		ob_start();
		$wp_styles->do_item( $combined_handle );
		$tag = (string) ob_get_clean();

		if ( '' === trim( $tag ) ) {
			return $fallback_tag;
		}

		return $tag;
	}

	public function maybe_combine_js_tag( $tag, $handle, $src ) {
		if ( ! $this->is_js_combine_enabled() || is_admin() || empty( $src ) ) {
			return $tag;
		}

		// A later member of a bundle already printed with the run's first script.
		if ( isset( $this->combined_js_handles[ $handle ] ) ) {
			return '';
		}

		if ( $this->is_safe_mode_enabled() || ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) || $this->is_excluded_js( $src, $handle ) || ! $this->is_internal_url( $src ) ) {
			return $tag;
		}

		$run = $this->get_combined_js_run( $handle );
		if ( count( $run ) < 2 ) {
			return $tag;
		}

		$url = $this->generate_combined_js_url( $run );
		if ( '' === $url ) {
			return $tag;
		}

		$printed = $this->render_registered_script_tag( $url, $tag, 'fastlayer-combined-js' . ( $this->combined_js_runs > 0 ? '-' . ( $this->combined_js_runs + 1 ) : '' ) );
		if ( $printed === $tag ) {
			return $tag;
		}

		++$this->combined_js_runs;
		foreach ( array_slice( $run, 1 ) as $member ) {
			$this->combined_js_handles[ $member ] = true;
		}

		return $this->add_combined_handles_attribute( $printed, $run );
	}

	/**
	 * Names the files inside a combined tag, so the homepage scan can list them.
	 *
	 * @param string   $tag     Combined <link> or <script> tag.
	 * @param string[] $handles Handles merged into it.
	 * @return string
	 */
	private function add_combined_handles_attribute( $tag, array $handles ) {
		return (string) preg_replace_callback(
			'/<(?:link|script)\b(?=[^>]*\s(?:href|src)=)/i',
			static function ( $matches ) use ( $handles ) {
				return $matches[0] . ' data-wpfl-handles="' . esc_attr( implode( ',', $handles ) ) . '"';
			},
			$tag,
			1
		);
	}

	/**
	 * Renders the combined script through WordPress's own script printer.
	 *
	 * As with the combined stylesheet, the URL is handed to wp_register_script()
	 * and the tag is generated by WP_Scripts::do_item(), then substituted for
	 * the group's first <script> through the script_loader_tag filter. Deferral
	 * and async handling keep flowing through the same script_loader_tag filters
	 * as every other script.
	 */
	private function render_registered_script_tag( $combined_url, $fallback_tag, $combined_handle = 'fastlayer-combined-js' ) {
		if ( ! wp_script_is( $combined_handle, 'registered' ) ) {
			wp_register_script( $combined_handle, $combined_url, array(), FASTLAYER_VERSION, array( 'in_footer' => true ) );
		}

		// WP_Scripts::do_item() is the only supported way to print a script tag.
		// If the scripts registry is unavailable, fall back to the original
		// uncombined tag rather than hand-building markup.
		global $wp_scripts;
		if ( ! isset( $wp_scripts ) || ! ( $wp_scripts instanceof \WP_Scripts ) ) {
			return $fallback_tag;
		}

		ob_start();
		$wp_scripts->do_item( $combined_handle );
		$tag = (string) ob_get_clean();

		if ( '' === trim( $tag ) ) {
			return $fallback_tag;
		}

		return $tag;
	}

	/**
	 * Returns the run of stylesheets that WordPress is about to print back to
	 * back, starting at $handle, that can share one file.
	 *
	 * The run follows WP_Styles::$to_do, the real print order, and stops at the
	 * first stylesheet that cannot be merged. Later rules win in CSS, so moving
	 * a stylesheet past another one would change how the page looks.
	 *
	 * @param string $handle The stylesheet whose tag is being printed.
	 * @return string[]
	 */
	private function get_combined_css_run( $handle ) {
		global $wp_styles;

		if ( ! ( $wp_styles instanceof \WP_Styles ) || ! is_array( $wp_styles->to_do ) || ! $this->is_combinable_css_handle( $handle ) ) {
			return array();
		}

		// do_items() unsets printed entries, so the keys are not offsets.
		$to_do    = array_values( $wp_styles->to_do );
		$position = array_search( $handle, $to_do, true );
		if ( false === $position ) {
			return array();
		}

		$media_key = $this->get_css_group_key( $this->get_style_media( $wp_styles->registered[ $handle ] ) );
		$run       = array( $handle );
		$last      = $wp_styles->registered[ $handle ];
		foreach ( array_slice( $to_do, $position + 1 ) as $next ) {
			// Inline CSS prints right after its own stylesheet, so nothing that
			// follows it may move into the bundle.
			if ( ! empty( $last->extra['after'] ) ) {
				break;
			}

			if ( in_array( $next, $wp_styles->done, true ) || ! isset( $wp_styles->registered[ $next ] ) ) {
				continue;
			}

			$style = $wp_styles->registered[ $next ];
			// An alias with no source and no inline CSS prints nothing.
			if ( empty( $style->src ) && empty( $style->extra['after'] ) ) {
				continue;
			}

			if ( $media_key !== $this->get_css_group_key( $this->get_style_media( $style ) ) || ! $this->is_combinable_css_handle( $next ) ) {
				break;
			}

			$run[] = $next;
			$last  = $style;
		}

		return $run;
	}

	/**
	 * Whether a stylesheet's tag can be replaced by a combined file.
	 *
	 * @param string $handle Registered stylesheet handle.
	 * @return bool
	 */
	private function is_combinable_css_handle( $handle ) {
		global $wp_styles;

		if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
			return false;
		}

		$style = $wp_styles->registered[ $handle ];
		$href  = $style->src;
		if ( empty( $href ) || $this->is_excluded_css( $href, $handle ) || ! $this->is_internal_url( $href ) ) {
			return false;
		}

		// These are printed on the stylesheet's own tag: a condition, a
		// right-to-left variant, an alternate sheet or its title.
		if ( ! empty( $style->extra['conditional'] ) || ! empty( $style->extra['rtl'] ) || ! empty( $style->extra['alt'] ) || ! empty( $style->extra['title'] ) ) {
			return false;
		}

		$path = $this->url_to_path( $href );
		if ( ! $this->is_readable_asset_file( $path, 'css' ) ) {
			return false;
		}

		$content = file_get_contents( $path );
		if ( ! is_string( $content ) || '' === $content || $this->should_skip_css_minification( $content ) ) {
			return false;
		}

		// @import is only valid at the very top of a stylesheet. Once the file
		// is concatenated into a bundle it would be ignored.
		if ( false !== stripos( $content, '@import' ) ) {
			return false;
		}

		if ( $this->is_icon_stylesheet( $href, $content ) ) {
			foreach ( array( 'icon_stylesheet_detected', 'stylesheet_excluded_from_unused_css' ) as $event ) {
				$this->debug_log(
					$event,
					array(
						'handle' => $handle,
						'url'    => $href,
						'source' => 'combined_css_run',
					)
				);
			}
			return false;
		}

		return true;
	}

	/**
	 * The media a stylesheet prints with. WordPress keeps it in $args.
	 *
	 * @param \_WP_Dependency $style Registered stylesheet.
	 * @return string
	 */
	private function get_style_media( $style ) {
		return is_string( $style->args ) && '' !== trim( $style->args ) ? trim( $style->args ) : 'all';
	}

	private function get_css_group_key( $media ) {
		$media = trim( strtolower( $media ) );
		if ( '' === $media ) {
			return 'all';
		}

		return preg_replace( '/[^a-z0-9_-]+/', '-', $media );
	}

	private function is_excluded_by_patterns( $url, $patterns ) {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( $pattern );
			if ( '' === $pattern ) {
				continue;
			}

			if ( $this->pattern_matches_url( $pattern, $url ) ) {
				return true;
			}
		}

		return false;
	}

	private function pattern_matches_url( $pattern, $url ) {
		$pattern = trim( $pattern );
		if ( '' === $pattern || '' === $url ) {
			return false;
		}

		if ( preg_match( '#^/.*/[a-z]*$#i', $pattern ) ) {
			return preg_match( $pattern, $url ) === 1;
		}

		$url     = str_replace( '\\', '/', $url );
		$pattern = str_replace( '\\', '/', $pattern );

		$url_path     = $this->strip_url_domain( $url );
		$pattern_path = $this->strip_url_domain( $pattern );

		if ( false !== strpos( $pattern, '*' ) || false !== strpos( $pattern, '(.*)' ) ) {
			$regex = '#^' . str_replace( array( '\\\*', '\\(\.\*\\)' ), array( '.*', '.*' ), preg_quote( $pattern, '#' ) ) . '$#i';
			return preg_match( $regex, $url ) === 1 || preg_match( $regex, $url_path ) === 1;
		}

		if ( filter_var( $pattern, FILTER_VALIDATE_URL ) ) {
			return stripos( $url, $pattern ) !== false || stripos( $url_path, $pattern_path ) !== false;
		}

		return stripos( $url, $pattern ) !== false || stripos( $url_path, $pattern_path ) !== false;
	}

	private function strip_url_domain( $url ) {
		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['path'] ) ) {
			return $url;
		}

		$path = $parsed['path'];
		if ( isset( $parsed['query'] ) ) {
			$path .= '?' . $parsed['query'];
		}

		return $path;
	}

	private function is_internal_url( $url ) {
		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['host'] ) ) {
			return true;
		}

		$host      = strtolower( (string) $parsed['host'] );
		$site      = wp_parse_url( site_url() );
		$home      = wp_parse_url( home_url() );
		$site_host = isset( $site['host'] ) ? strtolower( (string) $site['host'] ) : '';
		$home_host = isset( $home['host'] ) ? strtolower( (string) $home['host'] ) : '';

		if ( $host === $site_host || $host === $home_host ) {
			return true;
		}

		$norm_host = preg_replace( '/^www\./', '', $host );
		if ( '' !== $site_host && preg_replace( '/^www\./', '', $site_host ) === $norm_host ) {
			return true;
		}
		if ( '' !== $home_host && preg_replace( '/^www\./', '', $home_host ) === $norm_host ) {
			return true;
		}

		return false;
	}

	private function is_already_minified_url( $url, $ext = 'css' ) {
		if ( false !== strpos( (string) $url, 'wp-fastlayer-min/' ) ) {
			return true;
		}

		$parsed = wp_parse_url( (string) $url );
		$path   = isset( $parsed['path'] ) ? strtolower( (string) $parsed['path'] ) : '';
		if ( '' === $path ) {
			return false;
		}

		$expected_ext = '.' . ltrim( strtolower( (string) $ext ), '.' );
		if ( substr( $path, -strlen( $expected_ext ) ) !== $expected_ext ) {
			return false;
		}

		return (bool) preg_match( '/(?:[\.\-_]min|[\.\-_]prod)\.' . preg_quote( ltrim( $expected_ext, '.' ), '/' ) . '$/i', $path );
	}

	private function is_structural_stylesheet( $href, $handle = '' ) {
		$handle_lc = strtolower( (string) $handle );
		$href_lc   = strtolower( (string) $href );

		$structural_handles = array(
			'divi-style',
			'divi-style-parent',
			'elementor-frontend',
			'elementor-icons',
			'elementor-pro',
			'hfe-style',
			'hfe-widgets-style',
			'dashicons',
			'admin-bar',
			'woocommerce-layout',
			'woocommerce-smallscreen',
			'wp-block-library',
			'wp-block-library-theme',
			'global-styles',
		);

		if ( '' !== $handle_lc ) {
			if ( in_array( $handle_lc, $structural_handles, true ) ) {
				return true;
			}
			if ( function_exists( 'get_stylesheet' ) && strtolower( (string) get_stylesheet() ) === $handle_lc ) {
				return true;
			}
			if ( function_exists( 'get_template' ) && strtolower( (string) get_template() ) === $handle_lc ) {
				return true;
			}
		}

		if ( function_exists( 'get_stylesheet_uri' ) ) {
			$stylesheet_uri = strtolower( (string) get_stylesheet_uri() );
			if ( '' !== $stylesheet_uri && false !== strpos( $href_lc, $this->strip_url_domain( $stylesheet_uri ) ) ) {
				return true;
			}
		}

		if ( function_exists( 'get_template_directory_uri' ) ) {
			$template_uri = strtolower( (string) get_template_directory_uri() );
			if ( '' !== $template_uri && false !== strpos( $href_lc, $this->strip_url_domain( $template_uri ) . '/style' ) ) {
				return true;
			}
		}

		$structural_patterns = array(
			'/themes\/[^\/]+\/style(?:\.min)?\.css/i',
			'/elementor\/assets\/css\/frontend(?:\.min)?\.css/i',
			'/header-footer-elementor/i',
			'/themes\/Divi/i',
			'/et-builder/i',
			'/et-core-unified/i',
		);

		foreach ( $structural_patterns as $pattern ) {
			if ( preg_match( $pattern, $href ) ) {
				return true;
			}
		}

		return false;
	}

	public function minify_css() {
		if ( ! $this->is_css_enabled() || is_admin() ) {
			return;
		}

		global $wp_styles;
		if ( ! isset( $wp_styles->registered ) || ! is_array( $wp_styles->registered ) ) {
			return;
		}

		foreach ( $wp_styles->registered as $handle => $style ) {
			if ( ! empty( $style->src ) && false !== strpos( $style->src, '.css' ) && ! $this->is_excluded_css( $style->src, $handle ) ) {
				if ( ! $this->is_internal_url( $style->src ) ) {
					$this->debug_log(
						'skipped_remote_stylesheet',
						array(
							'handle' => $handle,
							'url'    => $style->src,
						)
					);
					continue;
				}

				$style->src = $this->minify_css_content( $style->src, $handle );
			}
		}
	}

	public function minify_js() {
		if ( ! $this->is_js_enabled() || is_admin() ) {
			return;
		}

		global $wp_scripts;
		if ( ! isset( $wp_scripts->registered ) || ! is_array( $wp_scripts->registered ) ) {
			return;
		}

		foreach ( $wp_scripts->registered as $handle => $script ) {
			if ( ! empty( $script->src ) && false !== strpos( $script->src, '.js' ) && ! $this->is_excluded_js( $script->src, $handle ) ) {
				$original_src = $script->src;
				$script->src  = $this->minify_js_content( $original_src, $handle );
				if ( $script->src !== $original_src ) {
					$this->original_js_src[ (string) $handle ] = $original_src;
				}
			}
		}
	}

	private function minify_css_content( $url, $handle = '' ) {
		if ( ! $this->is_internal_url( $url ) ) {
			$this->debug_log( 'skipped_remote_stylesheet', array( 'url' => $url ) );
			return $url;
		}

		if ( $this->is_already_minified_url( $url, 'css' ) ) {
			return $url;
		}

		if ( '' !== $handle && $this->is_excluded_css( $url, $handle ) ) {
			return $url;
		}

		if ( $this->is_icon_stylesheet( $url ) ) {
			return $url;
		}

		if ( $this->is_structural_stylesheet( $url, $handle ) ) {
			return $url;
		}

		$content = $this->get_file_content( $url, 'css' );
		if ( ! $content ) {
			return $url;
		}

		if ( $this->should_skip_css_minification( $content ) ) {
			return $url;
		}

		// One minifier for every CSS path (files, inline blocks and bundles):
		// minify_css_string() protects strings and url() values, while the
		// previous inline copy collapsed whitespace inside them.
		$content = $this->minify_css_string( $content );
		$content = $this->rewrite_css_urls( $content, $url );

		return $this->save_minified( $content, 'css', $url );
	}

	private function should_skip_css_minification( $content ) {
		if ( ! is_string( $content ) ) {
			return false;
		}

		return false;
	}

	public function enforce_google_fonts_display_swap( $src, $handle ) {
		if ( ! $this->is_google_fonts_display_enabled() || ! is_string( $src ) || '' === $src ) {
			return $src;
		}

		$parsed = wp_parse_url( $src );
		$host   = isset( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : '';
		if ( '' === $host || false === strpos( $host, 'fonts.googleapis.com' ) ) {
			return $src;
		}

		if ( $this->is_google_fonts_icon_family_url( $src, $icon_system ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				\fastlayer_debug_log( '[WP FastLayer Fonts] skipped_icon_google_font=' . $src . ' reason=' . $icon_system );
			}
			return $src;
		}

		if ( false !== stripos( $src, 'display=' ) ) {
			return $src;
		}

		$updated = add_query_arg( 'display', 'swap', $src );
		if ( is_string( $updated ) && '' !== $updated ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				\fastlayer_debug_log( '[WP FastLayer Fonts] optimized_google_fonts_url=' . $updated . ' reason=display_swap_added' );
			}
			return $updated;
		}

		return $src;
	}

	private function is_google_fonts_display_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_google_fonts_display'] ) && '1' === (string) $options['enable_google_fonts_display'];
	}

	/**
	 * Emits preconnect resource hints for Google Fonts and active CDN origins
	 * so browsers negotiate TLS and DNS ahead of stylesheet/asset discovery.
	 *
	 * @param array  $urls          URLs to print for resource hints.
	 * @param string $relation_type The relation type the URLs are printed for.
	 * @return array
	 */
	public function add_performance_resource_hints( $urls, $relation_type ) {
		if ( is_admin() || ! is_array( $urls ) ) {
			return $urls;
		}

		$options = get_option( 'fastlayer_options', array() );

		if ( 'dns-prefetch' === $relation_type ) {
			$raw_dns = isset( $options['dns_prefetch_list'] ) && is_string( $options['dns_prefetch_list'] ) ? $options['dns_prefetch_list'] : '';
			if ( '' !== trim( $raw_dns ) ) {
				$seen = array();
				foreach ( (array) preg_split( '/\r?\n/', trim( $raw_dns ) ) as $line ) {
					$line = trim( (string) $line );
					if ( '' === $line ) {
						continue;
					}
					if ( 0 === strpos( $line, '//' ) ) {
						$line = 'https:' . $line;
					} elseif ( false === strpos( $line, '://' ) ) {
						$line = 'https://' . $line;
					}
					$parsed = wp_parse_url( $line );
					$host   = isset( $parsed['host'] ) ? strtolower( trim( (string) $parsed['host'] ) ) : '';
					if ( '' === $host || 1 !== preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host ) ) {
						continue;
					}
					$hint = '//' . $host;
					if ( ! isset( $seen[ $hint ] ) ) {
						$seen[ $hint ] = true;
						$urls[]        = $hint;
					}
				}
			}

			return $urls;
		}

		if ( 'preconnect' !== $relation_type ) {
			return $urls;
		}

		// A preconnect shows the visitor's IP address to Google, so it is only worth it on pages that load a Google font.
		// Fonts enqueued after wp_head (Elementor) get theirs from add_late_google_fonts_preconnect().
		if ( $this->is_google_fonts_preconnect_enabled( $options ) && in_array( 'fonts.googleapis.com', wp_dependencies_unique_hosts(), true ) ) {
			$urls[] = 'https://fonts.googleapis.com';
			$urls[] = array(
				'href'        => 'https://fonts.gstatic.com',
				'crossorigin' => 'anonymous',
			);
		}
		if ( isset( $options['enable_cdn'] ) && '1' === (string) $options['enable_cdn'] && ! empty( $options['cdn_cname'] ) ) {
			$cdn_parsed = wp_parse_url( (string) $options['cdn_cname'] );
			if ( ! empty( $cdn_parsed['host'] ) ) {
				$scheme = ! empty( $cdn_parsed['scheme'] ) ? $cdn_parsed['scheme'] : 'https';
				$urls[] = $scheme . '://' . $cdn_parsed['host'];
			}
		}

		if ( isset( $options['enable_imagekit_cdn'] ) && '1' === (string) $options['enable_imagekit_cdn'] && ! empty( $options['imagekit_endpoint'] ) ) {
			$ik_parsed = wp_parse_url( (string) $options['imagekit_endpoint'] );
			if ( ! empty( $ik_parsed['host'] ) ) {
				$scheme = ! empty( $ik_parsed['scheme'] ) ? $ik_parsed['scheme'] : 'https';
				$urls[] = array(
					'href'        => $scheme . '://' . $ik_parsed['host'],
					'crossorigin' => 'anonymous',
				);
			}
		}

		return $urls;
	}

	/**
	 * Whether the Google Fonts preconnect hint is wanted (not when fonts are self-hosted).
	 *
	 * @param array $options FastLayer options.
	 * @return bool
	 */
	private function is_google_fonts_preconnect_enabled( $options ) {
		$local = isset( $options['enable_google_fonts_local'] ) && '1' === (string) $options['enable_google_fonts_local'];
		$on    = isset( $options['enable_google_fonts_preconnect'] ) ? '1' === (string) $options['enable_google_fonts_preconnect'] : $this->is_google_fonts_display_enabled();

		return $on && ! $local;
	}

	/**
	 * Adds the Google Fonts preconnect to <head> when a font was enqueued after
	 * wp_head (Elementor prints its fonts in the footer), so wp_resource_hints
	 * could not see it.
	 *
	 * shortcut: runs only when the HTML buffer is already on for another feature
	 * (the default media options start it); add it to should_start_buffer() if
	 * preconnect-only sites need it.
	 *
	 * @param string $html Full HTML document.
	 * @return string
	 */
	private function add_late_google_fonts_preconnect( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, 'fonts.googleapis.com/css' ) || ! $this->is_google_fonts_preconnect_enabled( get_option( 'fastlayer_options', array() ) ) ) {
			return $html;
		}

		// Already hinted, by wp_resource_hints or by the theme.
		if ( preg_match( '/<link\b[^>]*\brel\s*=\s*(["\']?)[^"\'>]*preconnect[^>]*fonts\.gstatic\.com/i', $html ) || preg_match( '/<link\b[^>]*fonts\.gstatic\.com[^>]*\brel\s*=\s*(["\']?)[^"\'>]*preconnect/i', $html ) ) {
			return $html;
		}

		$hints = "<link rel='preconnect' href='https://fonts.googleapis.com' />\n<link rel='preconnect' href='https://fonts.gstatic.com' crossorigin='anonymous' />\n";
		$added = preg_replace( '/<head\b[^>]*>/i', '$0' . "\n" . $hints, $html, 1, $count );

		return ( is_string( $added ) && 1 === $count ) ? $added : $html;
	}

	/**
	 * Combines multiple non-icon Google Fonts <link> stylesheets into a single request.
	 *
	 * CSS2 links and legacy /css?family= links (used by Elementor) are merged
	 * separately: the two APIs write font weights differently.
	 *
	 * @param string $html Full HTML document.
	 * @return string
	 */
	private function combine_google_fonts_in_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, 'fonts.googleapis.com/css' ) ) {
			return $html;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_google_fonts_combine'] ) || '1' !== (string) $options['enable_google_fonts_combine'] ) {
			return $html;
		}

		return $this->combine_google_fonts_api( $this->combine_google_fonts_api( $html, 'css2' ), 'css' );
	}

	/**
	 * Merges the Google Fonts links of one API into the first of them.
	 *
	 * @param string $html Full HTML document.
	 * @param string $api  'css2' or the legacy 'css'.
	 * @return string
	 */
	private function combine_google_fonts_api( $html, $api ) {
		$link_regex = '/<link\b[^>]*href\s*=\s*(["\'])(https?:\/\/fonts\.googleapis\.com\/' . $api . '\?[^"\']+)\1[^>]*>/i';
		if ( ! preg_match_all( $link_regex, $html, $matches, PREG_SET_ORDER ) ) {
			return $html;
		}

		$eligible = array();
		$families = array();
		$subsets  = array();
		foreach ( $matches as $match ) {
			$tag = $match[0];
			$url = html_entity_decode( $match[2], ENT_QUOTES, 'UTF-8' );
			if ( false === stripos( $tag, 'stylesheet' ) ) {
				continue;
			}
			$icon_sys = '';
			if ( $this->is_google_fonts_icon_family_url( $url, $icon_sys ) ) {
				continue;
			}
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			if ( '' === $query ) {
				continue;
			}
			$tag_families = array();
			if ( 'css2' === $api ) {
				foreach ( explode( '&', $query ) as $part ) {
					if ( 0 === stripos( $part, 'family=' ) ) {
						$tag_families[] = $part;
					}
				}
			} else {
				// Legacy: family=Roboto:400,700|Open+Sans&subset=latin,cyrillic.
				parse_str( $query, $args );
				foreach ( explode( '|', isset( $args['family'] ) && is_string( $args['family'] ) ? $args['family'] : '' ) as $family ) {
					if ( '' !== trim( $family ) ) {
						$tag_families[] = str_replace( ' ', '+', trim( $family ) );
					}
				}
				foreach ( explode( ',', isset( $args['subset'] ) && is_string( $args['subset'] ) ? $args['subset'] : '' ) as $subset ) {
					if ( '' !== trim( $subset ) && ! in_array( trim( $subset ), $subsets, true ) ) {
						$subsets[] = trim( $subset );
					}
				}
			}
			if ( empty( $tag_families ) ) {
				continue;
			}
			$eligible[] = $tag;
			foreach ( $tag_families as $fam ) {
				if ( ! in_array( $fam, $families, true ) ) {
					$families[] = $fam;
				}
			}
		}

		if ( count( $eligible ) < 2 || empty( $families ) ) {
			return $html;
		}

		if ( 'css2' === $api ) {
			$merged_url = 'https://fonts.googleapis.com/css2?' . implode( '&', $families ) . '&display=swap';
		} else {
			$merged_url = 'https://fonts.googleapis.com/css?family=' . implode( '|', $families ) . ( $subsets ? '&subset=' . implode( ',', $subsets ) : '' ) . '&display=swap';
		}
		$first_tag = $eligible[0];
		$new_first = preg_replace( '/href\s*=\s*(["\'])(https?:\/\/fonts\.googleapis\.com\/' . $api . '\?[^"\']+)\1/i', 'href="' . esc_url( $merged_url ) . '"', $first_tag, 1 );
		if ( ! is_string( $new_first ) ) {
			return $html;
		}

		$pos = strpos( $html, $first_tag );
		if ( false !== $pos ) {
			$html = substr_replace( $html, $new_first, $pos, strlen( $first_tag ) );
		}

		$eligible_count = count( $eligible );
		for ( $i = 1; $i < $eligible_count; $i++ ) {
			$dup_pos = strpos( $html, $eligible[ $i ] );
			if ( false !== $dup_pos ) {
				$html = substr_replace( $html, '', $dup_pos, strlen( $eligible[ $i ] ) );
			}
		}

		return $html;
	}

	/**
	 * Rewrites cached Google Fonts stylesheets to locally self-hosted copies under
	 * wp-content/uploads/wp-fastlayer-fonts/ without blocking front-end TTFB (R12).
	 *
	 * Any Google Fonts URL not yet downloaded is queued for background WP-Cron
	 * retrieval via fastlayer_download_local_fonts while the original link stays live.
	 *
	 * @param string $html Full HTML document.
	 * @return string
	 */
	private function rewrite_local_google_fonts_in_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, 'fonts.googleapis.com/' ) ) {
			return $html;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_google_fonts_local'] ) || '1' !== (string) $options['enable_google_fonts_local'] ) {
			return $html;
		}

		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return $html;
		}

		$fonts_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-fonts/';
		$fonts_url = trailingslashit( (string) $upload['baseurl'] ) . 'wp-fastlayer-fonts/';
		$to_queue  = array();

		$result = preg_replace_callback(
			'/<link\b([^>]*?)href\s*=\s*(["\'])(https?:\/\/fonts\.googleapis\.com\/css2?\?[^"\']+)\2([^>]*?)>/i',
			function ( $matches ) use ( $fonts_dir, $fonts_url, &$to_queue ) {
				$full = $matches[0];
				if ( false === stripos( $full, 'stylesheet' ) ) {
					return $full;
				}
				$raw_url = html_entity_decode( $matches[3], ENT_QUOTES, 'UTF-8' );
				$icon    = '';
				if ( $this->is_google_fonts_icon_family_url( $raw_url, $icon ) ) {
					return $full;
				}

				$hash       = md5( $raw_url );
				$local_file = $fonts_dir . 'gf-' . $hash . '.css';
				if ( is_file( $local_file ) && filesize( $local_file ) > 0 ) {
					$local_href = $fonts_url . 'gf-' . $hash . '.css';
					return str_replace( $matches[3], esc_url( $local_href ), $full );
				}

				$to_queue[ $raw_url ] = true;
				return $full;
			},
			$html
		);

		if ( ! empty( $to_queue ) ) {
			$pending = get_option( 'fastlayer_pending_local_fonts', array() );
			$pending = is_array( $pending ) ? $pending : array();
			$changed = false;
			foreach ( array_keys( $to_queue ) as $url ) {
				if ( ! in_array( $url, $pending, true ) && count( $pending ) < 25 ) {
					$pending[] = $url;
					$changed   = true;
				}
			}
			if ( $changed ) {
				update_option( 'fastlayer_pending_local_fonts', $pending, false );
			}
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( 'fastlayer_download_local_fonts' ) ) {
				wp_schedule_single_event( time() + 5, 'fastlayer_download_local_fonts' );
			}

			// An event still waiting a minute after its time means WP-Cron is not
			// running here (DISABLE_WP_CRON, blocked loopback): download after this
			// response has been sent instead.
			// shortcut: needs PHP-FPM or LiteSpeed; mod_php sites still use the Sync Pending Fonts Now button.
			$next = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'fastlayer_download_local_fonts' ) : false;
			if ( $next && $next < time() - MINUTE_IN_SECONDS && ( function_exists( 'fastcgi_finish_request' ) || function_exists( 'litespeed_finish_request' ) ) && ! get_transient( 'fastlayer_local_fonts_lock' ) ) {
				set_transient( 'fastlayer_local_fonts_lock', 1, 5 * MINUTE_IN_SECONDS );
				register_shutdown_function( array( $this, 'process_pending_local_fonts_after_response' ) );
			}
		}

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Shutdown worker for hosts without a working WP-Cron.
	 *
	 * Registered from inside the HTML buffer callback, so it runs after every
	 * other shutdown function. Finishing the request first sends the page (all
	 * output buffers are flushed, the page cache included); nothing is printed
	 * afterwards.
	 */
	public function process_pending_local_fonts_after_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		} else {
			return;
		}

		// The lock is left to expire, so a font Google keeps refusing is retried every 5 minutes, not every view.
		$this->process_pending_local_fonts();
	}

	/**
	 * Background WP-Cron worker that downloads queued Google Fonts stylesheets and
	 * their .woff2 files into wp-content/uploads/wp-fastlayer-fonts/ (R12).
	 *
	 * @return int Number of Google Fonts stylesheets downloaded.
	 */
	public function process_pending_local_fonts() {
		$pending = get_option( 'fastlayer_pending_local_fonts', array() );
		if ( ! is_array( $pending ) || empty( $pending ) ) {
			return 0;
		}

		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return 0;
		}

		$fonts_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-fonts/';
		$fonts_url = trailingslashit( (string) $upload['baseurl'] ) . 'wp-fastlayer-fonts/';

		if ( ! is_dir( $fonts_dir ) ) {
			wp_mkdir_p( $fonts_dir );
		}
		if ( ! is_dir( $fonts_dir ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) ) {
				Bootstrap::record_write_failure( 'wp-fastlayer-fonts', 'Could not create local fonts directory.' );
			}
			return 0;
		}

		self::ensure_min_directory_protection( $fonts_dir );

		$woff2_ua   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';
		$downloaded = 0;
		$remaining  = array();
		$processed  = 0;

		foreach ( $pending as $font_url ) {
			if ( $processed >= 10 ) {
				$remaining[] = $font_url;
				continue;
			}
			++$processed;

			if ( ! is_string( $font_url ) || 0 !== strpos( $font_url, 'https://fonts.googleapis.com/' ) ) {
				continue;
			}

			$hash       = md5( $font_url );
			$local_file = $fonts_dir . 'gf-' . $hash . '.css';
			if ( is_file( $local_file ) && filesize( $local_file ) > 0 ) {
				continue;
			}

			$response = wp_remote_get(
				$font_url,
				array(
					'timeout'    => 10,
					'user-agent' => $woff2_ua,
				)
			);

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$css = (string) wp_remote_retrieve_body( $response );
			if ( '' === trim( $css ) ) {
				continue;
			}

			// Download referenced fonts.gstatic.com woff2/woff files locally.
			$rewritten = preg_replace_callback(
				'/url\(\s*["\']?(https:\/\/fonts\.gstatic\.com\/[^"\')\s]+\.(?:woff2|woff))["\']?\s*\)/i',
				function ( $m ) use ( $fonts_dir, $fonts_url, $woff2_ua ) {
					$remote_font = $m[1];
					$ext         = strtolower( pathinfo( (string) wp_parse_url( $remote_font, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
					if ( ! in_array( $ext, array( 'woff2', 'woff' ), true ) ) {
						return $m[0];
					}
					$fname = 'gf-' . md5( $remote_font ) . '.' . $ext;
					$dest  = $fonts_dir . $fname;

					if ( ! is_file( $dest ) || 0 === filesize( $dest ) ) {
						$f_resp = wp_remote_get(
							$remote_font,
							array(
								'timeout'    => 10,
								'user-agent' => $woff2_ua,
							)
						);
						if ( is_wp_error( $f_resp ) || 200 !== (int) wp_remote_retrieve_response_code( $f_resp ) ) {
							return $m[0];
						}
						$bytes = (string) wp_remote_retrieve_body( $f_resp );
						if ( '' === $bytes ) {
							return $m[0];
						}
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes validated local font binary into plugin-owned uploads/wp-fastlayer-fonts/.
						$written = file_put_contents( $dest, $bytes, LOCK_EX );
						if ( false === $written || strlen( $bytes ) !== $written ) {
							if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) ) {
								Bootstrap::record_write_failure( 'wp-fastlayer-fonts', 'Failed writing local font binary ' . $fname );
							}
							return $m[0];
						}
					}

					return 'url("' . esc_url( $fonts_url . $fname ) . '")';
				},
				$css
			);

			if ( ! is_string( $rewritten ) ) {
				continue;
			}

			// Ensure font-display: swap inside every @font-face block.
			$with_swap = preg_replace_callback(
				'/@font-face\s*\{([^}]*)\}/is',
				function ( $ff ) {
					if ( false !== stripos( $ff[1], 'font-display' ) ) {
						return $ff[0];
					}
					return '@font-face{' . trim( $ff[1] ) . ';font-display:swap;}';
				},
				$rewritten
			);
			if ( is_string( $with_swap ) ) {
				$rewritten = $with_swap;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes validated local font CSS into plugin-owned uploads/wp-fastlayer-fonts/.
			$written_css = file_put_contents( $local_file, $rewritten, LOCK_EX );
			if ( false === $written_css || strlen( $rewritten ) !== $written_css ) {
				if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) ) {
					Bootstrap::record_write_failure( 'wp-fastlayer-fonts', 'Failed writing local Google Fonts stylesheet ' . basename( $local_file ) );
				}
				continue;
			}

			++$downloaded;
		}

		update_option( 'fastlayer_pending_local_fonts', $remaining, false );
		// Cached pages still link the remote stylesheet; the next render uses the local copy.
		if ( $downloaded > 0 && class_exists( __NAMESPACE__ . '\\Page_Cache' ) ) {
			Page_Cache::get_instance()->clear_all_cache( false );
		}
		if ( ! empty( $remaining ) && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( 'fastlayer_download_local_fonts' ) ) {
			wp_schedule_single_event( time() + 15, 'fastlayer_download_local_fonts' );
		}

		return $downloaded;
	}

	private function has_embedded_or_svg_font_source( $font_face_block ) {
		$block_lc = strtolower( (string) $font_face_block );

		if ( false !== strpos( $block_lc, 'data:font/' ) || false !== strpos( $block_lc, 'base64,' ) ) {
			return true;
		}

		if ( preg_match( '/url\(\s*(["\']?)[^\)\"\']*\.svg(?:[?#][^\)\"\']*)?\1\s*\)/i', $font_face_block ) ) {
			return true;
		}

		if ( false !== strpos( $block_lc, 'format("svg")' ) || false !== strpos( $block_lc, "format('svg')" ) || false !== strpos( $block_lc, 'format(svg)' ) ) {
			return true;
		}

		return false;
	}

	private function is_google_fonts_icon_family_url( $src, &$detected_system = '' ) {
		$detected_system = '';
		$cache_key       = md5( (string) $src );
		if ( isset( $this->google_fonts_icon_family_cache[ $cache_key ] ) ) {
			$cached          = $this->google_fonts_icon_family_cache[ $cache_key ];
			$detected_system = isset( $cached['system'] ) ? (string) $cached['system'] : '';
			return ! empty( $cached['is_icon'] );
		}

		$query = wp_parse_url( $src, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			$this->google_fonts_icon_family_cache[ $cache_key ] = array(
				'is_icon' => false,
				'system'  => '',
			);
			return false;
		}

		parse_str( $query, $args );
		$family_arg = '';
		if ( isset( $args['family'] ) ) {
			$family_arg = is_array( $args['family'] ) ? implode( ',', $args['family'] ) : (string) $args['family'];
		}

		$family_lc = strtolower( str_replace( '+', ' ', $family_arg ) );
		$systems   = array(
			'material icons'   => 'Material Icons',
			'material symbols' => 'Material Symbols',
		);

		foreach ( $systems as $needle => $system ) {
			if ( '' !== $needle && false !== strpos( $family_lc, $needle ) ) {
				$detected_system                                    = $system;
				$this->google_fonts_icon_family_cache[ $cache_key ] = array(
					'is_icon' => true,
					'system'  => $system,
				);
				return true;
			}
		}

		$this->google_fonts_icon_family_cache[ $cache_key ] = array(
			'is_icon' => false,
			'system'  => '',
		);
		return false;
	}
	private function get_icon_css_exclusion_patterns() {
		return array(
			'material-icons',
			'material-symbols',
			'fontawesome',
			'font-awesome',
			'eicons',
			'dashicons',
			'elementor-icons',
			'icon-font',
			'iconpicker',
			'glyphicons',
			'mdi-',
			'/(?:^|[-_\/])fa(?:[-_]|$)/i',
			'/(?:^|[-_\/])eicon(?:[-_]|$)/i',
		);
	}

	private function is_icon_stylesheet( $url, $content = '' ) {
		$candidate = strtolower( (string) $url );

		foreach ( $this->get_icon_css_exclusion_patterns() as $pattern ) {
			if ( $this->pattern_matches_url( $pattern, $candidate ) ) {
				return true;
			}
		}

		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}

		$checks = array(
			'/content\s*:\s*["\']\\[0-9a-f]{2,6}["\']/i',
			'/font-family\s*:\s*["\']?(?:material\s*icons|material\s*symbols|font\s*awesome|fontawesome|eicons?|elementor-icons|etmodules|et-icons?|divi-icons?|dashicons|glyphicons|elegant-icons|ionicons|icomoon|linearicons|simple-line-icons|mdi|icon)["\']?/i',
			'/\.(?:fa-[\w-]+|eicon-[\w-]+|et-pb-icon|mdi-[\w-]+|dashicons-[\w-]+|icon-[\w-]+)\b/i',
			'/url\([^)]*(?:font-?awesome|ionicons|elegant-?icons|dashicons|material-icons|icomoon|glyphicons|eicons|etmodules)[^)]*\.(?:woff2?|ttf|otf|eot)(?:[?#][^)]*)?\)/i',
		);

		foreach ( $checks as $regex ) {
			if ( preg_match( $regex, $content ) ) {
				return true;
			}
		}

		return false;
	}

	private function minify_js_content( $url, $handle = '' ) {
		if ( ! $this->is_internal_url( $url ) ) {
			return $url;
		}

		if ( $this->is_already_minified_url( $url, 'js' ) ) {
			return $url;
		}

		if ( '' !== $handle && $this->is_excluded_js( $url, $handle ) ) {
			return $url;
		}

		$content = $this->get_file_content( $url, 'js' );
		if ( ! $content ) {
			return $url;
		}

		$content = $this->minify_js_source( $content );

		return $this->save_minified( $content, 'js', $url );
	}

	/**
	 * Remove JavaScript comments and collapse whitespace without altering
	 * string literals, template literals, regular expressions or URLs.
	 */
	private function minify_js_source( $content ) {
		$length = strlen( $content );
		if ( 0 === $length ) {
			return $content;
		}

		$out              = '';
		$i                = 0;
		$last_significant = '';
		$last_word        = '';

		while ( $i < $length ) {
			$char = $content[ $i ];
			$next = ( $i + 1 < $length ) ? $content[ $i + 1 ] : '';

			if ( ' ' === $char || "\t" === $char || "\n" === $char || "\r" === $char || "\f" === $char || "\v" === $char ) {
				$has_newline = false;
				while ( $i < $length ) {
					$whitespace = $content[ $i ];
					if ( "\n" === $whitespace || "\r" === $whitespace ) {
						$has_newline = true;
					} elseif ( ' ' !== $whitespace && "\t" !== $whitespace && "\f" !== $whitespace && "\v" !== $whitespace ) {
						break;
					}
					++$i;
				}
				$out .= $has_newline ? "\n" : ' ';
				continue;
			}

			if ( "'" === $char || '"' === $char || '`' === $char ) {
				$string_end = $this->find_js_string_end( $content, $i );
				if ( false === $string_end ) {
					$string_end = $length - 1;
				}
				$out             .= substr( $content, $i, $string_end - $i + 1 );
				$i                = $string_end + 1;
				$last_significant = ')';
				$last_word        = '';
				continue;
			}

			if ( '/' === $char && '/' === $next ) {
				$i += 2;
				while ( $i < $length && "\n" !== $content[ $i ] && "\r" !== $content[ $i ] ) {
					++$i;
				}
				continue;
			}

			if ( '/' === $char && '*' === $next ) {
				$i += 2;
				while ( $i < $length ) {
					if ( '*' === $content[ $i ] && $i + 1 < $length && '/' === $content[ $i + 1 ] ) {
						$i += 2;
						break;
					}
					++$i;
				}
				$out .= ' ';
				continue;
			}

			if ( '/' === $char && $this->js_regex_allowed( $last_significant, $last_word ) ) {
				$regex_end = $this->find_js_regex_end( $content, $i );
				if ( false !== $regex_end ) {
					$out             .= substr( $content, $i, $regex_end - $i + 1 );
					$i                = $regex_end + 1;
					$last_significant = ')';
					$last_word        = '';
					continue;
				}
			}

			$out             .= $char;
			$last_significant = $char;
			if ( ctype_alnum( $char ) || '_' === $char || '$' === $char ) {
				$last_word .= $char;
			} else {
				$last_word = '';
			}
			++$i;
		}

		return trim( $out );
	}

	private function find_js_string_end( $content, $start ) {
		$length = strlen( $content );
		$quote  = $content[ $start ];
		$i      = $start + 1;

		while ( $i < $length ) {
			$char = $content[ $i ];

			if ( '\\' === $char ) {
				$i += 2;
				continue;
			}

			if ( '`' === $quote && '$' === $char && $i + 1 < $length && '{' === $content[ $i + 1 ] ) {
				$i = $this->find_js_template_expression_end( $content, $i + 1 );
				if ( false === $i ) {
					return false;
				}
				continue;
			}

			if ( $char === $quote ) {
				return $i;
			}

			++$i;
		}

		return false;
	}

	private function find_js_template_expression_end( $content, $open_brace ) {
		$length = strlen( $content );
		$depth  = 0;
		$i      = $open_brace;

		while ( $i < $length ) {
			$char = $content[ $i ];

			if ( '\\' === $char ) {
				$i += 2;
				continue;
			}

			if ( "'" === $char || '"' === $char || '`' === $char ) {
				$end = $this->find_js_string_end( $content, $i );
				if ( false === $end ) {
					return false;
				}
				$i = $end + 1;
				continue;
			}

			if ( '/' === $char && $i + 1 < $length && ( '/' === $content[ $i + 1 ] || '*' === $content[ $i + 1 ] ) ) {
				if ( '/' === $content[ $i + 1 ] ) {
					$i += 2;
					while ( $i < $length && "\n" !== $content[ $i ] && "\r" !== $content[ $i ] ) {
						++$i;
					}
					continue;
				}

				$i += 2;
				while ( $i < $length && ! ( '*' === $content[ $i ] && $i + 1 < $length && '/' === $content[ $i + 1 ] ) ) {
					++$i;
				}
				$i += 2;
				continue;
			}

			if ( '{' === $char ) {
				++$depth;
			} elseif ( '}' === $char ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i;
				}
			}

			++$i;
		}

		return false;
	}

	private function find_js_regex_end( $content, $start ) {
		$length   = strlen( $content );
		$i        = $start + 1;
		$in_class = false;

		while ( $i < $length ) {
			$char = $content[ $i ];

			if ( '\\' === $char ) {
				$i += 2;
				continue;
			}

			if ( "\n" === $char || "\r" === $char ) {
				return false;
			}

			if ( $in_class ) {
				if ( ']' === $char ) {
					$in_class = false;
				}
			} elseif ( '[' === $char ) {
				$in_class = true;
			} elseif ( '/' === $char ) {
				return $i;
			}

			++$i;
		}

		return false;
	}

	private function js_regex_allowed( $last_significant, $last_word ) {
		if ( '' === $last_significant ) {
			return true;
		}

		if ( false !== strpos( ')]}', $last_significant ) || ctype_alnum( $last_significant ) || '_' === $last_significant || '$' === $last_significant ) {
			$keywords = array( 'return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'do', 'else', 'yield', 'await', 'case', 'throw' );

			return in_array( strtolower( $last_word ), $keywords, true );
		}

		return true;
	}

	public function maybe_add_css_preload( $tag, $handle, $href, $media ) {
		if ( ! isset( $GLOBALS['wp_styles'] ) || ! $this->is_css_delivery_enabled() || ! $this->has_critical_css() ) {
			return $tag;
		}

		if ( is_admin() || empty( $href ) ) {
			return $tag;
		}

		if ( $this->is_structural_stylesheet( $href, $handle ) ) {
			return $tag;
		}

		$is_google_font = false !== strpos( strtolower( (string) $href ), 'fonts.googleapis.com' );
		if ( $this->is_excluded_css( $href, $handle ) || ( ! $this->is_internal_url( $href ) && ! ( $is_google_font && $this->is_google_fonts_display_enabled() ) ) ) {
			return $tag;
		}

		if ( $is_google_font ) {
			if ( $this->is_google_fonts_icon_family_url( $href ) ) {
				return $tag;
			}
		} else {
			$content = $this->get_file_content( $href, 'css' );
			if ( $this->is_icon_stylesheet( $href, is_string( $content ) ? $content : '' ) ) {
				$this->debug_log(
					'icon_stylesheet_detected',
					array(
						'handle' => $handle,
						'url'    => $href,
						'source' => 'css_preload',
					)
				);
				$this->debug_log(
					'stylesheet_excluded_from_unused_css',
					array(
						'handle' => $handle,
						'url'    => $href,
						'source' => 'css_preload',
					)
				);
				$this->debug_log(
					'critical_css_skipped_for_icon_stylesheet',
					array(
						'handle' => $handle,
						'url'    => $href,
					)
				);
				return $tag;
			}
		}

		if ( false === strpos( $tag, 'onload=' ) ) {
			$preload_tag = str_replace(
				array( "rel='stylesheet'", 'rel="stylesheet"' ),
				'rel="preload" as="style" onload="this.onload=null;this.rel=\'stylesheet\'"',
				$tag
			);
			if ( $preload_tag !== $tag ) {
				return $preload_tag . '<noscript>' . $tag . '</noscript>';
			}
		}

		return $tag;
	}

	private function is_css_delivery_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return ( isset( $options['enable_css_delivery'] ) && '1' === (string) $options['enable_css_delivery'] )
			|| ( isset( $options['enable_css_remove_unused'] ) && '1' === (string) $options['enable_css_remove_unused'] )
			|| ( isset( $options['enable_rucss'] ) && '1' === (string) $options['enable_rucss'] );
	}

	private function is_css_remove_unused_enabled() {
		if ( defined( 'FASTLAYER_DISABLE_RUCSS' ) && FASTLAYER_DISABLE_RUCSS ) {
			return false;
		}
		$options = get_option( 'fastlayer_options', array() );
		return ( isset( $options['enable_css_remove_unused'] ) && '1' === (string) $options['enable_css_remove_unused'] )
			|| ( isset( $options['enable_rucss'] ) && '1' === (string) $options['enable_rucss'] );
	}

	private function is_smart_gutenberg_css_optimization_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return ! isset( $options['enable_smart_gutenberg_css_optimization'] ) || '1' === (string) $options['enable_smart_gutenberg_css_optimization'];
	}

	public function debug_trace_block_css_registration( $wp_styles ) {
		$this->trace_block_css_state_snapshot( 'wp_default_styles' );

		if ( ! ( $wp_styles instanceof \WP_Styles ) ) {
			return;
		}

		foreach ( $this->tracked_block_css_handles as $handle ) {
			$registered = isset( $wp_styles->registered[ $handle ] );
			if ( $registered ) {
				$this->debug_log_css_state( $handle, false, 'wp_default_styles_registered' );
			}
		}
	}

	public function maybe_optimize_gutenberg_block_css() {
		$this->maybe_optimize_gutenberg_block_css_by_timing( 'wp_enqueue_scripts_999' );
	}

	public function maybe_optimize_gutenberg_block_css_on_print_styles() {
		$this->maybe_optimize_gutenberg_block_css_by_timing( 'wp_print_styles' );
	}

	public function maybe_optimize_gutenberg_block_css_on_footer_fallback() {
		$this->maybe_optimize_gutenberg_block_css_by_timing( 'wp_footer_fallback' );
		$this->trace_block_css_state_snapshot( 'wp_footer_final' );
	}

	private function maybe_optimize_gutenberg_block_css_by_timing( $timing_label ) {
		$this->trace_block_css_state_snapshot( $timing_label . '_before' );

		$detected_blocks = array();

		if ( ! $this->is_css_remove_unused_enabled() || ! $this->is_smart_gutenberg_css_optimization_enabled() ) {
			$skip_reason = ! $this->is_css_remove_unused_enabled() ? 'remove_unused_css_disabled' : 'smart_gutenberg_optimization_disabled';
			foreach ( $this->tracked_block_css_handles as $handle ) {
				$this->debug_log_css_state( $handle, false, $skip_reason );
			}
			return;
		}

		$skip_reason = $this->get_gutenberg_css_skip_reason();
		if ( '' !== $skip_reason ) {
			foreach ( $this->tracked_block_css_handles as $handle ) {
				$this->debug_log_css_state( $handle, false, $skip_reason );
			}
			return;
		}

		if ( $this->is_elementor_context() ) {
			foreach ( $this->tracked_block_css_handles as $handle ) {
				$this->debug_log_css_state( $handle, false, 'elementor_page' );
			}
			return;
		}

		if ( $this->is_woocommerce_context() ) {
			foreach ( $this->tracked_block_css_handles as $handle ) {
				$this->debug_log_css_state( $handle, false, 'woocommerce_page' );
			}
			return;
		}

		if ( ! is_user_logged_in() && ! is_admin() && isset( $GLOBALS['wp_styles'] ) && $GLOBALS['wp_styles'] instanceof \WP_Styles && wp_style_is( 'dashicons', 'enqueued' ) ) {
			$dashicons_needed = false;
			foreach ( (array) $GLOBALS['wp_styles']->queue as $queued_handle ) {
				if ( 'dashicons' === $queued_handle ) {
					continue;
				}
				if ( isset( $GLOBALS['wp_styles']->registered[ $queued_handle ]->deps ) && in_array( 'dashicons', (array) $GLOBALS['wp_styles']->registered[ $queued_handle ]->deps, true ) ) {
					$dashicons_needed = true;
					break;
				}
			}
			if ( ! $dashicons_needed ) {
				wp_dequeue_style( 'dashicons' );
			}
		}

		$block_analysis  = $this->detect_current_page_blocks();
		$detected_blocks = isset( $block_analysis['detected_blocks'] ) && is_array( $block_analysis['detected_blocks'] ) ? $block_analysis['detected_blocks'] : array();
		if ( ! empty( $block_analysis['has_blocks'] ) ) {
			foreach ( $this->tracked_block_css_handles as $handle ) {
				$this->debug_log_css_state( $handle, false, 'block_usage_detected', $detected_blocks );
			}
			return;
		}

		foreach ( $this->tracked_block_css_handles as $handle ) {
			wp_dequeue_style( $handle );
			$this->dequeued_gutenberg_styles[ $handle ] = true;
			$this->debug_log_css_state( $handle, true, 'dequeued_' . $timing_label, $detected_blocks );
		}

		$this->trace_block_css_state_snapshot( $timing_label . '_after' );
	}

	public function print_block_css_console_report() {
		if ( is_admin() ) {
			return;
		}

		// The report is a troubleshooting aid. It used to be printed on every
		// public page (and stored in the page cache), so it is opt-in like the
		// rest of FastLayer's debug output: WP_DEBUG or the Debug Mode setting.
		$debug_options = get_option( 'fastlayer_options', array() );
		$debug_enabled = ( defined( 'WP_DEBUG' ) && WP_DEBUG )
			|| ( is_array( $debug_options ) && isset( $debug_options['debug_mode'] ) && '1' === (string) $debug_options['debug_mode'] );
		if ( ! $debug_enabled ) {
			return;
		}

		$this->trace_block_css_state_snapshot( 'wp_footer_console' );

		$report = array(
			'registered' => array_values( array_unique( $this->block_css_console_report['registered'] ) ),
			'enqueued'   => array_values( array_unique( $this->block_css_console_report['enqueued'] ) ),
			'dequeued'   => array_values( array_unique( $this->block_css_console_report['dequeued'] ) ),
			'finalState' => $this->block_css_console_report['finalState'],
		);

		$json = wp_json_encode( $report );
		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}

		// This report is built from the final CSS dependency state, which is only
		// known once the footer scripts have printed, so it cannot be enqueued on
		// wp_enqueue_scripts without reporting stale data. It is emitted here
		// through the WordPress inline-script API instead of a raw <script> block.
		wp_print_inline_script_tag( 'window.fastLayerBlockCSS=' . $json . ';', array( 'id' => 'wp-fastlayer-block-css-debug' ) );
	}

	private function trace_block_css_state_snapshot( $stage ) {
		foreach ( $this->tracked_block_css_handles as $handle ) {
			$registered = wp_style_is( $handle, 'registered' );
			$enqueued   = wp_style_is( $handle, 'enqueued' );
			$done       = wp_style_is( $handle, 'done' );
			$dequeued   = ! empty( $this->dequeued_gutenberg_styles[ $handle ] );

			if ( $registered ) {
				$this->block_css_console_report['registered'][] = $handle;
			}

			if ( $enqueued ) {
				$this->block_css_console_report['enqueued'][] = $handle;
			}

			if ( $dequeued ) {
				$this->block_css_console_report['dequeued'][] = $handle;
			}

			if ( false !== strpos( (string) $stage, 'final' ) || false !== strpos( (string) $stage, 'console' ) ) {
				$this->block_css_console_report['finalState'][] = array(
					'stage'      => $stage,
					'handle'     => $handle,
					'registered' => $registered,
					'enqueued'   => $enqueued,
					'done'       => $done,
					'dequeued'   => $dequeued,
				);
			}

			$this->debug_log_css_state( $handle, $dequeued, $stage );
		}
	}

	private function debug_log_css_state( $handle, $dequeued, $skip_reason, $detected_blocks = array() ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$registered         = wp_style_is( $handle, 'registered' ) ? '1' : '0';
		$enqueued           = wp_style_is( $handle, 'enqueued' ) ? '1' : '0';
		$done               = wp_style_is( $handle, 'done' ) ? '1' : '0';
		$dequeued_flag      = $dequeued ? '1' : '0';
		$current_hook       = (string) current_action();
		$blocks             = is_array( $detected_blocks ) ? implode( ',', $detected_blocks ) : '';
		$enqueue_hook_count = (string) did_action( 'wp_enqueue_scripts' );

		\fastlayer_debug_log(
			'[WP FastLayer CSS DEBUG] handle=' . (string) $handle .
			' registered=' . $registered .
			' enqueued=' . $enqueued .
			' done=' . $done .
			' dequeued=' . $dequeued_flag .
			' current_hook=' . $current_hook .
			' skip_reason=' . (string) $skip_reason .
			' did_action_wp_enqueue_scripts=' . $enqueue_hook_count .
			' detected_blocks=' . $blocks
		);
	}

	private function get_gutenberg_css_skip_reason() {
		if ( is_admin() ) {
			return 'admin';
		}

		if ( is_customize_preview() ) {
			return 'customizer';
		}

		if ( $this->is_login_request() ) {
			return 'login';
		}

		if ( wp_doing_ajax() ) {
			return 'ajax';
		}

		if ( wp_doing_cron() ) {
			return 'cron';
		}

		if ( $this->is_rest_request() ) {
			return 'rest_api';
		}

		if ( is_preview() || ! empty( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request classification; no state changes.
			return 'preview';
		}

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return 'block_theme';
		}

		return '';
	}

	private function is_login_request() {
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( 'wp-login.php' === $pagenow ) {
			return true;
		}

		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? (string) esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return false !== stripos( $request_uri, 'wp-login.php' );
	}

	private function is_rest_request() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		$request_uri = ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) ? (string) esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $request_uri || ! function_exists( 'rest_get_url_prefix' ) ) {
			return false;
		}

		$prefix = trim( (string) rest_get_url_prefix(), '/' );
		if ( '' === $prefix ) {
			return false;
		}

		return false !== strpos( $request_uri, '/' . $prefix . '/' );
	}

	private function is_elementor_context() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return false;
		}

		if ( ! empty( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request classification; no state changes.
			return true;
		}

		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return false;
		}

		$plugin = \Elementor\Plugin::$instance;
		if ( ! $plugin || ! isset( $plugin->documents ) || ! method_exists( $plugin->documents, 'get' ) ) {
			return false;
		}

		$document = $plugin->documents->get( $post_id );
		return $document && method_exists( $document, 'is_built_with_elementor' ) && $document->is_built_with_elementor();
	}

	private function is_woocommerce_context() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		$checks = array( 'is_woocommerce', 'is_shop', 'is_product', 'is_product_category', 'is_product_tag', 'is_cart', 'is_checkout', 'is_account_page' );
		foreach ( $checks as $check ) {
			if ( function_exists( $check ) && $check() ) {
				return true;
			}
		}

		$post_id = get_queried_object_id();
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof \WP_Post && ! empty( $post->post_content ) ) {
				if ( false !== strpos( $post->post_content, 'wp:woocommerce/' ) || false !== strpos( $post->post_content, '[products' ) || false !== strpos( $post->post_content, '[add_to_cart' ) || false !== strpos( $post->post_content, '[woocommerce' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	private function detect_current_page_blocks() {
		$analysis = array(
			'has_blocks'      => false,
			'detected_blocks' => array(),
		);

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$analysis['has_blocks'] = true;
			return $analysis;
		}

		if ( ! is_singular() ) {
			// On non-singular pages (homepage, blog index, archives), posts/widgets can use blocks.
			// Safely retain block CSS to protect site layout.
			$analysis['has_blocks'] = true;
			return $analysis;
		}

		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return $analysis;
		}

		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return $analysis;
		}

		$content = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( '' === $content ) {
			return $analysis;
		}

		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$analysis['has_blocks'] = true;
		}

		if ( function_exists( 'parse_blocks' ) ) {
			$parsed_blocks = parse_blocks( $content );
			if ( is_array( $parsed_blocks ) ) {
				$analysis['detected_blocks'] = $this->collect_block_names( $parsed_blocks );
				if ( ! empty( $analysis['detected_blocks'] ) ) {
					$analysis['has_blocks'] = true;
				}
			}
		}

		if ( ! $analysis['has_blocks'] && false !== strpos( $content, '<!-- wp:' ) ) {
			$analysis['has_blocks'] = true;
		}

		return $analysis;
	}

	private function collect_block_names( $blocks ) {
		$names = array();

		if ( ! is_array( $blocks ) ) {
			return $names;
		}

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			if ( ! empty( $block['blockName'] ) && is_string( $block['blockName'] ) ) {
				$names[] = $block['blockName'];
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$names = array_merge( $names, $this->collect_block_names( $block['innerBlocks'] ) );
			}
		}

		$names = array_values( array_unique( array_filter( $names ) ) );
		return $names;
	}

	private function is_css_inline_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_css_inline'] ) && '1' === (string) $options['enable_css_inline'];
	}

	private function is_critical_css_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_critical_css'] ) && '1' === (string) $options['enable_critical_css'];
	}

	private function is_auto_critical_css_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_auto_critical_css'] ) && '1' === (string) $options['enable_auto_critical_css'];
	}

	private function has_critical_css() {
		$options = get_option( 'fastlayer_options', array() );
		return ! empty( $options['critical_css_custom'] )
			|| $this->is_auto_critical_css_enabled()
			|| $this->is_css_remove_unused_enabled()
			|| $this->is_rucss_enabled();
	}

	private function get_critical_css() {
		$options = get_option( 'fastlayer_options', array() );
		if ( ! empty( $options['critical_css_custom'] ) ) {
			return $options['critical_css_custom'];
		}

		if ( $this->is_auto_critical_css_enabled() || $this->is_css_remove_unused_enabled() || $this->is_rucss_enabled() ) {
			return $this->get_auto_generated_critical_css();
		}

		return '';
	}

	/**
	 * Resolves the template bucket used for per-template Critical CSS caching.
	 *
	 * @return string One of: front, home, product, page, single, archive, search.
	 */
	public function get_current_critical_css_template_key() {
		$key = 'archive';

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			$key = 'front';
		} elseif ( function_exists( 'is_home' ) && is_home() ) {
			$key = 'home';
		} elseif ( function_exists( 'is_search' ) && is_search() ) {
			$key = 'search';
		} elseif ( function_exists( 'is_singular' ) && is_singular( 'product' ) ) {
			$key = 'product';
		} elseif ( function_exists( 'is_page' ) && is_page() ) {
			$key = 'page';
		} elseif ( function_exists( 'is_singular' ) && is_singular() ) {
			$key = 'single';
		} elseif ( function_exists( 'is_archive' ) && is_archive() ) {
			$key = 'archive';
		}

		/**
		 * Filters the Critical CSS template bucket key for the current request.
		 *
		 * @param string $key Template bucket name.
		 */
		return (string) apply_filters( 'fastlayer_critical_css_template_key', $key );
	}

	/**
	 * Returns all per-template auto Critical CSS transient keys for cache clearing.
	 *
	 * @return array<int,string>
	 */
	public static function get_critical_css_transient_keys() {
		$keys = array( 'fastlayer_auto_critical_css' );
		foreach ( array( 'front', 'home', 'page', 'single', 'archive', 'product', 'search' ) as $tpl ) {
			$keys[] = 'fastlayer_auto_critical_css_' . $tpl;
			$keys[] = 'fastlayer_ccss_gen_lock_' . $tpl;
		}

		return $keys;
	}

	private function get_auto_generated_critical_css() {
		$template_key  = $this->get_current_critical_css_template_key();
		$transient_key = 'fastlayer_auto_critical_css_' . $template_key;
		$cached        = get_transient( $transient_key );
		if ( false !== $cached && is_string( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}

		// Prevent concurrent requests from running duplicate extractions simultaneously.
		$lock_key = 'fastlayer_ccss_gen_lock_' . $template_key;
		if ( false !== get_transient( $lock_key ) ) {
			$legacy_cached = get_transient( 'fastlayer_auto_critical_css' );
			return is_string( $legacy_cached ) ? $legacy_cached : '';
		}
		set_transient( $lock_key, '1', 30 );

		// Auto-extract essential above-the-fold rules from registered enqueued styles
		global $wp_styles;
		$rules = array();

		// Baseline essential layout & reset definitions
		$rules[] = '*,::after,::before{box-sizing:border-box}';
		$rules[] = 'html{line-height:1.15;-webkit-text-size-adjust:100%;-webkit-tap-highlight-color:transparent}';
		$rules[] = 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}';
		$rules[] = 'header,nav,section,article,aside{display:block}';
		$rules[] = 'img,svg,video,canvas{max-width:100%;height:auto;vertical-align:middle}';

		if ( ! empty( $wp_styles ) && is_object( $wp_styles ) && ! empty( $wp_styles->queue ) ) {
			foreach ( $wp_styles->queue as $handle ) {
				if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
					continue;
				}
				$src = $wp_styles->registered[ $handle ]->src;
				if ( empty( $src ) || ! is_string( $src ) ) {
					continue;
				}

				$file = $this->url_to_path( $src );
				if ( ! $this->is_readable_asset_file( $file, 'css' ) ) {
					continue;
				}

				$content = file_get_contents( $file );
				if ( ! is_string( $content ) || empty( $content ) ) {
					continue;
				}

				$rules = array_merge( $rules, $this->extract_critical_css_rules( $content, $src ) );

				if ( count( $rules ) > 120 ) {
					break;
				}
			}
		}

		$css = self::join_critical_css_rules( $rules );

		if ( ! empty( $css ) ) {
			set_transient( $transient_key, $css, HOUR_IN_SECONDS * 12 );
		}
		delete_transient( $lock_key );

		return $css;
	}

	/**
	 * Picks the above-the-fold rules out of a stylesheet, in source order.
	 *
	 * Rules are read whole: a selector is never shortened and a rule inside
	 * @media stays inside it. Reading stops at the first malformed rule.
	 *
	 * @param string $css      Stylesheet source.
	 * @param string $base_url URL that relative url() values resolve against.
	 * @return array<int,string>
	 */
	public function extract_critical_css_rules( $css, $base_url ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', (string) $css ) ?? '';
		return self::filter_critical_css_rules( $this->rewrite_css_urls( $css, $base_url ) );
	}

	private static function filter_critical_css_rules( $css ) {
		$string   = '"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'';
		$critical = '/(?:^|,)\s*(?:html|body|\*|:root)'
			. '|(?<![\w.#-])(?:header|nav|h[1-3])(?![\w-])'
			. '|\.(?:site-header|header|nav|main-navigation|site-branding|custom-logo|hero|banner|featured|container|site-content|main-content|wrap|content-area|entry-title|page-title|post-title)'
			. '|#(?:site-navigation|hero|main|top-header)'
			. '|\.elementor-(?:section|container|row|column|widget|top-section|heading-title|nav-menu|button)|\.e-con'
			. '|\.wp-block-(?:column|cover|group|heading|image|navigation|buttons|post-title|site-)|\.wp-site-blocks|\.is-layout-'
			. '|\.et_pb_(?:section|row|column|text|fullwidth_header|image|button|module)|\.et_header_style_'
			. '|\.vc_(?:row|column|custom_|btn)|\.wpb_(?:row|wrapper|heading|single_image)'
			. '|\.fl-(?:row|col|module|heading|photo|page-header|node-)'
			. '|\.brx-(?:section|container)|\.brxe-(?:heading|text-basic|image|nav-menu)|\.ct-(?:section|headline)|\.oxy-(?:header|nav-menu)'
			. '|\.uagb-(?:container|column)|\.kt-(?:blocks-row|row-|blocks-header)|\.gb-(?:container|grid-|headline)|\.ast-(?:container|builder-header)/i';

		preg_match_all( '/\G((?:[^{};"\']++|' . $string . ')++)?+(?:;|(\{(?:[^{}"\']++|' . $string . '|(?2))*+\}))/s', $css, $statements, PREG_SET_ORDER );

		$rules = array();
		foreach ( (array) $statements as $statement ) {
			if ( empty( $statement[2] ) ) {
				continue;
			}
			$selector = trim( $statement[1] );

			if ( 0 !== strpos( $selector, '@' ) ) {
				if ( preg_match( $critical, $selector ) ) {
					$rules[] = $selector . $statement[2];
				}
			} elseif ( preg_match( '/^@font-face/i', $selector ) ) {
				// A font embedded as data can fill the whole result on its own.
				if ( false === stripos( $statement[2], 'data:' ) ) {
					$rules[] = $selector . $statement[2];
				}
			} elseif ( preg_match( '/^@(?:media(?!\s+print)|supports|layer|container)/i', $selector ) ) {
				$inner = self::filter_critical_css_rules( substr( $statement[2], 1, -1 ) );
				if ( $inner ) {
					$rules[] = $selector . '{' . implode( '', $inner ) . '}';
				}
			}
		}

		return $rules;
	}

	/**
	 * Joins critical rules up to the 35,000-character limit without cutting one.
	 *
	 * @param array<int,string> $rules Complete CSS rules.
	 * @return string
	 */
	public static function join_critical_css_rules( array $rules ) {
		$css = '';
		foreach ( $rules as $rule ) {
			$rule = preg_replace( '/\s+/', ' ', $rule ) ?? $rule;
			if ( strlen( $css ) + strlen( $rule ) > 35000 ) {
				break;
			}
			$css .= $rule;
		}

		return $css;
	}

	public function enqueue_inline_critical_css() {
		if ( is_admin() || ! ( $this->is_css_inline_enabled() || $this->is_critical_css_enabled() || $this->is_css_delivery_enabled() || $this->is_css_remove_unused_enabled() || $this->is_rucss_enabled() ) || ! $this->has_critical_css() ) {
			return;
		}

		$css = trim( $this->get_critical_css() );
		if ( empty( $css ) ) {
			return;
		}

		/*
		 * Style elements are raw text, so HTML escaping must not be applied here:
		 * it would turn ">" and "&" into entities the CSS parser never resolves.
		 * The only sequence that can terminate the element early is a closing
		 * style tag, so it is replaced with the equivalent CSS escape instead.
		 */
		$css = str_ireplace( '</style', '\3c\2fstyle', $css );
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return;
		}

		wp_register_style( 'fastlayer-critical-css', false, array(), FASTLAYER_VERSION );
		wp_enqueue_style( 'fastlayer-critical-css' );
		wp_add_inline_style( 'fastlayer-critical-css', $css );
	}

	private function generate_combined_css_url( array $handles ) {
		global $wp_styles;

		if ( empty( $handles ) ) {
			return '';
		}

		$upload_dir = wp_upload_dir();
		$min_dir    = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-min/';
		wp_mkdir_p( $min_dir );
		self::ensure_min_directory_protection( $min_dir );

		$mtime = array();
		foreach ( $handles as $handle ) {
			if ( isset( $wp_styles->registered[ $handle ] ) ) {
				$path = $this->url_to_path( $wp_styles->registered[ $handle ]->src );
				if ( $this->is_readable_asset_file( $path, 'css' ) ) {
					$mtime[] = filemtime( $path );
				}
			}
		}
		$hash     = md5( implode( ',', $handles ) . ':' . implode( ',', $mtime ) . ':' . (int) $this->is_css_enabled() );
		$filename = 'combined-' . $hash . '.css';
		$filepath = $min_dir . $filename;

		self::record_asset_manifest( $filename, $handles );

		// Every group member must be readable, otherwise the bundle would be
		// missing the rules of the file that could not be read while its tag has
		// already been dropped. Returning '' makes the caller keep the
		// individual tags instead.
		$sources = array();
		foreach ( $handles as $handle ) {
			if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
				return '';
			}

			$src  = $wp_styles->registered[ $handle ]->src;
			$file = $this->url_to_path( $src );
			if ( ! $this->is_readable_asset_file( $file, 'css' ) ) {
				return '';
			}

			$file_content = file_get_contents( $file );
			if ( ! is_string( $file_content ) || '' === $file_content ) {
				return '';
			}

			// Rebasing url() is unconditional: the bundle is served from
			// uploads/wp-fastlayer-min/, so relative asset references break
			// whenever CSS minification is off. Minification itself still
			// depends on enable_minify_css.
			if ( $this->is_css_enabled() ) {
				$file_content = $this->minify_css_string( $file_content );
			}

			$file_content = $this->rewrite_css_urls( $file_content, $src );

			$sources[] = "\n/* {$handle} */\n" . $file_content;
		}

		if ( empty( $sources ) ) {
			return '';
		}

		$content = implode( '', $sources );

		$css = trim( $content );
		if ( ! $this->is_safe_path( $filepath ) ) {
			return '';
		}

		if ( ! $this->write_asset_file( $filepath, $css ) ) {
			return '';
		}

		return Bootstrap::set_url_scheme( $upload_dir['baseurl'] . '/wp-fastlayer-min/' . $filename );
	}

	private function generate_combined_js_url( $handles ) {
		global $wp_scripts;

		if ( empty( $handles ) ) {
			return '';
		}

		$upload_dir = wp_upload_dir();
		$min_dir    = trailingslashit( $upload_dir['basedir'] ) . 'wp-fastlayer-min/';
		wp_mkdir_p( $min_dir );
		self::ensure_min_directory_protection( $min_dir );

		$versions = array();
		foreach ( $handles as $handle ) {
			if ( isset( $wp_scripts->registered[ $handle ] ) ) {
				$src  = $wp_scripts->registered[ $handle ]->src;
				$path = $this->url_to_path( $src );
				if ( $this->is_readable_asset_file( $path, 'js' ) ) {
					$versions[] = $src . '@' . filemtime( $path );
				}
			}
		}
		// "v2": bundles written before 2.2.4 could be broken and must not be reused.
		$hash     = md5( 'v2:' . implode( ',', $handles ) . ':' . implode( ',', $versions ) );
		$filename = 'combined-' . $hash . '.js';
		$filepath = $min_dir . $filename;

		self::record_asset_manifest( $filename, $handles );

		$content = '';
		foreach ( $handles as $handle ) {
			if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
				continue;
			}

			$src  = $wp_scripts->registered[ $handle ]->src;
			$file = $this->url_to_path( $src );
			if ( ! $this->is_readable_asset_file( $file, 'js' ) ) {
				continue;
			}

			$file_content = file_get_contents( $file );
			if ( false === $file_content ) {
				return '';
			}

			// With Minify JS on, $src already points at the minified copy. The
			// leading ";" ends a file that has no final semicolon; without it the
			// next file's opening "(" would be read as a function call.
			$content .= "\n;/* {$handle} */\n" . $file_content;
		}

		if ( '' === $content ) {
			return '';
		}

		$js = trim( $content );
		if ( ! $this->is_safe_path( $filepath ) ) {
			return '';
		}

		if ( ! $this->write_asset_file( $filepath, $js ) ) {
			return '';
		}

		return Bootstrap::set_url_scheme( $upload_dir['baseurl'] . '/wp-fastlayer-min/' . $filename );
	}

	/**
	 * Returns the run of scripts that WordPress is about to print back to back,
	 * starting at $handle, that can share one file. Empty when $handle cannot.
	 *
	 * The run follows WP_Scripts::$to_do, which is the real print order, and
	 * stops at the first script that prints and cannot be merged, so the bundle
	 * replaces exactly the tags it stands for and no script runs early.
	 *
	 * @param string $handle The script whose tag is being printed.
	 * @return string[]
	 */
	private function get_combined_js_run( $handle ) {
		global $wp_scripts;

		if ( ! ( $wp_scripts instanceof \WP_Scripts ) || ! is_array( $wp_scripts->to_do ) || ! $this->is_combinable_js_handle( $handle ) ) {
			return array();
		}

		// do_items() unsets printed entries, so the keys are not offsets.
		$to_do    = array_values( $wp_scripts->to_do );
		$position = array_search( $handle, $to_do, true );
		if ( false === $position ) {
			return array();
		}

		$group = isset( $wp_scripts->groups[ $handle ] ) ? (int) $wp_scripts->groups[ $handle ] : 0;
		$run   = array( $handle );
		foreach ( array_slice( $to_do, $position + 1 ) as $next ) {
			if ( in_array( $next, $wp_scripts->done, true ) || ! isset( $wp_scripts->registered[ $next ] ) ) {
				continue;
			}

			$script = $wp_scripts->registered[ $next ];
			// An alias with no source and no inline code prints nothing.
			if ( empty( $script->src ) && empty( $script->extra['before'] ) && empty( $script->extra['after'] ) ) {
				continue;
			}

			// A script from another group prints in another pass, or in this one
			// out of our sight: end the run there rather than guess.
			$next_group = isset( $wp_scripts->groups[ $next ] ) ? (int) $wp_scripts->groups[ $next ] : 0;
			if ( $next_group !== $group || ! $this->is_combinable_js_handle( $next ) ) {
				break;
			}

			$run[] = $next;
		}

		return $run;
	}

	/**
	 * Whether a script's tag can be replaced by a combined file.
	 *
	 * @param string $handle Registered script handle.
	 * @return bool
	 */
	private function is_combinable_js_handle( $handle ) {
		global $wp_scripts;

		if ( ! isset( $wp_scripts->registered[ $handle ] ) || in_array( $handle, array( 'jquery', 'jquery-core', 'jquery-migrate', 'elementor-frontend', 'elementor-pro-frontend' ), true ) ) {
			return false;
		}

		$script = $wp_scripts->registered[ $handle ];
		if ( empty( $script->src ) || $this->is_excluded_js( $script->src, $handle ) || ! $this->is_internal_url( $script->src ) ) {
			return false;
		}

		// Every footer script carries extra['group']. Any other extra (inline
		// code, localized data, a loading strategy, a condition) or translations
		// are printed with the tag, so that script keeps its own tag.
		if ( array() !== array_diff( array_keys( (array) $script->extra ), array( 'group' ) ) || ! empty( $script->textdomain ) ) {
			return false;
		}

		return $this->is_readable_asset_file( $this->url_to_path( $script->src ), 'js' );
	}

	/**
	 * Verifies that a resolved filesystem path is a regular, readable static
	 * asset file matching the expected extension ('css' or 'js').
	 *
	 * @param string|false $path         Absolute file path.
	 * @param string       $expected_ext Expected extension ('css' or 'js').
	 * @return bool
	 */
	private function is_readable_asset_file( $path, $expected_ext ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( strtolower( (string) $expected_ext ) !== $ext ) {
			return false;
		}

		return is_file( $path ) && is_readable( $path );
	}

	/**
	 * Writes index.php and .htaccess inside uploads/wp-fastlayer-min/ so
	 * directory listing is blocked and PHP execution is denied while static
	 * .css and .js bundles remain publicly servable.
	 *
	 * @param string $min_dir Absolute path to uploads/wp-fastlayer-min/.
	 */
	public static function ensure_min_directory_protection( $min_dir ) {
		$min_dir = trailingslashit( wp_normalize_path( (string) $min_dir ) );
		if ( '' === $min_dir || ! is_dir( $min_dir ) || ! wp_is_writable( $min_dir ) ) {
			return;
		}

		$index_file = $min_dir . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes static directory guard inside uploads/wp-fastlayer-min/ during frontend asset minification where WP_Filesystem is not loaded.
			file_put_contents( $index_file, "<?php\n// Silence is golden.\n", LOCK_EX );
		}

		$htaccess_file = $min_dir . '.htaccess';
		if ( ! file_exists( $htaccess_file ) ) {
			$rules = "# WP FastLayer minified assets directory: allow static CSS/JS, deny PHP execution & indexing.\n"
				. "Options -Indexes\n"
				. "<FilesMatch \"\\.(?:php[0-9]?|phtml|phar|inc)$\">\n"
				. "<IfModule mod_authz_core.c>\n"
				. "Require all denied\n"
				. "</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n"
				. "Order allow,deny\n"
				. "Deny from all\n"
				. "</IfModule>\n"
				. "</FilesMatch>\n"
				. "<IfModule mod_headers.c>\n"
				. "<FilesMatch \"\\.(?:ttf|ttc|otf|eot|woff|woff2|css|js)$\">\n"
				. "Header set Access-Control-Allow-Origin \"*\"\n"
				. "</FilesMatch>\n"
				. "</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes static .htaccess guard inside uploads/wp-fastlayer-min/ during frontend asset minification where WP_Filesystem is not loaded.
			file_put_contents( $htaccess_file, $rules, LOCK_EX );
		}
	}

	/**
	 * Records an asset mapping in uploads/wp-fastlayer-min/manifest.json.
	 *
	 * Allows universal self-healing: if an external proxy, CDN, or browser cache
	 * requests a minified asset that is temporarily missing, FastLayer can automatically
	 * resolve and restore the original stylesheet/script without 404 errors.
	 *
	 * @param string $filename Minified filename (e.g. hash.css).
	 * @param string|array $original_source Original asset URL or handle list.
	 * @return void
	 */
	public static function record_asset_manifest( $filename, $original_source ) {
		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['basedir'] ) ) {
			return;
		}

		$min_dir       = trailingslashit( wp_normalize_path( (string) $upload_dir['basedir'] ) ) . 'wp-fastlayer-min/';
		$manifest_file = $min_dir . 'manifest.json';

		$manifest = array();
		if ( file_exists( $manifest_file ) && is_readable( $manifest_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read local JSON manifest during asset generation.
			$raw = file_get_contents( $manifest_file );
			if ( is_string( $raw ) && '' !== $raw ) {
				$decoded = json_decode( $raw, true );
				if ( is_array( $decoded ) ) {
					$manifest = $decoded;
				}
			}
		}

		$manifest[ $filename ] = $original_source;

		// Keep manifest bounded to the most recent 1000 assets to prevent unbounded file growth.
		if ( count( $manifest ) > 1000 ) {
			$manifest = array_slice( $manifest, -1000, null, true );
		}

		$encoded = wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES );
		if ( is_string( $encoded ) && wp_is_writable( $min_dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- write local JSON manifest during asset generation.
			file_put_contents( $manifest_file, $encoded, LOCK_EX );
		}
	}

	private function get_file_content( $url, $expected_ext = 'css' ) {
		$path = $this->url_to_path( $url );
		if ( ! $this->is_readable_asset_file( $path, $expected_ext ) ) {
			return false;
		}

		return file_get_contents( $path );
	}

	private function url_to_path( $url ) {
		return Bootstrap::url_to_path( $url );
	}

	private function rewrite_css_urls( $content, $original_url ) {
		$original_content = $content;

		$parsed_url = wp_parse_url( $original_url );
		if ( ! is_array( $parsed_url ) || empty( $parsed_url['path'] ) ) {
			return $content;
		}

		// Core registers its sheets root-relative (/wp-includes/css/...) and
		// some themes use protocol-relative sources; both are local files and
		// were previously left un-rebased. They resolve against the site host.
		if ( empty( $parsed_url['host'] ) ) {
			$home_parts = wp_parse_url( home_url( '/' ) );
			if ( ! is_array( $home_parts ) || empty( $home_parts['host'] ) || 0 !== strpos( (string) $parsed_url['path'], '/' ) ) {
				return $content;
			}
			$parsed_url['host'] = $home_parts['host'];
			if ( ! empty( $home_parts['port'] ) ) {
				$parsed_url['port'] = $home_parts['port'];
			}
		}

		// The quote group is `(["\']?)`, never `("|\')?`: an optional group that
		// does not take part in the match leaves `\1` unset, and PCRE fails a
		// backreference to an unset group. With the old pattern every unquoted
		// url(../fonts/icons.woff2) was skipped, so the minified copy served
		// from uploads/wp-fastlayer-min/ pointed its fonts and images at paths
		// that do not exist.
		$content = preg_replace_callback(
			'/url\(\s*(["\']?)(.*?)\1\s*\)/i',
			function ( $matches ) use ( $parsed_url ) {
				$quote = $matches[1];
				$url   = trim( $matches[2] );

				if ( '' === $url || preg_match( '#^(data:|[a-z][a-z0-9+.\-]*:|//|/|\#)#i', $url ) ) {
					return $matches[0];
				}

				return 'url(' . $quote . $this->resolve_relative_css_url( $url, $parsed_url ) . $quote . ')';
			},
			$content
		);

		if ( ! is_string( $content ) ) {
			return $original_content;
		}

		// Both @import forms: `@import url(x.css)` / `@import url("x.css")` and
		// `@import "x.css"`. The value must be non-empty, so the optional quote
		// can never let the pattern match a zero-length URL.
		$content = preg_replace_callback(
			'/@import\s+(?:url\(\s*(["\']?)([^"\')\s]+)\1\s*\)|(["\'])([^"\']+)\3)/i',
			function ( $matches ) use ( $parsed_url ) {
				$is_url_form = isset( $matches[2] ) && '' !== $matches[2];
				$quote       = $is_url_form ? $matches[1] : $matches[3];
				$url         = trim( $is_url_form ? $matches[2] : $matches[4] );

				if ( '' === $url || preg_match( '#^(data:|[a-z][a-z0-9+.\-]*:|//|/|\#)#i', $url ) ) {
					return $matches[0];
				}

				return '@import url(' . $quote . $this->resolve_relative_css_url( $url, $parsed_url ) . $quote . ')';
			},
			$content
		);

		return is_string( $content ) ? $content : $original_content;
	}

	/**
	 * Resolves a stylesheet-relative URL against the stylesheet's own URL.
	 *
	 * The result is protocol-relative (`//host/path`). The rewritten sheet is
	 * cached on disk and can be served to HTTP and HTTPS visitors alike, so an
	 * absolute `http://` reference would be blocked as mixed content on an
	 * HTTPS page (fonts are always blocked), which drops icon fonts and
	 * background images.
	 *
	 * @param string $url        Relative URL found inside url() or @import.
	 * @param array  $parsed_url wp_parse_url() of the stylesheet URL.
	 * @return string
	 */
	private function resolve_relative_css_url( $url, array $parsed_url ) {
		$base_path = str_replace( '\\', '/', trailingslashit( dirname( $parsed_url['path'] ) ) );

		while ( 0 === strpos( $url, './' ) || 0 === strpos( $url, '../' ) ) {
			if ( 0 === strpos( $url, './' ) ) {
				$url = substr( $url, 2 );
				continue;
			}
			$parent    = str_replace( '\\', '/', dirname( untrailingslashit( $base_path ) ) );
			$base_path = trailingslashit( '' === $parent || '.' === $parent ? '/' : $parent );
			$url       = substr( $url, 3 );
		}

		$host = $parsed_url['host'] . ( ! empty( $parsed_url['port'] ) ? ':' . (int) $parsed_url['port'] : '' );

		return '//' . $host . $base_path . ltrim( $url, '/' );
	}

	private function save_minified( $content, $type, $original_url ) {
		$type = strtolower( (string) $type );
		if ( ! in_array( $type, array( 'css', 'js' ), true ) ) {
			return $original_url;
		}

		$upload_dir = wp_upload_dir();
		$min_dir    = $upload_dir['basedir'] . '/wp-fastlayer-min/';
		wp_mkdir_p( $min_dir );
		self::ensure_min_directory_protection( $min_dir );

		$filename = sanitize_file_name( md5( $content ) . '.' . $type );
		$filepath = $min_dir . $filename;

		self::record_asset_manifest( $filename, $original_url );

		if ( file_exists( $filepath ) ) {
			return Bootstrap::set_url_scheme( $upload_dir['baseurl'] . '/wp-fastlayer-min/' . $filename, $original_url );
		}

		if ( $this->is_safe_path( $filepath ) && $this->write_asset_file( $filepath, $content ) ) {
			return Bootstrap::set_url_scheme( $upload_dir['baseurl'] . '/wp-fastlayer-min/' . $filename, $original_url );
		}

		return $original_url;
	}

	/**
	 * Writes a generated CSS or JS file through a temporary file, so a visitor
	 * never downloads a half-written one and a full disk leaves none behind.
	 *
	 * @param string $filepath Destination, already checked with is_safe_path().
	 * @param string $content  File content.
	 * @return bool
	 */
	private function write_asset_file( $filepath, $content ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- compares a generated file in uploads/wp-fastlayer-min/.
		if ( is_file( $filepath ) && file_get_contents( $filepath ) === $content ) {
			return true;
		}

		$temp_file = $filepath . '.' . wp_generate_password( 8, false ) . '.tmp';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- staged in uploads/wp-fastlayer-min/ and length-checked before it is renamed into place.
		$written = @file_put_contents( $temp_file, $content, LOCK_EX );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- must stay atomic; WP_Filesystem::move() may copy and delete instead.
		if ( strlen( $content ) === $written && @rename( $temp_file, $filepath ) ) {
			return true;
		}

		wp_delete_file( $temp_file );
		return false;
	}

	private function is_safe_path( $path ) {
		$upload_dir    = wp_upload_dir();
		$base_realpath = realpath( $upload_dir['basedir'] );
		if ( false === $base_realpath ) {
			return false;
		}

		$path     = is_dir( $path ) ? $path : dirname( $path );
		$realpath = realpath( $path );
		if ( false === $realpath ) {
			return false;
		}

		// The trailing separator stops a sibling directory (for example
		// uploads-evil/) from matching a plain prefix test.
		$base_realpath = rtrim( $base_realpath, '/\\' );
		if ( '' === $base_realpath ) {
			return false;
		}

		if ( $realpath === $base_realpath ) {
			return true;
		}

		return 0 === strpos( $realpath, $base_realpath . DIRECTORY_SEPARATOR )
			|| 0 === strpos( $realpath, $base_realpath . '/' );
	}

	private function debug_log( $message, $context = array() ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$payload = is_array( $context ) ? $context : array();
		\fastlayer_debug_log( '[WP FastLayer Font Display] ' . $message . ( ! empty( $payload ) ? ' | ' . wp_json_encode( $payload ) : '' ) );
	}

	private function debug_log_smart_delay( $message, $context = array() ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$payload = is_array( $context ) ? $context : array();
		\fastlayer_debug_log( '[WP FastLayer Delay] ' . $message . ( ! empty( $payload ) ? ' | ' . wp_json_encode( $payload ) : '' ) );
	}

	public function start_html_buffer() {
		if ( $this->should_skip_optimization() ) {
			return;
		}

		if ( ! $this->should_start_buffer()
			|| is_admin()
			|| is_feed()
			|| is_preview()
			|| ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
			|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( function_exists( 'is_amp_endpoint' ) && is_amp_endpoint() )
			|| ( class_exists( 'FastLayer\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() )
		) {
			return;
		}

		ob_start( array( $this, 'minify_html' ) );
		$this->buffer_level = ob_get_level();
	}

	/**
	 * Flushes the optimizer's own output buffer at shutdown.
	 *
	 * Runs at priority 1 so the inner buffer is closed before the page cache's
	 * outer buffer (priority 5) reads its contents. The level guard means only
	 * a buffer FastLayer opened itself is ever closed: if another plugin has
	 * opened a buffer on top, or the buffer was already closed, nothing is
	 * touched. Flushing (not discarding) runs the minify callback so the page
	 * cache stores the transformed HTML.
	 */
	public function flush_html_buffer() {
		if ( $this->buffer_level > 0 && ob_get_level() === $this->buffer_level ) {
			ob_end_flush();
		}
		$this->buffer_level = 0;
	}

	private function should_start_buffer() {
		$options      = get_option( 'fastlayer_options', array() );
		$webp_active  = class_exists( __NAMESPACE__ . '\\Webp' ) && Webp::get_instance()->is_background_rewriting_active();
		$media_active = class_exists( __NAMESPACE__ . '\\Media_Optimizer' ) && Media_Optimizer::get_instance()->is_any_feature_active( $options );
		$cdn_active   = ! empty( $options['enable_cdn'] ) && ! empty( $options['cdn_cname'] );
		$fonts_html   = ( isset( $options['enable_google_fonts_local'] ) && '1' === (string) $options['enable_google_fonts_local'] )
			|| ( isset( $options['enable_google_fonts_combine'] ) && '1' === (string) $options['enable_google_fonts_combine'] );

		return $this->is_html_minify_enabled()
			|| $this->is_css_enabled()
			|| $this->is_rucss_enabled()
			|| $this->is_smart_delay_inline_enabled()
			|| $webp_active
			|| $media_active
			|| $cdn_active
			|| $fonts_html;
	}

	private function is_html_minify_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_minify'] ) && '1' === (string) $options['enable_minify'];
	}

	public function minify_html( $html ) {
		if ( empty( $html ) || ! is_string( $html ) ) {
			return $html;
		}

		if ( $this->should_skip_optimization() ) {
			return $html;
		}

		$options      = get_option( 'fastlayer_options', array() );
		$placeholders = array();

		// RUCSS prunes <style> blocks, and preserve_blocks() swaps those out
		// for placeholders, so the set of used classes/ids has to be collected
		// from the untouched document first -- and the pruning itself has to
		// run inside preserve_blocks(). Running it on the already-placeholdered
		// markup (the previous order) found no stylesheet at all.
		if ( $this->is_rucss_enabled() ) {
			$this->rucss_used_selectors = $this->collect_used_css_selectors( $html );
		}

		$processed = $this->preserve_blocks( $html, $placeholders );
		if ( ! is_string( $processed ) ) {
			return $html;
		}
		$html = $processed;

		if ( $this->is_html_minify_enabled() ) {
			$html = $this->remove_comments( $html, isset( $options['enable_html_preserve_gutenberg_comments'] ) && '1' === (string) $options['enable_html_preserve_gutenberg_comments'] );
			// A missing key keeps the old always-on behaviour; an explicit '0' is the user's choice.
			if ( ! isset( $options['enable_html_remove_whitespace'] ) || '1' === (string) $options['enable_html_remove_whitespace'] ) {
				$html = $this->remove_whitespace( $html );
			}
		}

		$restored = $this->restore_blocks( $html, $placeholders );
		if ( ! is_string( $restored ) ) {
			$restored = $processed;
		}

		if ( $this->is_rucss_external_enabled() ) {
			$restored = $this->prune_external_stylesheets_in_html( $restored );
		}

		$restored = $this->combine_google_fonts_in_html( $restored );
		$restored = $this->rewrite_local_google_fonts_in_html( $restored );
		$restored = $this->add_late_google_fonts_preconnect( $restored );

		if ( class_exists( __NAMESPACE__ . '\\Webp' ) ) {
			$restored = Webp::get_instance()->replace_content_images_with_webp( $restored );
			$restored = Webp::get_instance()->replace_background_images_with_webp( $restored );
		}

		if ( class_exists( __NAMESPACE__ . '\\CDN' ) ) {
			$restored = CDN::get_instance()->optimize_full_page_html( $restored );
		}

		if ( class_exists( __NAMESPACE__ . '\\Media_Optimizer' ) ) {
			$restored = Media_Optimizer::get_instance()->optimize_html( $restored );
		}

		if ( class_exists( __NAMESPACE__ . '\\CDN' ) ) {
			$restored = CDN::get_instance()->rewrite_full_page_image_urls( $restored );
		}

		if ( $this->is_smart_delay_inline_enabled() ) {
			$restored = $this->delay_inline_html_scripts( $restored );
		}

		return $restored;
	}

	/**
	 * Removes HTML comments, falling back to the input when PCRE fails.
	 *
	 * preg_replace() returns null on a PCRE error (for example invalid UTF-8 in
	 * the page), and returning that null used to blank the whole response.
	 *
	 * @param string $html              Document.
	 * @param bool   $preserve_gutenberg Keep block/conditional comments.
	 * @return string
	 */
	private function remove_comments( $html, $preserve_gutenberg = true ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}

		if ( $preserve_gutenberg ) {
			$result = preg_replace( '/<!--(?!\[if|\s*wp:|\s*\/wp:)[\s\S]*?-->/', '', $html );
		} else {
			$result = preg_replace( '/<!--(?!\[if)[\s\S]*?-->/', '', $html );
		}

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Collapses runs of whitespace between tags.
	 *
	 * The whitespace between two adjacent tags is significant for inline
	 * content (<span>a</span> <span>b</span>), so it is no longer removed;
	 * only runs of whitespace are collapsed to a single space.
	 *
	 * @param string $html Document.
	 * @return string
	 */
	private function remove_whitespace( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}

		$result = preg_replace( '/\s+/u', ' ', $html );

		return is_string( $result ) ? $result : $html;
	}

	private function preserve_blocks( $html, array &$placeholders ) {
		$patterns = array(
			'#<script\b[^>]*>.*?<\/script>#is',
			'#<style\b[^>]*>.*?<\/style>#is',
			'#<pre\b[^>]*>.*?<\/pre>#is',
			'#<textarea\b[^>]*>.*?<\/textarea>#is',
		);

		foreach ( $patterns as $pattern ) {
			$html = preg_replace_callback(
				$pattern,
				function ( $matches ) use ( &$placeholders ) {
					$block = $matches[0];
					if ( preg_match( '#^<style\b#i', $block ) ) {
						if ( $this->is_css_enabled() ) {
							$block = $this->minify_inline_style_block( $block );
						}

						// RUCSS runs on the block itself, while it is still raw
						// markup. The old implementation ran after this callback and
						// therefore only ever saw placeholders.
						if ( $this->is_rucss_enabled() ) {
							$block = $this->prune_inline_style_block( $block );
						}
					}

					$placeholder                  = '%%WPFL_PLACEHOLDER_' . count( $placeholders ) . '%%';
					$placeholders[ $placeholder ] = $block;
					return $placeholder;
				},
				$html
			);
		}

		return $html;
	}

	private function restore_blocks( $html, array $placeholders ) {
		if ( empty( $placeholders ) ) {
			return $html;
		}

		return str_replace( array_keys( $placeholders ), array_values( $placeholders ), $html );
	}

	private function minify_inline_style_block( $style_block ) {
		return preg_replace_callback(
			'#^(<style\b[^>]*>)(.*?)(</style>)$#is',
			function ( $matches ) {
				$css = $matches[2];
				$css = $this->maybe_inject_font_display_swap( $css );

				if ( $this->should_skip_inline_style_minification( $matches[0] ) ) {
					return $matches[1] . $css . $matches[3];
				}

				return $matches[1] . $this->minify_css_string( $css ) . $matches[3];
			},
			$style_block
		);
	}

	public function maybe_inject_font_display_swap( $css ) {
		if ( ! is_string( $css ) || '' === $css ) {
			return $css;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_local_font_display_swap'] ) || '1' !== (string) $options['enable_local_font_display_swap'] ) {
			return $css;
		}

		if ( false === stripos( $css, '@font-face' ) ) {
			return $css;
		}

		return preg_replace_callback(
			'/@font-face\s*\{([^}]+)\}/i',
			function ( $matches ) {
				$content = $matches[1];
				if ( preg_match( '/font-family\s*:\s*["\']?(?:ETmodules|et-icons?|divi-icons?|eicons?|elementor-icons|font\s*awesome|fontawesome|dashicons|material\s*icons|material\s*symbols|glyphicons|icomoon|linearicons|themify|ionicons|revicons|icon)/i', $content ) ) {
					return $matches[0];
				}

				if ( preg_match( '/font-display\s*:/i', $content ) ) {
					$content = preg_replace( '/font-display\s*:\s*(auto|block|fallback|optional)/i', 'font-display: swap', $content );
				} else {
					$content = rtrim( $content, '; ' ) . '; font-display: swap;';
				}
				return '@font-face{' . $content . '}';
			},
			$css
		);
	}

	public function print_font_preloads() {
		if ( is_admin() || is_feed() ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_preload_fonts'] ) || '1' !== (string) $options['enable_preload_fonts'] ) {
			return;
		}

		$raw_list = isset( $options['preload_fonts_list'] ) ? (string) $options['preload_fonts_list'] : '';
		if ( '' === trim( $raw_list ) ) {
			return;
		}

		$lines   = preg_split( '/\r\n|\r|\n/', $raw_list );
		$printed = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}

			$font_url = $line;
			if ( 0 === strpos( $line, '/' ) && 0 !== strpos( $line, '//' ) ) {
				$font_url = home_url( $line );
			} elseif ( false === strpos( $line, '://' ) && 0 !== strpos( $line, '//' ) ) {
				$font_url = home_url( '/' . ltrim( $line, '/' ) );
			}

			$font_url = esc_url_raw( $font_url );
			if ( '' === $font_url || isset( $printed[ $font_url ] ) ) {
				continue;
			}
			$printed[ $font_url ] = true;

			$ext  = strtolower( pathinfo( (string) wp_parse_url( $font_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$type = 'font/woff2';
			if ( 'woff' === $ext ) {
				$type = 'font/woff';
			} elseif ( 'ttf' === $ext ) {
				$type = 'font/ttf';
			} elseif ( 'otf' === $ext ) {
				$type = 'font/otf';
			}

			echo '<link rel="preload" href="' . esc_url( $font_url ) . '" as="font" type="' . esc_attr( $type ) . '" crossorigin="anonymous" data-wpfl-font-preload="1" />' . "\n";
		}
	}

	public function print_font_display_overrides() {
		if ( is_admin() ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_elementor_icon_font_swap'] ) || '1' !== (string) $options['enable_elementor_icon_font_swap'] ) {
			return;
		}

		if ( ! defined( 'ELEMENTOR_ASSETS_URL' ) ) {
			return;
		}

		$eicons_base = trailingslashit( (string) constant( 'ELEMENTOR_ASSETS_URL' ) ) . 'lib/eicons/fonts/eicons';
		$css         = '@font-face{font-family:"eicons";src:url("' . esc_url( $eicons_base . '.woff2' ) . '") format("woff2"),url("' . esc_url( $eicons_base . '.woff' ) . '") format("woff");font-weight:400;font-style:normal;font-display:swap;}';

		echo '<style id="fastlayer-elementor-icon-swap">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URLs inside CSS are escaped via esc_url() and tags/selectors are static.
	}

	public function maybe_dequeue_dashicons() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( isset( $options['enable_disable_dashicons'] ) && '1' === (string) $options['enable_disable_dashicons'] ) {
			wp_dequeue_style( 'dashicons' );
			wp_deregister_style( 'dashicons' );
		}
	}

	private function should_skip_inline_style_minification( $style_block ) {
		if ( preg_match( '/@font-face/i', $style_block ) ) {
			return true;
		}

		if ( preg_match( '/font-family\s*:\s*("|\')?(?:Material\s*Icons|eicons|elementor-icons|fontawesome|dashicons)/i', $style_block ) ) {
			return true;
		}

		return false;
	}

	private function minify_css_string( $css ) {
		if ( ! is_string( $css ) || '' === $css ) {
			return $css;
		}

		$original = $css;

		$stripped = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css );
		$css      = is_string( $stripped ) ? $stripped : $css;

		$placeholders = array();
		$masked       = preg_replace_callback(
			'/("[^"]*"|\'[^\']*\'|url\(\s*[^)]*\s*\))/i',
			function ( $matches ) use ( &$placeholders ) {
				$placeholder                  = '%%WPFL_CSS_PH_' . count( $placeholders ) . '%%';
				$placeholders[ $placeholder ] = $matches[0];
				return $placeholder;
			},
			$css
		);

		if ( ! is_string( $masked ) ) {
			return $original;
		}

		$css = $masked;

		$collapsed = preg_replace( '/\s+/', ' ', $css );
		$css       = is_string( $collapsed ) ? $collapsed : $css;

		$tightened = preg_replace( '/\s*([{};:>,])\s*/', '$1', $css );
		$css       = is_string( $tightened ) ? $tightened : $css;

		foreach ( $placeholders as $placeholder => $replacement ) {
			$css = str_replace( $placeholder, $replacement, $css );
		}

		$css = $this->maybe_inject_font_display_swap( $css );

		return ( '' === trim( $css ) ) ? $original : trim( $css );
	}

	public function enqueue_lazyload_scripts() {
		if ( $this->should_skip_optimization() ) {
			return;
		}

		if ( class_exists( __NAMESPACE__ . '\\Media_Optimizer' ) ) {
			// Media_Optimizer handles conditional lazyload.js & youtube-facade.js enqueuing.
			return;
		}
		if ( ! $this->is_lazyload_enabled() || is_admin() ) {
			return;
		}
		wp_enqueue_script( 'fastlayer-lazyload', FASTLAYER_URL . 'assets/js/lazyload.js', array(), FASTLAYER_VERSION, true );
	}

	public function enqueue_instant_click_scripts() {
		if ( $this->should_skip_optimization() ) {
			return;
		}

		if ( is_admin() || ! $this->is_instant_click_enabled() ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Addons' ) && Addons::get_instance()->is_speculation_rules_active() ) {
			return;
		}
		wp_enqueue_script( 'fastlayer-instant-click', FASTLAYER_URL . 'assets/js/instant-click.js', array(), FASTLAYER_VERSION, true );
	}

	private function is_instant_click_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return ! isset( $options['enable_instant_click'] ) || '1' === (string) $options['enable_instant_click'];
	}

	private function is_lazyload_enabled() {
		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_lazyload'] ) && '1' === (string) $options['enable_lazyload'];
	}

	public function lazyload_images( $content ) {
		if ( $this->should_skip_optimization() ) {
			return $content;
		}

		if ( ! $this->is_lazyload_enabled() || is_admin() || is_feed() ) {
			return $content;
		}

		// When full-page Media_Optimizer is active, it handles all images (including the_content)
		// in a single pass inside the output buffer, avoiding duplicate work.
		if ( class_exists( __NAMESPACE__ . '\\Media_Optimizer' ) && $this->buffer_level > 0 ) {
			return $content;
		}

		$placeholders = array();
		$vpi_patterns = class_exists( 'FastLayer\\Bootstrap' ) ? Bootstrap::get_instance()->get_singular_viewport_image_patterns() : array();
		if ( ! empty( $vpi_patterns ) ) {
			$content = preg_replace_callback(
				'/<img\b[^>]*>/i',
				function ( $matches ) use ( &$placeholders, $vpi_patterns ) {
					$img_tag = $matches[0];
					foreach ( $vpi_patterns as $pattern ) {
						if ( '' !== $pattern && false !== stripos( $img_tag, $pattern ) ) {
							if ( false === stripos( $img_tag, 'loading=' ) ) {
								$img_tag = preg_replace( '/^<img\b/i', '<img loading="eager"', $img_tag );
							}
							if ( false === stripos( $img_tag, 'fetchpriority=' ) ) {
								$img_tag = preg_replace( '/^<img\b/i', '<img fetchpriority="high"', $img_tag );
							}
							$key                  = '__FASTLAYER_LAZYLOAD_VPI_' . count( $placeholders ) . '__';
							$placeholders[ $key ] = $img_tag;
							return $key;
						}
					}
					return $img_tag;
				},
				$content
			);
		}

		$content = preg_replace_callback(
			'/<picture\b[^>]*>.*?<\/picture>/is',
			function ( $matches ) use ( &$placeholders ) {
				$key                  = '__FASTLAYER_LAZYLOAD_PICTURE_' . count( $placeholders ) . '__';
				$placeholders[ $key ] = $matches[0];
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					\fastlayer_debug_log( '[WP FastLayer Lazyload] picture_element_preserved | count=' . count( $placeholders ) );
				}
				return $key;
			},
			$content
		);

		// Transform <img> tags safely without stripping src or breaking logos/headers
		$content = preg_replace_callback(
			'/<img\b([^>]*?)>/i',
			function ( $matches ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( preg_match( '/\b(?:custom-logo|site-logo|header-logo|divi-logo|skip-lazy|no-lazy|wpfl-lcp-candidate)\b/i', $attrs )
					|| preg_match( '/\b(?:data-no-lazy|fetchpriority=["\']high["\']|loading=["\']eager["\'])/i', $attrs )
					|| false !== stripos( $attrs, 'data:image/' )
				) {
					return $tag;
				}

				if ( false !== stripos( $attrs, 'data-src=' ) ) {
					return $tag;
				}

				if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					$original_src = $src_match[2];
					$placeholder  = 'data:image/svg+xml,%3Csvg%20xmlns=\'http://www.w3.org/2000/svg\'%20viewBox=\'0%200%201%201\'%3E%3C/svg%3E';

					$new_attrs = str_replace( $src_match[0], 'src="' . $placeholder . '" data-src="' . esc_url( $original_src ) . '"', $attrs );

					if ( false === stripos( $new_attrs, 'loading=' ) ) {
						$new_attrs .= ' loading="lazy"';
					}
					if ( false === stripos( $new_attrs, 'decoding=' ) ) {
						$new_attrs .= ' decoding="async"';
					}
					if ( preg_match( '/\bclass\s*=\s*(["\'])(.*?)\1/i', $new_attrs, $class_match ) ) {
						$new_attrs = str_replace( $class_match[0], 'class="' . trim( $class_match[2] ) . ' lazyload"', $new_attrs );
					} else {
						$new_attrs .= ' class="lazyload"';
					}
					return '<img ' . trim( $new_attrs ) . '>';
				}

				return $tag;
			},
			$content
		);

		if ( ! empty( $placeholders ) ) {
			$content = str_replace( array_keys( $placeholders ), array_values( $placeholders ), $content );
		}

		return $content;
	}

	/**
	 * Remove Unused CSS (RUCSS) engine.
	 *
	 * The engine is deliberately conservative: it only drops a top-level rule
	 * when every selector in it is built exclusively from classes and ids that
	 * are provably absent from the document. Anything it cannot analyse with
	 * certainty -- at-rules, descendant/child/attribute/pseudo-element
	 * selectors, unbalanced braces -- is kept verbatim.
	 *
	 * @return bool
	 */
	private function is_rucss_enabled() {
		if ( defined( 'FASTLAYER_DISABLE_RUCSS' ) && FASTLAYER_DISABLE_RUCSS ) {
			return false;
		}

		if ( is_admin() || is_feed() || is_preview() ) {
			return false;
		}

		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_rucss'] ) && '1' === (string) $options['enable_rucss'];
	}

	private function is_rucss_external_enabled() {
		if ( ! $this->is_rucss_enabled() ) {
			return false;
		}

		$options = get_option( 'fastlayer_options', array() );
		return isset( $options['enable_rucss_external'] ) && '1' === (string) $options['enable_rucss_external'];
	}

	/**
	 * Applies the conservative prune_css_rules() engine to local external
	 * <link rel="stylesheet"> files, caching pruned copies in
	 * wp-content/uploads/wp-fastlayer-min/rucss/ (capped at 500 files, R13).
	 *
	 * Stylesheets containing @-rules (@media, @keyframes, @font-face, etc.) or
	 * unbalanced braces are left untouched (AGENTS.md §12).
	 *
	 * @param string $html Full HTML document.
	 * @return string
	 */
	private function prune_external_stylesheets_in_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<link' ) ) {
			return $html;
		}

		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return $html;
		}

		$rucss_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-min/rucss/';
		$rucss_url = trailingslashit( (string) $upload['baseurl'] ) . 'wp-fastlayer-min/rucss/';

		if ( ! is_dir( $rucss_dir ) ) {
			wp_mkdir_p( $rucss_dir );
		}
		if ( ! is_dir( $rucss_dir ) ) {
			return $html;
		}
		self::ensure_min_directory_protection( $rucss_dir );

		$used       = is_array( $this->rucss_used_selectors ) ? $this->rucss_used_selectors : $this->collect_used_css_selectors( $html );
		$class_keys = isset( $used['classes'] ) && is_array( $used['classes'] ) ? array_keys( $used['classes'] ) : array();
		$id_keys    = isset( $used['ids'] ) && is_array( $used['ids'] ) ? array_keys( $used['ids'] ) : array();
		sort( $class_keys );
		sort( $id_keys );
		$selector_hash = md5( implode( ',', $class_keys ) . '|' . implode( ',', $id_keys ) );

		$existing_files = glob( $rucss_dir . '*.css' );
		$file_count     = is_array( $existing_files ) ? count( $existing_files ) : 0;

		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'fastlayer_rucss_gc' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'fastlayer_rucss_gc' );
		}

		$result = preg_replace_callback(
			'/<link\b([^>]*?)>/i',
			function ( $matches ) use ( $rucss_dir, $rucss_url, $used, $selector_hash, &$file_count ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( false === stripos( $attrs, 'stylesheet' ) ) {
					return $tag;
				}
				if ( ! preg_match( '/\bhref\s*=\s*(["\'])(.*?)\1/i', $attrs, $href_match ) ) {
					return $tag;
				}

				$href = html_entity_decode( trim( $href_match[2] ), ENT_QUOTES, 'UTF-8' );
				if ( '' === $href || false !== strpos( $href, 'wp-fastlayer-min/rucss/' ) ) {
					return $tag;
				}

				// Skip structural/icon/excluded stylesheets.
				if ( $this->is_rucss_excluded( '', $attrs . ' ' . $href ) ) {
					return $tag;
				}

				$local_file = $this->url_to_path( $href );
				if ( ! $this->is_readable_asset_file( $local_file, 'css' ) ) {
					return $tag;
				}

				$mtime = filemtime( $local_file );
				if ( false === $mtime ) {
					return $tag;
				}

				$cache_name = 'rucss-' . md5( $href . '|' . $mtime . '|' . $selector_hash ) . '.css';
				$cache_path = $rucss_dir . $cache_name;
				$cache_href = $rucss_url . $cache_name;

				if ( is_file( $cache_path ) && filesize( $cache_path ) > 0 ) {
					return str_replace( $href_match[2], esc_url( $cache_href ), $tag );
				}

				// Enforce hard 500-file cap before creating a new pruned copy (R13).
				if ( $file_count >= 500 ) {
					return $tag;
				}

				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads validated local stylesheet checked by is_readable_asset_file().
				$raw_css = file_get_contents( $local_file );
				if ( ! is_string( $raw_css ) || '' === trim( $raw_css ) ) {
					return $tag;
				}

				// Conservative guard: never touch sheets containing @-rules (AGENTS.md §12).
				if ( false !== strpos( $raw_css, '@' ) ) {
					return $tag;
				}

				$pruned = $this->prune_css_rules( $raw_css, $used );
				if ( ! is_string( $pruned ) || '' === trim( $pruned ) || strlen( $pruned ) >= strlen( $raw_css ) ) {
					return $tag;
				}

				$rebased = $this->rewrite_css_urls( $pruned, $href );
				if ( is_string( $rebased ) && '' !== trim( $rebased ) ) {
					$pruned = $rebased;
				}

				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- writes pruned stylesheet into plugin-owned uploads/wp-fastlayer-min/rucss/.
				$written = file_put_contents( $cache_path, $pruned, LOCK_EX );
				if ( false === $written || strlen( $pruned ) !== $written ) {
					wp_delete_file( $cache_path );
					return $tag;
				}

				++$file_count;

				return str_replace( $href_match[2], esc_url( $cache_href ), $tag );
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Daily garbage collector for wp-fastlayer-min/rucss/ (R13).
	 *
	 * Deletes pruned copies older than 7 days and trims oldest files if count > 500.
	 *
	 * @return int Number of deleted RUCSS cache files.
	 */
	public function gc_rucss_cache() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return 0;
		}

		$rucss_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-min/rucss/';
		if ( ! is_dir( $rucss_dir ) ) {
			return 0;
		}

		$files = glob( $rucss_dir . '*.css' );
		if ( ! is_array( $files ) || empty( $files ) ) {
			return 0;
		}

		$deleted   = 0;
		$cutoff    = time() - ( 7 * DAY_IN_SECONDS );
		$remaining = array();

		foreach ( $files as $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}
			$mtime = filemtime( $file );
			if ( false !== $mtime && $mtime < $cutoff ) {
				wp_delete_file( $file );
				++$deleted;
			} else {
				$remaining[ $file ] = (int) $mtime;
			}
		}

		if ( count( $remaining ) > 500 ) {
			asort( $remaining );
			$excess = count( $remaining ) - 500;
			foreach ( array_keys( $remaining ) as $old_file ) {
				if ( $excess <= 0 ) {
					break;
				}
				wp_delete_file( $old_file );
				++$deleted;
				--$excess;
			}
		}

		return $deleted;
	}

	/**
	 * Returns statistics for self-hosted local Google Fonts under uploads/wp-fastlayer-fonts/.
	 *
	 * @return array{stylesheets:int,font_files:int,bytes:int,pending:int}
	 */
	public static function get_local_fonts_stats() {
		$stats = array(
			'stylesheets' => 0,
			'font_files'  => 0,
			'bytes'       => 0,
			'pending'     => 0,
		);

		$pending = get_option( 'fastlayer_pending_local_fonts', array() );
		if ( is_array( $pending ) ) {
			$stats['pending'] = count( $pending );
		}

		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return $stats;
		}

		$fonts_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-fonts/';
		if ( ! is_dir( $fonts_dir ) ) {
			return $stats;
		}

		foreach ( (array) glob( $fonts_dir . 'gf-*.*' ) as $file ) {
			if ( ! is_string( $file ) || ! is_file( $file ) ) {
				continue;
			}
			$ext             = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
			$stats['bytes'] += (int) filesize( $file );
			if ( 'css' === $ext ) {
				++$stats['stylesheets'];
			} elseif ( in_array( $ext, array( 'woff2', 'woff' ), true ) ) {
				++$stats['font_files'];
			}
		}

		return $stats;
	}

	/**
	 * Removes all cached local Google Fonts files and clears the pending download queue.
	 *
	 * @return int Number of deleted files.
	 */
	public static function clear_local_fonts_cache() {
		delete_option( 'fastlayer_pending_local_fonts' );
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return 0;
		}

		$fonts_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-fonts/';
		if ( ! is_dir( $fonts_dir ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( (array) glob( $fonts_dir . 'gf-*.*' ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
				if ( ! file_exists( $file ) ) {
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Returns file count, byte size, and cap for external RUCSS cache under wp-fastlayer-min/rucss/.
	 *
	 * @return array{count:int,cap:int,bytes:int}
	 */
	public static function get_rucss_cache_stats() {
		$stats = array(
			'count' => 0,
			'cap'   => 500,
			'bytes' => 0,
		);

		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return $stats;
		}

		$rucss_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-min/rucss/';
		if ( ! is_dir( $rucss_dir ) ) {
			return $stats;
		}

		foreach ( (array) glob( $rucss_dir . '*.css' ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				++$stats['count'];
				$stats['bytes'] += (int) filesize( $file );
			}
		}

		return $stats;
	}

	/**
	 * Deletes all pruned external RUCSS stylesheet copies.
	 *
	 * @return int Number of deleted RUCSS cache files.
	 */
	public static function clear_rucss_cache() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return 0;
		}

		$rucss_dir = trailingslashit( wp_normalize_path( (string) $upload['basedir'] ) ) . 'wp-fastlayer-min/rucss/';
		if ( ! is_dir( $rucss_dir ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( (array) glob( $rucss_dir . '*.css' ) as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
				if ( ! file_exists( $file ) ) {
					++$deleted;
				}
			}
		}

		return $deleted;
	}

	/**
	 * Collects the classes, ids and element names present in the document.
	 *
	 * @param string $html Full document.
	 * @return array{classes: array<string,bool>, ids: array<string,bool>}
	 */
	private function collect_used_css_selectors( $html ) {
		$classes = array();
		$ids     = array();

		if ( ! is_string( $html ) || '' === $html ) {
			return array(
				'classes' => $classes,
				'ids'     => $ids,
			);
		}

		if ( preg_match_all( '/\bclass\s*=\s*["\']([^"\']+)["\']/i', $html, $class_matches ) ) {
			foreach ( $class_matches[1] as $class_str ) {
				foreach ( preg_split( '/\s+/', trim( $class_str ) ) as $class_name ) {
					if ( '' !== $class_name ) {
						$classes[ $class_name ] = true;
					}
				}
			}
		}

		if ( preg_match_all( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $html, $id_matches ) ) {
			foreach ( $id_matches[1] as $id_str ) {
				$id = trim( $id_str );
				if ( '' !== $id ) {
					$ids[ $id ] = true;
				}
			}
		}

		// Element names are not tracked individually: any selector that is not
		// made purely of classes/ids is kept, so plain element rules stay.
		return array(
			'classes' => $classes,
			'ids'     => $ids,
		);
	}

	/**
	 * Prunes the unused rules of one inline <style> block.
	 *
	 * @param string $style_block Complete <style>...</style> markup.
	 * @return string
	 */
	private function prune_inline_style_block( $style_block ) {
		if ( ! is_string( $style_block ) || '' === $style_block ) {
			return $style_block;
		}

		$result = preg_replace_callback(
			'#^(<style\b[^>]*>)(.*?)(</style>)$#is',
			function ( $matches ) {
				$css = $matches[2];

				// Critical CSS and user exclusions are never touched.
				if ( false !== strpos( $matches[1], 'fastlayer-critical-css' ) ) {
					return $matches[0];
				}

				if ( $this->is_rucss_excluded( $css, $matches[1] ) ) {
					return $matches[0];
				}

				$pruned = $this->prune_css_rules( $css );
				if ( '' === trim( $pruned ) ) {
					// Every rule was unused: drop the block, keep a marker so
					// the page source shows what happened.
					return $matches[1] . '/* fastlayer: rucss removed unused rules */' . $matches[3];
				}

				return $matches[1] . $pruned . $matches[3];
			},
			$style_block
		);

		return is_string( $result ) ? $result : $style_block;
	}

	/**
	 * Whether the site owner excluded this style block from RUCSS.
	 *
	 * @param string $css   CSS text.
	 * @param string $attrs Opening tag attributes.
	 * @return bool
	 */
	private function is_rucss_excluded( $css, $attrs ) {
		$default_exclusions = array(
			'elementor',
			'et_pb',
			'et-builder',
			'divi',
			'hfe',
			'header-footer',
			'gravityforms',
			'gform',
			'wpforms',
			'woocommerce',
			'wc-',
			'swiper',
			'slick',
		);

		foreach ( $default_exclusions as $needle ) {
			if ( false !== stripos( $css, $needle ) || false !== stripos( $attrs, $needle ) ) {
				return true;
			}
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['rucss_exclusions'] ) ) {
			return false;
		}

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $options['rucss_exclusions'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( false !== strpos( $css, $line ) || false !== strpos( $attrs, $line ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drops the top-level rules of a stylesheet whose selectors are provably
	 * unused, keeping everything else byte-for-byte.
	 *
	 * @param string $css Stylesheet body.
	 * @return string
	 */
	private function prune_css_rules( $css ) {
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return $css;
		}

		$safelist = \function_exists( 'apply_filters' ) ? \apply_filters( 'fastlayer_rucss_safelist', array() ) : array();
		$safelist = is_array( $safelist ) ? $safelist : array();
		$safelist = array_values(
			array_filter(
				$safelist,
				function ( $selector ) {
					return is_string( $selector ) && '' !== $selector;
				}
			)
		);

		// A sheet with unbalanced braces cannot be walked safely.
		if ( substr_count( $css, '{' ) !== substr_count( $css, '}' ) ) {
			return $css;
		}

		// At-rules (@media, @supports, @layer, @keyframes, @font-face) contain
		// nested braces. Walking them with a flat scanner dropped their closing
		// braces and hoisted inner rules out of their condition, so any sheet
		// that contains one is left untouched.
		if ( false !== strpos( $css, '@' ) ) {
			return $css;
		}

		$out    = '';
		$offset = 0;
		$length = strlen( $css );

		while ( $offset < $length ) {
			$open = strpos( $css, '{', $offset );
			if ( false === $open ) {
				break;
			}

			$close = strpos( $css, '}', $open );
			if ( false === $close ) {
				break;
			}

			$prelude = trim( substr( $css, $offset, $open - $offset ) );
			$body    = substr( $css, $open + 1, $close - $open - 1 );

			// Keep comments that sit in front of a rule.
			if ( '' !== $prelude && 0 === strpos( $prelude, '/*' ) ) {
				$comment_end = strpos( $prelude, '*/' );
				if ( false !== $comment_end ) {
					$prelude = trim( substr( $prelude, $comment_end + 2 ) );
				}
			}

			if ( '' !== $prelude && ! $this->css_selectors_are_used( $prelude, $safelist ) ) {
				$offset = $close + 1;
				continue;
			}

			$out   .= $prelude . '{' . $body . '}' . "\n";
			$offset = $close + 1;
		}

		return $out;
	}

	/**
	 * Whether any selector of a rule may still match the document.
	 *
	 * @param string $selectors Comma-separated selector list.
	 * @param array  $safelist Safelist selectors.
	 * @return bool True when the rule must be kept.
	 */
	private function css_selectors_are_used( $selectors, $safelist = array() ) {
		foreach ( explode( ',', $selectors ) as $selector ) {
			if ( ! $this->css_selector_is_provably_unused( trim( $selector ), $safelist ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether one selector is provably absent from the current document.
	 *
	 * Only selectors made exclusively of class/id tokens are analysable. Every
	 * other shape (element names, attributes, combinators, pseudo-elements,
	 * universal selector) returns false so the rule is kept.
	 *
	 * @param string $selector Single selector.
	 * @param array  $safelist Safelist selectors.
	 * @return bool
	 */
	private function css_selector_is_provably_unused( $selector, $safelist = array() ) {
		if ( '' === $selector ) {
			return false;
		}

		foreach ( $safelist as $safelist_selector ) {
			if ( false !== strpos( $selector, $safelist_selector ) ) {
				return false;
			}
		}

		// Anything beyond classes, ids and simple pseudo-classes: keep.
		if ( preg_match( '/[\s>+~\[\]*]/', $selector ) ) {
			return false;
		}

		// Pseudo-elements (::before) and selectors that start with a pseudo
		// class (:root) are not class/id driven: keep them.
		if ( false !== strpos( $selector, '::' ) || 0 === strpos( $selector, ':' ) ) {
			return false;
		}

		if ( ! preg_match_all( '/[.#]([A-Za-z0-9_-]+)/', $selector, $matches ) ) {
			return false;
		}

		$tokens = array_values( array_unique( $matches[1] ) );
		if ( empty( $tokens ) ) {
			return false;
		}

		$classes = isset( $this->rucss_used_selectors['classes'] ) ? $this->rucss_used_selectors['classes'] : array();
		$ids     = isset( $this->rucss_used_selectors['ids'] ) ? $this->rucss_used_selectors['ids'] : array();

		foreach ( $tokens as $token ) {
			if ( isset( $classes[ $token ] ) || isset( $ids[ $token ] ) ) {
				// The token exists in the page: the selector may match.
				return false;
			}
		}

		return true;
	}


	/**
	 * Heartbeat Control Settings
	 */
	public function control_heartbeat_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$options = get_option( 'fastlayer_options', array() );
		$control = isset( $options['heartbeat_control'] ) ? (string) $options['heartbeat_control'] : 'modify';

		if ( 'disable' === $control ) {
			$settings['interval']  = 120;
			$settings['autostart'] = false;
			return $settings;
		}

		if ( 'modify' === $control ) {
			$freq = isset( $options['heartbeat_frequency'] ) ? absint( $options['heartbeat_frequency'] ) : 60;
			if ( $freq < 15 ) {
				$freq = 60;
			}
			$settings['interval'] = $freq;
		}

		return $settings;
	}

	/**
	 * Completely deregister Heartbeat on frontend if configured
	 */
	public function maybe_deregister_frontend_heartbeat() {
		if ( is_admin() ) {
			return;
		}

		$options           = get_option( 'fastlayer_options', array() );
		$control           = isset( $options['heartbeat_control'] ) ? (string) $options['heartbeat_control'] : 'modify';
		$frontend_behavior = isset( $options['heartbeat_frontend_behavior'] ) ? (string) $options['heartbeat_frontend_behavior'] : 'disable';

		if ( 'disable' === $control || 'disable' === $frontend_behavior ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Script & Style Manager Dequeue Logic
	 */
	public function apply_script_manager() {
		if ( is_admin() ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_script_manager'] ) || '1' !== (string) $options['enable_script_manager'] ) {
			return;
		}

		// Handles stay exact: names such as Swiper or jquery.fancybox are valid.
		// Dequeue configured scripts
		if ( ! empty( $options['disabled_scripts_list'] ) ) {
			$scripts = explode( "\n", (string) $options['disabled_scripts_list'] );
			foreach ( $scripts as $handle ) {
				$handle = trim( $handle );
				if ( '' !== $handle ) {
					wp_dequeue_script( $handle );
					wp_deregister_script( $handle );
				}
			}
		}

		// Dequeue configured styles
		if ( ! empty( $options['disabled_styles_list'] ) ) {
			$styles = explode( "\n", (string) $options['disabled_styles_list'] );
			foreach ( $styles as $handle ) {
				$handle = trim( $handle );
				if ( '' !== $handle ) {
					wp_dequeue_style( $handle );
					wp_deregister_style( $handle );
				}
			}
		}
	}

	/**
	 * WooCommerce Turbo Engine
	 */
	public function apply_woocommerce_turbo() {
		if ( is_admin() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( empty( $options['enable_woocommerce_turbo'] ) || '1' !== (string) $options['enable_woocommerce_turbo'] ) {
			return;
		}

		$is_wc_page = $this->is_woocommerce_context();

		// 1. Disable cart fragments AJAX on non-WooCommerce pages
		if ( ! empty( $options['wc_disable_cart_fragments'] ) && '1' === (string) $options['wc_disable_cart_fragments'] ) {
			if ( ! $is_wc_page ) {
				wp_dequeue_script( 'wc-cart-fragments' );
				wp_deregister_script( 'wc-cart-fragments' );
			}
		}

		// 2. Dequeue heavy WooCommerce styles on non-WooCommerce pages
		if ( ! empty( $options['wc_dequeue_styles_non_shop'] ) && '1' === (string) $options['wc_dequeue_styles_non_shop'] ) {
			if ( ! $is_wc_page ) {
				wp_dequeue_style( 'woocommerce-general' );
				wp_dequeue_style( 'woocommerce-layout' );
				wp_dequeue_style( 'woocommerce-smallscreen' );
			}
		}

		// 3. Defer WooCommerce core scripts on shop/product pages
		if ( ! empty( $options['wc_defer_scripts'] ) && '1' === (string) $options['wc_defer_scripts'] && $is_wc_page ) {
			add_filter(
				'script_loader_tag',
				function ( $tag, $handle ) {
					$defer_wc_handles = array( 'woocommerce', 'wc-add-to-cart', 'wc-single-product', 'zoom', 'flexslider', 'photoswipe' );
					if ( in_array( $handle, $defer_wc_handles, true ) && false === strpos( $tag, ' defer' ) ) {
						return str_replace( ' src', ' defer src', $tag );
					}
					return $tag;
				},
				10,
				2
			);
		}
	}

	/**
	 * Applies WordPress security and bloat hardening hooks based on current options.
	 */
	private function apply_security_and_bloat_hardening() {
		$options = get_option( 'fastlayer_options', array() );

		// 1. Disable XML-RPC & X-Pingback header
		if ( ! isset( $options['enable_disable_xmlrpc'] ) || '1' === (string) $options['enable_disable_xmlrpc'] ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'wp_headers', array( $this, 'filter_remove_xmlrpc_pingback_header' ) );
			remove_action( 'wp_head', 'rsd_link' );
		}

		// 2. Hide WordPress Version from <head> and RSS feeds
		if ( ! isset( $options['enable_hide_wp_version'] ) || '1' === (string) $options['enable_hide_wp_version'] ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}

		// 3. Disable Self-Pingbacks on internal post links
		if ( ! isset( $options['enable_disable_self_pingbacks'] ) || '1' === (string) $options['enable_disable_self_pingbacks'] ) {
			add_action( 'pre_ping', array( $this, 'disable_self_pingbacks' ) );
		}

		// 4. Send safe HTTP security headers on frontend responses
		if ( ! isset( $options['enable_security_headers'] ) || '1' === (string) $options['enable_security_headers'] ) {
			add_action( 'send_headers', array( $this, 'maybe_send_security_headers' ) );
		}

		// 5. Block Malicious Exploit Query Probing
		if ( ! isset( $options['enable_block_bad_queries'] ) || '1' === (string) $options['enable_block_bad_queries'] ) {
			add_action( 'init', array( $this, 'maybe_block_malicious_query' ), 0 );
		}

		// 6. Block Author / User Enumeration Scanning (?author=1 and REST API)
		if ( ! isset( $options['enable_block_user_enumeration'] ) || '1' === (string) $options['enable_block_user_enumeration'] ) {
			add_action( 'template_redirect', array( $this, 'block_author_query_enumeration' ), 0 );
			add_filter( 'rest_endpoints', array( $this, 'filter_rest_user_endpoints' ) );
		}

		// 7. Disable WordPress Application Passwords
		if ( ! isset( $options['enable_disable_application_passwords'] ) || '1' === (string) $options['enable_disable_application_passwords'] ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}

		// 8. Disable WordPress Emojis (optional bloat cleanup)
		if ( isset( $options['enable_disable_emojis'] ) && '1' === (string) $options['enable_disable_emojis'] ) {
			add_action( 'init', array( $this, 'disable_wp_emojis' ) );
		}

		// 9. Disable WordPress oEmbeds (optional bloat cleanup)
		if ( isset( $options['enable_disable_oembeds'] ) && '1' === (string) $options['enable_disable_oembeds'] ) {
			add_action( 'init', array( $this, 'disable_wp_oembeds' ), 9999 );
		}

		// 10. Remove jQuery Migrate on frontend (optional bloat cleanup)
		if ( isset( $options['enable_disable_jquery_migrate'] ) && '1' === (string) $options['enable_disable_jquery_migrate'] ) {
			add_action( 'wp_default_scripts', array( $this, 'disable_frontend_jquery_migrate' ) );
		}

		// 11. Clean extra <head> meta links (wlwmanifest, shortlink, REST link, extra feeds)
		if ( isset( $options['enable_clean_wp_head'] ) && '1' === (string) $options['enable_clean_wp_head'] ) {
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
	}

	/**
	 * Disables WordPress core emoji scripts, styles, and DNS prefetch hints.
	 *
	 * @return void
	 */
	public function disable_wp_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'tiny_mce_plugins', array( $this, 'filter_disable_emojis_tinymce' ) );
		add_filter( 'emoji_svg_url', '__return_false' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter to suppress emoji CDN DNS prefetch.
	}

	/**
	 * Removes the wpemoji plugin from TinyMCE.
	 *
	 * @param array $plugins TinyMCE plugin list.
	 * @return array
	 */
	public function filter_disable_emojis_tinymce( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	/**
	 * Disables WordPress oEmbed discovery links, routes, and wp-embed script.
	 *
	 * @return void
	 */
	public function disable_wp_oembeds() {
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		if ( ! is_admin() ) {
			wp_deregister_script( 'wp-embed' );
		}
	}

	/**
	 * Removes jquery-migrate dependency from jQuery on public frontend pages.
	 *
	 * @param \WP_Scripts $scripts Registered scripts registry.
	 * @return void
	 */
	public function disable_frontend_jquery_migrate( $scripts ) {
		if ( is_admin() || ! is_object( $scripts ) || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$jquery = $scripts->registered['jquery'];
		if ( is_array( $jquery->deps ) ) {
			$jquery->deps = array_diff( $jquery->deps, array( 'jquery-migrate' ) );
		}
	}

	/**
	 * Fetches homepage HTML for the asset and font scanners and the critical CSS sample.
	 *
	 * @return string
	 */
	public static function fetch_homepage_html_for_scan() {
		$sslverify = (bool) apply_filters( 'fastlayer_preload_sslverify', ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() );
		$response  = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'    => 15,
				'sslverify'  => $sslverify,
				// Identify as the preloader does: some hosts refuse the default WordPress user agent.
				'user-agent' => 'WP FastLayer Preloader',
				'headers'    => array(
					'Accept'              => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
					'X-FastLayer-Preload' => 'discovery',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Scans homepage HTML and local stylesheets for active webfont (.woff2/.woff/.ttf/.otf) URLs.
	 *
	 * @param string|null $html Optional HTML document for standalone/unit testing.
	 * @return array<int,string> Unique discovered font URLs (max 30).
	 */
	public static function scan_homepage_fonts( $html = null ) {
		if ( null === $html ) {
			$html = self::fetch_homepage_html_for_scan();
		}
		if ( ! is_string( $html ) || '' === $html ) {
			return array();
		}

		$found = array();
		$add   = static function ( $url ) use ( &$found ) {
			$url = trim( (string) $url, " \t\n\r\0\x0B'\"" );
			if ( '' === $url || 0 === stripos( $url, 'data:' ) ) {
				return;
			}
			if ( 1 === preg_match( '/\.(?:woff2|woff|ttf|otf)(?:$|\?)/i', $url ) ) {
				$found[ $url ] = true;
			}
		};

		// 1. Existing font preload links and inline @font-face blocks.
		if ( preg_match_all( '/<link\b[^>]*\bhref\s*=\s*(["\'])([^"\']+\.(?:woff2|woff|ttf|otf)(?:\?[^"\']*)?)\1/i', $html, $link_matches ) ) {
			foreach ( $link_matches[2] as $u ) {
				$add( $u );
			}
		}
		if ( preg_match_all( '/url\(\s*(["\']?)([^"\')\s]+\.(?:woff2|woff|ttf|otf)(?:\?[^"\')\s]*)?)\1\s*\)/i', $html, $inline_matches ) ) {
			foreach ( $inline_matches[2] as $u ) {
				$add( $u );
			}
		}

		// 2. Local stylesheets linked in <head>/<body> (up to 15 sheets).
		if ( preg_match_all( '/<link\b[^>]*\brel\s*=\s*["\'][^"\']*stylesheet[^"\']*["\'][^>]*>/i', $html, $sheet_tags ) ) {
			$scanned_sheets = 0;
			foreach ( $sheet_tags[0] as $tag ) {
				if ( $scanned_sheets >= 15 ) {
					break;
				}
				if ( ! preg_match( '/\bhref\s*=\s*(["\'])(.*?)\1/i', $tag, $hm ) ) {
					continue;
				}
				$href       = html_entity_decode( trim( $hm[2] ), ENT_QUOTES, 'UTF-8' );
				$local_path = Bootstrap::url_to_path( $href );
				if ( ! is_string( $local_path ) || ! is_file( $local_path ) || ! is_readable( $local_path ) ) {
					continue;
				}
				++$scanned_sheets;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads validated local stylesheet checked by Bootstrap::url_to_path().
				$css = (string) file_get_contents( $local_path );
				if ( '' !== $css && preg_match_all( '/url\(\s*(["\']?)([^"\')\s]+\.(?:woff2|woff|ttf|otf)(?:\?[^"\')\s]*)?)\1\s*\)/i', $css, $font_matches ) ) {
					$parsed_css = wp_parse_url( $href );
					$css_dir    = ( is_array( $parsed_css ) && ! empty( $parsed_css['path'] ) ) ? trailingslashit( dirname( $parsed_css['path'] ) ) : '/';
					$css_origin = ( is_array( $parsed_css ) && ! empty( $parsed_css['scheme'] ) && ! empty( $parsed_css['host'] ) )
						? $parsed_css['scheme'] . '://' . $parsed_css['host'] . ( ! empty( $parsed_css['port'] ) ? ':' . (int) $parsed_css['port'] : '' )
						: '';
					foreach ( $font_matches[2] as $raw_font ) {
						$raw_font = trim( $raw_font );
						if ( 0 === strpos( $raw_font, 'http://' ) || 0 === strpos( $raw_font, 'https://' ) || 0 === strpos( $raw_font, '//' ) || 0 === strpos( $raw_font, '/' ) ) {
							$add( $raw_font );
						} elseif ( '' !== $css_origin ) {
							$rel = $raw_font;
							$dir = $css_dir;
							while ( 0 === strpos( $rel, './' ) || 0 === strpos( $rel, '../' ) ) {
								if ( 0 === strpos( $rel, './' ) ) {
									$rel = substr( $rel, 2 );
									continue;
								}
								$parent = dirname( untrailingslashit( $dir ) );
								$dir    = trailingslashit( ( '' === $parent || '.' === $parent || '\\' === $parent ) ? '/' : str_replace( '\\', '/', $parent ) );
								$rel    = substr( $rel, 3 );
							}
							$add( $css_origin . $dir . ltrim( $rel, '/' ) );
						}
					}
				}
			}
		}

		return array_slice( array_keys( $found ), 0, 30 );
	}

	/**
	 * Scans homepage HTML for enqueued script and stylesheet handles for the visual Script Manager.
	 *
	 * @param string|null $html Optional HTML document for standalone/unit testing.
	 * @return array{scripts:array<string,string>,styles:array<string,string>,scanned_at:int}
	 */
	public static function scan_homepage_assets( $html = null ) {
		if ( null === $html ) {
			$html = self::fetch_homepage_html_for_scan();
		}

		$assets = array(
			'scripts'    => array(),
			'styles'     => array(),
			'scanned_at' => time(),
		);

		if ( ! is_string( $html ) || '' === $html ) {
			return $assets;
		}

		if ( preg_match_all( '/<script\b([^>]*)>/i', $html, $script_tags ) ) {
			foreach ( $script_tags[1] as $attrs ) {
				if ( preg_match( '/\bid\s*=\s*["\']([a-z0-9_\-]+)-js["\']/i', $attrs, $id_m ) && preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_m ) ) {
					$handle = sanitize_key( $id_m[1] );
					$src    = html_entity_decode( trim( $src_m[2] ), ENT_QUOTES, 'UTF-8' );
					if ( '' !== $handle && 0 !== strpos( $handle, 'fastlayer' ) ) {
						$assets['scripts'][ $handle ] = $src;
					}
					$assets['scripts'] += self::get_combined_tag_handles( $attrs, $src );
				}
			}
		}

		if ( preg_match_all( '/<link\b([^>]*)>/i', $html, $link_tags ) ) {
			foreach ( $link_tags[1] as $attrs ) {
				if ( false === stripos( $attrs, 'stylesheet' ) ) {
					continue;
				}
				if ( preg_match( '/\bid\s*=\s*["\']([a-z0-9_\-]+)-css["\']/i', $attrs, $id_m ) && preg_match( '/\bhref\s*=\s*(["\'])(.*?)\1/i', $attrs, $href_m ) ) {
					$handle = sanitize_key( $id_m[1] );
					$href   = html_entity_decode( trim( $href_m[2] ), ENT_QUOTES, 'UTF-8' );
					if ( '' !== $handle && 0 !== strpos( $handle, 'fastlayer' ) ) {
						$assets['styles'][ $handle ] = $href;
					}
					$assets['styles'] += self::get_combined_tag_handles( $attrs, $href );
				}
			}
		}

		return $assets;
	}

	/**
	 * Lists the handles inside a combined tag, FastLayer's own files left out.
	 *
	 * @param string $attrs Attributes of the scanned tag.
	 * @param string $url   URL of the combined file.
	 * @return array<string,string>
	 */
	private static function get_combined_tag_handles( $attrs, $url ) {
		$handles = array();
		if ( preg_match( '/\bdata-wpfl-handles\s*=\s*(["\'])(.*?)\1/i', $attrs, $match ) ) {
			foreach ( explode( ',', html_entity_decode( $match[2], ENT_QUOTES, 'UTF-8' ) ) as $handle ) {
				$handle = sanitize_text_field( $handle );
				if ( '' !== $handle && 0 !== strpos( $handle, 'fastlayer' ) ) {
					$handles[ $handle ] = $url;
				}
			}
		}

		return $handles;
	}

	/**
	 * Strips the X-Pingback HTTP header when XML-RPC is disabled.
	 *
	 * @param array $headers HTTP response headers.
	 * @return array
	 */
	public function filter_remove_xmlrpc_pingback_header( $headers ) {
		if ( is_array( $headers ) && isset( $headers['X-Pingback'] ) ) {
			unset( $headers['X-Pingback'] );
		}
		return $headers;
	}

	/**
	 * Removes internal site URLs from outgoing pingback lists so posts never pingback themselves.
	 *
	 * @param array $links Outgoing pingback URLs passed by reference.
	 */
	public function disable_self_pingbacks( &$links ) {
		if ( ! is_array( $links ) || empty( $links ) ) {
			return;
		}

		$home = home_url();
		foreach ( $links as $index => $link ) {
			if ( is_string( $link ) && 0 === strpos( $link, $home ) ) {
				unset( $links[ $index ] );
			}
		}
	}

	/**
	 * Sends safe HTTP security headers on public frontend responses.
	 */
	public function maybe_send_security_headers() {
		if ( is_admin() || headers_sent() ) {
			return;
		}

		$options = get_option( 'fastlayer_options', array() );
		if ( isset( $options['enable_security_headers'] ) && '1' !== (string) $options['enable_security_headers'] ) {
			return;
		}

		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		if ( ! isset( $options['enable_permissions_policy_header'] ) || '1' === (string) $options['enable_permissions_policy_header'] ) {
			header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
		}
	}

	/**
	 * Blocks requests containing known malicious query patterns (SQLi, code execution, path traversal).
	 */
	public function maybe_block_malicious_query() {
		if ( is_admin() ) {
			return;
		}

		$target = '';
		if ( isset( $_SERVER['QUERY_STRING'] ) && is_string( $_SERVER['QUERY_STRING'] ) ) {
			$target .= sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) . ' ';
		}
		if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
			$target .= esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
		if ( '' === trim( $target ) ) {
			return;
		}

		$decoded  = rawurldecode( $target );
		$patterns = array(
			'union[\\s\\+]+select',
			'concat\\s*\\(',
			'base64_encode\\(',
			'base64_decode\\(',
			'<script',
			'etc\\/passwd',
			'proc\\/self\\/environ',
			'boot\\.ini',
		);
		if ( preg_match( '#(?:' . implode( '|', $patterns ) . ')#i', $decoded ) ) {
			wp_die( esc_html__( 'Forbidden - Malicious request pattern blocked by FastLayer.', 'fastlayer' ), esc_html__( 'Forbidden', 'fastlayer' ), array( 'response' => 403 ) );
		}
	}

	/**
	 * Redirects author archive scanning (?author=N) to the homepage for non-logged-in visitors.
	 */
	public function block_author_query_enumeration() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public author enumeration detection only; no state changes.
		if ( is_author() || ( isset( $_GET['author'] ) && '' !== $_GET['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Removes unauthenticated REST API user enumeration endpoints.
	 *
	 * @param array $endpoints Registered REST routes.
	 * @return array
	 */
	public function filter_rest_user_endpoints( $endpoints ) {
		if ( is_user_logged_in() || ! is_array( $endpoints ) ) {
			return $endpoints;
		}

		if ( isset( $endpoints['/wp/v2/users'] ) ) {
			unset( $endpoints['/wp/v2/users'] );
		}
		if ( isset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] ) ) {
			unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}

		return $endpoints;
	}
}
