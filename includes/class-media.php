<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media library column, one-click optimize, bulk action, and comparison slider.
 */
class PixCompress_Media {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var bool
	 */
	private $assets_done = false;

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
		add_filter( 'manage_media_columns', array( $this, 'column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_enqueue_media', array( $this, 'assets' ) );
		add_action( 'add_meta_boxes_attachment', array( $this, 'metabox' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'attachment_fields' ), 10, 2 );
	}

	/**
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function column( $columns ) {
		$columns['pixcompress'] = __( 'PixCompress', 'pixcompress' );
		return $columns;
	}

	/**
	 * @param string $column_name Column.
	 * @param int    $post_id     Attachment ID.
	 */
	public function column_content( $column_name, $post_id ) {
		if ( 'pixcompress' !== $column_name ) {
			return;
		}
		echo $this->controls_html( $post_id, 'column' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Admin URL that streams the private original.
	 *
	 * @param int $post_id Attachment ID.
	 * @return string
	 */
	public function original_url( $post_id ) {
		return add_query_arg(
			array(
				'action' => 'pixcompress_original',
				'id'     => absint( $post_id ),
				'nonce'  => wp_create_nonce( 'pixcompress_admin' ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Buttons and optional comparison UI.
	 *
	 * @param int    $post_id Attachment ID.
	 * @param string $context column|details|metabox.
	 * @return string
	 */
	public function controls_html( $post_id, $context = 'details' ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! wp_attachment_is_image( $post_id ) ) {
			return '&mdash;';
		}

		$data        = get_post_meta( $post_id, '_pixcompress_data', true );
		$optimized   = ! empty( $data['optimized'] );
		$can_restore = (bool) get_post_meta( $post_id, PixCompress_Backup::META_KEY, true );
		$saved       = isset( $data['saved'] ) ? PixCompress_Helpers::format_bytes( $data['saved'] ) : '0 B';
		$pct         = isset( $data['percent'] ) ? $data['percent'] : 0;
		$before      = isset( $data['before'] ) ? (int) $data['before'] : 0;
		$after       = isset( $data['after'] ) ? (int) $data['after'] : 0;
		$has_backup  = (bool) PixCompress_Backup::instance()->original_path( $post_id );

		$optimized_url = wp_get_attachment_image_url( $post_id, 'full' );
		if ( $optimized_url ) {
			$optimized_url = add_query_arg( 'ver', (string) time(), $optimized_url );
		}

		ob_start();
		echo '<div class="pixcompress-media-cell" data-id="' . esc_attr( (string) $post_id ) . '" data-context="' . esc_attr( $context ) . '">';

		if ( 'column' !== $context && $optimized && $has_backup && $optimized_url ) {
			echo '<figure class="pixcompress-diff" data-id="' . esc_attr( (string) $post_id ) . '">';
			echo '<div class="pixcompress-diff-frame">';
			echo '<img class="pixcompress-diff-after" src="' . esc_url( $optimized_url ) . '" alt="' . esc_attr__( 'Optimized', 'pixcompress' ) . '">';
			echo '<div class="pixcompress-diff-before-clip" style="width:50%">';
			echo '<img class="pixcompress-diff-before" src="' . esc_url( $this->original_url( $post_id ) ) . '" alt="' . esc_attr__( 'Original', 'pixcompress' ) . '">';
			echo '</div>';
			echo '<span class="pixcompress-diff-bar" style="left:50%"></span>';
			echo '<button type="button" class="pixcompress-diff-knob" style="left:50%" aria-label="' . esc_attr__( 'Drag to compare', 'pixcompress' ) . '">';
			echo '<span>&#10094;&#10095;</span>';
			echo '</button>';
			echo '<input type="range" class="pixcompress-diff-range" min="0" max="100" value="50" aria-label="' . esc_attr__( 'Comparison slider', 'pixcompress' ) . '">';
			echo '<span class="pixcompress-diff-tag pixcompress-diff-tag--before">';
			echo esc_html( sprintf( __( 'Unoptimized %s', 'pixcompress' ), PixCompress_Helpers::format_bytes( $before ) ) );
			echo '</span>';
			echo '<span class="pixcompress-diff-tag pixcompress-diff-tag--after">';
			echo esc_html( sprintf( __( 'Optimized %s', 'pixcompress' ), PixCompress_Helpers::format_bytes( $after ) ) );
			echo '</span>';
			echo '</div></figure>';
		}

		if ( $optimized ) {
			echo '<span class="pixcompress-media-badge pixcompress-media-badge--done">';
			echo esc_html( sprintf( __( 'Saved %1$s (%2$s%%)', 'pixcompress' ), $saved, $pct ) );
			echo '</span>';
		} else {
			echo '<span class="pixcompress-media-badge pixcompress-media-badge--pending">' . esc_html__( 'Pending', 'pixcompress' ) . '</span>';
		}

		$quota = PixCompress_License::instance()->quota_status();
		echo '<p class="pixcompress-media-actions">';
		if ( $optimized ) {
			echo '<button type="button" class="button button-small pixcompress-media-optimize" data-force="1">' . esc_html__( 'Re-optimize', 'pixcompress' ) . '</button> ';
			if ( $can_restore ) {
				echo '<button type="button" class="button button-small pixcompress-media-restore">' . esc_html__( 'Restore', 'pixcompress' ) . '</button>';
			}
		} elseif ( ! empty( $quota['exhausted'] ) ) {
			echo '<span class="pixcompress-media-limit">' . esc_html__( 'Lite limit used up.', 'pixcompress' ) . '</span> ';
			echo '<a class="button button-primary button-small" href="' . esc_url( $quota['buy_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Premium', 'pixcompress' ) . '</a> ';
			echo '<a class="button button-small" href="' . esc_url( $quota['license_url'] ) . '">' . esc_html__( 'Activate key', 'pixcompress' ) . '</a>';
		} else {
			echo '<button type="button" class="button button-primary button-small pixcompress-media-optimize">' . esc_html__( 'Optimize to WebP', 'pixcompress' ) . '</button>';
		}
		echo '</p></div>';
		return (string) ob_get_clean();
	}

	/**
	 * Media modal sidebar field.
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public function attachment_fields( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$fields['pixcompress_optimizer'] = array(
			'label' => __( 'PixCompress', 'pixcompress' ),
			'input' => 'html',
			'html'  => $this->controls_html( $post->ID, 'details' ),
		);
		return $fields;
	}

	/**
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public function bulk_actions( $actions ) {
		$actions['pixcompress_optimize'] = __( 'Optimize with PixCompress', 'pixcompress' );
		$actions['pixcompress_restore']  = __( 'Restore PixCompress original', 'pixcompress' );
		return $actions;
	}

	/**
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action slug.
	 * @param int[]  $ids      IDs.
	 * @return string
	 */
	public function handle_bulk( $redirect, $action, $ids ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect;
		}

		$ids = array_map( 'absint', $ids );
		$ok  = 0;

		if ( 'pixcompress_optimize' === $action ) {
			foreach ( $ids as $id ) {
				$result = PixCompress_Optimizer::instance()->optimize_attachment( $id, true );
				if ( ! is_wp_error( $result ) ) {
					$ok++;
				}
			}
			$redirect = add_query_arg( 'pixcompress_optimized', $ok, $redirect );
		}

		if ( 'pixcompress_restore' === $action ) {
			foreach ( $ids as $id ) {
				$result = PixCompress_Optimizer::instance()->restore_attachment( $id );
				if ( ! is_wp_error( $result ) ) {
					$ok++;
				}
			}
			$redirect = add_query_arg( 'pixcompress_restored', $ok, $redirect );
		}

		return $redirect;
	}

	/**
	 * Feedback after bulk actions.
	 */
	public function bulk_notice() {
		if ( ! empty( $_GET['pixcompress_optimized'] ) ) {
			$count = absint( $_GET['pixcompress_optimized'] );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( sprintf( _n( '%d image optimized.', '%d images optimized.', $count, 'pixcompress' ), $count ) )
			);
		}
		if ( ! empty( $_GET['pixcompress_restored'] ) ) {
			$count = absint( $_GET['pixcompress_restored'] );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( sprintf( _n( '%d image restored.', '%d images restored.', $count, 'pixcompress' ), $count ) )
			);
		}
	}

	/**
	 * Styles and one-click JS on media screens.
	 *
	 * @param string $hook Hook.
	 */
	public function assets( $hook = '' ) {
		if ( $this->assets_done ) {
			return;
		}
		$screens = array( 'upload.php', 'post.php', 'post-new.php', 'media-new.php' );
		$need    = in_array( $hook, $screens, true ) || doing_action( 'wp_enqueue_media' );
		if ( ! $need ) {
			return;
		}
		$this->assets_done = true;

		wp_enqueue_style(
			'pixcompress-media',
			PIXCOMPRESS_URL . 'admin/assets/css/media.css',
			array(),
			PIXCOMPRESS_VERSION . '.' . (string) filemtime( PIXCOMPRESS_DIR . 'admin/assets/css/media.css' )
		);
		wp_enqueue_script(
			'pixcompress-media',
			PIXCOMPRESS_URL . 'admin/assets/js/media.js',
			array( 'jquery' ),
			PIXCOMPRESS_VERSION . '.' . (string) filemtime( PIXCOMPRESS_DIR . 'admin/assets/js/media.js' ),
			true
		);
		$quota = PixCompress_License::instance()->quota_status();
		wp_localize_script(
			'pixcompress-media',
			'PixCompressMedia',
			array(
				'ajax'          => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'pixcompress_admin' ),
				'limitReached'  => ! empty( $quota['exhausted'] ),
				'buyUrl'        => $quota['buy_url'],
				'licenseUrl'    => $quota['license_url'],
				'i18n'          => array(
					'optimize'     => __( 'Optimize to WebP', 'pixcompress' ),
					'working'      => __( 'Optimizing…', 'pixcompress' ),
					'restore'      => __( 'Restore original?', 'pixcompress' ),
					'error'        => __( 'Could not optimize this image. The original was kept.', 'pixcompress' ),
					'compare'      => __( 'Drag to compare original and optimized', 'pixcompress' ),
					'limitReached' => $quota['message'],
					'getPremium'   => __( 'Get Premium', 'pixcompress' ),
					'activateKey'  => __( 'Activate key', 'pixcompress' ),
				),
			)
		);
	}

	/**
	 * Attachment edit sidebar.
	 */
	public function metabox() {
		add_meta_box(
			'pixcompress',
			__( 'PixCompress', 'pixcompress' ),
			array( $this, 'metabox_html' ),
			'attachment',
			'side',
			'high'
		);
	}

	/**
	 * @param WP_Post $post Attachment.
	 */
	public function metabox_html( $post ) {
		echo $this->controls_html( $post->ID, 'metabox' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
