<?php
/**
 * Full-page media & Core Web Vitals optimizer.
 *
 * Handles native/JS image lazy-loading (including srcset), iframe & video
 * lazy-loading, YouTube preview facades, CSS background image lazy-loading,
 * and automatic missing image width/height injection.
 *
 * @package FastLayer
 */

namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Media_Optimizer {
	private static $instance = null;

	/**
	 * Maximum filesystem/metadata dimension lookups allowed per page render (R14).
	 */
	const MAX_DIMENSION_LOOKUPS = 50;

	/**
	 * Per-request static cache of resolved image dimensions (no DB transients).
	 *
	 * @var array<string,array{0:int,1:int}|false>
	 */
	private static $dimension_cache = array();

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Whether any full-page HTML pass owned by Media_Optimizer is enabled.
	 *
	 * @param array|null $options Optional options array.
	 * @return bool
	 */
	public function is_any_feature_active( $options = null ) {
		$options = is_array( $options ) ? $options : $this->get_options();

		return $this->flag( $options, 'enable_lazyload' )
			|| $this->flag( $options, 'enable_lazyload_iframes' )
			|| $this->flag( $options, 'enable_lazyload_videos' )
			|| $this->flag( $options, 'enable_lazyload_bg_images' )
			|| $this->flag( $options, 'enable_youtube_facade' )
			|| $this->flag( $options, 'enable_vimeo_facade' )
			|| $this->flag( $options, 'enable_image_dimensions' );
	}

	/**
	 * Enqueues only the lightweight runtime JS required by enabled features.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( Optimizer::is_optimization_disabled() ) {
			return;
		}

		if ( is_admin() || is_feed() ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) {
			return;
		}

		$options = $this->get_options();
		$mode    = isset( $options['lazyload_mode'] ) && 'js' === (string) $options['lazyload_mode'] ? 'js' : 'native';

		$needs_lazyload_js = ( $this->flag( $options, 'enable_lazyload' ) && 'js' === $mode )
			|| $this->flag( $options, 'enable_lazyload_iframes' )
			|| $this->flag( $options, 'enable_lazyload_videos' )
			|| $this->flag( $options, 'enable_lazyload_bg_images' );

		if ( $needs_lazyload_js && defined( 'FASTLAYER_URL' ) && defined( 'FASTLAYER_VERSION' ) ) {
			wp_enqueue_script( 'fastlayer-lazyload', FASTLAYER_URL . 'assets/js/lazyload.js', array(), FASTLAYER_VERSION, true );
		}

		if ( ( $this->flag( $options, 'enable_youtube_facade' ) || $this->flag( $options, 'enable_vimeo_facade' ) ) && defined( 'FASTLAYER_URL' ) && defined( 'FASTLAYER_VERSION' ) ) {
			wp_enqueue_script( 'fastlayer-youtube-facade', FASTLAYER_URL . 'assets/js/youtube-facade.js', array(), FASTLAYER_VERSION, true );
		}
	}

	/**
	 * Runs all enabled media optimizations on a full-page HTML document.
	 *
	 * Safe to invoke repeatedly (idempotent) and falls back cleanly on PCRE errors.
	 *
	 * @param string $html Full HTML output.
	 * @return string
	 */
	public function optimize_html( $html ) {
		if ( Optimizer::is_optimization_disabled() ) {
			return $html;
		}

		if ( ! is_string( $html ) || '' === $html || is_admin() || is_feed() ) {
			return $html;
		}

		if ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) && Bootstrap::is_builder_or_preview_request() ) {
			return $html;
		}

		$options = $this->get_options();
		if ( ! $this->is_any_feature_active( $options ) ) {
			return $html;
		}

		$exclusions = $this->get_exclusions( $options );

		// 1. YouTube & Vimeo preview facades run before generic iframe lazy-load.
		if ( $this->flag( $options, 'enable_youtube_facade' ) && $this->html_contains_ci( $html, '<iframe' ) ) {
			$html = $this->apply_youtube_facade( $html, $exclusions );
		}
		if ( $this->flag( $options, 'enable_vimeo_facade' ) && $this->html_contains_ci( $html, '<iframe' ) ) {
			$html = $this->apply_vimeo_facade( $html, $exclusions );
		}
		if ( ( $this->flag( $options, 'enable_youtube_facade' ) || $this->flag( $options, 'enable_vimeo_facade' ) ) && false === strpos( $html, 'wpfl-yt-facade' ) ) {
			// The script is enqueued before the page is known; drop it when no embed became a facade.
			$stripped = preg_replace( '#<script\b[^>]*\bid=["\']fastlayer-youtube-facade-js["\'][^>]*>\s*</script>\s*#i', '', $html );
			$html     = is_string( $stripped ) ? $stripped : $html;
		}

		// 2. Auto missing image width/height dimensions (R14).
		if ( $this->flag( $options, 'enable_image_dimensions' ) && $this->html_contains_ci( $html, '<img' ) ) {
			$html = $this->apply_missing_image_dimensions( $html, $exclusions );
		}

		// 3. Full-page image lazy-loading (native default or legacy JS + srcset).
		if ( $this->flag( $options, 'enable_lazyload' ) && $this->html_contains_ci( $html, '<img' ) ) {
			$html = $this->apply_image_lazyload( $html, $options, $exclusions );
		}

		// 4. Generic iframe lazy-loading.
		if ( $this->flag( $options, 'enable_lazyload_iframes' ) && $this->html_contains_ci( $html, '<iframe' ) ) {
			$html = $this->apply_iframe_lazyload( $html, $exclusions );
		}

		// 5. HTML5 video lazy-loading.
		if ( $this->flag( $options, 'enable_lazyload_videos' ) && $this->html_contains_ci( $html, '<video' ) ) {
			$html = $this->apply_video_lazyload( $html, $exclusions );
		}

		// 6. CSS background-image lazy-loading.
		if ( $this->flag( $options, 'enable_lazyload_bg_images' ) && $this->html_contains_ci( $html, 'background-image' ) ) {
			$html = $this->apply_background_lazyload( $html, $exclusions );
		}

		return $html;
	}

	/**
	 * Replaces YouTube embeds with lightweight click-to-load thumbnail facades.
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_youtube_facade( $html, $exclusions ) {
		$replaced = 0;

		$result = preg_replace_callback(
			'/<iframe\b([^>]*)>((?:[^<]|<(?!\/iframe>))*)<\/iframe>/i',
			function ( $matches ) use ( $exclusions, &$replaced ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( $this->has_skip_marker( $attrs ) || $this->matches_exclusions( $attrs, $exclusions ) ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					return $tag;
				}

				$src = html_entity_decode( trim( $src_match[2] ), ENT_QUOTES, 'UTF-8' );
				if ( ! preg_match( '#^https?://(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([a-zA-Z0-9_-]{6,20})(?:[?&/]|$)#i', $src, $yt_match ) ) {
					return $tag;
				}

				$video_id = $yt_match[1];
				$title    = 'YouTube video player';
				if ( preg_match( '/\btitle\s*=\s*(["\'])(.*?)\1/i', $attrs, $title_match ) && '' !== trim( $title_match[2] ) ) {
					$title = html_entity_decode( trim( $title_match[2] ), ENT_QUOTES, 'UTF-8' );
				}

				$thumb_url = 'https://i.ytimg.com/vi/' . rawurlencode( $video_id ) . '/hqdefault.jpg';

				/**
				 * Filters the thumbnail URL used for a YouTube preview facade.
				 *
				 * @param string $thumb_url Thumbnail URL.
				 * @param string $video_id  YouTube video ID.
				 * @param string $src       Original iframe embed URL.
				 */
				$thumb_url = (string) apply_filters( 'fastlayer_youtube_facade_thumbnail', $thumb_url, $video_id, $src );

				++$replaced;

				return '<div class="wpfl-yt-facade" data-wpfl-embed-src="' . esc_url( $src ) . '" data-wpfl-video-id="' . esc_attr( $video_id ) . '" data-wpfl-title="' . esc_attr( $title ) . '">'
					. '<img src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" decoding="async" class="wpfl-yt-thumb" data-no-lazy="1" />'
					. '<button type="button" class="wpfl-yt-play" aria-label="' . esc_attr( 'Play: ' . $title ) . '"><span class="wpfl-yt-play-icon" aria-hidden="true"></span></button>'
					. '</div>';
			},
			$html
		);

		if ( ! is_string( $result ) ) {
			return $html;
		}

		if ( $replaced > 0 ) {
			$result = $this->inject_facade_styles( $result );
		}

		return $result;
	}

	/**
	 * Replaces Vimeo player embeds with lightweight click-to-load facades.
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_vimeo_facade( $html, $exclusions ) {
		$replaced = 0;

		$result = preg_replace_callback(
			'/<iframe\b([^>]*)>((?:[^<]|<(?!\/iframe>))*)<\/iframe>/i',
			function ( $matches ) use ( $exclusions, &$replaced ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( $this->has_skip_marker( $attrs ) || $this->matches_exclusions( $attrs, $exclusions ) ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					return $tag;
				}

				$src = html_entity_decode( trim( $src_match[2] ), ENT_QUOTES, 'UTF-8' );
				if ( ! preg_match( '#^https?://player\.vimeo\.com/video/([0-9]{4,20})(?:[?&/]|$)#i', $src, $vm_match ) ) {
					return $tag;
				}

				$video_id = $vm_match[1];
				$title    = 'Vimeo video player';
				if ( preg_match( '/\btitle\s*=\s*(["\'])(.*?)\1/i', $attrs, $title_match ) && '' !== trim( $title_match[2] ) ) {
					$title = html_entity_decode( trim( $title_match[2] ), ENT_QUOTES, 'UTF-8' );
				}

				++$replaced;

				return '<div class="wpfl-yt-facade wpfl-vimeo-facade" data-wpfl-embed-src="' . esc_url( $src ) . '" data-wpfl-video-id="' . esc_attr( $video_id ) . '" data-wpfl-title="' . esc_attr( $title ) . '">'
					. '<div class="wpfl-vimeo-poster" aria-hidden="true"></div>'
					. '<button type="button" class="wpfl-yt-play" aria-label="' . esc_attr( 'Play: ' . $title ) . '"><span class="wpfl-yt-play-icon" aria-hidden="true"></span></button>'
					. '</div>';
			},
			$html
		);

		if ( ! is_string( $result ) ) {
			return $html;
		}

		if ( $replaced > 0 ) {
			$result = $this->inject_facade_styles( $result );
		}

		return $result;
	}

	/**
	 * Injects shared inline CSS for YouTube and Vimeo preview facades once per page.
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function inject_facade_styles( $html ) {
		if ( false !== strpos( $html, 'id="wpfl-yt-facade-css"' ) ) {
			return $html;
		}

		$style = '<style id="wpfl-yt-facade-css">.wpfl-yt-facade{position:relative;display:block;width:100%;aspect-ratio:16/9;background:#000;overflow:hidden;cursor:pointer}.wpfl-yt-facade .wpfl-yt-thumb,.wpfl-yt-facade .wpfl-vimeo-poster{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border:0}.wpfl-yt-facade .wpfl-vimeo-poster{background:radial-gradient(circle at center,#1e293b 0%,#0f172a 100%)}.wpfl-yt-facade .wpfl-yt-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:68px;height:48px;border:0;border-radius:12px;background:rgba(20,20,20,.82);cursor:pointer;display:flex;align-items:center;justify-content:center}.wpfl-yt-facade .wpfl-yt-play-icon{border-style:solid;border-width:11px 0 11px 20px;border-color:transparent transparent transparent #fff;margin-left:4px}</style>';
		if ( $this->html_contains_ci( $html, '</head>' ) ) {
			$injected = preg_replace( '/<\/head>/i', $style . '</head>', $html, 1 );
			if ( is_string( $injected ) ) {
				return $injected;
			}
		}

		return $style . $html;
	}

	/**
	 * Injects missing width and height attributes on local <img> elements (R14).
	 *
	 * Lookup order: -WxH filename pattern (zero I/O) -> static per-request cache ->
	 * attachment metadata / getimagesize() via Bootstrap::url_to_path().
	 * Capped at MAX_DIMENSION_LOOKUPS I/O lookups per page; never writes transients.
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_missing_image_dimensions( $html, $exclusions ) {
		$io_lookups = 0;

		$result = preg_replace_callback(
			'/<img\b([^>]*?)>/i',
			function ( $matches ) use ( $exclusions, &$io_lookups ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				$has_width  = 1 === preg_match( '/\bwidth\s*=\s*["\']?\d+/i', $attrs );
				$has_height = 1 === preg_match( '/\bheight\s*=\s*["\']?\d+/i', $attrs );
				if ( $has_width && $has_height ) {
					return $tag;
				}

				if ( $this->matches_exclusions( $attrs, $exclusions ) ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					return $tag;
				}

				$src = trim( $src_match[2] );
				if ( '' === $src || 0 === stripos( $src, 'data:' ) || 1 === preg_match( '/\.svg(?:$|\?)/i', $src ) ) {
					return $tag;
				}

				$dims = $this->resolve_local_image_dimensions( $src, $io_lookups );
				if ( ! is_array( $dims ) || $dims[0] <= 0 || $dims[1] <= 0 ) {
					return $tag;
				}

				$inject = '';
				if ( ! $has_width ) {
					$inject .= ' width="' . (int) $dims[0] . '"';
				}
				if ( ! $has_height ) {
					$inject .= ' height="' . (int) $dims[1] . '"';
				}

				$is_self_closing = '/' === substr( rtrim( $attrs ), -1 );
				$clean_attrs     = $is_self_closing ? rtrim( substr( rtrim( $attrs ), 0, -1 ) ) : rtrim( $attrs );

				return '<img ' . ltrim( $clean_attrs ) . $inject . ( $is_self_closing ? ' />' : '>' );
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Resolves intrinsic width/height for a local image URL without writing transients.
	 *
	 * @param string $src        Image URL.
	 * @param int    $io_lookups Counter incremented on filesystem/DB reads.
	 * @return array{0:int,1:int}|false
	 */
	private function resolve_local_image_dimensions( $src, &$io_lookups ) {
		// 1. WordPress -WxH thumbnail suffix (zero I/O).
		if ( preg_match( '/-(\d{2,5})x(\d{2,5})\.(?:jpe?g|png|gif|webp|avif)(?:$|\?)/i', $src, $size_match ) ) {
			$w = (int) $size_match[1];
			$h = (int) $size_match[2];
			if ( $w > 0 && $h > 0 ) {
				return array( $w, $h );
			}
		}

		// 2. Per-request static cache.
		if ( array_key_exists( $src, self::$dimension_cache ) ) {
			return self::$dimension_cache[ $src ];
		}

		if ( $io_lookups >= self::MAX_DIMENSION_LOOKUPS ) {
			return false;
		}

		// 3. Only inspect local images via Bootstrap::url_to_path().
		if ( ! class_exists( __NAMESPACE__ . '\\Bootstrap' ) || ! method_exists( __NAMESPACE__ . '\\Bootstrap', 'url_to_path' ) ) {
			return false;
		}

		$local_path = Bootstrap::url_to_path( $src );
		if ( ! is_string( $local_path ) || '' === $local_path ) {
			self::$dimension_cache[ $src ] = false;
			return false;
		}

		++$io_lookups;

		if ( ! is_file( $local_path ) || ! is_readable( $local_path ) ) {
			self::$dimension_cache[ $src ] = false;
			return false;
		}

		$info = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $local_path ) : @getimagesize( $local_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- fallback when wp_getimagesize() is unavailable outside WordPress.
		if ( is_array( $info ) && ! empty( $info[0] ) && ! empty( $info[1] ) ) {
			$dims                          = array( (int) $info[0], (int) $info[1] );
			self::$dimension_cache[ $src ] = $dims;
			return $dims;
		}

		self::$dimension_cache[ $src ] = false;
		return false;
	}

	/**
	 * Applies full-page image lazy-loading (native default or JS-swap legacy + srcset).
	 *
	 * @param string            $html       HTML document.
	 * @param array             $options    Plugin options.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_image_lazyload( $html, $options, $exclusions ) {
		$mode       = isset( $options['lazyload_mode'] ) && 'js' === (string) $options['lazyload_mode'] ? 'js' : 'native';
		$skip_first = isset( $options['lazyload_skip_first'] ) ? max( 0, min( 10, (int) $options['lazyload_skip_first'] ) ) : 2;
		$seen_count = 0;

		$placeholders = array();

		// Preserve <picture> blocks intact in JS mode so WebP <picture> sources stay valid.
		if ( 'js' === $mode && false !== stripos( $html, '<picture' ) ) {
			$masked = preg_replace_callback(
				'/<picture\b[^>]*>.*?<\/picture>/is',
				function ( $matches ) use ( &$placeholders ) {
					$key                  = '__WPFL_MEDIA_PIC_' . count( $placeholders ) . '__';
					$placeholders[ $key ] = $matches[0];
					return $key;
				},
				$html
			);
			if ( is_string( $masked ) ) {
				$html = $masked;
			}
		}

		$vpi_patterns = ( class_exists( __NAMESPACE__ . '\\Bootstrap' ) && method_exists( Bootstrap::get_instance(), 'get_singular_viewport_image_patterns' ) )
			? Bootstrap::get_instance()->get_singular_viewport_image_patterns()
			: array();

		$result = preg_replace_callback(
			'/<img\b([^>]*?)>/i',
			function ( $matches ) use ( $mode, $skip_first, $exclusions, $vpi_patterns, &$seen_count ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				// Never touch logos, LCP candidates, explicit opt-outs, data URIs, or already-processed images.
				if ( $this->has_skip_marker( $attrs )
					|| preg_match( '/\b(?:custom-logo|site-logo|header-logo|divi-logo|wpfl-lcp-candidate|wpfl-yt-thumb)\b/i', $attrs )
					|| preg_match( '/\b(?:data-wpfl-lcp|fetchpriority=["\']high["\']|loading=["\']eager["\'])/i', $attrs )
					|| false !== stripos( $attrs, 'data:image/' )
					|| false !== stripos( $attrs, 'data-src=' )
					|| $this->matches_exclusions( $attrs, $exclusions )
				) {
					return $tag;
				}

				// Protect per-page VPI matches.
				foreach ( $vpi_patterns as $vpi ) {
					if ( '' !== $vpi && false !== stripos( $tag, $vpi ) ) {
						return $tag;
					}
				}

				// Keep first N eligible above-the-fold images eager.
				++$seen_count;
				if ( $seen_count <= $skip_first ) {
					return $tag;
				}

				if ( 'native' === $mode ) {
					$new_attrs       = $attrs;
					$is_self_closing = '/' === substr( rtrim( $new_attrs ), -1 );
					if ( $is_self_closing ) {
						$new_attrs = rtrim( substr( rtrim( $new_attrs ), 0, -1 ) );
					}

					if ( false === stripos( $new_attrs, 'loading=' ) ) {
						$new_attrs .= ' loading="lazy"';
					}
					if ( false === stripos( $new_attrs, 'decoding=' ) ) {
						$new_attrs .= ' decoding="async"';
					}

					return '<img ' . trim( $new_attrs ) . ( $is_self_closing ? ' />' : '>' );
				}

				// Legacy JS mode: swap src -> data-src, srcset -> data-srcset, sizes -> data-sizes.
				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					return $tag;
				}

				$original_src = trim( $src_match[2] );
				if ( '' === $original_src ) {
					return $tag;
				}
				$placeholder = 'data:image/svg+xml,%3Csvg%20xmlns=\'http://www.w3.org/2000/svg\'%20viewBox=\'0%200%201%201\'%3E%3C/svg%3E';
				$new_attrs   = str_replace( $src_match[0], 'src="' . $placeholder . '" data-src="' . esc_url( $original_src ) . '"', $attrs );

				if ( preg_match( '/\bsrcset\s*=\s*(["\'])(.*?)\1/i', $new_attrs, $srcset_match ) ) {
					$new_attrs = str_replace( $srcset_match[0], 'data-srcset="' . esc_attr( $srcset_match[2] ) . '"', $new_attrs );
				}
				if ( preg_match( '/\bsizes\s*=\s*(["\'])(.*?)\1/i', $new_attrs, $sizes_match ) ) {
					$new_attrs = str_replace( $sizes_match[0], 'data-sizes="' . esc_attr( $sizes_match[2] ) . '"', $new_attrs );
				}

				if ( false === stripos( $new_attrs, 'loading=' ) ) {
					$new_attrs .= ' loading="lazy"';
				}
				if ( false === stripos( $new_attrs, 'decoding=' ) ) {
					$new_attrs .= ' decoding="async"';
				}
				$new_attrs = $this->append_css_class( $new_attrs, 'lazyload' );

				return '<img ' . trim( $new_attrs ) . '>';
			},
			$html
		);

		if ( ! is_string( $result ) ) {
			$result = $html;
		}

		if ( ! empty( $placeholders ) ) {
			$result = str_replace( array_keys( $placeholders ), array_values( $placeholders ), $result );
		}

		return $result;
	}

	/**
	 * Defers off-screen <iframe> embeds using data-wpfl-src + loading="lazy".
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_iframe_lazyload( $html, $exclusions ) {
		$result = preg_replace_callback(
			'/<iframe\b([^>]*?)>/i',
			function ( $matches ) use ( $exclusions ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( $this->has_skip_marker( $attrs )
					|| false !== stripos( $attrs, 'data-wpfl-src=' )
					|| $this->matches_exclusions( $attrs, $exclusions )
				) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attrs, $src_match ) ) {
					return $tag;
				}

				$src = trim( $src_match[2] );
				if ( '' === $src || 'about:blank' === strtolower( $src ) || 0 === stripos( $src, 'javascript:' ) ) {
					return $tag;
				}

				$new_attrs = str_replace(
					$src_match[0],
					'src="about:blank" data-wpfl-src="' . esc_url( $src ) . '"',
					$attrs
				);

				if ( false === stripos( $new_attrs, 'loading=' ) ) {
					$new_attrs .= ' loading="lazy"';
				}
				$new_attrs = $this->append_css_class( $new_attrs, 'wpfl-lazyload-iframe' );

				return '<iframe ' . trim( $new_attrs ) . '>';
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Applies preload="none" and viewport-triggered autoplay to <video> elements.
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_video_lazyload( $html, $exclusions ) {
		$result = preg_replace_callback(
			'/<video\b([^>]*?)>/i',
			function ( $matches ) use ( $exclusions ) {
				$tag   = $matches[0];
				$attrs = $matches[1];

				if ( $this->has_skip_marker( $attrs )
					|| false !== stripos( $attrs, 'wpfl-lazyload-video' )
					|| $this->matches_exclusions( $attrs, $exclusions )
				) {
					return $tag;
				}

				$new_attrs = $attrs;
				if ( false === stripos( $new_attrs, 'preload=' ) ) {
					$new_attrs .= ' preload="none"';
				}

				if ( preg_match( '/\bautoplay(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/i', $new_attrs, $ap_match ) ) {
					$new_attrs = str_replace( $ap_match[0], 'data-wpfl-autoplay="1"', $new_attrs );
					$new_attrs = $this->append_css_class( $new_attrs, 'wpfl-lazyload-video' );
				}

				return '<video ' . trim( $new_attrs ) . '>';
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	/**
	 * Moves off-screen inline style="background-image:url(...)" to data-wpfl-bg.
	 *
	 * Skips LCP hero backgrounds, logos, data: URIs, and user exclusions.
	 *
	 * @param string            $html       HTML document.
	 * @param array<int,string> $exclusions Exclusion tokens.
	 * @return string
	 */
	private function apply_background_lazyload( $html, $exclusions ) {
		$result = preg_replace_callback(
			'/<([a-z][a-z0-9:-]*)\b([^>]*background-image\s*:\s*url\([^)]+\)[^>]*)>/i',
			function ( $matches ) use ( $exclusions ) {
				$tag      = $matches[0];
				$tag_name = $matches[1];
				$attrs    = $matches[2];

				if ( $this->has_skip_marker( $attrs )
					|| false !== stripos( $attrs, 'data-wpfl-bg=' )
					|| preg_match( '/\b(?:data-wpfl-lcp|wpfl-lcp-candidate|custom-logo|site-logo|header-logo)\b/i', $attrs )
					|| $this->matches_exclusions( $attrs, $exclusions )
				) {
					return $tag;
				}

				if ( ! preg_match( '/\bstyle\s*=\s*(["\'])(.*?)\1/is', $attrs, $style_match ) ) {
					return $tag;
				}

				$style_val = $style_match[2];
				if ( ! preg_match( '/background-image\s*:\s*url\(\s*(["\']?)(.*?)\1\s*\)\s*;?/i', $style_val, $bg_match ) ) {
					return $tag;
				}

				$bg_url = trim( $bg_match[2] );
				if ( '' === $bg_url || 0 === stripos( $bg_url, 'data:' ) ) {
					return $tag;
				}

				$cleaned_style = trim( str_replace( $bg_match[0], '', $style_val ) );
				if ( '' === $cleaned_style ) {
					$new_attrs = str_replace( $style_match[0], '', $attrs );
				} else {
					$new_attrs = str_replace( $style_match[0], 'style="' . esc_attr( $cleaned_style ) . '"', $attrs );
				}

				$new_attrs .= ' data-wpfl-bg="' . esc_url( $bg_url ) . '"';
				$new_attrs  = $this->append_css_class( $new_attrs, 'wpfl-lazy-bg' );

				return '<' . $tag_name . ' ' . trim( $new_attrs ) . '>';
			},
			$html
		);

		return is_string( $result ) ? $result : $html;
	}

	private function has_skip_marker( $attrs ) {
		return 1 === preg_match( '/\b(?:skip-lazy|no-lazy|data-no-lazy|data-no-optimize)\b/i', $attrs );
	}

	private function append_css_class( $attrs, $class_name ) {
		if ( preg_match( '/\bclass\s*=\s*(["\'])(.*?)\1/i', $attrs, $class_match ) ) {
			$existing = trim( $class_match[2] );
			if ( preg_match( '/\b' . preg_quote( $class_name, '/' ) . '\b/', $existing ) ) {
				return $attrs;
			}
			$merged = '' === $existing ? $class_name : $existing . ' ' . $class_name;
			return str_replace( $class_match[0], 'class="' . esc_attr( $merged ) . '"', $attrs );
		}

		return rtrim( $attrs ) . ' class="' . esc_attr( $class_name ) . '"';
	}

	private function get_exclusions( $options ) {
		$raw   = isset( $options['lazyload_exclusions'] ) && is_string( $options['lazyload_exclusions'] ) ? $options['lazyload_exclusions'] : '';
		$lines = '' !== trim( $raw ) ? preg_split( '/\r?\n/', trim( $raw ) ) : array();
		$clean = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$clean[] = $line;
			}
		}

		/**
		 * Filters the list of exclusion tokens skipped by Media_Optimizer.
		 *
		 * @param array<int,string> $clean Exclusion tokens.
		 */
		return (array) apply_filters( 'fastlayer_lazyload_exclusions', $clean );
	}

	private function matches_exclusions( $haystack, $exclusions ) {
		foreach ( $exclusions as $token ) {
			if ( '' !== $token && false !== stripos( $haystack, $token ) ) {
				return true;
			}
		}
		return false;
	}

	private function get_options() {
		$options = get_option( 'fastlayer_options', array() );
		return is_array( $options ) ? $options : array();
	}

	/**
	 * Fast case-insensitive substring check on full-page HTML.
	 *
	 * Avoids PHP 7.4's O(N) full-buffer copy+lowercase inside stripos() by
	 * trying case-sensitive strpos() first and falling back to PCRE2 JIT.
	 *
	 * @param string $html   Full HTML document.
	 * @param string $needle Lowercase ASCII token to look for.
	 * @return bool
	 */
	private function html_contains_ci( $html, $needle ) {
		if ( false !== strpos( $html, $needle ) ) {
			return true;
		}
		return 1 === preg_match( '/' . preg_quote( $needle, '/' ) . '/i', $html );
	}

	private function flag( $options, $key ) {
		return isset( $options[ $key ] ) && '1' === (string) $options[ $key ];
	}
}
