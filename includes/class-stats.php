<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregated library stats for the dashboard.
 */
class PixCompress_Stats {

	const OPTION = 'pixcompress_stats';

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
	 * Cached stats, rebuilding if empty.
	 *
	 * @return array<string, mixed>
	 */
	public function get() {
		$stats = get_option( self::OPTION, array() );
		if ( empty( $stats ) || ! is_array( $stats ) ) {
			$stats = $this->rebuild();
		}
		return wp_parse_args(
			$stats,
			array(
				'total'         => 0,
				'optimized'     => 0,
				'pending'       => 0,
				'errors'        => 0,
				'saved'         => 0,
				'before'        => 0,
				'after'         => 0,
				'percent_saved' => 0,
				'updated'       => 0,
				'coverage'      => 0,
			)
		);
	}

	/**
	 * Mime types PixCompress can compress.
	 *
	 * @return string[]
	 */
	private function mimes() {
		return array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/jpg' );
	}

	/**
	 * Count attachments matching args without loading every ID.
	 *
	 * @param array<string, mixed> $extra Extra WP_Query args.
	 * @return int
	 */
	private function count_images( $extra = array() ) {
		$args  = array_merge(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => $this->mimes(),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'suppress_filters'       => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			),
			$extra
		);
		$query = new WP_Query( $args );
		return (int) $query->found_posts;
	}

	/**
	 * Recount media library images without loading every attachment into memory.
	 *
	 * @return array<string, mixed>
	 */
	public function rebuild() {
		$total     = $this->count_images();
		$optimized = $this->count_images(
			array(
				'meta_key'   => '_pixcompress_optimized',
				'meta_value' => '1',
			)
		);

		global $wpdb;
		$saved = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_pixcompress_saved'
			)
		);
		$before = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_pixcompress_before'
			)
		);
		$after = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_pixcompress_after'
			)
		);
		$errors = $this->count_images(
			array(
				'meta_query' => array(
					array(
						'key'     => '_pixcompress_error',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		if ( $before <= 0 && $saved > 0 ) {
			$before = $saved + $after;
		}

		$stats = array(
			'total'         => $total,
			'optimized'     => $optimized,
			'pending'       => max( 0, $total - $optimized ),
			'errors'        => $errors,
			'saved'         => $saved,
			'before'        => $before,
			'after'         => $after,
			'percent_saved' => $before > 0 ? (int) round( ( max( 0, $before - $after ) / $before ) * 100 ) : 0,
			'updated'       => time(),
			'coverage'      => $total > 0 ? (int) round( ( $optimized / $total ) * 100 ) : 0,
		);

		update_option( self::OPTION, $stats, false );
		return $stats;
	}

	/**
	 * Live bump after one successful library optimize (full rebuild runs at the end).
	 *
	 * @param int $before Bytes before.
	 * @param int $after  Bytes after.
	 */
	public function on_optimized( $before, $after ) {
		$stats = $this->get();
		$stats['optimized']     = (int) $stats['optimized'] + 1;
		$stats['pending']       = max( 0, (int) $stats['total'] - (int) $stats['optimized'] );
		$stats['saved']         = (int) $stats['saved'] + max( 0, (int) $before - (int) $after );
		$stats['before']        = (int) $stats['before'] + (int) $before;
		$stats['after']         = (int) $stats['after'] + (int) $after;
		$stats['percent_saved'] = $stats['before'] > 0 ? (int) round( ( max( 0, $stats['before'] - $stats['after'] ) / $stats['before'] ) * 100 ) : 0;
		$stats['coverage']      = $stats['total'] > 0 ? (int) round( ( $stats['optimized'] / $stats['total'] ) * 100 ) : 0;
		$stats['updated']       = time();
		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Live bump after a failed optimize.
	 */
	public function on_error() {
		$stats           = $this->get();
		$stats['errors'] = (int) $stats['errors'] + 1;
		$stats['updated'] = time();
		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Attachment IDs that still need optimization.
	 *
	 * @param int $limit Max IDs.
	 * @return int[]
	 */
	public function pending_ids( $limit = 250 ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => $this->mimes(),
				'posts_per_page'         => absint( $limit ),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'update_post_term_cache' => false,
				'meta_query'             => array(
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
				),
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * All restorable optimized IDs.
	 *
	 * @param int $limit Max IDs.
	 * @return int[]
	 */
	public function optimized_ids( $limit = 250 ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => $this->mimes(),
				'posts_per_page'         => absint( $limit ),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'meta_key'               => '_pixcompress_optimized',
				'meta_value'             => '1',
			)
		);
		return array_map( 'intval', $query->posts );
	}
}
