<?php
/**
 * Shared header, run bar, and Lite limit banner.
 *
 * @var string               $view
 * @var array<string,mixed>  $ifx_quota
 * @var array<string,string> $pcx_urls
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$pcx_limit = ! empty( $ifx_quota['exhausted'] );
?>
<div class="pcx-scene" aria-hidden="true">
	<span class="pcx-blob pcx-blob--tr"></span>
	<span class="pcx-blob pcx-blob--mr"></span>
	<svg class="pcx-floor" viewBox="0 0 600 220" preserveAspectRatio="none">
		<defs>
			<linearGradient id="pcx-floor-a" x1="0" y1="0" x2="1" y2="1">
				<stop offset="0" stop-color="#c4b5fd" stop-opacity="0.75"/>
				<stop offset="1" stop-color="#8b5cf6" stop-opacity="0.35"/>
			</linearGradient>
			<linearGradient id="pcx-floor-b" x1="0" y1="0" x2="1" y2="0">
				<stop offset="0" stop-color="#a78bfa" stop-opacity="0.55"/>
				<stop offset="1" stop-color="#ede9fe" stop-opacity="0"/>
			</linearGradient>
		</defs>
		<path class="pcx-floor-1" fill="url(#pcx-floor-a)" d="M0 70 C 90 60, 150 120, 240 150 C 330 180, 420 175, 600 220 L0 220 Z"/>
		<path class="pcx-floor-2" fill="url(#pcx-floor-b)" d="M0 120 C 120 110, 200 170, 320 190 C 420 205, 500 200, 600 220 L0 220 Z"/>
	</svg>
</div>

<header class="pcx-appbar">
	<a class="pcx-brand" href="<?php echo esc_url( $pcx_urls['dashboard'] ); ?>">
		<span class="pcx-logo" aria-hidden="true">
			<img src="<?php echo esc_url( PIXCOMPRESS_URL . 'assets/icon-256x256.png' ); ?>" alt="" width="46" height="46">
		</span>
		<span class="pcx-brand-text">
			<strong><?php echo esc_html( PIXCOMPRESS_NAME ); ?></strong>
			<small><?php esc_html_e( 'Image Compression for WordPress', 'pixcompress' ); ?></small>
		</span>
	</a>
	<span class="pcx-ver">v<?php echo esc_html( PIXCOMPRESS_VERSION ); ?></span>
	<nav class="pcx-nav ifx-topnav" aria-label="<?php echo esc_attr( PIXCOMPRESS_NAME ); ?>">
		<a class="<?php echo 'dashboard' === $view ? 'is-active' : ''; ?>" data-ifx-view="dashboard" href="<?php echo esc_url( $pcx_urls['dashboard'] ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5L12 4l9 7.5"/><path d="M5.5 10v10h4.5v-6h4v6h4.5V10"/></svg>
			<?php esc_html_e( 'Dashboard', 'pixcompress' ); ?>
		</a>
		<a class="<?php echo 'library' === $view ? 'is-active' : ''; ?>" data-ifx-view="library" href="<?php echo esc_url( $pcx_urls['library'] ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-9 9"/></svg>
			<?php esc_html_e( 'Library', 'pixcompress' ); ?>
		</a>
		<a data-ifx-scroll="pixcompress-backups" href="<?php echo esc_url( $pcx_urls['dashboard'] . '#pixcompress-backups' ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8v-13"/><path d="M4.5 12c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8"/></svg>
			<?php esc_html_e( 'Backups', 'pixcompress' ); ?>
		</a>
		<a data-ifx-scroll="pixcompress-activity" href="<?php echo esc_url( $pcx_urls['dashboard'] . '#pixcompress-activity' ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12h4l3-8 4 16 3-8h6"/></svg>
			<?php esc_html_e( 'Activity', 'pixcompress' ); ?>
		</a>
		<span class="pcx-nav-sep" aria-hidden="true"></span>
		<a class="<?php echo 'settings' === $view ? 'is-active' : ''; ?>" data-ifx-view="settings" href="<?php echo esc_url( $pcx_urls['settings'] ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
			<?php esc_html_e( 'Settings', 'pixcompress' ); ?>
		</a>
	</nav>
</header>

<div class="pixcompress-toast" id="pixcompress-toast" hidden></div>
<div class="pixcompress-runbar" id="pixcompress-runbar" hidden>
	<div class="pixcompress-runbar-copy">
		<strong id="pixcompress-runbar-label"><?php esc_html_e( 'Compression is still running.', 'pixcompress' ); ?></strong>
		<span id="pixcompress-runbar-count">0 / 0</span>
	</div>
	<div class="pixcompress-progress-bar"><i id="pixcompress-runbar-fill"></i></div>
	<button type="button" class="pixcompress-btn pixcompress-btn-blue" id="pixcompress-runbar-stop"><?php esc_html_e( 'Stop', 'pixcompress' ); ?></button>
</div>

<div id="pixcompress-upgrade" class="pcx-banner<?php echo $pcx_limit ? ' is-limit' : ''; ?>"<?php echo empty( $ifx_quota['show'] ) ? ' hidden' : ''; ?>>
	<span class="pcx-banner-ico" aria-hidden="true">
		<svg width="28" height="28" viewBox="0 0 24 24"><defs><linearGradient id="pcx-crown-o" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fdba74"/><stop offset="1" stop-color="#f97316"/></linearGradient></defs><path fill="url(#pcx-crown-o)" d="M2 9l2.4-3.6 3.4 4.2L12 3l4.2 6.6 3.4-4.2L22 9l-2.2 9.4H4.2z"/><circle cx="4.4" cy="4.6" r="1.5" fill="#fb923c"/><circle cx="12" cy="2.6" r="1.5" fill="#fb923c"/><circle cx="19.6" cy="4.6" r="1.5" fill="#fb923c"/><rect x="4.2" y="19.2" width="15.6" height="2.4" rx="1.2" fill="#ea580c"/></svg>
	</span>
	<div class="pcx-banner-text">
		<strong class="pixcompress-upgrade-title"><?php echo $pcx_limit ? esc_html__( 'Lite limit used up. Get Premium to keep compressing.', 'pixcompress' ) : esc_html( $ifx_quota['title'] ); ?></strong>
		<p class="pixcompress-upgrade-copy"><?php echo esc_html( $ifx_quota['message'] ); ?></p>
		<?php if ( empty( $ifx_quota['paid'] ) || $pcx_limit ) : ?>
		<div class="pcx-meter" aria-hidden="true"><i id="pixcompress-quota-fill" style="width:<?php echo esc_attr( (string) (int) $ifx_quota['percent'] ); ?>%"></i></div>
		<?php endif; ?>
	</div>
	<div class="pcx-banner-actions">
		<a class="pcx-btn pcx-btn--primary" id="pixcompress-upgrade-buy" href="<?php echo esc_url( $ifx_quota['buy_url'] ); ?>" target="_blank" rel="noopener noreferrer">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 8l4.6 3.9L12 5l4.4 6.9L21 8l-1.9 10H4.9z"/><rect x="4.6" y="19" width="14.8" height="2" rx="1"/></svg>
			<span class="ifx-btn-label"><?php echo $pcx_limit ? esc_html__( 'Get Premium', 'pixcompress' ) : esc_html__( 'Upgrade', 'pixcompress' ); ?></span>
		</a>
		<a class="pcx-btn pcx-btn--light" href="<?php echo esc_url( $ifx_quota['license_url'] ); ?>">
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r="1" fill="currentColor"/></svg>
			<?php esc_html_e( 'Activate Key', 'pixcompress' ); ?>
		</a>
	</div>
</div>
