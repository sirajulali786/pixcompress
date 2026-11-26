<?php
/**
 * Plugin Name:       PixCompress
 * Plugin URI:        https://www.itsolutionspot.com/pixcompress/
 * Description:       Compress and optimize JPEG, PNG, and GIF images, and convert them to WebP. URLs stay the same, and originals can be restored.
 * Version:           1.5.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Sk Sirajul Ali
 * Author URI:        https://www.itsolutionspot.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pixcompress
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 Sk Sirajul Ali
 *
 * WordPress identifies this plugin by this file path. Keep this file name
 * so an update does not deactivate existing installations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PIXCOMPRESS_FILE', __FILE__ );
define( 'PIXCOMPRESS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PIXCOMPRESS_URL', plugin_dir_url( __FILE__ ) );
define( 'PIXCOMPRESS_BASENAME', plugin_basename( __FILE__ ) );

require_once PIXCOMPRESS_DIR . 'pixcompress.php';

register_activation_hook( __FILE__, 'pixcompress_activate' );
