<?php
/**
 * PixCompress runtime. Loaded by the main plugin file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'PIXCOMPRESS_DIR' ) ) {
	exit;
}

require_once PIXCOMPRESS_DIR . 'includes/upgrade.php';
require_once PIXCOMPRESS_DIR . 'includes/brand.php';
require_once PIXCOMPRESS_DIR . 'includes/class-helpers.php';
require_once PIXCOMPRESS_DIR . 'includes/class-settings.php';
require_once PIXCOMPRESS_DIR . 'includes/class-backup.php';
require_once PIXCOMPRESS_DIR . 'includes/class-stats.php';
require_once PIXCOMPRESS_DIR . 'includes/class-license.php';
require_once PIXCOMPRESS_DIR . 'includes/class-optimizer.php';
require_once PIXCOMPRESS_DIR . 'includes/class-folders.php';
require_once PIXCOMPRESS_DIR . 'includes/class-media.php';
require_once PIXCOMPRESS_DIR . 'includes/class-ajax.php';
require_once PIXCOMPRESS_DIR . 'includes/class-webp.php';
require_once PIXCOMPRESS_DIR . 'admin/class-admin.php';

/**
 * Bootstrap the plugin after WordPress has loaded.
 */
function pixcompress_boot() {
	load_plugin_textdomain( 'pixcompress', false, dirname( PIXCOMPRESS_BASENAME ) . '/languages' );
	pixcompress_upgrade_legacy();
	PixCompress_Settings::instance()->migrate();
	PixCompress_Backup::instance();
	PixCompress_Stats::instance();
	PixCompress_License::instance();
	PixCompress_Optimizer::instance();
	PixCompress_Folders::instance();
	PixCompress_Media::instance();
	PixCompress_Ajax::instance();
	PixCompress_Webp::instance();

	if ( is_admin() ) {
		PixCompress_Admin::instance();
	}
}
add_action( 'plugins_loaded', 'pixcompress_boot' );

/**
 * Activation: defaults, backup folder, and local stats.
 */
function pixcompress_activate() {
	if ( function_exists( 'pixcompress_upgrade_legacy' ) ) {
		pixcompress_upgrade_legacy();
	}
	PixCompress_Settings::instance()->seed_defaults();
	PixCompress_Backup::instance()->ensure_storage();
	PixCompress_Stats::instance()->rebuild();
}
