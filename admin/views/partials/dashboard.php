<?php
/**
 * Dashboard view.
 *
 * @var string               $view
 * @var array<string,mixed>  $ifx_quota
 * @var array<string,mixed>  $pcx
 * @var array<string,string> $pcx_urls
 * @var bool                 $ifx_dash_pro
 * @var array<string,mixed>  $ifx_dash_state
 * @var string               $ifx_dash_plan
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$pcx_limit = ! empty( $ifx_quota['exhausted'] );
$pcx_circ  = 2 * M_PI * 54;
$pcx_sum   = $pcx['pending'] + $pcx['optimized'] + $pcx['errors'];
$pcx_arc   = static function ( $offset, $size ) use ( $pcx_circ ) {
	return sprintf( 'stroke-dasharray:%.2f %.2f;stroke-dashoffset:%.2f', $pcx_circ * $size / 100, $pcx_circ, -$pcx_circ * $offset / 100 );
};
$pcx_p1 = $pcx_sum ? $pcx['pending'] / $pcx_sum * 100 : 100;
$pcx_p2 = $pcx_sum ? $pcx['optimized'] / $pcx_sum * 100 : 0;
$pcx_p3 = $pcx_sum ? $pcx['errors'] / $pcx_sum * 100 : 0;
?>
<section class="pixcompress-view pcx-dash" id="pixcompress-dashboard" <?php echo 'dashboard' === $view ? '' : 'hidden'; ?>>

	<div class="pcx-grid-top">
		<article class="pcx-card pcx-summary">
			<header class="pcx-summary-head">
				<svg class="pcx-silk" viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true">
					<defs>
						<linearGradient id="pcx-silk-a" x1="0" y1="0" x2="1" y2="0">
							<stop offset="0" stop-color="#c4b5fd" stop-opacity="0"/>
							<stop offset="0.45" stop-color="#c4b5fd" stop-opacity="0.45"/>
							<stop offset="1" stop-color="#ede9fe" stop-opacity="0.95"/>
						</linearGradient>
						<linearGradient id="pcx-silk-b" x1="0" y1="0" x2="1" y2="0">
							<stop offset="0" stop-color="#fff" stop-opacity="0"/>
							<stop offset="1" stop-color="#fff" stop-opacity="0.35"/>
						</linearGradient>
					</defs>
					<path class="pcx-silk-1" fill="url(#pcx-silk-a)" d="M-20 130 C 140 118, 230 62, 340 52 C 450 42, 520 14, 640 -10 L640 130 Z"/>
					<path class="pcx-silk-2" fill="url(#pcx-silk-b)" d="M120 130 C 250 116, 330 84, 430 80 C 520 76, 580 44, 640 24 L640 130 Z"/>
					<path class="pcx-silk-3" fill="none" stroke="rgba(255,255,255,0.5)" stroke-width="1.6" d="M-60 122 C 120 104, 240 30, 360 24 C 470 18, 550 -6, 660 -20"/>
					<path class="pcx-silk-4" fill="none" stroke="rgba(255,255,255,0.3)" stroke-width="1.1" d="M0 128 C 170 112, 260 52, 380 46 C 490 40, 560 16, 660 -2"/>
				</svg>
				<span class="pcx-glass" aria-hidden="true">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.8"/><path d="M21 16l-5-5-9 9"/></svg>
				</span>
				<div class="pcx-summary-title">
					<h2><?php esc_html_e( 'Compression Summary', 'pixcompress' ); ?></h2>
					<p><?php esc_html_e( 'A quick overview of your image optimization results.', 'pixcompress' ); ?></p>
				</div>
			</header>

			<div class="pcx-summary-body">
				<div class="pcx-summary-left">
					<div class="pcx-bigstat">
						<strong id="stat-optimized-count"><?php echo esc_html( (string) $pcx['optimized'] ); ?></strong>
						<span><?php esc_html_e( 'images already compressed', 'pixcompress' ); ?></span>
					</div>
					<div class="pcx-size">
						<span><?php esc_html_e( 'Before', 'pixcompress' ); ?></span>
						<div class="pcx-track"><i id="bar-original" class="pcx-fill pcx-fill--before" style="width:<?php echo $pcx['before_raw'] ? '100' : '0'; ?>%"></i></div>
						<b id="stat-before-bytes"><?php echo esc_html( $pcx['before'] ); ?></b>
					</div>
					<div class="pcx-size">
						<span><?php esc_html_e( 'After', 'pixcompress' ); ?></span>
						<div class="pcx-track"><i id="bar-optimized" class="pcx-fill pcx-fill--after" style="width:<?php echo esc_attr( (string) $pcx['after_ratio'] ); ?>%"></i></div>
						<b id="stat-after-bytes"><?php echo esc_html( $pcx['after'] ); ?></b>
					</div>
					<div class="pcx-savestat">
						<strong id="stat-percent-saved"><?php echo esc_html( $pcx['saved_pct'] . '%' ); ?></strong>
						<span><?php esc_html_e( 'smaller after compression', 'pixcompress' ); ?></span>
						<em class="pcx-chip-saved">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
							<?php esc_html_e( 'Saved', 'pixcompress' ); ?> <b id="stat-saved"><?php echo esc_html( $pcx['saved'] ); ?></b>
						</em>
					</div>
				</div>

				<div class="pcx-summary-right">
					<div class="pcx-donut-row">
						<div class="pcx-donut">
							<svg class="pcx-donut-svg" viewBox="0 0 140 140" width="146" height="146" aria-hidden="true">
								<circle class="pcx-donut-track" cx="70" cy="70" r="54"/>
								<circle class="pcx-donut-seg pcx-seg-pending" id="donut-unoptimized" cx="70" cy="70" r="54" style="<?php echo esc_attr( $pcx_arc( 0, $pcx_p1 ) ); ?>"/>
								<circle class="pcx-donut-seg pcx-seg-ok" id="donut-optimized" cx="70" cy="70" r="54" style="<?php echo esc_attr( $pcx_arc( $pcx_p1, $pcx_p2 ) ); ?>"/>
								<circle class="pcx-donut-seg pcx-seg-err" id="donut-error" cx="70" cy="70" r="54" style="<?php echo esc_attr( $pcx_arc( $pcx_p1 + $pcx_p2, $pcx_p3 ) ); ?>"/>
							</svg>
							<div class="pcx-donut-center">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5b21b6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-9 9"/></svg>
								<strong id="stat-coverage"><?php echo esc_html( $pcx['coverage'] . '%' ); ?></strong>
								<small><?php esc_html_e( 'Library', 'pixcompress' ); ?><br><?php esc_html_e( 'Coverage', 'pixcompress' ); ?></small>
							</div>
						</div>
						<ul class="pcx-legend">
							<li><i class="pcx-dot pcx-dot--pending"></i><span><?php esc_html_e( 'Pending', 'pixcompress' ); ?></span><b id="stat-pending"><?php echo esc_html( (string) $pcx['pending'] ); ?></b></li>
							<li><i class="pcx-dot pcx-dot--ok"></i><span><?php esc_html_e( 'Compressed', 'pixcompress' ); ?></span><b id="stat-optimized"><?php echo esc_html( (string) $pcx['optimized'] ); ?></b></li>
							<li><i class="pcx-dot pcx-dot--err"></i><span><?php esc_html_e( 'Failed', 'pixcompress' ); ?></span><b id="stat-errors" class="is-err"><?php echo esc_html( (string) $pcx['errors'] ); ?></b></li>
						</ul>
					</div>
					<p class="pcx-coverage-pill">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="M22 17.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="M22 12.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></svg>
						<?php esc_html_e( 'Library coverage:', 'pixcompress' ); ?> <strong id="stat-coverage-copy"><?php echo esc_html( $pcx['coverage'] . '%' ); ?></strong>
					</p>
				</div>
			</div>
		</article>

		<article class="pcx-card pcx-license<?php echo $ifx_dash_pro ? ' is-active-plan' : ''; ?>">
			<header class="pcx-license-head">
				<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r="1" fill="#fff"/></svg>
				<h2><?php esc_html_e( 'License', 'pixcompress' ); ?></h2>
				<a href="<?php echo esc_url( $pcx_urls['license'] ); ?>"><?php esc_html_e( 'Manage Key', 'pixcompress' ); ?> <span aria-hidden="true">&rarr;</span></a>
			</header>
			<div class="pcx-license-body">
				<svg class="pcx-crown-mark" viewBox="0 0 64 56" aria-hidden="true">
					<defs><linearGradient id="pcx-crown-w" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ddd6fe"/><stop offset="1" stop-color="#c4b5fd"/></linearGradient></defs>
					<path fill="url(#pcx-crown-w)" d="M4 20l6-9 9 11 13-16 13 16 9-11 6 9-6 24H10z"/>
					<circle cx="10" cy="9" r="3.4" fill="#ddd6fe"/><circle cx="32" cy="5" r="3.4" fill="#ddd6fe"/><circle cx="54" cy="9" r="3.4" fill="#ddd6fe"/>
					<rect x="10" y="46" width="44" height="6" rx="3" fill="#c4b5fd"/>
				</svg>
				<span class="pcx-chip"><?php echo $ifx_dash_pro ? esc_html( $ifx_dash_plan ? $ifx_dash_plan : __( 'Premium', 'pixcompress' ) ) : esc_html__( 'Lite Plan', 'pixcompress' ); ?></span>
				<h3 id="pixcompress-plan-name"><?php echo $ifx_dash_pro ? esc_html( $ifx_dash_plan ? 'PixCompress ' . $ifx_dash_plan : __( 'PixCompress Pro', 'pixcompress' ) ) : ( $pcx_limit ? esc_html__( 'Lite limit used up', 'pixcompress' ) : esc_html__( 'Lite', 'pixcompress' ) ); ?></h3>
				<?php if ( $ifx_dash_pro ) : ?>
					<ul class="pcx-ticks">
						<?php if ( ! empty( $ifx_dash_state['billing'] ) ) : ?>
						<li><?php echo esc_html( sprintf( __( 'Billing: %s', 'pixcompress' ), PixCompress_Helpers::billing_label( (string) $ifx_dash_state['billing'] ) ) ); ?></li>
						<?php endif; ?>
						<li><?php esc_html_e( 'Unlimited images', 'pixcompress' ); ?></li>
						<?php if ( ! empty( $ifx_dash_state['expires'] ) ) : ?>
						<li><?php echo esc_html( sprintf( __( 'Expires %s', 'pixcompress' ), wp_date( get_option( 'date_format' ), (int) $ifx_dash_state['expires'] ) ) ); ?></li>
						<?php endif; ?>
					</ul>
					<a class="pcx-btn pcx-btn--primary pcx-btn--block" href="<?php echo esc_url( $pcx_urls['license'] ); ?>"><?php esc_html_e( 'Manage License', 'pixcompress' ); ?></a>
				<?php else : ?>
					<p><?php echo esc_html( $ifx_quota['message'] ); ?></p>
					<ul class="pcx-ticks">
						<li><?php esc_html_e( 'Plus: up to 3 websites', 'pixcompress' ); ?></li>
						<li><?php esc_html_e( 'Unlimited: up to 5 websites', 'pixcompress' ); ?></li>
					</ul>
					<a class="pcx-btn pcx-btn--primary pcx-btn--block" href="<?php echo esc_url( $ifx_quota['buy_url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 8l4.6 3.9L12 5l4.4 6.9L21 8l-1.9 10H4.9z"/><rect x="4.6" y="19" width="14.8" height="2" rx="1"/></svg>
						<?php esc_html_e( 'Get Premium to Continue', 'pixcompress' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</article>
	</div>

	<section class="pcx-card pcx-queue">
		<header class="pcx-card-head">
			<svg class="pcx-head-ico" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#5b21b6" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="M22 17.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="M22 12.65l-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></svg>
			<div>
				<h2><?php esc_html_e( 'Library Queue', 'pixcompress' ); ?></h2>
				<p><?php esc_html_e( 'Overview of your media library and compression status.', 'pixcompress' ); ?></p>
			</div>
			<a class="pcx-link" href="<?php echo esc_url( $pcx_urls['library'] ); ?>">
				<?php esc_html_e( 'Open List', 'pixcompress' ); ?>
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
			</a>
		</header>
		<div class="pcx-queue-row">
			<div class="pcx-qtiles">
				<div class="pcx-qtile pcx-qtile--lib">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#4c1d95" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-9 9"/></svg>
					<div><small><?php esc_html_e( 'In Library', 'pixcompress' ); ?></small><strong id="stat-media-total"><?php echo esc_html( (string) $pcx['total'] ); ?></strong></div>
				</div>
				<div class="pcx-qtile pcx-qtile--ok">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 5-5"/></svg>
					<div><small><?php esc_html_e( 'Compressed', 'pixcompress' ); ?></small><strong id="stat-media-optimized"><?php echo esc_html( (string) $pcx['optimized'] ); ?></strong></div>
				</div>
				<div class="pcx-qtile pcx-qtile--err">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
					<div><small><?php esc_html_e( 'Failures', 'pixcompress' ); ?></small><a id="stat-media-errors" href="<?php echo esc_url( $pcx_urls['library'] ); ?>"><?php echo esc_html( (string) $pcx['errors'] ); ?></a></div>
				</div>
			</div>
			<div class="pcx-qprogress">
				<span class="pcx-qpct" id="stat-media-percent-label"><?php echo esc_html( $pcx['coverage'] . '%' ); ?></span>
				<div class="pcx-track pcx-track--lg"><i id="bar-coverage" class="pcx-fill pcx-fill--after" style="width:<?php echo esc_attr( (string) $pcx['coverage'] ); ?>%"></i></div>
				<div class="pcx-qsizes">
					<div><small><?php esc_html_e( 'After', 'pixcompress' ); ?></small><strong id="stat-media-after"><?php echo esc_html( $pcx['after'] ); ?></strong></div>
					<div><small><?php esc_html_e( 'Before', 'pixcompress' ); ?></small><strong id="stat-media-before"><?php echo esc_html( $pcx['before'] ); ?></strong></div>
				</div>
			</div>
			<div class="pcx-qquality">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M8.5 13.5 7 22l5-2.6 5 2.6-1.5-8.5" fill="#fdba74" stroke="#ea580c" stroke-width="1.4" stroke-linejoin="round"/><circle cx="12" cy="9" r="6.2" fill="#fde68a" stroke="#f59e0b" stroke-width="1.5"/><path d="m12 5.8 1 2 2.2.3-1.6 1.5.4 2.2-2-1-2 1 .4-2.2-1.6-1.5 2.2-.3z" fill="#f59e0b"/></svg>
				<div>
					<small><?php esc_html_e( 'Quality', 'pixcompress' ); ?></small>
					<select id="pixcompress-level" class="pcx-select">
						<option value="visually_lossless"><?php esc_html_e( 'High fidelity', 'pixcompress' ); ?></option>
						<option value="balanced"><?php esc_html_e( 'Balanced', 'pixcompress' ); ?></option>
						<option value="smaller_files"><?php esc_html_e( 'Compact', 'pixcompress' ); ?></option>
					</select>
				</div>
			</div>
		</div>
		<p class="pcx-note">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
			<?php esc_html_e( 'You can compress or restore one file at a time from Media → Library.', 'pixcompress' ); ?>
		</p>
	</section>

	<section class="pcx-card pcx-folders">
		<svg class="pcx-folders-wave" viewBox="0 0 500 90" preserveAspectRatio="none" aria-hidden="true">
			<path class="pcx-fw-1" fill="rgba(16,185,129,0.07)" d="M0 90 C 120 80, 200 20, 320 30 C 420 38, 460 10, 500 0 L500 90 Z"/>
			<path class="pcx-fw-2" fill="rgba(16,185,129,0.06)" d="M80 90 C 200 84, 270 46, 370 52 C 440 56, 480 30, 500 22 L500 90 Z"/>
		</svg>
		<svg class="pcx-folders-ico" width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/><path d="M2 10h20"/></svg>
		<div class="pcx-folders-text">
			<h3><?php esc_html_e( 'Uploads Folder Images', 'pixcompress' ); ?></h3>
			<p><?php esc_html_e( 'Compress extra image files that sit inside the WordPress uploads directory. Theme and plugin files are never changed.', 'pixcompress' ); ?></p>
		</div>
		<button type="button" class="pcx-btn pcx-btn--green" id="pixcompress-choose-folders">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
			<?php esc_html_e( 'Select Folders', 'pixcompress' ); ?>
		</button>
	</section>

	<div class="pcx-actions" id="pixcompress-backups">
		<button type="button" class="pcx-btn pcx-btn--primary<?php echo $pcx_limit ? ' is-limit-cta' : ''; ?>" id="pixcompress-optimize-all">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 8l4.6 3.9L12 5l4.4 6.9L21 8l-1.9 10H4.9z"/><rect x="4.6" y="19" width="14.8" height="2" rx="1"/></svg>
			<span class="ifx-btn-label"><?php echo $pcx_limit ? esc_html__( 'Limit used up — Get Premium', 'pixcompress' ) : esc_html__( 'Compress Library', 'pixcompress' ); ?></span>
		</button>
		<button type="button" class="pcx-btn pcx-btn--ghost" id="pixcompress-pause" disabled>
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="5" width="14" height="14" rx="2"/></svg>
			<?php esc_html_e( 'Stop', 'pixcompress' ); ?>
		</button>
		<button type="button" class="pcx-btn pcx-btn--ghost" id="pixcompress-restore-all">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>
			<?php esc_html_e( 'Restore Backups', 'pixcompress' ); ?>
		</button>
		<button type="button" class="pcx-btn pcx-btn--ghost" id="pixcompress-repair-images">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
			<?php esc_html_e( 'Repair Missing Images', 'pixcompress' ); ?>
		</button>
		<p class="pcx-actions-note"><?php echo $pcx_limit ? esc_html__( 'Lite limit used up. Get Premium or activate a paid key to compress more images.', 'pixcompress' ) : esc_html( sprintf( __( 'Lite includes %d compressed images. Backups are kept so you can undo a file later.', 'pixcompress' ), (int) $ifx_quota['limit'] ) ); ?></p>
	</div>

	<div class="pixcompress-progress pcx-progress" id="pixcompress-progress" hidden>
		<div class="pixcompress-progress-bar"><i id="pixcompress-progress-fill"></i></div>
		<div class="pixcompress-progress-meta">
			<span id="pixcompress-progress-label"><?php esc_html_e( 'Ready', 'pixcompress' ); ?></span>
			<span id="pixcompress-progress-count">0 / 0</span>
		</div>
	</div>

	<section class="pcx-lower">
		<article class="pcx-card pcx-health">
			<svg class="pcx-headwave" viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true">
				<path class="pcx-hw-1" fill="rgba(16,185,129,0.08)" d="M60 0 C 120 30, 180 60, 300 40 L300 0 Z"/>
				<path class="pcx-hw-2" fill="rgba(16,185,129,0.06)" d="M140 0 C 190 22, 240 46, 300 64 L300 0 Z"/>
			</svg>
			<header class="pcx-card-head">
				<svg class="pcx-head-ico" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>
				<div>
					<h2><?php esc_html_e( 'Health Check', 'pixcompress' ); ?></h2>
					<p><?php esc_html_e( 'Check if everything is set up correctly for optimal compression.', 'pixcompress' ); ?></p>
				</div>
				<span class="pcx-okdot" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m6 12 4 4 8-8"/></svg></span>
			</header>
			<ul class="pcx-health" id="pixcompress-health">
				<li id="health-engine"><?php esc_html_e( 'Checking image engine…', 'pixcompress' ); ?></li>
				<li id="health-webp"><?php esc_html_e( 'Checking WebP…', 'pixcompress' ); ?></li>
				<li id="health-uploads"><?php esc_html_e( 'Checking uploads folder…', 'pixcompress' ); ?></li>
				<li id="health-backup"><?php esc_html_e( 'Checking backups…', 'pixcompress' ); ?></li>
				<li id="health-auto"><?php esc_html_e( 'Checking auto-optimize…', 'pixcompress' ); ?></li>
			</ul>
		</article>

		<article class="pcx-card pcx-activity" id="pixcompress-activity">
			<svg class="pcx-headwave" viewBox="0 0 300 80" preserveAspectRatio="none" aria-hidden="true">
				<path class="pcx-hw-1" fill="rgba(139,92,246,0.08)" d="M40 0 C 110 34, 190 58, 300 44 L300 0 Z"/>
				<path class="pcx-hw-2" fill="rgba(139,92,246,0.06)" d="M150 0 C 200 24, 250 44, 300 60 L300 0 Z"/>
			</svg>
			<header class="pcx-card-head">
				<svg class="pcx-head-ico" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#5b21b6" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12h4l3-8 4 16 3-8h6"/></svg>
				<div>
					<h2><?php esc_html_e( 'Activity Log', 'pixcompress' ); ?></h2>
					<p><?php esc_html_e( 'See real-time optimization activity and results.', 'pixcompress' ); ?></p>
				</div>
			</header>
			<div class="pcx-empty" id="pixcompress-activity-empty">
				<svg class="pcx-empty-art" width="96" height="78" viewBox="0 0 96 78" fill="none" aria-hidden="true">
					<rect x="20" y="16" width="50" height="40" rx="9" transform="rotate(-10 45 36)" fill="#ede9fe" stroke="#c4b5fd" stroke-width="2"/>
					<rect x="26" y="24" width="52" height="42" rx="9" fill="#f5f3ff" stroke="#8b5cf6" stroke-width="2.4"/>
					<circle cx="40" cy="37" r="4" fill="#a78bfa"/>
					<path d="M30 60l13-13 8 7 10-11 15 17" stroke="#8b5cf6" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
					<g class="pcx-sparks" stroke="#7c3aed" stroke-width="2.6" stroke-linecap="round">
						<path class="pcx-spark-1" d="M79 13l2-7"/>
						<path class="pcx-spark-2" d="M85 19l7-3"/>
						<path class="pcx-spark-3" d="M86 28l7 1"/>
					</g>
				</svg>
				<strong><?php esc_html_e( 'No activity yet', 'pixcompress' ); ?></strong>
				<p><?php esc_html_e( 'Start an optimization to see each image here.', 'pixcompress' ); ?></p>
				<button type="button" class="pcx-btn pcx-btn--outline" id="pixcompress-log-start">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l12.5-7.5z"/></svg>
					<?php esc_html_e( 'Start Optimization', 'pixcompress' ); ?>
				</button>
			</div>
			<ol class="pcx-log" id="pixcompress-log" hidden></ol>
		</article>
	</section>
</section>
