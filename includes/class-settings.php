<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings with quality-first defaults.
 */
class PixCompress_Settings {

	const OPTION = 'pixcompress_settings';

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
	 * Default configuration — visually lossless, backups on, no layout-risk features.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'preset'                      => 'visually_lossless',
			'jpeg_quality'                => 88,
			'webp_quality'                => 82,
			'png_level'                   => 9,
			'auto_optimize'               => true,
			'optimize_thumbnails'         => true,
			'replace_with_webp'           => false,
			'convert_webp'                => true,
			'serve_webp'                  => true,
			'backup_originals'            => true,
			'keep_exif'                   => false,
			'skip_animated'               => true,
			'min_savings_percent'         => 1,
			'min_savings_bytes'           => 512,
			'max_width'                   => 0,
			'target_max_kb'               => 0,
			'exclude_larger_than_mb'      => 0,
			'remove_backups_on_uninstall' => false,
		);
	}

	/**
	 * Quality presets mapped to numeric values.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function presets() {
		return array(
			'visually_lossless' => array(
				'jpeg_quality' => 88,
				'webp_quality' => 82,
			),
			'balanced'          => array(
				'jpeg_quality' => 82,
				'webp_quality' => 78,
			),
			'smaller_files'     => array(
				'jpeg_quality' => 75,
				'webp_quality' => 72,
			),
		);
	}

	/**
	 * Seed options on activation.
	 */
	public function seed_defaults() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
		$this->migrate();
	}

	/**
	 * Add new settings keys and WebP defaults for existing installs.
	 */
	public function migrate() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$ver = get_option( 'pixcompress_db_version', '1.0.0' );
		if ( version_compare( (string) $ver, '1.1.0', '<' ) ) {
			if ( ! array_key_exists( 'replace_with_webp', $stored ) ) {
				$stored['replace_with_webp'] = true;
			}
			if ( ! array_key_exists( 'target_max_kb', $stored ) ) {
				$stored['target_max_kb'] = 150;
			}
			if ( empty( $stored['max_width'] ) ) {
				$stored['max_width'] = 1920;
			}
			if ( empty( $stored['webp_quality'] ) || 88 === (int) $stored['webp_quality'] ) {
				$stored['webp_quality'] = 82;
			}
			update_option( self::OPTION, $stored, false );
			update_option( 'pixcompress_db_version', '1.1.0', false );
			if ( class_exists( 'PixCompress_Webp' ) ) {
				PixCompress_Webp::ensure_uploads_rewrite();
			}
		}
		if ( version_compare( (string) get_option( 'pixcompress_db_version', '1.0.0' ), '2.0.0', '<' ) ) {
			$stored                    = $this->all();
			$stored['serve_webp']      = true;
			$stored['convert_webp']    = true;
			$stored['auto_optimize']   = true;
			update_option( self::OPTION, $stored, false );
			update_option( 'pixcompress_db_version', '2.0.0', false );
			if ( class_exists( 'PixCompress_Webp' ) ) {
				PixCompress_Webp::ensure_uploads_rewrite();
			}
		}
		if ( version_compare( (string) get_option( 'pixcompress_db_version', '1.0.0' ), '2.1.0', '<' ) ) {
			$stored = $this->all();
			$stored['replace_with_webp'] = false;
			$stored['max_width']         = 0;
			$stored['target_max_kb']     = 0;
			update_option( self::OPTION, $stored, false );
			update_option( 'pixcompress_db_version', '2.1.0', false );
		}
		if ( version_compare( (string) get_option( 'pixcompress_db_version', '1.0.0' ), '2.2.0', '<' ) ) {
			delete_option( 'pixcompress_store_cache' );
			update_option( 'pixcompress_db_version', '2.2.0', false );
		}
		if ( version_compare( (string) get_option( 'pixcompress_db_version', '1.0.0' ), '2.3.0', '<' ) ) {
			delete_option( 'pixcompress_store_cache' );
			update_option( 'pixcompress_db_version', '2.3.0', false );
		}
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Persist a subset of settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public function save( $input ) {
		$current = $this->all();
		$clean   = $current;

		if ( isset( $input['preset'] ) ) {
			$preset = sanitize_key( $input['preset'] );
			if ( isset( self::presets()[ $preset ] ) ) {
				$clean['preset']       = $preset;
				$preset_vals           = self::presets()[ $preset ];
				$clean['jpeg_quality'] = $preset_vals['jpeg_quality'];
				$clean['webp_quality'] = $preset_vals['webp_quality'];
			} elseif ( 'custom' === $preset ) {
				$clean['preset'] = 'custom';
			}
		}

		if ( isset( $input['jpeg_quality'] ) && 'custom' === $clean['preset'] ) {
			$clean['jpeg_quality'] = min( 95, max( 60, absint( $input['jpeg_quality'] ) ) );
		}
		if ( isset( $input['webp_quality'] ) && 'custom' === $clean['preset'] ) {
			$clean['webp_quality'] = min( 95, max( 60, absint( $input['webp_quality'] ) ) );
		}

		$clean['png_level'] = isset( $input['png_level'] ) ? min( 9, max( 1, absint( $input['png_level'] ) ) ) : $clean['png_level'];

		$bools = array(
			'auto_optimize',
			'optimize_thumbnails',
			'replace_with_webp',
			'convert_webp',
			'serve_webp',
			'backup_originals',
			'keep_exif',
			'skip_animated',
			'remove_backups_on_uninstall',
		);
		foreach ( $bools as $bool_key ) {
			if ( array_key_exists( $bool_key, $input ) ) {
				$clean[ $bool_key ] = ! empty( $input[ $bool_key ] );
			}
		}

		$clean['min_savings_percent']    = isset( $input['min_savings_percent'] ) ? min( 20, max( 0, absint( $input['min_savings_percent'] ) ) ) : $clean['min_savings_percent'];
		$clean['min_savings_bytes']      = isset( $input['min_savings_bytes'] ) ? max( 0, absint( $input['min_savings_bytes'] ) ) : $clean['min_savings_bytes'];
		$clean['max_width']              = isset( $input['max_width'] ) ? max( 0, absint( $input['max_width'] ) ) : $clean['max_width'];
		$clean['target_max_kb']          = isset( $input['target_max_kb'] ) ? min( 2000, max( 0, absint( $input['target_max_kb'] ) ) ) : $clean['target_max_kb'];
		$clean['exclude_larger_than_mb'] = isset( $input['exclude_larger_than_mb'] ) ? max( 0, absint( $input['exclude_larger_than_mb'] ) ) : $clean['exclude_larger_than_mb'];

		update_option( self::OPTION, $clean, false );
		return $clean;
	}
}
