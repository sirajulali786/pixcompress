<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helpers for paths, bytes, mime types, and image safety checks.
 */
class PixCompress_Helpers {

	/**
	 * Public label for a license plan id.
	 *
	 * @param string $id Plan id.
	 * @return string
	 */
	public static function plan_label( $id ) {
		$id  = sanitize_key( (string) $id );
		$map = array(
			'starter'  => 'Lite',
			'infinite' => 'Unlimited',
			'growth'   => 'Plus',
			'lifetime' => 'Lifetime',
		);
		if ( isset( $map[ $id ] ) ) {
			return $map[ $id ];
		}
		return $id ? ucfirst( $id ) : '';
	}

	/**
	 * Name shown after a key is activated. Admin-made keys stored as
	 * lifetime still show Unlimited (Lite / Unlimited / Plus).
	 *
	 * @param string $id Plan id.
	 * @return string
	 */
	public static function attached_plan_label( $id ) {
		$id = sanitize_key( (string) $id );
		if ( 'lifetime' === $id ) {
			return self::plan_label( 'infinite' );
		}
		return self::plan_label( $id );
	}

	/**
	 * Billing cycle for the License card. Never prints the old Lifetime plan id.
	 *
	 * @param string $id Billing.
	 * @return string
	 */
	public static function billing_label( $id ) {
		$id  = sanitize_key( (string) $id );
		$map = array(
			'monthly'  => 'Monthly',
			'yearly'   => 'Yearly',
			'lifetime' => 'One-time',
		);
		return isset( $map[ $id ] ) ? $map[ $id ] : '';
	}

	/**
	 * Human-readable byte sizes.
	 *
	 * @param int $bytes Byte count.
	 * @return string
	 */
	public static function format_bytes( $bytes ) {
		$bytes = (int) $bytes;
		if ( $bytes < 0 ) {
			$bytes = 0;
		}
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$i     = 0;
		$value = (float) $bytes;
		while ( $value >= 1024 && $i < count( $units ) - 1 ) {
			$value /= 1024;
			$i++;
		}
		$precision = $i === 0 ? 0 : ( $value >= 10 ? 1 : 2 );
		return number_format_i18n( $value, $precision ) . ' ' . $units[ $i ];
	}

	/**
	 * Whether a mime type is a compressible raster image.
	 *
	 * @param string $mime Mime type.
	 * @return bool
	 */
	public static function is_supported_mime( $mime ) {
		$mime = strtolower( (string) $mime );
		return in_array(
			$mime,
			array( 'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif' ),
			true
		);
	}

	/**
	 * Upload basedir with trailing slash.
	 *
	 * @return string
	 */
	public static function uploads_dir() {
		$upload = wp_get_upload_dir();
		return trailingslashit( $upload['basedir'] );
	}

	/**
	 * True when a path lives inside the uploads directory.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function path_in_uploads( $path ) {
		$real = realpath( $path );
		$base = realpath( self::uploads_dir() );
		if ( ! $real || ! $base ) {
			return false;
		}
		$base = trailingslashit( str_replace( '\\', '/', $base ) );
		$real = str_replace( '\\', '/', $real );
		return strpos( $real, $base ) === 0;
	}

	/**
	 * True when a path *would* live in uploads, even if the file is missing.
	 *
	 * @param string $path Absolute or normalized path.
	 * @return bool
	 */
	public static function path_in_uploads_dir( $path ) {
		if ( false !== strpos( $path, '..' ) ) {
			return false;
		}
		$base = trailingslashit( str_replace( '\\', '/', wp_normalize_path( self::uploads_dir() ) ) );
		$path = str_replace( '\\', '/', wp_normalize_path( $path ) );
		return $base && strpos( $path, $base ) === 0;
	}

	/**
	 * True when a path lives inside wp-content (themes, plugins, uploads).
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function path_in_content( $path ) {
		if ( false !== strpos( $path, '..' ) ) {
			return false;
		}
		$base = trailingslashit( str_replace( '\\', '/', wp_normalize_path( WP_CONTENT_DIR ) ) );
		$path = str_replace( '\\', '/', wp_normalize_path( $path ) );
		if ( ! $base || 0 !== strpos( $path, $base ) ) {
			return false;
		}
		if ( false !== strpos( $path, '/pixcompress-backups/' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Safe to read/write for optimization (uploads only).
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function path_allowed( $path ) {
		return self::path_in_uploads( $path ) || self::path_in_uploads_dir( $path );
	}

	/**
	 * Same file with a .webp extension.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	public static function webp_path( $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'webp' === $ext ) {
			return $path;
		}
		return preg_replace( '/\.[^.]+$/', '.webp', $path );
	}

	/**
	 * Path relative to the uploads directory.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	public static function relative_upload_path( $path ) {
		$base = str_replace( '\\', '/', self::uploads_dir() );
		$path = str_replace( '\\', '/', wp_normalize_path( $path ) );
		return ltrim( str_replace( $base, '', $path ), '/' );
	}

	/**
	 * Public URL for an uploads file.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	public static function path_to_url( $path ) {
		$upload = wp_get_upload_dir();
		$rel    = self::relative_upload_path( $path );
		return trailingslashit( $upload['baseurl'] ) . str_replace( '\\', '/', $rel );
	}

	/**
	 * Absolute path for an attachment file.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function attachment_path( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		return is_string( $path ) ? $path : '';
	}

	/**
	 * All raster files belonging to an attachment (original, scaled, sizes).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<int, string>
	 */
	public static function attachment_files( $attachment_id ) {
		$files = array();
		$main  = get_attached_file( $attachment_id );
		if ( $main && file_exists( $main ) ) {
			$files[] = $main;
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( empty( $meta ) || ! is_array( $meta ) ) {
			return array_values( array_unique( $files ) );
		}

		$upload_dir = wp_get_upload_dir();
		$base       = trailingslashit( $upload_dir['basedir'] );
		$dir        = '';

		if ( ! empty( $meta['file'] ) ) {
			$dir = _wp_get_attachment_relative_path( $meta['file'] );
			$dir = $dir ? trailingslashit( $dir ) : '';
			$full = $base . $meta['file'];
			if ( file_exists( $full ) ) {
				$files[] = $full;
			}
		} elseif ( $main ) {
			$dir = trailingslashit( str_replace( $base, '', dirname( $main ) ) );
		}

		if ( ! empty( $meta['original_image'] ) && $dir !== '' ) {
			$orig = $base . $dir . $meta['original_image'];
			if ( file_exists( $orig ) ) {
				$files[] = $orig;
			}
		}

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( empty( $size['file'] ) ) {
					continue;
				}
				$thumb = $base . $dir . $size['file'];
				if ( file_exists( $thumb ) ) {
					$files[] = $thumb;
				}
			}
		}

