<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quality-preserving image compressor. Never replaces a file that would
 * look worse, grow larger, or change dimensions unless the user asked.
 */
class PixCompress_Optimizer {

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
		add_filter( 'wp_handle_upload', array( $this, 'compress_before_sideload' ), 9, 2 );
		add_action( 'add_attachment', array( $this, 'attach_pending_backup' ) );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_upload' ), 30, 2 );
		add_filter( 'jpeg_quality', array( $this, 'jpeg_quality' ), 20 );
		add_filter( 'wp_editor_set_quality', array( $this, 'editor_quality' ), 20, 2 );
	}

	/**
	 * Paths converted during this request so we do not encode them twice.
	 *
	 * @var string[]
	 */
	private $preconverted = array();

	/**
	 * Pending backups keyed by original upload path.
	 *
	 * @var array<string, string>
	 */
	private $pending_backups = array();

	/**
	 * Original path => converted path for the current upload.
	 *
	 * @var array<string, string>
	 */
	private $pending_path_map = array();

	/**
	 * Original byte size for files compressed during upload.
	 *
	 * @var array<string,int>
	 */
	private $preconverted_sizes = array();

	/**
	 * Original files to delete only after WordPress metadata points at the new file.
	 *
	 * @var string[]
	 */
	private $pending_deletes = array();

	/**
	 * WordPress thumbnail JPEG quality follows PixCompress's preset.
	 *
	 * @param int $quality Quality.
	 * @return int
	 */
	public function jpeg_quality( $quality ) {
		$q = (int) PixCompress_Settings::instance()->get( 'jpeg_quality' );
		return $q > 0 ? $q : (int) $quality;
	}

	/**
	 * WordPress editor quality for WebP and JPEG.
	 *
	 * @param int    $quality Quality.
	 * @param string $mime    Mime type.
	 * @return int
	 */
	public function editor_quality( $quality, $mime = '' ) {
		$mime = strtolower( (string) $mime );
		if ( 'image/webp' === $mime ) {
			$q = (int) PixCompress_Settings::instance()->get( 'webp_quality' );
			return $q > 0 ? $q : (int) $quality;
		}
		return $this->jpeg_quality( $quality );
	}

	/**
	 * Compress and convert to WebP before WordPress stores the attachment.
	 *
	 * @param array  $upload  File, URL, type.
	 * @param string $context Upload context.
	 * @return array
	 */
	public function compress_before_sideload( $upload, $context = 'upload' ) {
		unset( $context );
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) ) {
			return $upload;
		}
		if ( ! PixCompress_License::instance()->can_auto_optimize() ) {
			return $upload;
		}
		if ( empty( $upload['file'] ) || empty( $upload['type'] ) ) {
			return $upload;
		}
		if ( ! PixCompress_Helpers::is_supported_mime( $upload['type'] ) ) {
			return $upload;
		}
		if ( ! PixCompress_Helpers::engine_available() ) {
			return $upload;
		}

		$path = wp_normalize_path( $upload['file'] );
		if ( ! file_exists( $path ) ) {
			return $upload;
		}

		$settings = PixCompress_Settings::instance()->all();
		if ( ! empty( $settings['skip_animated'] ) ) {
			if ( PixCompress_Helpers::is_animated_gif( $path ) || PixCompress_Helpers::is_animated_webp( $path ) ) {
				return $upload;
			}
		}

		PixCompress_Helpers::boost_resources();

		$pending = PixCompress_Backup::instance()->store_pending( $path );
		if ( ! is_wp_error( $pending ) && $pending ) {
			$this->pending_backups[ $path ] = $pending;
		}

		$result = $this->optimize_file( 0, $path, $settings );
		if ( is_wp_error( $result ) || empty( $result['path'] ) ) {
			return $upload;
		}

		$new_path = wp_normalize_path( $result['path'] );
		$this->preconverted[]                    = $new_path;
		$this->pending_path_map[ $path ]         = $new_path;
		$upload['file']                          = $new_path;
		$upload['type']                          = ! empty( $result['mime'] ) ? $result['mime'] : $upload['type'];
		if ( ! empty( $upload['url'] ) ) {
			$upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . basename( $new_path );
		}
		return $upload;
	}

	/**
	 * Attach a pending original backup after the media item exists.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public function attach_pending_backup( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || empty( $this->pending_backups ) ) {
			return;
		}
		$file = wp_normalize_path( (string) get_attached_file( $attachment_id ) );
		foreach ( $this->pending_backups as $original => $backup ) {
			$converted = isset( $this->pending_path_map[ $original ] ) ? wp_normalize_path( $this->pending_path_map[ $original ] ) : wp_normalize_path( $original );
			if ( $file === $converted || $file === wp_normalize_path( $original ) ) {
				PixCompress_Backup::instance()->attach_pending( $attachment_id, $original, $backup );
				if ( ! get_post_meta( $attachment_id, '_pixcompress_original_file', true ) ) {
					update_post_meta( $attachment_id, '_pixcompress_original_file', PixCompress_Helpers::relative_upload_path( $original ) );
					update_post_meta( $attachment_id, '_pixcompress_original_mime', get_post_mime_type( $attachment_id ) );
				}
			}
		}
	}

	/**
	 * Auto-optimize newly uploaded images.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function on_upload( $metadata, $attachment_id ) {
		if ( ! PixCompress_License::instance()->can_auto_optimize() ) {
			return $metadata;
		}
		if ( wp_attachment_is_image( $attachment_id ) ) {
			$this->optimize_attachment( $attachment_id );
		}
		return $metadata;
	}

	/**
	 * Optimize every file belonging to a media item.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $force         Re-optimize even if already done.
	 * @return array<string, mixed>|WP_Error
	 */
	public function optimize_attachment( $attachment_id, $force = false ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'pixcompress_not_image', __( 'This file is not an image.', 'pixcompress' ) );
		}

		if ( ! $force && get_post_meta( $attachment_id, '_pixcompress_optimized', true ) ) {
			$data = get_post_meta( $attachment_id, '_pixcompress_data', true );
			if ( is_array( $data ) && ! empty( $data['optimized'] ) ) {
				$data['id']    = $attachment_id;
				$data['title'] = get_the_title( $attachment_id );
				$data['thumb'] = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
				return $data;
			}
		}

		$allowed = PixCompress_License::instance()->can_optimize( $attachment_id, $force );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		if ( ! PixCompress_Helpers::engine_available() ) {
			return new WP_Error( 'pixcompress_no_engine', __( 'No image library is available. Enable GD or Imagick in PHP.', 'pixcompress' ) );
		}

		PixCompress_Helpers::boost_resources();

		$mime = get_post_mime_type( $attachment_id );
		if ( ! PixCompress_Helpers::is_supported_mime( $mime ) ) {
			return new WP_Error( 'pixcompress_unsupported', __( 'This image format cannot be optimized.', 'pixcompress' ) );
		}

		$files = PixCompress_Helpers::attachment_files( $attachment_id );
		if ( empty( $files ) ) {
			return new WP_Error( 'pixcompress_missing', __( 'Image files were not found on disk.', 'pixcompress' ) );
		}

		$settings = PixCompress_Settings::instance()->all();
		if ( empty( $settings['optimize_thumbnails'] ) ) {
			$main = get_attached_file( $attachment_id );
			$files = $main ? array( $main ) : $files;
		}

		if ( ! get_post_meta( $attachment_id, '_pixcompress_original_file', true ) ) {
			update_post_meta( $attachment_id, '_pixcompress_original_file', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
			update_post_meta( $attachment_id, '_pixcompress_original_mime', get_post_mime_type( $attachment_id ) );
			$meta_now = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta_now ) ) {
				update_post_meta( $attachment_id, '_pixcompress_original_metadata', $meta_now );
			}
		}

		$before_total  = 0;
		$after_total   = 0;
		$results       = array();
		$file_map      = array();
		$successes     = 0;
		$hard_error    = '';
		$was_optimized = (bool) get_post_meta( $attachment_id, '_pixcompress_optimized', true );

		foreach ( $files as $file ) {
			$file          = wp_normalize_path( $file );
			$before_total += @filesize( $file ) ?: 0;
			$result        = $this->optimize_file( $attachment_id, $file, $settings );
			if ( is_wp_error( $result ) ) {
				$code      = $result->get_error_code();
				$results[] = array(
					'file'   => basename( $file ),
					'status' => 'skipped',
					'reason' => $result->get_error_message(),
				);
				$after_total += @filesize( $file ) ?: 0;
				if ( ! in_array( $code, array( 'pixcompress_tiny', 'pixcompress_animated' ), true ) ) {
					$hard_error = $result->get_error_message();
				}
				continue;
			}
			$successes++;
			$results[]    = $result;
			$after_total += isset( $result['after'] ) ? (int) $result['after'] : ( @filesize( $file ) ?: 0 );
			if ( ! empty( $result['path'] ) && wp_normalize_path( $result['path'] ) !== $file ) {
				$file_map[ $file ] = wp_normalize_path( $result['path'] );
			}
		}

		if ( $successes < 1 && $hard_error ) {
			update_post_meta( $attachment_id, '_pixcompress_error', $hard_error );
			return new WP_Error( 'pixcompress_failed', $hard_error );
		}

		if ( $file_map ) {
			$this->remap_attachment( $attachment_id, $file_map );
			$this->flush_pending_deletes( $file_map );
		} else {
			$this->pending_deletes = array();
		}

		if ( $after_total <= 0 ) {
			$after_total = $before_total;
		}

		$saved = max( 0, $before_total - $after_total );
		$data  = array(
			'optimized' => true,
			'at'        => time(),
			'engine'    => PixCompress_Helpers::engine_label(),
			'preset'    => $settings['preset'],
			'before'    => $before_total,
			'after'     => $after_total,
			'saved'     => $saved,
			'percent'   => $before_total > 0 ? round( ( $saved / $before_total ) * 100, 1 ) : 0,
			'files'     => $results,
		);

		update_post_meta( $attachment_id, '_pixcompress_data', $data );
		update_post_meta( $attachment_id, '_pixcompress_optimized', 1 );
		update_post_meta( $attachment_id, '_pixcompress_saved', $saved );
		update_post_meta( $attachment_id, '_pixcompress_before', $before_total );
		update_post_meta( $attachment_id, '_pixcompress_after', $after_total );
		delete_post_meta( $attachment_id, '_pixcompress_error' );
		if ( ! $was_optimized ) {
			PixCompress_Stats::instance()->on_optimized( $before_total, $after_total );
			PixCompress_License::instance()->record_optimize();
		}

		$data['id']    = $attachment_id;
		$data['title'] = get_the_title( $attachment_id );
		$data['thumb'] = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		return $data;
	}

	/**
	 * Compress a single file in place if savings meet the threshold.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param string               $path          Absolute path.
	 * @param array<string, mixed> $settings      Settings.
	 * @return array<string, mixed>|WP_Error
	 */
	public function optimize_file( $attachment_id, $path, $settings ) {
		$path = wp_normalize_path( $path );
		if ( ! file_exists( $path ) || ! is_writable( dirname( $path ) ) ) {
			return new WP_Error( 'pixcompress_unwritable', __( 'Image is not writable.', 'pixcompress' ) );
		}
		if ( ! PixCompress_Helpers::path_allowed( $path ) ) {
			return new WP_Error( 'pixcompress_path', __( 'Image is outside the allowed folders.', 'pixcompress' ) );
		}

		if ( in_array( $path, $this->preconverted, true ) ) {
			$size   = (int) filesize( $path );
			$before = isset( $this->preconverted_sizes[ $path ] ) ? (int) $this->preconverted_sizes[ $path ] : $size;
			return array(
				'file'    => basename( $path ),
				'path'    => $path,
				'mime'    => 'image/webp',
				'status'  => 'optimized',
				'before'  => $before,
				'after'   => $size,
				'saved'   => max( 0, $before - $size ),
				'percent' => $before > 0 ? round( ( max( 0, $before - $size ) / $before ) * 100, 1 ) : 0,
			);
		}

		$before = filesize( $path );
		if ( $before < 512 ) {
			return new WP_Error( 'pixcompress_tiny', __( 'File is already very small.', 'pixcompress' ) );
		}

		$limit_mb = (int) $settings['exclude_larger_than_mb'];
		if ( $limit_mb > 0 && $before > $limit_mb * 1024 * 1024 ) {
			return new WP_Error( 'pixcompress_too_large', __( 'File exceeds the size skip limit.', 'pixcompress' ) );
		}

		$info = @getimagesize( $path );
		if ( ! $info || empty( $info['mime'] ) ) {
			return new WP_Error( 'pixcompress_invalid', __( 'File is not a valid image.', 'pixcompress' ) );
		}
		$mime = strtolower( $info['mime'] );
		if ( ! PixCompress_Helpers::is_supported_mime( $mime ) ) {
			return new WP_Error( 'pixcompress_mime', __( 'Unsupported image type.', 'pixcompress' ) );
		}

		if ( ! empty( $settings['skip_animated'] ) ) {
			if ( 'image/gif' === $mime && PixCompress_Helpers::is_animated_gif( $path ) ) {
				return new WP_Error( 'pixcompress_animated', __( 'Animated GIF skipped to keep motion intact.', 'pixcompress' ) );
			}
			if ( 'image/webp' === $mime && PixCompress_Helpers::is_animated_webp( $path ) ) {
				return new WP_Error( 'pixcompress_animated', __( 'Animated WebP skipped to keep motion intact.', 'pixcompress' ) );
			}
		}

		if ( $attachment_id ) {
			$backup = PixCompress_Backup::instance()->store( $attachment_id, $path );
			if ( is_wp_error( $backup ) ) {
				return $backup;
			}
		}

		$in_uploads = PixCompress_Helpers::path_in_uploads( $path ) || PixCompress_Helpers::path_in_uploads_dir( $path );
		$as_webp    = ! empty( $settings['replace_with_webp'] ) && PixCompress_Helpers::webp_supported() && $in_uploads;
		$target  = max( 0, (int) $settings['target_max_kb'] ) * 1024;
		$quality = $as_webp ? (int) $settings['webp_quality'] : (int) $settings['jpeg_quality'];
		$min_q   = 70;

		$best_temp = '';
		$best_size = PHP_INT_MAX;
		$q         = max( $min_q, $quality );

		do {
			$temp = PixCompress_Helpers::temp_path( $path );
			$try  = $settings;
			$try['webp_quality'] = $q;
			$try['jpeg_quality'] = $q;
			$ok = false;

			if ( $as_webp ) {
				$ok = $this->compress_to_webp( $path, $temp, $mime, $try );
			} else {
				if ( class_exists( 'Imagick' ) ) {
					$ok = $this->compress_imagick( $path, $temp, $mime, $try );
				}
				if ( ! $ok && function_exists( 'gd_info' ) ) {
					$ok = $this->compress_gd( $path, $temp, $mime, $try );
				}
			}

			if ( $ok && file_exists( $temp ) ) {
				$size = (int) filesize( $temp );
				if ( $size > 0 && $size < $best_size ) {
					if ( $best_temp && $best_temp !== $temp && file_exists( $best_temp ) ) {
						@unlink( $best_temp );
					}
					$best_temp = $temp;
					$best_size = $size;
				} else {
					@unlink( $temp );
				}
				if ( $target <= 0 || $size <= $target ) {
					break;
				}
			} else {
				if ( file_exists( $temp ) ) {
					@unlink( $temp );
				}
				break;
			}

			$q -= 6;
		} while ( $as_webp && $q >= $min_q );

		$temp = $best_temp;
		if ( ! $temp || ! file_exists( $temp ) ) {
			return new WP_Error( 'pixcompress_failed', __( 'Could not compress this image.', 'pixcompress' ) );
		}

		$check = @getimagesize( $temp );
		if ( ! $check || empty( $check[0] ) || empty( $check[1] ) ) {
			@unlink( $temp );
			return new WP_Error( 'pixcompress_invalid_out', __( 'Compression produced an invalid image, so the original was kept.', 'pixcompress' ) );
		}

		$after    = filesize( $temp );
		$final    = $path;
		$out_mime = $mime;
		if ( $as_webp ) {
			$final    = PixCompress_Helpers::webp_path( $path );
			$out_mime = 'image/webp';
		}

		$min_pct       = (float) $settings['min_savings_percent'];
		$min_bytes     = (int) $settings['min_savings_bytes'];
		$saved         = $before - $after;
		$pct           = $before > 0 ? ( $saved / $before ) * 100 : 0;
		$format_change = ( $final !== $path );
		$keep          = ( $after > 0 && ( $after < $before || $format_change ) && ( $format_change || ( $saved >= $min_bytes && $pct >= $min_pct ) ) );

		if ( $keep ) {
			if ( $final !== $path && file_exists( $final ) && $final !== $temp ) {
				@unlink( $final );
			}
			if ( ! @rename( $temp, $final ) ) {
				@copy( $temp, $final );
				@unlink( $temp );
			}
			$sidecar = $path . '.webp';
			if ( $final !== $sidecar && file_exists( $sidecar ) ) {
				@unlink( $sidecar );
			}
			clearstatcache( true, $final );
			$after = filesize( $final );
			if ( $final !== $path && $attachment_id ) {
				$this->pending_deletes[] = $path;
			} elseif ( $final !== $path && file_exists( $path ) ) {
				@unlink( $path );
			}
		} else {
			@unlink( $temp );
			$final    = $path;
			$after    = $before;
			$saved    = 0;
			$pct      = 0;
			$out_mime = $mime;
		}

		if ( ! $as_webp && ! empty( $settings['convert_webp'] ) && PixCompress_Helpers::webp_supported() && 'image/webp' !== $mime ) {
			$this->write_webp( $final, $out_mime, $settings );
		}

		if ( 0 === (int) $attachment_id && $keep ) {
			$norm = wp_normalize_path( $final );
			$this->preconverted[] = $norm;
			$this->preconverted_sizes[ $norm ] = $before;
		}

		return array(
			'file'    => basename( $final ),
			'path'    => $final,
			'mime'    => $out_mime,
			'status'  => $keep ? 'optimized' : 'already_optimal',
			'before'  => $before,
			'after'   => $after,
			'saved'   => max( 0, $saved ),
			'percent' => round( $pct, 1 ),
		);
	}

	/**
	 * Encode an image as WebP with resize and metadata stripping.
	 *
	 * @param string               $source   Source path.
	 * @param string               $dest     Temp destination.
	 * @param string              $mime     Source mime.
	 * @param array<string, mixed> $settings Settings.
	 * @return bool
	 */
	private function compress_to_webp( $source, $dest, $mime, $settings ) {
		$quality = (int) $settings['webp_quality'];
		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new Imagick();
				$image->readImage( $source );
				if ( $image->getNumberImages() > 1 && ! empty( $settings['skip_animated'] ) ) {
					$image->clear();
					$image->destroy();
					return false;
				}
				$orientation = $image->getImageOrientation();
				if ( Imagick::ORIENTATION_BOTTOMRIGHT === $orientation ) {
					$image->rotateImage( new ImagickPixel( 'none' ), 180 );
				} elseif ( Imagick::ORIENTATION_RIGHTTOP === $orientation ) {
					$image->rotateImage( new ImagickPixel( 'none' ), 90 );
				} elseif ( Imagick::ORIENTATION_LEFTBOTTOM === $orientation ) {
					$image->rotateImage( new ImagickPixel( 'none' ), -90 );
				}
				$image->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
				$max_width = (int) $settings['max_width'];
				if ( $max_width > 0 && $image->getImageWidth() > $max_width ) {
					$image->resizeImage( $max_width, 0, Imagick::FILTER_LANCZOS, 1 );
				}
				if ( empty( $settings['keep_exif'] ) ) {
					$image->stripImage();
				}
				$image->setImageFormat( 'webp' );
				$image->setImageCompressionQuality( $quality );
				$image->setOption( 'webp:method', '6' );
				$image->setOption( 'webp:auto-filter', 'true' );
				$written = $image->writeImage( $dest );
				$image->clear();
				$image->destroy();
				if ( $written ) {
					return true;
				}
			} catch ( Exception $e ) {
				if ( file_exists( $dest ) ) {
					@unlink( $dest );
				}
			}
		}

		if ( ! function_exists( 'imagewebp' ) ) {
			return false;
		}
		$gd = $this->gd_load( $source, $mime );
		if ( ! $gd ) {
			return false;
		}
		if ( 'image/jpeg' === $mime || 'image/jpg' === $mime ) {
			$gd = PixCompress_Helpers::gd_apply_orientation( $gd, $source );
		}
		$max_width = (int) $settings['max_width'];
		$width     = imagesx( $gd );
		$height    = imagesy( $gd );
		if ( $max_width > 0 && $width > $max_width ) {
			$new_h   = (int) round( $height * ( $max_width / $width ) );
			$resized = imagecreatetruecolor( $max_width, $new_h );
			imagealphablending( $resized, false );
			imagesavealpha( $resized, true );
			$transparent = imagecolorallocatealpha( $resized, 0, 0, 0, 127 );
			imagefilledrectangle( $resized, 0, 0, $max_width, $new_h, $transparent );
			imagecopyresampled( $resized, $gd, 0, 0, 0, 0, $max_width, $new_h, $width, $height );
			imagedestroy( $gd );
			$gd = $resized;
		}
		imagealphablending( $gd, false );
		imagesavealpha( $gd, true );
		$ok = imagewebp( $gd, $dest, $quality );
		imagedestroy( $gd );
		return (bool) $ok;
	}

	/**
	 * Point WordPress metadata at converted WebP files.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string,string> $map           Old path => new path.
	 */
	private function path_key( $path ) {
		return strtolower( str_replace( '\\', '/', wp_normalize_path( (string) $path ) ) );
	}

	private function mapped_path( $path, $map ) {
		$path = wp_normalize_path( (string) $path );
		if ( isset( $map[ $path ] ) ) {
			return $map[ $path ];
		}
		$want = $this->path_key( $path );
		foreach ( $map as $old => $new ) {
			if ( $this->path_key( $old ) === $want ) {
				return $new;
			}
		}
		return '';
	}

	private function flush_pending_deletes( $map ) {
		$keep = array();
		foreach ( $this->pending_deletes as $old ) {
			$new = $this->mapped_path( $old, $map );
			if ( $new && file_exists( $new ) && $this->path_key( $old ) !== $this->path_key( $new ) && file_exists( $old ) ) {
				@unlink( $old );
			} elseif ( file_exists( $old ) ) {
				$keep[] = $old;
			}
		}
		$this->pending_deletes = $keep;
	}

	private function remap_attachment( $attachment_id, $map ) {
		$main = wp_normalize_path( (string) get_attached_file( $attachment_id ) );
		$new_main = $this->mapped_path( $main, $map );
		if ( $new_main && file_exists( $new_main ) ) {
			update_attached_file( $attachment_id, $new_main );
			$mime = 'image/webp';
			$info = @getimagesize( $new_main );
			if ( $info && ! empty( $info['mime'] ) ) {
				$mime = $info['mime'];
			}
			wp_update_post(
				array(
					'ID'             => $attachment_id,
					'post_mime_type' => $mime,
				)
			);
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$new_main = wp_normalize_path( (string) get_attached_file( $attachment_id ) );
		$info     = @getimagesize( $new_main );
		if ( $info ) {
			$meta['width']  = (int) $info[0];
			$meta['height'] = (int) $info[1];
		}
		if ( $new_main ) {
			$meta['file'] = PixCompress_Helpers::relative_upload_path( $new_main );
		}

		$upload = wp_get_upload_dir();
		$base   = trailingslashit( wp_normalize_path( $upload['basedir'] ) );
		$dir    = '';
		if ( ! empty( $meta['file'] ) ) {
			$dir = _wp_get_attachment_relative_path( $meta['file'] );
			$dir = $dir ? trailingslashit( $dir ) : '';
		}

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $data ) {
				if ( empty( $data['file'] ) ) {
					continue;
				}
				$old = wp_normalize_path( $base . $dir . $data['file'] );
				$new = $this->mapped_path( $old, $map );
				if ( $new && file_exists( $new ) ) {
					$meta['sizes'][ $size ]['file']      = basename( $new );
					$meta['sizes'][ $size ]['mime-type'] = 'image/webp';
					$sz = @getimagesize( $new );
					if ( $sz ) {
						$meta['sizes'][ $size ]['width']  = (int) $sz[0];
						$meta['sizes'][ $size ]['height'] = (int) $sz[1];
						if ( ! empty( $sz['mime'] ) ) {
							$meta['sizes'][ $size ]['mime-type'] = $sz['mime'];
						}
					}
				}
			}
		}

		if ( ! empty( $meta['original_image'] ) ) {
			$orig = wp_normalize_path( $base . $dir . $meta['original_image'] );
			$new  = $this->mapped_path( $orig, $map );
			if ( $new && file_exists( $new ) ) {
				$meta['original_image'] = basename( $new );
			}
		}

		wp_update_attachment_metadata( $attachment_id, $meta );

		$urls = get_post_meta( $attachment_id, '_pixcompress_url_map', true );
		if ( ! is_array( $urls ) ) {
			$urls = array();
		}
		foreach ( $map as $old => $new ) {
			$urls[ PixCompress_Helpers::path_to_url( $old ) ] = PixCompress_Helpers::path_to_url( $new );
		}
		update_post_meta( $attachment_id, '_pixcompress_url_map', $urls );
		PixCompress_Webp::ensure_uploads_rewrite();
	}


	private function compress_imagick( $source, $dest, $mime, $settings ) {
		try {
			$image = new Imagick();
			$image->readImage( $source );

			if ( $image->getNumberImages() > 1 && ! empty( $settings['skip_animated'] ) ) {
				$image->clear();
				$image->destroy();
				return false;
			}

			$orientation = $image->getImageOrientation();
			switch ( $orientation ) {
				case Imagick::ORIENTATION_BOTTOMRIGHT:
					$image->rotateImage( new ImagickPixel( 'none' ), 180 );
					break;
				case Imagick::ORIENTATION_RIGHTTOP:
					$image->rotateImage( new ImagickPixel( 'none' ), 90 );
					break;
				case Imagick::ORIENTATION_LEFTBOTTOM:
					$image->rotateImage( new ImagickPixel( 'none' ), -90 );
					break;
			}
			$image->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );

			$max_width = (int) $settings['max_width'];
			if ( $max_width > 0 && $image->getImageWidth() > $max_width ) {
				$image->resizeImage( $max_width, 0, Imagick::FILTER_LANCZOS, 1 );
			}

			$icc = null;
			try {
				$profiles = $image->getImageProfiles( 'icc', true );
				if ( ! empty( $profiles['icc'] ) ) {
					$icc = $profiles['icc'];
				}
			} catch ( Exception $e ) {
				$icc = null;
			}

			if ( empty( $settings['keep_exif'] ) ) {
				$image->stripImage();
				if ( $icc ) {
					$image->profileImage( 'icc', $icc );
				}
			}

			if ( 'image/jpeg' === $mime || 'image/jpg' === $mime ) {
				$image->setImageFormat( 'jpeg' );
				$image->setImageCompression( Imagick::COMPRESSION_JPEG );
				$image->setImageCompressionQuality( (int) $settings['jpeg_quality'] );
				$image->setInterlaceScheme( Imagick::INTERLACE_PLANE );
				$image->setSamplingFactors( array( '2x2', '1x1', '1x1' ) );
			} elseif ( 'image/png' === $mime ) {
				$image->setImageFormat( 'png' );
				$image->setImageCompression( Imagick::COMPRESSION_ZIP );
				$image->setImageCompressionQuality( (int) $settings['png_level'] * 10 );
				$image->setOption( 'png:compression-level', (string) (int) $settings['png_level'] );
				$image->setOption( 'png:exclude-chunk', 'all' );
			} elseif ( 'image/webp' === $mime ) {
				$image->setImageFormat( 'webp' );
				$image->setImageCompressionQuality( (int) $settings['webp_quality'] );
				$image->setOption( 'webp:method', '6' );
			} elseif ( 'image/gif' === $mime ) {
				$image->setImageFormat( 'gif' );
			}

			$written = $image->writeImage( $dest );
			$image->clear();
			$image->destroy();
			return (bool) $written;
		} catch ( Exception $e ) {
			if ( file_exists( $dest ) ) {
				@unlink( $dest );
			}
			return false;
		}
	}

	/**
	 * GD fallback compressor.
	 *
	 * @param string               $source   Source path.
	 * @param string               $dest     Temp destination.
	 * @param string               $mime     Mime type.
	 * @param array<string, mixed> $settings Settings.
	 * @return bool
	 */
	private function compress_gd( $source, $dest, $mime, $settings ) {
		$image = $this->gd_load( $source, $mime );
		if ( ! $image ) {
			return false;
		}

		if ( 'image/jpeg' === $mime || 'image/jpg' === $mime ) {
			$image = PixCompress_Helpers::gd_apply_orientation( $image, $source );
		}

		$max_width = (int) $settings['max_width'];
		$width     = imagesx( $image );
		$height    = imagesy( $image );
		if ( $max_width > 0 && $width > $max_width ) {
			$new_h = (int) round( $height * ( $max_width / $width ) );
			$resized = imagecreatetruecolor( $max_width, $new_h );
			if ( 'image/png' === $mime || 'image/webp' === $mime || 'image/gif' === $mime ) {
				imagealphablending( $resized, false );
				imagesavealpha( $resized, true );
				$transparent = imagecolorallocatealpha( $resized, 0, 0, 0, 127 );
				imagefilledrectangle( $resized, 0, 0, $max_width, $new_h, $transparent );
			}
			imagecopyresampled( $resized, $image, 0, 0, 0, 0, $max_width, $new_h, $width, $height );
			imagedestroy( $image );
			$image = $resized;
		}

		$ok = false;
		if ( 'image/jpeg' === $mime || 'image/jpg' === $mime ) {
			imageinterlace( $image, true );
			$ok = imagejpeg( $image, $dest, (int) $settings['jpeg_quality'] );
		} elseif ( 'image/png' === $mime ) {
			imagealphablending( $image, false );
			imagesavealpha( $image, true );
			$ok = imagepng( $image, $dest, (int) $settings['png_level'] );
		} elseif ( 'image/webp' === $mime && function_exists( 'imagewebp' ) ) {
			imagealphablending( $image, false );
			imagesavealpha( $image, true );
			$ok = imagewebp( $image, $dest, (int) $settings['webp_quality'] );
		} elseif ( 'image/gif' === $mime ) {
			$ok = imagegif( $image, $dest );
		}

		imagedestroy( $image );
		return (bool) $ok;
	}

	/**
	 * Load a GD resource from disk.
	 *
	 * @param string $source Path.
	 * @param string $mime   Mime.
	 * @return resource|\GdImage|false
	 */
	private function gd_load( $source, $mime ) {
		switch ( $mime ) {
			case 'image/jpeg':
			case 'image/jpg':
				return @imagecreatefromjpeg( $source );
			case 'image/png':
				return @imagecreatefrompng( $source );
			case 'image/webp':
				return function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $source ) : false;
			case 'image/gif':
				return @imagecreatefromgif( $source );
		}
		return false;
	}

	/**
	 * Write a sibling .webp file. Original remains the canonical URL.
	 *
	 * @param string               $source   Optimized original path.
	 * @param string               $mime     Mime.
	 * @param array<string, mixed> $settings Settings.
	 * @return bool
	 */
	private function write_webp( $source, $mime, $settings ) {
		$dest = $source . '.webp';
		try {
			if ( class_exists( 'Imagick' ) ) {
				$image = new Imagick();
				$image->readImage( $source );
				$image->setImageFormat( 'webp' );
				$image->setImageCompressionQuality( (int) $settings['webp_quality'] );
				$image->setOption( 'webp:method', '6' );
				$ok = $image->writeImage( $dest );
				$image->clear();
				$image->destroy();
				if ( $ok && file_exists( $dest ) && filesize( $dest ) >= filesize( $source ) ) {
					@unlink( $dest );
					return false;
				}
				return (bool) $ok;
			}
		} catch ( Exception $e ) {
			// Fall through to GD.
		}

		if ( ! function_exists( 'imagewebp' ) ) {
			return false;
		}
		$gd = $this->gd_load( $source, $mime );
		if ( ! $gd ) {
			return false;
		}
		imagealphablending( $gd, false );
		imagesavealpha( $gd, true );
		$ok = imagewebp( $gd, $dest, (int) $settings['webp_quality'] );
		imagedestroy( $gd );
		if ( $ok && file_exists( $dest ) && filesize( $dest ) >= filesize( $source ) ) {
			@unlink( $dest );
			return false;
		}
		return (bool) $ok;
	}

	/**
	 * Restore originals and refresh stats.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return true|WP_Error
	 */
	public function restore_attachment( $attachment_id ) {
		$result = PixCompress_Backup::instance()->restore_attachment( $attachment_id );
		PixCompress_Stats::instance()->rebuild();
		return $result;
	}

	/**
	 * Fix attachments whose file was converted to WebP but WordPress still points at a missing .jpg/.png.
	 *
	 * @param int $limit How many to scan.
	 * @return array<string,int>
	 */
	public function repair_missing_images( $limit = 80 ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/jpg' ),
				'posts_per_page'         => absint( $limit ),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$fixed   = 0;
		$restored = 0;
		$skipped = 0;
		foreach ( $query->posts as $id ) {
			$id   = absint( $id );
			$file = (string) get_attached_file( $id );
			if ( $file && file_exists( $file ) ) {
				continue;
			}
			$webp = $file ? PixCompress_Helpers::webp_path( $file ) : '';
			if ( $webp && file_exists( $webp ) ) {
				$this->remap_attachment( $id, array( wp_normalize_path( $file ) => wp_normalize_path( $webp ) ) );
				$fixed++;
				continue;
			}
			$backup = PixCompress_Backup::instance()->restore_attachment( $id );
			if ( ! is_wp_error( $backup ) ) {
				$restored++;
				continue;
			}
			$skipped++;
		}
		if ( $fixed || $restored ) {
			PixCompress_Stats::instance()->rebuild();
		}
		return array(
			'fixed'    => $fixed,
			'restored' => $restored,
			'skipped'  => $skipped,
		);
	}
}
