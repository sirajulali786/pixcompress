<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin AJAX endpoints for dashboard, library, and bulk optimize.
 */
class PixCompress_Ajax {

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
		$actions = array(
			'pixcompress_stats',
			'pixcompress_start_bulk',
			'pixcompress_optimize_one',
			'pixcompress_restore_one',
			'pixcompress_start_restore',
			'pixcompress_save_settings',
			'pixcompress_library',
			'pixcompress_health',
			'pixcompress_original',
			'pixcompress_stop_bulk',
			'pixcompress_bulk_status',
			'pixcompress_bulk_done',
			'pixcompress_list_folders',
			'pixcompress_save_folders',
			'pixcompress_start_folders',
			'pixcompress_optimize_file',
			'pixcompress_activate_license',
			'pixcompress_deactivate_license',
			'pixcompress_request_pro',
			'pixcompress_register',
			'pixcompress_fetch_key',
			'pixcompress_repair_images',
		);
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, str_replace( 'pixcompress_', 'handle_', $action ) ) );
		}
	}

	/**
	 * Capability + nonce gate.
	 *
	 * @param string $cap Capability.
	 */
	private function guard( $cap = 'upload_files' ) {
		check_ajax_referer( 'pixcompress_admin', 'nonce' );
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'pixcompress' ) ), 403 );
		}
	}

	public function handle_stats() {
		$this->guard();
		wp_send_json_success( PixCompress_Stats::instance()->rebuild() );
	}

	public function handle_health() {
		$this->guard();
		$upload   = wp_get_upload_dir();
		$settings = PixCompress_Settings::instance()->all();
		wp_send_json_success(
			array(
				'engine'           => PixCompress_Helpers::engine_label(),
				'engine_ok'        => PixCompress_Helpers::engine_available(),
				'webp'             => PixCompress_Helpers::webp_supported(),
				'jpegtran'         => (bool) PixCompress_Helpers::find_binary( array( 'jpegtran', 'jpegtran.exe' ) ),
				'uploads_writable' => is_writable( $upload['basedir'] ),
				'backup_ok'        => ! empty( $settings['backup_originals'] ) && is_writable( $upload['basedir'] ),
				'auto_optimize'    => ! empty( $settings['auto_optimize'] ),
				'memory'           => ini_get( 'memory_limit' ),
				'max_upload'       => size_format( wp_max_upload_size() ),
			)
		);
	}

	private function deny_if_limited() {
		$allowed = PixCompress_License::instance()->can_bulk();
		if ( is_wp_error( $allowed ) ) {
			$payload = array(
				'message' => $allowed->get_error_message(),
				'code'    => $allowed->get_error_code(),
			);
			$extra = $allowed->get_error_data();
			if ( is_array( $extra ) ) {
				$payload = array_merge( $payload, $extra );
			}
			wp_send_json_error( $payload );
		}
	}

	public function handle_start_bulk() {
		$this->guard();
		$this->deny_if_limited();
		delete_option( 'pixcompress_bulk_stop' );
		$ids   = PixCompress_Stats::instance()->pending_ids( 250 );
		$stats = PixCompress_Stats::instance()->get();
		$prev  = get_option( 'pixcompress_bulk_state', array() );
		$keep  = ! empty( $_POST['resume'] ) && is_array( $prev );
		$done  = $keep && isset( $prev['done'] ) ? absint( $prev['done'] ) : 0;
		$total = ! empty( $stats['pending'] ) ? $done + absint( $stats['pending'] ) : $done + count( $ids );
		if ( $keep && isset( $prev['total'] ) ) {
			$total = max( $total, absint( $prev['total'] ) );
		}
		update_option(
			'pixcompress_bulk_state',
			array(
				'mode'    => 'optimize',
				'total'   => $total,
				'done'    => $done,
				'started' => time(),
			),
			false
		);
		wp_send_json_success(
			array(
				'ids'      => $ids,
				'total'    => count( $ids ),
				'has_more' => count( $ids ) >= 250,
			)
		);
	}

	public function handle_stop_bulk() {
		$this->guard();
		update_option( 'pixcompress_bulk_stop', 1, false );
		delete_option( 'pixcompress_bulk_state' );
		wp_send_json_success( array( 'stopped' => true ) );
	}

	public function handle_bulk_status() {
		$this->guard();
		$stop  = get_option( 'pixcompress_bulk_stop' );
		$st    = get_option( 'pixcompress_bulk_state', array() );
		$mode  = ( is_array( $st ) && ! empty( $st['mode'] ) ) ? sanitize_key( $st['mode'] ) : 'optimize';
		$fresh = is_array( $st ) && ! empty( $st['started'] ) && ( time() - (int) $st['started'] ) < 2 * HOUR_IN_SECONDS;
		$ids   = array();
		$paths = array();
		if ( empty( $stop ) && $fresh ) {
			if ( 'folders' === $mode ) {
				$paths = PixCompress_Folders::instance()->pending_paths( 200 );
			} elseif ( 'restore' === $mode ) {
				$ids = PixCompress_Stats::instance()->optimized_ids( 250 );
			} else {
				$ids = PixCompress_Stats::instance()->pending_ids( 250 );
			}
		}
		$running = empty( $stop ) && $fresh && ( ! empty( $ids ) || ! empty( $paths ) );
		wp_send_json_success(
			array(
				'running' => $running,
				'mode'    => $mode,
				'ids'     => $ids,
				'paths'   => $paths,
				'done'    => ( is_array( $st ) && isset( $st['done'] ) ) ? absint( $st['done'] ) : 0,
				'total'   => ( is_array( $st ) && isset( $st['total'] ) ) ? absint( $st['total'] ) : 0,
			)
		);
	}

	public function handle_bulk_done() {
		$this->guard();
		delete_option( 'pixcompress_bulk_stop' );
		delete_option( 'pixcompress_bulk_state' );
		wp_send_json_success( array( 'done' => true ) );
	}

	private function bump_bulk_done() {
		$st = get_option( 'pixcompress_bulk_state', array() );
		if ( ! is_array( $st ) || empty( $st['started'] ) ) {
			return;
		}
		$st['done']    = absint( isset( $st['done'] ) ? $st['done'] : 0 ) + 1;
		$st['started'] = time();
		update_option( 'pixcompress_bulk_state', $st, false );
	}

	public function handle_list_folders() {
		$this->guard();
		wp_send_json_success(
			array(
				'folders' => PixCompress_Folders::instance()->candidates(),
			)
		);
	}

	public function handle_save_folders() {
		$this->guard();
		$raw = isset( $_POST['folders'] ) ? wp_unslash( $_POST['folders'] ) : array();
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		$saved = PixCompress_Folders::instance()->save_selected( $raw );
		wp_send_json_success( array( 'folders' => $saved ) );
	}

	public function handle_start_folders() {
		$this->guard();
		$this->deny_if_limited();
		delete_option( 'pixcompress_bulk_stop' );
		$paths = PixCompress_Folders::instance()->pending_paths( 200 );
		$prev  = get_option( 'pixcompress_bulk_state', array() );
		$keep  = ! empty( $_POST['resume'] ) && is_array( $prev );
		$done  = $keep && isset( $prev['done'] ) ? absint( $prev['done'] ) : 0;
		$total = $done + count( $paths );
		if ( $keep && isset( $prev['total'] ) ) {
			$total = max( $total, absint( $prev['total'] ) );
		}
		update_option(
			'pixcompress_bulk_state',
			array(
				'mode'    => 'folders',
				'total'   => $total,
				'done'    => $done,
				'started' => time(),
			),
			false
		);
		wp_send_json_success(
			array(
				'paths'    => $paths,
				'total'    => count( $paths ),
				'has_more' => count( $paths ) >= 200,
			)
		);
	}

	public function handle_optimize_file() {
		$this->guard();
		if ( get_option( 'pixcompress_bulk_stop' ) ) {
			wp_send_json_error( array( 'message' => __( 'Optimization stopped.', 'pixcompress' ), 'stopped' => true ) );
		}
		$path   = isset( $_POST['path'] ) ? wp_normalize_path( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) : '';
		$result = PixCompress_Folders::instance()->optimize_path( $path );
		if ( is_wp_error( $result ) ) {
			$payload = array(
				'path'    => $path,
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			);
			$extra = $result->get_error_data();
			if ( is_array( $extra ) ) {
				$payload = array_merge( $payload, $extra );
			}
			wp_send_json_error( $payload );
		}
		$this->bump_bulk_done();
		wp_send_json_success( $result );
	}

	public function handle_start_restore() {
		$this->guard();
		delete_option( 'pixcompress_bulk_stop' );
		$ids  = PixCompress_Stats::instance()->optimized_ids( 250 );
		$prev = get_option( 'pixcompress_bulk_state', array() );
		$keep = ! empty( $_POST['resume'] ) && is_array( $prev );
		$done = $keep && isset( $prev['done'] ) ? absint( $prev['done'] ) : 0;
		$total = $done + count( $ids );
		if ( $keep && isset( $prev['total'] ) ) {
			$total = max( $total, absint( $prev['total'] ) );
		}
		update_option(
			'pixcompress_bulk_state',
			array(
				'mode'    => 'restore',
				'total'   => $total,
				'done'    => $done,
				'started' => time(),
			),
			false
		);
		wp_send_json_success(
			array(
				'ids'      => $ids,
				'total'    => count( $ids ),
				'has_more' => count( $ids ) >= 250,
			)
		);
	}

	public function handle_optimize_one() {
		$this->guard();
		if ( get_option( 'pixcompress_bulk_stop' ) ) {
			wp_send_json_error( array( 'message' => __( 'Optimization stopped.', 'pixcompress' ), 'stopped' => true ) );
		}
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$force = ! empty( $_POST['force'] );
		$result = PixCompress_Optimizer::instance()->optimize_attachment( $id, $force );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			update_post_meta( $id, '_pixcompress_error', $result->get_error_message() );
			PixCompress_Stats::instance()->on_error();
			$extra = $result->get_error_data();
			$payload = array(
				'id'      => $id,
				'message' => $result->get_error_message(),
				'code'    => $code,
			);
			if ( is_array( $extra ) ) {
				$payload = array_merge( $payload, $extra );
			}
			wp_send_json_error( $payload );
		}
		$this->bump_bulk_done();
		if ( class_exists( 'PixCompress_Media' ) ) {
			$result['html']        = PixCompress_Media::instance()->controls_html( $id, 'details' );
			$result['can_restore'] = (bool) get_post_meta( $id, PixCompress_Backup::META_KEY, true );
		}
		wp_send_json_success( $result );
	}

	public function handle_restore_one() {
		$this->guard();
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$result = PixCompress_Optimizer::instance()->restore_attachment( $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'id'      => $id,
					'message' => $result->get_error_message(),
				)
			);
		}
		$this->bump_bulk_done();
		wp_send_json_success(
			array(
				'id'    => $id,
				'title' => get_the_title( $id ),
				'html'  => class_exists( 'PixCompress_Media' ) ? PixCompress_Media::instance()->controls_html( $id, 'details' ) : '',
			)
		);
	}

	public function handle_save_settings() {
		$this->guard( 'manage_options' );
		$raw = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		$saved = PixCompress_Settings::instance()->save( $raw );
		wp_send_json_success( $saved );
	}

	public function handle_library() {
		$this->guard();
		$page   = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'all';
		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/jpg' ),
			'posts_per_page' => 20,
			'paged'          => $page,
		);

		if ( $search ) {
			$args['s'] = $search;
		}

		if ( 'pending' === $status ) {
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_pixcompress_optimized',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_pixcompress_optimized',
					'value'   => '1',
					'compare' => '!=',
				),
			);
		} elseif ( 'optimized' === $status ) {
			$args['meta_key']   = '_pixcompress_optimized';
			$args['meta_value'] = '1';
		} elseif ( 'errors' === $status ) {
			$args['meta_query'] = array(
				array(
					'key'     => '_pixcompress_error',
					'compare' => 'EXISTS',
				),
			);
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$data   = get_post_meta( $post->ID, '_pixcompress_data', true );
			$items[] = array(
				'id'        => $post->ID,
				'title'     => $post->post_title ? $post->post_title : basename( get_attached_file( $post->ID ) ),
				'thumb'     => wp_get_attachment_image_url( $post->ID, 'thumbnail' ),
				'mime'      => get_post_mime_type( $post->ID ),
				'optimized' => ! empty( $data['optimized'] ),
				'error'     => (string) get_post_meta( $post->ID, '_pixcompress_error', true ),
				'saved'     => isset( $data['saved'] ) ? (int) $data['saved'] : 0,
				'percent'   => isset( $data['percent'] ) ? $data['percent'] : 0,
				'before'      => isset( $data['before'] ) ? (int) $data['before'] : 0,
				'after'       => isset( $data['after'] ) ? (int) $data['after'] : 0,
				'can_restore' => (bool) get_post_meta( $post->ID, PixCompress_Backup::META_KEY, true ),
				'size'        => (int) @filesize( get_attached_file( $post->ID ) ),
			);
		}

		wp_send_json_success(
			array(
				'items'      => $items,
				'page'       => $page,
				'pages'      => (int) $query->max_num_pages,
				'total'      => (int) $query->found_posts,
			)
		);
	}

	/**
	 * Stream the private original so admins can compare quality.
	 */
	public function handle_original() {
		$this->guard();
		$id   = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		$path = PixCompress_Backup::instance()->original_path( $id );
		if ( ! $id || ! $path || ! PixCompress_Backup::instance()->path_in_storage( $path ) ) {
			status_header( 404 );
			exit;
		}

		$mime = 'image/jpeg';
		$info = @getimagesize( $path );
		if ( ! empty( $info['mime'] ) ) {
			$mime = $info['mime'];
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( basename( $path ) ) . '"' );
		readfile( $path );
		exit;
	}

	public function handle_repair_images() {
		$this->guard();
		$result = PixCompress_Optimizer::instance()->repair_missing_images( 120 );
		wp_send_json_success(
			array(
				'message'  => sprintf(
					/* translators: 1: remapped count, 2: restored count */
					__( 'Repair finished. %1$d images remapped, %2$d restored from backup.', 'pixcompress' ),
					(int) $result['fixed'],
					(int) $result['restored']
				),
				'fixed'    => (int) $result['fixed'],
				'restored' => (int) $result['restored'],
				'skipped'  => (int) $result['skipped'],
			)
		);
	}

	public function handle_activate_license() {
		$this->guard( 'manage_options' );
		$key    = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
		$email  = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
		$result = PixCompress_License::instance()->activate( $key, $email );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message' => __( 'License saved. Image optimization already works on this site.', 'pixcompress' ),
				'license' => PixCompress_License::instance()->js_state(),
			)
		);
	}

	public function handle_deactivate_license() {
		$this->guard( 'manage_options' );
		PixCompress_License::instance()->deactivate();
		wp_send_json_success(
			array(
				'message' => __( 'License removed. Image optimization still works on this site.', 'pixcompress' ),
				'license' => PixCompress_License::instance()->js_state(),
			)
		);
	}

	public function handle_register() {
		$this->guard( 'manage_options' );
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$plan    = isset( $_POST['plan'] ) ? sanitize_key( wp_unslash( $_POST['plan'] ) ) : 'starter';
		$billing = isset( $_POST['billing'] ) ? sanitize_key( wp_unslash( $_POST['billing'] ) ) : 'monthly';
		$user    = wp_get_current_user();
		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name && $user && $user->display_name ) {
			$name = $user->display_name;
		}
		$result = PixCompress_License::instance()->register_account( $email, $name, $plan, $billing );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message'     => __( 'Registered. Your license key is on this page and in your email.', 'pixcompress' ),
				'license'     => PixCompress_License::instance()->js_state(),
				'license_key' => isset( $result['license_key'] ) ? $result['license_key'] : '',
			)
		);
	}

	public function handle_fetch_key() {
		$this->guard( 'manage_options' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			$stored = PixCompress_License::instance()->get();
			$email  = isset( $stored['email'] ) ? $stored['email'] : '';
		}
		$result = PixCompress_License::instance()->fetch_paid_key( $email );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message'     => __( 'Key found. Paste it above and click Activate if you want to attach this optional plan.', 'pixcompress' ),
				'license'     => PixCompress_License::instance()->js_state(),
				'license_key' => isset( $result['license_key'] ) ? $result['license_key'] : '',
			)
		);
	}

	public function handle_request_pro() {
		$this->guard( 'manage_options' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			$email = (string) get_option( 'admin_email' );
		}
		$user = wp_get_current_user();
		$name = $user && $user->display_name ? $user->display_name : '';
		$result = PixCompress_License::instance()->request_and_activate( $email, $name );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message'     => __( 'Pro key issued and activated on this site. Check your email for a copy of the key.', 'pixcompress' ),
				'license'     => PixCompress_License::instance()->js_state(),
				'license_key' => isset( $result['license_key'] ) ? $result['license_key'] : '',
			)
		);
	}
}