		$files = array_map( 'wp_normalize_path', $files );
		return array_values( array_unique( $files ) );
	}

	/**
	 * Detect animated GIFs so we never flatten them.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	public static function is_animated_gif( $path ) {
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'gif' !== $ext ) {
			return false;
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$img = new Imagick( $path );
				$frames = $img->getNumberImages();
				$img->clear();
				$img->destroy();
				return $frames > 1;
			} catch ( Exception $e ) {
				// Fall through to binary scan.
			}
		}

		$contents = @file_get_contents( $path, false, null, 0, 1024 * 256 );
		if ( ! is_string( $contents ) ) {
			return false;
		}
		return ( substr_count( $contents, "\x00\x21\xF9\x04" ) > 1 );
	}

	/**
	 * Detect animated WebP (skip — flattening would break the site).
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	public static function is_animated_webp( $path ) {
		if ( ! is_readable( $path ) ) {
			return false;
		}
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$header = fread( $fh, 40 );
		fclose( $fh );
		return is_string( $header ) && false !== strpos( $header, 'ANIM' );
	}

	/**
	 * Raise memory for large images for the current request only.
	 */
	public static function boost_resources() {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		@ini_set( 'memory_limit', '512M' );
		@set_time_limit( 60 );
	}

	/**
	 * Engine label for the dashboard.
	 *
	 * @return string
	 */
	public static function engine_label() {
		if ( class_exists( 'Imagick' ) ) {
			return 'Imagick';
		}
		if ( function_exists( 'imagecreatefromjpeg' ) ) {
			return 'GD';
		}
		return 'Unavailable';
	}

	/**
	 * Whether any image library can run.
	 *
	 * @return bool
	 */
	public static function engine_available() {
		return class_exists( 'Imagick' ) || function_exists( 'gd_info' );
	}

	/**
	 * WebP encode support.
	 *
	 * @return bool
	 */
	public static function webp_supported() {
		if ( class_exists( 'Imagick' ) ) {
			try {
				$formats = array_map( 'strtoupper', Imagick::queryFormats( 'WEBP' ) );
				return in_array( 'WEBP', $formats, true );
			} catch ( Exception $e ) {
				// Continue to GD.
			}
		}
		return function_exists( 'imagewebp' );
	}

	/**
	 * Lossless JPEG rewrite via jpegtran when the binary exists.
	 * Never changes pixels — only Huffman tables, progressive scan, and metadata.
	 *
	 * @param string $source Source JPEG.
	 * @param string $dest   Temp destination.
	 * @return bool
	 */
	public static function jpegtran_optimize( $source, $dest ) {
		unset( $source, $dest );
		return false;
	}

	/**
	 * Optional binaries are not used. Compression runs through GD or Imagick.
	 *
	 * @param string[] $names Binary names.
	 * @return string
	 */
	public static function find_binary( $names ) {
		unset( $names );
		return '';
	}

	/**
	 * Unique temp path beside the original file.
	 *
	 * @param string $path Original path.
	 * @return string
	 */
	public static function temp_path( $path ) {
		$dir  = dirname( $path );
		$name = wp_unique_filename( $dir, 'pixcompress-tmp-' . wp_generate_password( 8, false ) . '.tmp' );
		return trailingslashit( $dir ) . $name;
	}

	/**
	 * Apply EXIF orientation using GD so stripping metadata cannot rotate photos.
	 *
	 * @param resource|\GdImage $image GD image.
	 * @param string            $path  File path.
	 * @return resource|\GdImage
	 */
	public static function gd_apply_orientation( $image, $path ) {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return $image;
		}
		$exif = @exif_read_data( $path );
		if ( empty( $exif['Orientation'] ) ) {
			return $image;
		}
		switch ( (int) $exif['Orientation'] ) {
			case 2:
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 3:
				$image = imagerotate( $image, 180, 0 );
				break;
			case 4:
				imageflip( $image, IMG_FLIP_VERTICAL );
				break;
			case 5:
				$image = imagerotate( $image, -90, 0 );
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 6:
				$image = imagerotate( $image, -90, 0 );
				break;
			case 7:
				$image = imagerotate( $image, 90, 0 );
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 8:
				$image = imagerotate( $image, 90, 0 );
				break;
		}
		return $image;
	}
}
