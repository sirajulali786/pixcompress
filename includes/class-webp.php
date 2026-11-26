<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Make the public site serve WebP URLs whenever a WebP file exists.
 */
class PixCompress_Webp {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'wp_get_attachment_url', array( $this, 'maybe_webp_url' ), 20, 2 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'maybe_webp_src' ), 20, 1 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'maybe_webp_srcset' ), 20, 5 );
		add_filter( 'wp_get_attachment_image', array( $this, 'rewrite_html' ), 20 );
		add_filter( 'post_thumbnail_html', array( $this, 'rewrite_html' ), 20 );
		add_filter( 'the_content', array( $this, 'rewrite_html' ), 999 );
		add_filter( 'the_excerpt', array( $this, 'rewrite_html' ), 999 );
		add_filter( 'widget_text', array( $this, 'rewrite_html' ), 999 );
		add_filter( 'widget_block_content', array( $this, 'rewrite_html' ), 999 );
		add_filter( 'woocommerce_product_get_image', array( $this, 'rewrite_html' ), 20 );
		add_filter( 'wp_content_img_tag', array( $this, 'rewrite_html' ), 20 );
		add_action( 'init', array( $this, 'maybe_rewrite' ) );
	}

	/**
	 * Write compatibility rewrite rules if needed.
	 */
	public function maybe_rewrite() {
		if ( PixCompress_Settings::instance()->get( 'replace_with_webp' ) || PixCompress_Settings::instance()->get( 'convert_webp' ) ) {
			self::ensure_uploads_rewrite();
		}
	}

	/**
	 * Apache rules: prefer WebP when the file exists, including leftover .jpg URLs.
	 */
	public static function ensure_uploads_rewrite() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done   = true;
		$upload = wp_get_upload_dir();
		if ( empty( $upload['basedir'] ) || ! is_dir( $upload['basedir'] ) ) {
			return;
		}
		$file  = trailingslashit( $upload['basedir'] ) . '.htaccess';
		$start = '# BEGIN PixCompress';
		$end   = '# END PixCompress';
		$block = $start . "\n<IfModule mod_rewrite.c>\nRewriteEngine On\n";
		$block .= "RewriteCond %{HTTP_ACCEPT} image/webp\nRewriteCond %{REQUEST_FILENAME}.webp -f\nRewriteRule ^(.+)$ $1.webp [T=image/webp,L]\n";
		$block .= "RewriteCond %{REQUEST_FILENAME} !-f\nRewriteRule ^(.+)\\.(jpe?g|png|gif)$ $1.webp [T=image/webp,L]\n";
		$block .= "</IfModule>\n" . $end . "\n";

		$existing = file_exists( $file ) ? (string) file_get_contents( $file ) : '';
		if ( false !== strpos( $existing, $block ) ) {
			return;
		}
		if ( false !== strpos( $existing, $start ) ) {
			$existing = preg_replace( '/' . preg_quote( $start, '/' ) . '.*?' . preg_quote( $end, '/' ) . '\s*/s', '', $existing );
		}
		@file_put_contents( $file, trim( $existing . "\n" . $block ) . "\n" );
	}

	/**
	 * @param string $url Attachment URL.
	 * @param int    $id  Attachment ID.
	 * @return string
	 */
	public function maybe_webp_url( $url, $id ) {
		$map = get_post_meta( $id, '_pixcompress_url_map', true );
		if ( is_array( $map ) && isset( $map[ $url ] ) ) {
			return $map[ $url ];
		}
		return $this->prefer_webp( $url );
	}

	/**
	 * @param array|false $image Image src array.
	 * @return array|false
	 */
	public function maybe_webp_src( $image ) {
		if ( is_array( $image ) && ! empty( $image[0] ) ) {
			$image[0] = $this->prefer_webp( $image[0] );
		}
		return $image;
	}

	/**
	 * @param array  $sources   Sources.
	 * @param array  $size      Size.
	 * @param string $image_src Image src.
	 * @param array  $meta      Meta.
	 * @param int    $id        Attachment ID.
	 * @return array
	 */
	public function maybe_webp_srcset( $sources, $size, $image_src, $meta, $id ) {
		unset( $size, $image_src, $meta, $id );
		if ( ! is_array( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $width => $source ) {
			if ( empty( $source['url'] ) ) {
				continue;
			}
			$sources[ $width ]['url'] = $this->prefer_webp( $source['url'] );
		}
		return $sources;
	}

	/**
	 * Rewrite jpg/png URLs in HTML to WebP when the WebP file exists.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function rewrite_html( $html ) {
		if ( is_admin() || empty( $html ) || ! is_string( $html ) ) {
			return $html;
		}
		if ( ! $this->should_deliver() ) {
			return $html;
		}
		if ( false === stripos( $html, '.jpg' ) && false === stripos( $html, '.jpeg' ) && false === stripos( $html, '.png' ) && false === stripos( $html, '.gif' ) ) {
			return $html;
		}

		$html = preg_replace_callback(
			'/\b(?:src|srcset|data-src|data-srcset|data-full-url|data-large_image|data-lazy-src|data-bg|data-background|href)=([\'"])(.*?)\1/i',
			array( $this, 'replace_attr_urls' ),
			$html
		);

		$html = preg_replace_callback(
			'/url\((["\']?)([^)\'"]+\.(?:jpe?g|png|gif)(?:\?[^)\'"]*)?)\1\)/i',
			array( $this, 'replace_css_url' ),
			$html
		);

		return $html;
	}

	/**
	 * @param array $matches Regex matches.
	 * @return string
	 */
	public function replace_attr_urls( $matches ) {
		$converted = $this->rewrite_srcset( $matches[2] );
		return str_replace( $matches[2], $converted, $matches[0] );
	}

	/**
	 * @param array $matches Regex matches.
	 * @return string
	 */
	public function replace_css_url( $matches ) {
		$converted = $this->prefer_webp_any( $matches[2] );
		return str_replace( $matches[2], $converted, $matches[0] );
	}

	/**
	 * Rewrite each URL inside a srcset list.
	 *
	 * @param string $value Attribute value.
	 * @return string
	 */
	private function rewrite_srcset( $value ) {
		$parts = explode( ',', $value );
		foreach ( $parts as &$part ) {
			$part = preg_replace_callback(
				'#(?:https?:)?//[^\s,]+\.(?:jpe?g|png|gif)(?:\?[^\s,]*)?|/wp-content/uploads/[^\s,]+\.(?:jpe?g|png|gif)(?:\?[^\s,]*)?#i',
				function ( $m ) {
					return $this->prefer_webp_any( $m[0] );
				},
				$part
			);
		}
		return implode( ',', $parts );
	}

	/**
	 * Prefer WebP for absolute or root-relative URLs.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function prefer_webp_any( $url ) {
		$trimmed = trim( $url );
		if ( '' === $trimmed || 0 === strpos( $trimmed, 'data:' ) ) {
			return $url;
		}

		$abs = $trimmed;
		if ( 0 === strpos( $trimmed, '//' ) ) {
			$abs = ( is_ssl() ? 'https:' : 'http:' ) . $trimmed;
		} elseif ( isset( $trimmed[0] ) && '/' === $trimmed[0] ) {
			$abs = home_url( $trimmed );
		}

		$new = $this->prefer_webp( $abs );
		if ( $new === $abs ) {
			return $url;
		}
		if ( 0 === strpos( $trimmed, '/' ) && 0 !== strpos( $trimmed, '//' ) ) {
			return wp_make_link_relative( $new );
		}
		if ( 0 === strpos( $trimmed, '//' ) ) {
			return preg_replace( '#^https?:#i', '', $new );
		}
		return $new;
	}

	/**
	 * Use the WebP file when it exists, even if the jpg/png is still on disk.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function prefer_webp( $url ) {
		if ( preg_match( '/\.webp(\?|#|$)/i', $url ) ) {
			return $url;
		}
		if ( ! preg_match( '/\.(jpe?g|png|gif)(\?|#|$)/i', $url ) ) {
			return $url;
		}

		$path = $this->url_to_path( $url );
		if ( ! $path ) {
			return $url;
		}

		$replaced = preg_replace( '/\.(jpe?g|png|gif)$/i', '.webp', $path );
		if ( $replaced && $replaced !== $path && file_exists( $replaced ) ) {
			return preg_replace( '/\.(jpe?g|png|gif)(\?.*)?$/i', '.webp$2', $url );
		}

		$sidecar = $path . '.webp';
		if ( file_exists( $sidecar ) ) {
			if ( false !== strpos( $url, '?' ) ) {
				return preg_replace( '/\?(.*)$/', '.webp?$1', $url );
			}
			return $url . '.webp';
		}

		return $url;
	}

	/**
	 * Premium WebP delivery is on for supporting browsers.
	 *
	 * @return bool
	 */
	private function should_deliver() {
		$settings = PixCompress_Settings::instance();
		return (bool) $settings->get( 'serve_webp' ) || (bool) $settings->get( 'replace_with_webp' ) || (bool) $settings->get( 'convert_webp' );
	}

	/**
	 * Convert an uploads or wp-content URL to a filesystem path.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	private function url_to_path( $url ) {
		$upload  = wp_get_upload_dir();
		$baseurl = $upload['baseurl'];
		$basedir = wp_normalize_path( $upload['basedir'] );
		$url     = strtok( $url, '?' );
		$url     = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );

		$bases = array(
			$baseurl,
			set_url_scheme( $baseurl, 'https' ),
			set_url_scheme( $baseurl, 'http' ),
		);
		foreach ( $bases as $base ) {
			if ( $base && 0 === strpos( $url, $base ) ) {
				$path = $basedir . substr( $url, strlen( $base ) );
				$path = wp_normalize_path( $path );
				return PixCompress_Helpers::path_in_uploads_dir( $path ) ? $path : '';
			}
		}

		$url_noscheme  = preg_replace( '#^https?:#i', '', $url );
		$base_noscheme = preg_replace( '#^https?:#i', '', $baseurl );
		if ( $base_noscheme && 0 === strpos( $url_noscheme, $base_noscheme ) ) {
			$path = $basedir . substr( $url_noscheme, strlen( $base_noscheme ) );
			$path = wp_normalize_path( $path );
			return PixCompress_Helpers::path_in_uploads_dir( $path ) ? $path : '';
		}

		$needle = '/wp-content/';
		$pos    = stripos( $url, $needle );
		if ( false !== $pos ) {
			$rel  = ltrim( substr( $url, $pos + strlen( $needle ) ), '/' );
			$path = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . $rel );
			$base = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
			if ( $base && 0 === strpos( $path, $base ) && false === strpos( $path, '..' ) ) {
				return $path;
			}
		}

		return '';
	}
}
