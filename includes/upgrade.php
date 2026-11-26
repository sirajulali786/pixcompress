<?php
/**
 * One-time move of saved data from the previous internal prefix.
 *
 * Existing licenses, settings, optimized-image records, and backup files
 * stay available after this update. The previous prefix appears only here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy legacy options and attachment meta, and rename the backup folder.
 */
function pixcompress_upgrade_legacy() {
	if ( get_option( 'pixcompress_storage_v' ) ) {
		return;
	}
	pixcompress_upgrade_options();
	if ( ! pixcompress_upgrade_backup_dir() ) {
		return;
	}
	pixcompress_upgrade_meta();
	update_option( 'pixcompress_storage_v', '1', false );
}

/**
 * Rename the private backup directory when the previous folder is present.
 *
 * @return bool False when the rename still needs another attempt.
 */
function pixcompress_upgrade_backup_dir() {
	$upload = wp_get_upload_dir();
	if ( empty( $upload['basedir'] ) ) {
		return false;
	}
	$base = trailingslashit( $upload['basedir'] );
	$old  = $base . 'imageflux-backups';
	$new  = $base . 'pixcompress-backups';
	if ( is_dir( $old ) && ! is_dir( $new ) ) {
		return rename( $old, $new );
	}
	return true;
}

/**
 * Copy plugin options onto the current names.
 */
function pixcompress_upgrade_options() {
	global $wpdb;

	$map = array(
		'imageflux_settings'         => 'pixcompress_settings',
		'imageflux_stats'            => 'pixcompress_stats',
		'imageflux_bulk_state'       => 'pixcompress_bulk_state',
		'imageflux_bulk_stop'        => 'pixcompress_bulk_stop',
		'imageflux_db_version'       => 'pixcompress_db_version',
		'imageflux_license'          => 'pixcompress_license',
		'imageflux_store_cache'      => 'pixcompress_store_cache',
		'imageflux_usage'            => 'pixcompress_usage',
		'imageflux_custom_files'     => 'pixcompress_custom_files',
		'imageflux_selected_folders' => 'pixcompress_selected_folders',
	);

	foreach ( $map as $old => $new ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_new = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $new ) );
		$value   = get_option( $old, null );
		if ( null !== $value && ! $has_new ) {
			update_option( $new, pixcompress_upgrade_paths( $value ), false );
		}
		delete_option( $old );
	}
}

/**
 * Move attachment meta and point backup paths at the renamed folder.
 */
function pixcompress_upgrade_meta() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_imageflux_backups'" );
	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$map = maybe_unserialize( $row->meta_value );
			if ( is_array( $map ) ) {
				update_post_meta( (int) $row->post_id, '_pixcompress_backups', pixcompress_upgrade_paths( $map ) );
			}
			delete_post_meta( (int) $row->post_id, '_imageflux_backups' );
		}
	}

	$keys = array(
		'_imageflux_optimized'         => '_pixcompress_optimized',
		'_imageflux_data'              => '_pixcompress_data',
		'_imageflux_error'             => '_pixcompress_error',
		'_imageflux_original_file'     => '_pixcompress_original_file',
		'_imageflux_original_mime'     => '_pixcompress_original_mime',
		'_imageflux_original_metadata' => '_pixcompress_original_metadata',
		'_imageflux_saved'             => '_pixcompress_saved',
		'_imageflux_url_map'           => '_pixcompress_url_map',
		'_imageflux_before'            => '_pixcompress_before',
		'_imageflux_after'             => '_pixcompress_after',
	);
	foreach ( $keys as $old => $new ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", $new, $old ) );
	}
}

/**
 * Replace the previous backup-folder name inside stored paths.
 *
 * @param mixed $value Stored value.
 * @return mixed
 */
function pixcompress_upgrade_paths( $value ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = pixcompress_upgrade_paths( $item );
		}
		return $value;
	}
	if ( is_string( $value ) ) {
		return str_replace( 'imageflux-backups', 'pixcompress-backups', $value );
	}
	return $value;
}
