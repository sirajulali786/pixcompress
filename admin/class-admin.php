<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Premium admin shell: dashboard, library, and settings.
 */
class PixCompress_Admin {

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
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . PIXCOMPRESS_BASENAME, array( $this, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'menu_icon_css' ) );
		add_action( 'admin_notices', array( $this, 'limit_notice' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Public admin slugs.
	 *
	 * @return array<string, string[]>
	 */
	public static function screens() {
		return array(
			'dashboard' => array( 'pixcompress' ),
			'library'   => array( 'pixcompress-library' ),
			'settings'  => array( 'pixcompress-settings' ),
			'license'   => array( 'pixcompress-license' ),
			'bulk'      => array( 'pixcompress-bulk' ),
		);
	}

	/**
	 * @param string $screen Screen id.
	 * @return string
	 */
	public static function slug( $screen ) {
		$map = self::screens();
		return isset( $map[ $screen ][0] ) ? $map[ $screen ][0] : 'pixcompress';
	}

	/**
	 * @param string      $screen Screen id.
	 * @param string|null $page   Requested page.
	 * @return bool
	 */
	public static function is_screen( $screen, $page = null ) {
		if ( null === $page ) {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$map = self::screens();
		return isset( $map[ $screen ] ) && in_array( $page, $map[ $screen ], true );
	}

	/**
	 * Top-level menu.
	 */
	public function menu() {
		$parent = self::slug( 'dashboard' );
		add_menu_page(
			__( 'Dashboard', 'pixcompress' ),
			__( 'PixCompress', 'pixcompress' ),
			'upload_files',
			$parent,
			array( $this, 'render' ),
			PIXCOMPRESS_URL . 'assets/icon-256x256.png',
			58
		);
		add_submenu_page(
			$parent,
			__( 'Dashboard', 'pixcompress' ),
			__( 'Dashboard', 'pixcompress' ),
			'upload_files',
			$parent,
			array( $this, 'render' )
		);
		add_submenu_page(
			$parent,
			__( 'Image Library', 'pixcompress' ),
			__( 'Image Library', 'pixcompress' ),
			'upload_files',
			self::slug( 'library' ),
			array( $this, 'render' )
		);
		add_submenu_page(
			$parent,
			__( 'Settings', 'pixcompress' ),
			__( 'Settings', 'pixcompress' ),
			'manage_options',
			self::slug( 'settings' ),
			array( $this, 'render' )
		);
		add_submenu_page(
			$parent,
			__( 'License', 'pixcompress' ),
			__( 'License', 'pixcompress' ),
			'manage_options',
			self::slug( 'license' ),
			array( $this, 'render' )
		);
		add_media_page(
			__( 'Dashboard', 'pixcompress' ),
			__( 'Dashboard', 'pixcompress' ),
			'upload_files',
			self::slug( 'bulk' ),
			array( $this, 'render' )
		);
	}

	/**
	 * Gold menu icon tint.
	 */
	public function menu_icon_css() {
		wp_add_inline_style( 'admin-menu', '#adminmenu .toplevel_page_pixcompress .wp-menu-image img{width:20px;height:20px;padding:6px 0 0;object-fit:contain;}' );
	}

	/**
	 * @param string $classes Body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( self::screens() as $pair ) {
			if ( in_array( $page, $pair, true ) ) {
				return $classes . ' pixcompress-admin-screen';
			}
		}
		return $classes;
	}

	/**
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::slug( 'dashboard' ) ) ) . '">' . esc_html__( 'Dashboard', 'pixcompress' ) . '</a>',
		);
		$quota = PixCompress_License::instance()->quota_status();
		if ( ! empty( $quota['exhausted'] ) ) {
			$custom[] = '<a href="' . esc_url( $quota['buy_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Premium', 'pixcompress' ) . '</a>';
		}
		return array_merge( $custom, $links );
	}

	/**
	 * Show Lite-limit used-up notice on Media Library screens.
	 */
	public function limit_notice() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( self::screens() as $pair ) {
			if ( in_array( $page, $pair, true ) ) {
				return;
			}
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ok     = $screen && in_array( $screen->id, array( 'upload', 'attachment', 'media', 'media-new' ), true );
		if ( ! $ok ) {
			return;
		}
		$quota = PixCompress_License::instance()->quota_status();
		if ( empty( $quota['exhausted'] ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html( PIXCOMPRESS_NAME ) . ':</strong> ';
		echo esc_html( $quota['message'] ) . ' ';
		echo '<a href="' . esc_url( $quota['buy_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Premium', 'pixcompress' ) . '</a>';
		echo ' · <a href="' . esc_url( $quota['license_url'] ) . '">' . esc_html__( 'Activate key', 'pixcompress' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Enqueue admin assets on plugin screens only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$ours = array();
		foreach ( self::screens() as $pair ) {
			$ours = array_merge( $ours, $pair );
		}
		$hook = (string) $hook;
		if ( ! in_array( $page, $ours, true ) && false === strpos( $hook, 'pixcompress' ) ) {
			return;
		}

		wp_enqueue_style(
			'pixcompress-admin',
			PIXCOMPRESS_URL . 'admin/assets/css/admin.css',
			array(),
			PIXCOMPRESS_VERSION . '.' . (string) filemtime( PIXCOMPRESS_DIR . 'admin/assets/css/admin.css' )
		);
		wp_enqueue_style(
			'pixcompress-dashboard',
			PIXCOMPRESS_URL . 'admin/assets/css/dashboard.css',
			array( 'pixcompress-admin' ),
			PIXCOMPRESS_VERSION . '.' . (string) filemtime( PIXCOMPRESS_DIR . 'admin/assets/css/dashboard.css' )
		);
		wp_enqueue_script(
			'pixcompress-admin',
			PIXCOMPRESS_URL . 'admin/assets/js/admin.js',
			array(),
			PIXCOMPRESS_VERSION . '.' . (string) filemtime( PIXCOMPRESS_DIR . 'admin/assets/js/admin.js' ),
			true
		);

		$stats    = PixCompress_Stats::instance()->get();
		$settings = PixCompress_Settings::instance()->all();
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::slug( 'dashboard' );

		$view = 'dashboard';
		if ( self::is_screen( 'library', $page ) ) {
			$view = 'library';
		} elseif ( self::is_screen( 'settings', $page ) ) {
			$view = 'settings';
		} elseif ( self::is_screen( 'license', $page ) ) {
			$view = 'license';
		}

		wp_localize_script(
			'pixcompress-admin',
			'PixCompressAdmin',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'pixcompress_admin' ),
				'view'     => $view,
				'slugs'    => array(
					'dashboard' => self::slug( 'dashboard' ),
					'library'   => self::slug( 'library' ),
					'settings'  => self::slug( 'settings' ),
					'license'   => self::slug( 'license' ),
					'bulk'      => self::slug( 'bulk' ),
				),
				'stats'    => $stats,
				'settings' => $settings,
				'license'  => PixCompress_License::instance()->js_state(),
				'licenseUrl' => admin_url( 'admin.php?page=' . self::slug( 'license' ) ),
				'health'   => array(
					'engine'           => PixCompress_Helpers::engine_label(),
					'engine_ok'        => PixCompress_Helpers::engine_available(),
					'webp'             => PixCompress_Helpers::webp_supported(),
					'uploads_writable' => is_writable( wp_get_upload_dir()['basedir'] ),
					'backup_ok'        => ! empty( $settings['backup_originals'] ),
					'auto_optimize'    => ! empty( $settings['auto_optimize'] ),
					'memory'           => ini_get( 'memory_limit' ),
					'max_upload'       => size_format( wp_max_upload_size() ),
				),
				'i18n'     => array(
					'optimizing'     => __( 'Optimizing images…', 'pixcompress' ),
					'restoring'      => __( 'Restoring originals…', 'pixcompress' ),
					'done'           => __( 'All images are optimized.', 'pixcompress' ),
					'paused'         => __( 'Paused', 'pixcompress' ),
					'savedSettings'  => __( 'Settings saved.', 'pixcompress' ),
					'error'          => __( 'Something went wrong. The original file was kept.', 'pixcompress' ),
					'confirmRestore' => __( 'Restore the original file for this image?', 'pixcompress' ),
					'confirmAll'     => __( 'Compress every pending image in the media library? Backups are created first.', 'pixcompress' ),
					'confirmRestoreAll' => __( 'Restore every backed-up original? Compressed files will be replaced.', 'pixcompress' ),
					'noPending'      => __( 'There is nothing left to optimize.', 'pixcompress' ),
					'stopped'        => __( 'Optimization stopped.', 'pixcompress' ),
					'repairing'      => __( 'Repairing missing images…', 'pixcompress' ),
					'stillRunning'   => __( 'Compression is still running.', 'pixcompress' ),
					'foldersSaved'   => __( 'Folders saved.', 'pixcompress' ),
					'noFolders'      => __( 'No folder images left to optimize. Choose a theme folder first.', 'pixcompress' ),
					'creditLimit'    => __( 'Lite limit used up. Get Premium to keep compressing.', 'pixcompress' ),
					'getPremium'     => __( 'Get Premium', 'pixcompress' ),
					'activateKey'    => __( 'Activate key', 'pixcompress' ),
					'limitButton'    => __( 'Limit used up — Get Premium', 'pixcompress' ),
					'needEmail'      => __( 'Enter the email used on the author website.', 'pixcompress' ),
					'registering'    => __( 'Opening signup…', 'pixcompress' ),
					'fetching'       => __( 'Looking up your key…', 'pixcompress' ),
				),
			)
		);
	}

	/**
	 * Single-page app shell; JS fills each view.
	 */
	public function render() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pixcompress' ) );
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ( self::is_screen( 'settings', $page ) || self::is_screen( 'license', $page ) ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'pixcompress' ) );
		}
		if ( self::is_screen( 'license', $page ) ) {
			PixCompress_License::instance()->refresh_store();
		}
		PixCompress_License::instance()->sync_plan();
		include PIXCOMPRESS_DIR . 'admin/views/app.php';
	}
}
