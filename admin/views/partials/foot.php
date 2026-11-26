<?php
/**
 * Shared footer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<footer class="pcx-foot">
	<span><strong><?php echo esc_html( PIXCOMPRESS_NAME ); ?></strong> &mdash; <?php esc_html_e( 'Image Compression for WordPress', 'pixcompress' ); ?></span>
	<span class="pcx-foot-right">
		<span><?php esc_html_e( 'Developed by', 'pixcompress' ); ?> <b>Sk Sirajul Ali (IT Solution Spot)</b></span>
		<i class="pcx-foot-sep" aria-hidden="true"></i>
		<a href="https://licence.itsolutionspot.com" target="_blank" rel="noopener noreferrer">
			https://licence.itsolutionspot.com
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
		</a>
		<span class="pcx-ver">v<?php echo esc_html( PIXCOMPRESS_VERSION ); ?></span>
	</span>
</footer>
