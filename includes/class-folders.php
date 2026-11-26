<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optimize extra image files that live inside the uploads directory.
 */
class PixCompress_Folders {

	const OPTION          = 'pixcompress_custom_files';
	const SELECTED_OPTION = 'pixcompress_selected_folders';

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
	 * Folders a site owner can pick, with live image counts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function candidates() {
		$items  = array();
		$upload = wp_normalize_path( PixCompress_Helpers::uploads_dir() );
		if ( $upload && is_dir( $upload ) ) {
			$items[] = array(
				'id'       => 'uploads',
				'label'    => __( 'Media uploads folder', 'pixcompress' ),
				'path'     => $upload,
				'count'    => $this->count_images( $upload ),
				'selected' => $this->is_selected( $upload ),
			);
		}

		$extra = get_option( self::SELECTED_OPTION, array() );
		if ( is_array( $extra ) ) {
			$known = wp_list_pluck( $items, 'path' );
			foreach ( $extra as $path ) {
				$path = wp_normalize_path( (string) $path );
				if ( ! $path || in_array( $path, $known, true ) ) {
					continue;
				}
				if ( ! PixCompress_Helpers::path_allowed( $path ) || ! is_dir( $path ) ) {
					continue;
				}
				$items[] = array(
					'id'       => 'custom-' . md5( $path ),
					'label'    => $this->rel_label( $path ),
					'path'     => $path,
					'count'    => $this->count_images( $path ),
					'selected' => true,
				);
			}
		}

		return $items;
	}

	/**
	 * Persist selected folder paths.
	 *
	 * @param string[] $paths Absolute directories.
	 * @return string[]
	 */
	public function save_selected( $paths ) {
		$clean = array();
		foreach ( (array) $paths as $path ) {
			$path = wp_normalize_path( (string) $path );
			if ( ! $path || ! is_dir( $path ) || ! PixCompress_Helpers::path_allowed( $path ) ) {
				continue;
			}
			$clean[] = $path;
		}
		$clean = array_values( array_unique( $clean ) );
		update_option( self::SELECTED_OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Image paths inside selected folders that still need work.
	 *
	 * @param int $limit Max files.
	 * @return string[]
	 */
	public function pending_paths( $limit = 200 ) {
		$folders = get_option( self::SELECTED_OPTION, array() );
		if ( ! is_array( $folders ) || empty( $folders ) ) {
			return array();
		}
		$done  = $this->manifest();
		$found = array();
		foreach ( $folders as $folder ) {
			foreach ( $this->scan( $folder ) as $file ) {
				$key = $this->key( $file );
				if ( ! empty( $done[ $key ]['optimized'] ) ) {
					continue;
				}
				$found[] = $file;
				if ( count( $found ) >= $limit ) {
					return $found;
				}
			}
		}
		return $found;
	}

	/**
	 * Optimize one custom file inside uploads.
	 *
	 * @param string $path Absolute path.
	 * @return array<string, mixed>|WP_Error
	 */
	public function optimize_path( $path ) {
		$path = wp_normalize_path( $path );
		if ( ! $path || ! file_exists( $path ) || ! PixCompress_Helpers::path_allowed( $path ) ) {
			return new WP_Error( 'pixcompress_folder_path', __( 'That folder file is not allowed.', 'pixcompress' ) );
		}
		$key      = $this->key( $path );
		$manifest = $this->manifest();
		$already  = ! empty( $manifest[ $key ]['optimized'] );
		if ( ! $already ) {
			$allowed = PixCompress_License::instance()->can_optimize( 0, false );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		$settings = PixCompress_Settings::instance()->all();
		$backup   = PixCompress_Backup::instance()->store_loose( $path );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		$result = PixCompress_Optimizer::instance()->optimize_file( 0, $path, $settings );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$manifest[ $key ] = array(
			'optimized' => 1,
			'at'        => time(),
			'path'      => isset( $result['path'] ) ? $result['path'] : $path,
			'before'    => isset( $result['before'] ) ? (int) $result['before'] : 0,
			'after'     => isset( $result['after'] ) ? (int) $result['after'] : 0,
			'saved'     => isset( $result['saved'] ) ? (int) $result['saved'] : 0,
			'percent'   => isset( $result['percent'] ) ? $result['percent'] : 0,
			'backup'    => is_string( $backup ) ? $backup : '',
		);
		update_option( self::OPTION, $manifest, false );
		if ( ! $already ) {
			PixCompress_License::instance()->record_optimize();
		}

		$result['title'] = basename( $path );
		return $result;
	}

	/**
	 * @param string $dir Directory.
	 * @return int
	 */
	public function count_images( $dir ) {
		return count( $this->scan( $dir ) );
	}

	/**
	 * Recursively list raster images, skipping vendor/cache/backup trees.
	 *
	 * @param string $dir Directory.
	 * @return string[]
	 */
	private function scan( $dir ) {
		$dir = wp_normalize_path( $dir );
		if ( ! $dir || ! is_dir( $dir ) || ! PixCompress_Helpers::path_allowed( $dir ) ) {
			return array();
		}

		$skip = array( 'node_modules', 'vendor', '.git', 'pixcompress-backups', 'cache', 'caches', 'tmp' );
		$exts = array( 'jpg' => 1, 'jpeg' => 1, 'png' => 1, 'gif' => 1, 'webp' => 1 );
		$out  = array();

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
			);
		} catch ( Exception $e ) {
			return array();
		}

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$path = wp_normalize_path( $file->getPathname() );
			$parts = explode( '/', $path );
			$hit   = false;
			foreach ( $parts as $part ) {
				if ( in_array( strtolower( $part ), $skip, true ) ) {
					$hit = true;
					break;
				}
			}
			if ( $hit ) {
				continue;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! isset( $exts[ $ext ] ) ) {
				continue;
			}
			if ( ! PixCompress_Helpers::path_allowed( $path ) ) {
				continue;
			}
			$out[] = $path;
			if ( count( $out ) >= 2500 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function manifest() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * @param string $path Absolute path.
	 * @return string
	 */
	private function key( $path ) {
		return md5( wp_normalize_path( $path ) );
	}

	/**
	 * @param string $path Absolute directory.
	 * @return bool
	 */
	private function is_selected( $path ) {
		$selected = get_option( self::SELECTED_OPTION, array() );
		if ( ! is_array( $selected ) ) {
			return false;
		}
		$path = wp_normalize_path( $path );
		foreach ( $selected as $item ) {
			if ( wp_normalize_path( (string) $item ) === $path ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $path Absolute path.
	 * @return string
	 */
	private function rel_label( $path ) {
		$base = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$path = wp_normalize_path( $path );
		if ( 0 === strpos( $path, $base ) ) {
			return 'wp-content/' . ltrim( substr( $path, strlen( $base ) ), '/' );
		}
		return basename( $path );
	}
}
