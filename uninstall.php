<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Optimized images stay in the media library so the site never breaks.
 * Plugin options and optimization meta are removed. Backup files are
 * kept unless the admin enabled "Remove backups on uninstall".
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/upgrade.php';

/**
 * Remove plugin data for the current site.
 */
function pixcompress_uninstall_site() {
	if ( function_exists( 'pixcompress_upgrade_legacy' ) ) {
		pixcompress_upgrade_legacy();
	}

	$settings       = get_option( 'pixcompress_settings', array() );
	$remove_backups = is_array( $settings ) && ! empty( $settings['remove_backups_on_uninstall'] );

	$options = array(
		'pixcompress_settings',
		'pixcompress_stats',
		'pixcompress_bulk_state',
		'pixcompress_bulk_stop',
		'pixcompress_db_version',
		'pixcompress_license',
		'pixcompress_store_cache',
		'pixcompress_usage',
		'pixcompress_custom_files',
		'pixcompress_selected_folders',
		'pixcompress_storage_v',
	);
	foreach ( $options as $option_name ) {
		delete_option( $option_name );
	}

	global $wpdb;
	$like = $wpdb->esc_like( '_pixcompress_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );

	if ( $remove_backups ) {
		$upload = wp_get_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'pixcompress-backups';
		if ( is_dir( $dir ) ) {
			pixcompress_uninstall_rrmdir( $dir );
		}
	}
}

/**
 * Recursively remove a directory.
 *
 * @param string $dir Directory path.
 */
function pixcompress_uninstall_rrmdir( $dir ) {
	$items = scandir( $dir );
	if ( ! is_array( $items ) ) {
		return;
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $path ) ) {
			pixcompress_uninstall_rrmdir( $path );
		} else {
			wp_delete_file( $path );
		}
	}
	rmdir( $dir );
}

if ( is_multisite() ) {
	$offset = 0;
	do {
		$ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $offset,
			)
		);
		if ( ! is_array( $ids ) ) {
			break;
		}
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			pixcompress_uninstall_site();
			restore_current_blog();
		}
		$offset += 100;
	} while ( count( $ids ) === 100 );
} else {
	pixcompress_uninstall_site();
}
