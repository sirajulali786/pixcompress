<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : PixCompress_Admin::slug( 'dashboard' );
$view = 'dashboard';
if ( PixCompress_Admin::is_screen( 'library', $page ) ) {
	$view = 'library';
} elseif ( PixCompress_Admin::is_screen( 'settings', $page ) ) {
	$view = 'settings';
} elseif ( PixCompress_Admin::is_screen( 'license', $page ) ) {
	$view = 'license';
}
$ifx_license = PixCompress_License::instance();
$ifx_store = $ifx_license->store_cache();
$ifx_quota = $ifx_license->quota_status();
$ifx_dash_pro   = $ifx_license->is_pro();
$ifx_dash_state = $ifx_license->js_state();
$ifx_dash_plan  = ! empty( $ifx_dash_state['plan'] ) ? PixCompress_Helpers::attached_plan_label( (string) $ifx_dash_state['plan'] ) : '';
$pcx_stats = PixCompress_Stats::instance()->get();
$pcx = array(
	'total'      => (int) $pcx_stats['total'],
	'optimized'  => (int) $pcx_stats['optimized'],
	'pending'    => max( 0, (int) $pcx_stats['total'] - (int) $pcx_stats['optimized'] - (int) $pcx_stats['errors'] ),
	'errors'     => (int) $pcx_stats['errors'],
	'before_raw' => (int) $pcx_stats['before'],
	'before'     => PixCompress_Helpers::format_bytes( (int) $pcx_stats['before'] ),
	'after'      => PixCompress_Helpers::format_bytes( (int) $pcx_stats['after'] ),
	'saved'      => PixCompress_Helpers::format_bytes( (int) $pcx_stats['saved'] ),
	'saved_pct'  => (int) $pcx_stats['percent_saved'],
	'coverage'   => (int) $pcx_stats['coverage'],
	'after_ratio' => (int) $pcx_stats['before'] > 0 ? (int) round( (int) $pcx_stats['after'] / (int) $pcx_stats['before'] * 100 ) : 0,
);
$pcx_urls = array();
foreach ( array( 'dashboard', 'library', 'settings', 'license' ) as $pcx_screen ) {
	$pcx_urls[ $pcx_screen ] = admin_url( 'admin.php?page=' . PixCompress_Admin::slug( $pcx_screen ) );
}
?>
<div class="wrap pixcompress-wrap pcx" data-view="<?php echo esc_attr( $view ); ?>">
	<h1 class="pixcompress-admin-title"><?php echo esc_html( PIXCOMPRESS_NAME ); ?></h1>
	<?php require PIXCOMPRESS_DIR . 'admin/views/partials/top.php'; ?>
	<?php require PIXCOMPRESS_DIR . 'admin/views/partials/dashboard.php'; ?>

	<div id="pixcompress-folder-modal" class="pixcompress-modal" hidden>
		<div class="pixcompress-modal-card">
			<header>
				<h2><?php esc_html_e( 'Select folders to optimize', 'pixcompress' ); ?></h2>
				<button type="button" class="pixcompress-modal-close" id="pixcompress-folder-close" aria-label="<?php esc_attr_e( 'Close', 'pixcompress' ); ?>">×</button>
			</header>
			<p><?php esc_html_e( 'PixCompress compresses images inside the uploads directory only. Theme and plugin folders are never written to.', 'pixcompress' ); ?></p>
			<div id="pixcompress-folder-list" class="pixcompress-folder-list"></div>
			<footer>
				<button type="button" class="pixcompress-btn pixcompress-btn-navy" id="pixcompress-folder-save"><?php esc_html_e( 'Save folders', 'pixcompress' ); ?></button>
				<button type="button" class="pixcompress-btn pixcompress-btn-green" id="pixcompress-folder-run"><?php esc_html_e( 'Optimize selected folders', 'pixcompress' ); ?></button>
			</footer>
		</div>
	</div>

	<section class="pixcompress-view" id="pixcompress-license" <?php echo 'license' === $view ? '' : 'hidden'; ?>>
		<?php
		$ifx_license = PixCompress_License::instance();
		$ifx_pro     = $ifx_license->is_pro();
		$ifx_state   = $ifx_license->js_state();
		$ifx_plan    = ! empty( $ifx_state['plan'] ) ? PixCompress_Helpers::attached_plan_label( (string) $ifx_state['plan'] ) : '';
		$ifx_bill    = ! empty( $ifx_state['billing'] ) ? (string) $ifx_state['billing'] : '';
		$ifx_email   = ! empty( $ifx_state['email'] ) ? (string) $ifx_state['email'] : (string) get_option( 'admin_email' );
		$ifx_current_id = '';
		if ( $ifx_pro ) {
			$ifx_current_id = ! empty( $ifx_state['plan'] ) ? sanitize_key( (string) $ifx_state['plan'] ) : 'starter';
			if ( 'lifetime' === $ifx_current_id ) {
				$ifx_current_id = 'infinite';
			}
		}
		$ifx_cycle      = ( 'yearly' === $ifx_bill ) ? 'yearly' : 'monthly';
		$ifx_has_subs = ! empty( $ifx_store['billing_toggle'] );
		$ifx_plans    = ( isset( $ifx_store['plans'] ) && is_array( $ifx_store['plans'] ) ) ? $ifx_store['plans'] : array();
		$ifx_money   = static function ( $n ) {
			$n = (float) $n;
			return ( $n == floor( $n ) ) ? number_format( $n, 0 ) : number_format( $n, 2 );
		};
		$ifx_pay_base = ! empty( $ifx_store['checkout_url'] ) ? $ifx_store['checkout_url'] : 'https://licence.itsolutionspot.com/index.php?r=checkout';
		$ifx_signup   = ! empty( $ifx_store['signup_url'] ) ? $ifx_store['signup_url'] : 'https://licence.itsolutionspot.com/index.php?r=signup';
		$ifx_account  = ! empty( $ifx_store['account_url'] ) ? $ifx_store['account_url'] : 'https://licence.itsolutionspot.com/index.php?r=account';
		$ifx_price    = isset( $ifx_store['price'] ) ? (float) $ifx_store['price'] : 45;
		$ifx_show     = $ifx_money( $ifx_price );
		$ifx_renew    = add_query_arg(
			array(
				'product' => 'pixcompress',
				'plan'    => ! empty( $ifx_state['plan'] ) ? $ifx_state['plan'] : 'infinite',
				'billing' => $ifx_bill ? $ifx_bill : 'monthly',
			),
			'https://licence.itsolutionspot.com/index.php?r=checkout'
		);
		?>
		<header class="pixcompress-page-head">
			<p class="pixcompress-kicker"><?php echo esc_html( PIXCOMPRESS_NAME ); ?></p>
			<h2><?php esc_html_e( 'License', 'pixcompress' ); ?></h2>
			<p class="pixcompress-lede"><?php echo esc_html( sprintf( __( 'Lite compresses %d images on this site. Plus covers up to 3 websites and Unlimited covers up to 5. Premium keys are issued only after payment is confirmed on the PixCompress site.', 'pixcompress' ), PixCompress_License::instance()->free_limit() ) ); ?></p>
		</header>
		<article class="pixcompress-card pixcompress-license-card">
			<div class="pixcompress-license-status">
				<span class="pixcompress-pill <?php echo $ifx_pro ? 'is-pro' : 'is-free'; ?>" id="pixcompress-license-status"><?php echo $ifx_pro ? esc_html( $ifx_plan ? sprintf( __( '%s active', 'pixcompress' ), $ifx_plan ) : __( 'Plan active', 'pixcompress' ) ) : esc_html__( 'Lite', 'pixcompress' ); ?></span>
				<div>
					<strong id="pixcompress-plan-label"><?php echo $ifx_pro ? esc_html( $ifx_plan ? 'PixCompress ' . $ifx_plan : __( 'PixCompress Pro', 'pixcompress' ) ) : esc_html( sprintf( __( 'Lite · %1$d of %2$d images used', 'pixcompress' ), PixCompress_License::instance()->used_count(), PixCompress_License::instance()->free_limit() ) ); ?></strong>
					<p>
						<?php esc_html_e( 'Key:', 'pixcompress' ); ?>
						<code id="pixcompress-license-masked"><?php echo esc_html( ! empty( $ifx_state['key_masked'] ) ? $ifx_state['key_masked'] : '—' ); ?></code>
					</p>
					<?php if ( $ifx_pro && ! empty( $ifx_state['expires'] ) ) : ?>
					<p id="pixcompress-license-expiry"><?php echo esc_html( sprintf( __( '%1$s plan · expires %2$s', 'pixcompress' ), $ifx_plan ? $ifx_plan : ( $ifx_bill ? ucfirst( $ifx_bill ) : __( 'Active', 'pixcompress' ) ), wp_date( get_option( 'date_format' ), (int) $ifx_state['expires'] ) ) ); ?></p>
					<?php elseif ( ! $ifx_pro && 'expired' === $ifx_state['status'] ) : ?>
					<p id="pixcompress-license-expiry"><?php esc_html_e( 'This optional plan has expired. Local optimization still works.', 'pixcompress' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $ifx_state['last_error'] ) ) : ?>
				<p class="pixcompress-license-error"><?php echo esc_html( $ifx_state['last_error'] ); ?></p>
			<?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<label class="pixcompress-license-label" for="pixcompress-license-email"><?php esc_html_e( 'Account email', 'pixcompress' ); ?></label>
			<input type="email" id="pixcompress-license-email" class="pixcompress-license-input" autocomplete="email" placeholder="you@example.com" value="<?php echo esc_attr( ! empty( $ifx_state['email'] ) ? $ifx_state['email'] : '' ); ?>">
			<label class="pixcompress-license-label" for="pixcompress-license-key"><?php esc_html_e( 'License key', 'pixcompress' ); ?></label>
			<div class="pixcompress-license-row">
				<input type="text" id="pixcompress-license-key" class="pixcompress-license-input" autocomplete="off" spellcheck="false" placeholder="PIXC-XXXXX-XXXXX-XXXXX-XXXXX" value="">
				<button type="button" class="pixcompress-btn pixcompress-btn-navy" id="pixcompress-activate"><?php esc_html_e( 'Activate', 'pixcompress' ); ?></button>
				<button type="button" class="pixcompress-btn pixcompress-btn-ghost" id="pixcompress-deactivate"><?php esc_html_e( 'Deactivate', 'pixcompress' ); ?></button>
			</div>
			<div class="pixcompress-license-row pixcompress-license-row--actions">
				<a class="pixcompress-btn pixcompress-btn-navy" href="<?php echo esc_url( $ifx_signup ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Signup', 'pixcompress' ); ?></a>
				<a class="pixcompress-btn pixcompress-btn-ghost" href="<?php echo esc_url( $ifx_account ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'My account', 'pixcompress' ); ?></a>
			</div>
			<?php endif; ?>
			<ul class="pixcompress-license-points">
				<li><?php esc_html_e( 'A license is optional. Compress library works after you activate this plugin.', 'pixcompress' ); ?></li>
				<li><?php esc_html_e( 'Buy Plus or Unlimited only on the PixCompress website. A key is created after payment is confirmed — not before.', 'pixcompress' ); ?></li>
				<li><?php esc_html_e( 'A key works only for the account email that owns it. Another user cannot activate the same key.', 'pixcompress' ); ?></li>
			</ul>
			<?php
			if ( current_user_can( 'manage_options' ) ) :
				if ( $ifx_plans ) :
					?>
			<div class="ifx-plans" id="ifx-plans" data-cycle="<?php echo esc_attr( $ifx_cycle ); ?>">
				<?php if ( $ifx_has_subs ) : ?>
				<div class="ifx-bill">
					<button type="button" class="<?php echo 'yearly' !== $ifx_cycle ? 'is-active' : ''; ?>" data-bill="monthly"><?php esc_html_e( 'Monthly', 'pixcompress' ); ?></button>
					<button type="button" class="<?php echo 'yearly' === $ifx_cycle ? 'is-active' : ''; ?>" data-bill="yearly"><?php esc_html_e( 'Yearly', 'pixcompress' ); ?></button>
					<span class="ifx-bill-note"><?php esc_html_e( 'Yearly = 2 months free', 'pixcompress' ); ?></span>
				</div>
				<?php endif; ?>
				<div class="ifx-plan-grid">
					<?php
					foreach ( $ifx_plans as $plan ) :
						$id        = isset( $plan['id'] ) ? (string) $plan['id'] : '';
						$featured  = ! empty( $plan['badge'] );
						$is_free   = ! empty( $plan['is_free'] );
						$is_life   = ( 'lifetime' === $id );
						$is_current = ( $ifx_current_id && $ifx_current_id === $id );
						$m_price   = $is_life ? (float) $plan['price'] : (float) $plan['monthly_price'];
						$y_price   = $is_life ? (float) $plan['price'] : (float) $plan['yearly_price'];
						$features  = isset( $plan['features'] ) && is_array( $plan['features'] ) ? $plan['features'] : array();
						$card_class = 'ifx-plan-card';
						if ( $featured ) {
							$card_class .= ' is-featured';
						}
						if ( $is_life ) {
							$card_class .= ' is-lifetime';
						}
						if ( $is_current ) {
							$card_class .= ' is-current';
						}
						?>
					<article class="<?php echo esc_attr( $card_class ); ?>">
						<?php if ( $is_current ) : ?>
						<p class="ifx-plan-badge ifx-plan-badge--current"><?php esc_html_e( 'Current plan', 'pixcompress' ); ?></p>
						<?php elseif ( ! empty( $plan['badge'] ) ) : ?>
						<p class="ifx-plan-badge"><?php echo esc_html( $plan['badge'] ); ?></p>
						<?php endif; ?>
						<h3><?php echo esc_html( PixCompress_Helpers::plan_label( $id ) ? PixCompress_Helpers::plan_label( $id ) : $plan['name'] ); ?></h3>
						<?php if ( $is_life ) : ?>
						<p class="ifx-plan-price">$<?php echo esc_html( $ifx_money( $m_price ) ); ?><small><?php esc_html_e( ' once', 'pixcompress' ); ?></small></p>
						<p class="ifx-plan-sub"><?php echo esc_html( $plan['subtitle'] ); ?></p>
						<?php elseif ( $is_free ) : ?>
						<p class="ifx-plan-price">$<?php echo esc_html( $ifx_money( $m_price ) ); ?><small><?php esc_html_e( '/month', 'pixcompress' ); ?></small></p>
						<p class="ifx-plan-sub"><?php echo esc_html( $plan['subtitle'] ); ?></p>
						<?php else : ?>
						<p class="ifx-plan-price ifx-monthly">$<?php echo esc_html( $ifx_money( $m_price ) ); ?><small><?php esc_html_e( '/month', 'pixcompress' ); ?></small></p>
						<p class="ifx-plan-price ifx-yearly">$<?php echo esc_html( $ifx_money( $y_price ) ); ?><small><?php esc_html_e( '/month', 'pixcompress' ); ?></small></p>
						<p class="ifx-plan-sub ifx-yearly"><?php esc_html_e( 'Billed yearly · expires after 1 year', 'pixcompress' ); ?></p>
						<p class="ifx-plan-sub ifx-monthly"><?php echo esc_html( $plan['subtitle'] ? $plan['subtitle'] : __( 'Expires after 1 month', 'pixcompress' ) ); ?></p>
						<?php endif; ?>
						<?php if ( $is_current ) : ?>
						<span class="pixcompress-btn pixcompress-btn-navy ifx-plan-cta is-current-cta"><?php esc_html_e( 'Active now', 'pixcompress' ); ?></span>
						<?php else : ?>
						<a class="pixcompress-btn pixcompress-btn-navy ifx-plan-cta" href="<?php echo esc_url( $ifx_signup ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Signup', 'pixcompress' ); ?></a>
						<?php endif; ?>
						<ul>
							<?php foreach ( $features as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
							<?php endforeach; ?>
						</ul>
					</article>
					<?php endforeach; ?>
				</div>
				<p class="ifx-plans-help"><?php esc_html_e( 'Lite has a free image cap. Plus and Unlimited unlock more websites after payment is confirmed on the PixCompress site.', 'pixcompress' ); ?></p>
			</div>
					<?php
				else :
					?>
			<div class="pixcompress-license-getpro">
				<h3><?php esc_html_e( 'Optional author plans', 'pixcompress' ); ?></h3>
				<p><?php esc_html_e( 'PixCompress already works on this site. Visit the author website only if you want a paid support plan.', 'pixcompress' ); ?></p>
				<p>
					<a class="pixcompress-btn pixcompress-btn-navy" href="<?php echo esc_url( $ifx_signup ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Signup', 'pixcompress' ); ?></a>
				</p>
			</div>
					<?php
				endif;
			endif;
			?>
		</article>
	</section>

	<section class="pixcompress-view" id="pixcompress-library" <?php echo 'library' === $view ? '' : 'hidden'; ?>>
		<header class="pixcompress-page-head">
			<p class="pixcompress-kicker"><?php echo esc_html( PIXCOMPRESS_NAME ); ?></p>
			<h2><?php esc_html_e( 'Image Library', 'pixcompress' ); ?></h2>
		</header>
		<div class="pixcompress-toolbar">
			<div class="pixcompress-seg" id="pixcompress-filter">
				<button type="button" class="is-active" data-status="all"><?php esc_html_e( 'All', 'pixcompress' ); ?></button>
				<button type="button" data-status="pending"><?php esc_html_e( 'Pending', 'pixcompress' ); ?></button>
				<button type="button" data-status="optimized"><?php esc_html_e( 'Optimized', 'pixcompress' ); ?></button>
				<button type="button" data-status="errors"><?php esc_html_e( 'Errors', 'pixcompress' ); ?></button>
			</div>
			<input type="search" id="pixcompress-search" class="pixcompress-search" placeholder="<?php esc_attr_e( 'Search images…', 'pixcompress' ); ?>">
		</div>
		<div class="pixcompress-table-wrap pixcompress-card">
			<table class="pixcompress-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Image', 'pixcompress' ); ?></th>
						<th><?php esc_html_e( 'Status', 'pixcompress' ); ?></th>
						<th><?php esc_html_e( 'Size', 'pixcompress' ); ?></th>
						<th><?php esc_html_e( 'Saved', 'pixcompress' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody id="pixcompress-library-body">
					<tr><td colspan="5"><?php esc_html_e( 'Loading library…', 'pixcompress' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<div class="pixcompress-pager" id="pixcompress-pager"></div>
	</section>

	<section class="pixcompress-view" id="pixcompress-settings" <?php echo 'settings' === $view ? '' : 'hidden'; ?>>
		<header class="pixcompress-page-head pixcompress-page-head--row">
			<div>
				<p class="pixcompress-kicker"><?php echo esc_html( PIXCOMPRESS_NAME ); ?></p>
				<h2><?php esc_html_e( 'Settings', 'pixcompress' ); ?></h2>
			</div>
			<button type="button" class="pixcompress-btn pixcompress-btn-navy" id="pixcompress-save-settings"><?php esc_html_e( 'Save settings', 'pixcompress' ); ?></button>
		</header>

		<form id="pixcompress-settings-form" class="pixcompress-settings">
			<article class="pixcompress-card">
				<h3><?php esc_html_e( 'Quality preset', 'pixcompress' ); ?></h3>
				<p class="pixcompress-help"><?php esc_html_e( 'High fidelity is the default. Visitors see the same picture; the file is just lighter.', 'pixcompress' ); ?></p>
				<div class="pixcompress-presets">
					<label class="pixcompress-preset">
						<input type="radio" name="preset" value="visually_lossless" checked>
						<strong><?php esc_html_e( 'High fidelity', 'pixcompress' ); ?></strong>
						<span><?php esc_html_e( 'Best for photos, shops, and portfolios.', 'pixcompress' ); ?></span>
					</label>
					<label class="pixcompress-preset">
						<input type="radio" name="preset" value="balanced">
						<strong><?php esc_html_e( 'Balanced', 'pixcompress' ); ?></strong>
						<span><?php esc_html_e( 'Smaller files with almost no visible change.', 'pixcompress' ); ?></span>
					</label>
					<label class="pixcompress-preset">
						<input type="radio" name="preset" value="smaller_files">
						<strong><?php esc_html_e( 'Compact', 'pixcompress' ); ?></strong>
						<span><?php esc_html_e( 'Smallest files. Use for decorative images.', 'pixcompress' ); ?></span>
					</label>
					<label class="pixcompress-preset">
						<input type="radio" name="preset" value="custom">
						<strong><?php esc_html_e( 'Custom', 'pixcompress' ); ?></strong>
						<span><?php esc_html_e( 'Set JPEG, WebP, and PNG compression yourself.', 'pixcompress' ); ?></span>
					</label>
				</div>
				<div class="pixcompress-fields" id="pixcompress-custom-quality" hidden>
					<label>
						<?php esc_html_e( 'JPEG quality (60–95)', 'pixcompress' ); ?>
						<input type="number" name="jpeg_quality" min="60" max="95" step="1" value="88">
					</label>
					<label>
						<?php esc_html_e( 'WebP quality (60–95)', 'pixcompress' ); ?>
						<input type="number" name="webp_quality" min="60" max="95" step="1" value="82">
					</label>
					<label>
						<?php esc_html_e( 'PNG compression (1–9, lossless)', 'pixcompress' ); ?>
						<input type="number" name="png_level" min="1" max="9" step="1" value="9">
					</label>
				</div>
			</article>

			<article class="pixcompress-card">
				<h3><?php esc_html_e( 'Automation', 'pixcompress' ); ?></h3>
				<label class="pixcompress-switch">
					<input type="checkbox" name="auto_optimize" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Compress images before they are saved', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'New uploads are converted to WebP and compressed first, then stored in the media library.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="optimize_thumbnails" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Include thumbnails and all sizes', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'WordPress creates several sizes. PixCompress compresses each one.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="backup_originals" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Keep private originals', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Required for restore. Stored outside public view in a private backups folder.', 'pixcompress' ); ?></em>
					</div>
				</label>
			</article>

			<article class="pixcompress-card">
				<h3><?php esc_html_e( 'WebP conversion', 'pixcompress' ); ?></h3>
				<label class="pixcompress-switch">
					<input type="checkbox" name="replace_with_webp">
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Replace JPEG/PNG files with WebP', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Off by default. Keep this off unless you know the theme and page builder support WebP files in the media library.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="convert_webp" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Also keep a WebP copy when not replacing', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Used for theme/folder images and when replace is off.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="serve_webp" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Deliver WebP on the frontend', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Rewrites HTML, srcset, and CSS urls so visitors receive .webp instead of leftover .jpg/.png.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="skip_animated" checked>
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Skip animated images', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Prevents GIFs and animated WebP from being flattened.', 'pixcompress' ); ?></em>
					</div>
				</label>
				<label class="pixcompress-switch">
					<input type="checkbox" name="keep_exif">
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Keep camera metadata', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Off saves more space. Orientation is always applied first so photos never rotate.', 'pixcompress' ); ?></em>
					</div>
				</label>
			</article>

			<article class="pixcompress-card">
				<h3><?php esc_html_e( 'Optional limits', 'pixcompress' ); ?></h3>
				<div class="pixcompress-fields">
					<label>
						<?php esc_html_e( 'Max width in pixels (0 = never resize)', 'pixcompress' ); ?>
						<input type="number" name="max_width" min="0" step="1" value="1920">
					</label>
					<label>
						<?php esc_html_e( 'Target max size in KB (0 = no target)', 'pixcompress' ); ?>
						<input type="number" name="target_max_kb" min="0" step="10" value="150">
					</label>
					<label>
						<?php esc_html_e( 'Skip files larger than MB (0 = no skip)', 'pixcompress' ); ?>
						<input type="number" name="exclude_larger_than_mb" min="0" step="1" value="0">
					</label>
				</div>
				<p class="pixcompress-help"><?php esc_html_e( 'Camera photos are resized to 1920px wide, then encoded as WebP. A 10MB photo typically lands around 80–200KB.', 'pixcompress' ); ?></p>
				<label class="pixcompress-switch">
					<input type="checkbox" name="remove_backups_on_uninstall">
					<span></span>
					<div>
						<strong><?php esc_html_e( 'Remove backup originals if the plugin is uninstalled', 'pixcompress' ); ?></strong>
						<em><?php esc_html_e( 'Leave this off if you may reinstall later and still want Restore.', 'pixcompress' ); ?></em>
					</div>
				</label>
			</article>
		</form>
	</section>
	<?php require PIXCOMPRESS_DIR . 'admin/views/partials/foot.php'; ?>
</div>
