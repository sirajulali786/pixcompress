<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Original-file backups so any image can be restored without breaking the site.
 */
class PixCompress_Backup {

	const META_KEY = '_pixcompress_backups';
	const FOLDER   = 'pixcompress-backups';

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

	/**
	 * Create backup directory with deny-all protection.
	 *
	 * @return string Absolute backup root.
	 */
	public function ensure_storage() {
		$root = $this->root();
		if ( ! wp_mkdir_p( $root ) ) {
			return $root;
		}

		$htaccess = $root . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents(
				$htaccess,
				"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"
			);
		}

		$index = $root . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		return $root;
	}

	/**
	 * Backup root path.
	 *
	 * @return string
	 */
	public function root() {
		return PixCompress_Helpers::uploads_dir() . self::FOLDER . '/';
	}

	/**
	 * Copy a file to backup storage once (never overwrite a true original).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $source        Absolute file path.
	 * @return string|WP_Error Backup path or error.
	 */
	public function store( $attachment_id, $source ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id < 1 ) {
			return '';
		}
		if ( ! PixCompress_Settings::instance()->get( 'backup_originals' ) ) {
			return '';
		}
		if ( ! file_exists( $source ) || ! PixCompress_Helpers::path_allowed( $source ) ) {
			return new WP_Error( 'pixcompress_backup_missing', __( 'Source image not found.', 'pixcompress' ) );
		}

		$map = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $map ) ) {
			$map = array();
		}

		$key = $this->relative_key( $source );
		if ( ! empty( $map[ $key ] ) && file_exists( $map[ $key ] ) ) {
			return $map[ $key ];
		}

		$this->ensure_storage();
		$dest_dir = $this->root() . gmdate( 'Y/m' ) . '/' . (int) $attachment_id . '/';
		if ( ! wp_mkdir_p( $dest_dir ) ) {
			return new WP_Error( 'pixcompress_backup_mkdir', __( 'Could not create backup folder.', 'pixcompress' ) );
		}

		$dest = $dest_dir . basename( $source );
		if ( ! @copy( $source, $dest ) ) {
			return new WP_Error( 'pixcompress_backup_copy', __( 'Could not copy original image.', 'pixcompress' ) );
		}

		$map[ $key ] = $dest;
		update_post_meta( $attachment_id, self::META_KEY, $map );
		return $dest;
	}

	/**
	 * Backup a custom folder file (theme/plugin) once.
	 *
	 * @param string $source Absolute path.
	 * @return string|WP_Error
	 */
	public function store_loose( $source ) {
		if ( ! PixCompress_Settings::instance()->get( 'backup_originals' ) ) {
			return '';
		}
		if ( ! file_exists( $source ) || ! PixCompress_Helpers::path_allowed( $source ) ) {
			return new WP_Error( 'pixcompress_backup_missing', __( 'Source image not found.', 'pixcompress' ) );
		}
		$this->ensure_storage();
		$dest_dir = $this->root() . 'custom/';
		if ( ! wp_mkdir_p( $dest_dir ) ) {
			return new WP_Error( 'pixcompress_backup_mkdir', __( 'Could not create backup folder.', 'pixcompress' ) );
		}
		$dest = $dest_dir . md5( wp_normalize_path( $source ) ) . '.' . pathinfo( $source, PATHINFO_EXTENSION );
		if ( file_exists( $dest ) ) {
			return $dest;
		}
		if ( ! @copy( $source, $dest ) ) {
			return new WP_Error( 'pixcompress_backup_copy', __( 'Could not copy original image.', 'pixcompress' ) );
		}
		return $dest;
	}

	/**
	 * Backup an original before the attachment ID exists.
	 *
	 * @param string $source Absolute path.
	 * @return string|WP_Error
	 */
	public function store_pending( $source ) {
		if ( ! PixCompress_Settings::instance()->get( 'backup_originals' ) ) {
			return '';
		}
		if ( ! file_exists( $source ) ) {
			return new WP_Error( 'pixcompress_backup_missing', __( 'Source image not found.', 'pixcompress' ) );
		}
		$this->ensure_storage();
		$dest_dir = $this->root() . 'pending/';
		if ( ! wp_mkdir_p( $dest_dir ) ) {
			return new WP_Error( 'pixcompress_backup_mkdir', __( 'Could not create backup folder.', 'pixcompress' ) );
		}
		$dest = $dest_dir . wp_unique_filename( $dest_dir, basename( $source ) );
		if ( ! @copy( $source, $dest ) ) {
			return new WP_Error( 'pixcompress_backup_copy', __( 'Could not copy original image.', 'pixcompress' ) );
		}
		return $dest;
	}

	/**
	 * Link a pending backup to a new attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $original_path Original uploads path.
	 * @param string $backup        Backup path.
	 */
	public function attach_pending( $attachment_id, $original_path, $backup ) {
		$map = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $map ) ) {
			$map = array();
		}
		$key         = $this->relative_key( $original_path );
		$map[ $key ] = $backup;
		update_post_meta( $attachment_id, self::META_KEY, $map );
	}

	/**
	 * Restore all backed-up files for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return true|WP_Error
	 */
	public function restore_attachment( $attachment_id ) {
		$map = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( empty( $map ) || ! is_array( $map ) ) {
			return new WP_Error( 'pixcompress_no_backup', __( 'No original backup was found for this image.', 'pixcompress' ) );
		}

		$upload = PixCompress_Helpers::uploads_dir();
		foreach ( $map as $relative => $backup ) {
			if ( ! file_exists( $backup ) ) {
				continue;
			}
			$target = $upload . ltrim( str_replace( '\\', '/', $relative ), '/' );
			$target_dir = dirname( $target );
			if ( ! wp_mkdir_p( $target_dir ) ) {
				return new WP_Error( 'pixcompress_restore_dir', __( 'Could not restore image folder.', 'pixcompress' ) );
			}
			if ( ! @copy( $backup, $target ) ) {
				return new WP_Error( 'pixcompress_restore_copy', __( 'Could not restore original image.', 'pixcompress' ) );
			}
			$webp = $target . '.webp';
			if ( file_exists( $webp ) ) {
				@unlink( $webp );
			}
			$webp_alt = preg_replace( '/\.(jpe?g|png|gif)$/i', '.webp', $target );
			if ( $webp_alt && $webp_alt !== $target && file_exists( $webp_alt ) ) {
				@unlink( $webp_alt );
			}
		}

		$original_file = get_post_meta( $attachment_id, '_pixcompress_original_file', true );
		$original_mime = get_post_meta( $attachment_id, '_pixcompress_original_mime', true );
		$original_meta = get_post_meta( $attachment_id, '_pixcompress_original_metadata', true );
		if ( $original_file ) {
			update_post_meta( $attachment_id, '_wp_attached_file', $original_file );
		}
		if ( $original_mime ) {
			wp_update_post(
				array(
					'ID'             => $attachment_id,
					'post_mime_type' => $original_mime,
				)
			);
		}
		if ( is_array( $original_meta ) ) {
			wp_update_attachment_metadata( $attachment_id, $original_meta );
		}

		delete_post_meta( $attachment_id, '_pixcompress_data' );
		delete_post_meta( $attachment_id, '_pixcompress_optimized' );
		delete_post_meta( $attachment_id, '_pixcompress_saved' );
		delete_post_meta( $attachment_id, '_pixcompress_url_map' );
		delete_post_meta( $attachment_id, '_pixcompress_original_file' );
		delete_post_meta( $attachment_id, '_pixcompress_original_mime' );
		delete_post_meta( $attachment_id, '_pixcompress_original_metadata' );
		return true;
	}

	/**
	 * Relative uploads key for a file.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private function relative_key( $path ) {
		$base = str_replace( '\\', '/', PixCompress_Helpers::uploads_dir() );
		$path = str_replace( '\\', '/', wp_normalize_path( $path ) );
		return ltrim( str_replace( $base, '', $path ), '/' );
	}

	/**
	 * Full-size original backup path for comparison previews.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public function original_path( $attachment_id ) {
		$map = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( ! is_array( $map ) || empty( $map ) ) {
			return '';
		}

		$original_file = (string) get_post_meta( $attachment_id, '_pixcompress_original_file', true );
		if ( $original_file && ! empty( $map[ $original_file ] ) && file_exists( $map[ $original_file ] ) ) {
			return $map[ $original_file ];
		}

		$best = '';
		$size = 0;
		foreach ( $map as $backup ) {
			if ( ! is_string( $backup ) || ! file_exists( $backup ) ) {
				continue;
			}
			$bytes = (int) filesize( $backup );
			if ( $bytes > $size ) {
				$best = $backup;
				$size = $bytes;
			}
		}
		return $best;
	}

	/**
	 * True when a backup lives inside the private backup folder.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public function path_in_storage( $path ) {
		$real = realpath( $path );
		$base = realpath( $this->root() );
		if ( ! $real || ! $base ) {
			return false;
		}
		$base = trailingslashit( str_replace( '\\', '/', $base ) );
		$real = str_replace( '\\', '/', $real );
		return strpos( $real, $base ) === 0;
	}
}
