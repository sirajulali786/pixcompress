<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional commercial license client.
 *
 * Local optimization never depends on a key. Activate is only for people
 * who already purchased a plan on the author website.
 */
class PixCompress_License {

	const OPTION = 'pixcompress_license';
	const GRACE  = 7 * DAY_IN_SECONDS;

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
	}

	const STORE_OPTION = 'pixcompress_store_cache';

	/**
	 * Not used to block compression. Kept for older admin JS.
	 *
	 * @return int
	 */
	public function free_limit() {
		$limit = (int) $this->store_cache()['free_limit'];
		return $limit > 0 ? $limit : 25;
	}

	/**
	 * Cached public store (price, checkout).
	 *
	 * @return array<string, mixed>
	 */
	public function store_cache() {
		$cache = get_option( self::STORE_OPTION, array() );
		if ( ! is_array( $cache ) ) {
			$cache = array();
		}
		$out = wp_parse_args(
			$cache,
			array(
				'price'          => 45,
				'checkout_url'   => 'https://licence.itsolutionspot.com/index.php?r=checkout',
				'buy_url'        => 'https://licence.itsolutionspot.com/',
				'signup_url'     => 'https://licence.itsolutionspot.com/index.php?r=signup',
				'account_url'    => 'https://licence.itsolutionspot.com/index.php?r=account',
				'free_limit'     => 25,
				'plans'          => array(),
				'billing_toggle' => false,
				'checked'        => 0,
			)
		);
		if ( ! empty( $out['plans'] ) && is_array( $out['plans'] ) ) {
			foreach ( $out['plans'] as $i => $plan ) {
				if ( ! empty( $plan['id'] ) ) {
					$out['plans'][ $i ]['name'] = PixCompress_Helpers::plan_label( (string) $plan['id'] );
				}
			}
		}
		return $out;
	}

	/**
	 * Pull price + free limit from the license server.
	 */
	public function maybe_refresh_store() {
		$cache = $this->store_cache();
		if ( ( time() - (int) $cache['checked'] ) < HOUR_IN_SECONDS ) {
			return;
		}
		$this->refresh_store();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function refresh_store() {
		$cache = $this->store_cache();
		$data  = array();
		$base  = apply_filters( 'pixcompress_license_api', PIXCOMPRESS_LICENSE_API );
		$raw   = wp_remote_get(
			add_query_arg( 'nocache', (string) time(), trailingslashit( $base ) . 'store' ),
			array(
				'timeout'     => 12,
				'redirection' => 2,
				'sslverify'   => true,
				'user-agent'  => 'PixCompress/' . PIXCOMPRESS_VERSION,
				'headers'     => array(
					'Cache-Control' => 'no-cache',
				),
			)
		);
		if ( is_wp_error( $raw ) ) {
			return $cache;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $raw ), true );
		if ( is_array( $json ) ) {
			$data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
		}
		if ( $data ) {
			if ( isset( $data['price'] ) ) {
				$cache['price'] = (float) $data['price'];
			}
			if ( isset( $data['free_limit'] ) ) {
				$cache['free_limit'] = absint( $data['free_limit'] );
				if ( $cache['free_limit'] < 1 ) {
					$cache['free_limit'] = 25;
				}
			}
			if ( ! empty( $data['checkout_url'] ) ) {
				$cache['checkout_url'] = esc_url_raw( (string) $data['checkout_url'] );
			}
			if ( ! empty( $data['buy_url'] ) ) {
				$cache['buy_url'] = esc_url_raw( (string) $data['buy_url'] );
			}
			if ( ! empty( $data['signup_url'] ) ) {
				$cache['signup_url'] = esc_url_raw( (string) $data['signup_url'] );
			}
			if ( ! empty( $data['account_url'] ) ) {
				$cache['account_url'] = esc_url_raw( (string) $data['account_url'] );
			}
			if ( isset( $data['billing_toggle'] ) ) {
				$cache['billing_toggle'] = ! empty( $data['billing_toggle'] );
			}
			if ( isset( $data['plans'] ) && is_array( $data['plans'] ) ) {
				$cache['plans'] = $this->sanitize_plans_cache( $data['plans'] );
			}
			$cache['checked'] = time();
			update_option( self::STORE_OPTION, $cache, false );
		}
		return $cache;
	}

	/**
	 * @param array<int, mixed> $plans Plans.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_plans_cache( $plans ) {
		$out = array();
		foreach ( $plans as $plan ) {
			if ( ! is_array( $plan ) || empty( $plan['id'] ) ) {
				continue;
			}
			$features = array();
			if ( ! empty( $plan['features'] ) && is_array( $plan['features'] ) ) {
				foreach ( $plan['features'] as $line ) {
					$line = sanitize_text_field( (string) $line );
					if ( '' !== $line ) {
						$features[] = $line;
					}
				}
			}
			$id    = sanitize_key( $plan['id'] );
			$label = PixCompress_Helpers::plan_label( $id );
			$out[] = array(
				'id'             => $id,
				'name'           => $label ? $label : sanitize_text_field( isset( $plan['name'] ) ? $plan['name'] : '' ),
				'subtitle'       => sanitize_text_field( isset( $plan['subtitle'] ) ? $plan['subtitle'] : '' ),
				'badge'          => sanitize_text_field( isset( $plan['badge'] ) ? $plan['badge'] : '' ),
				'is_free'        => ! empty( $plan['is_free'] ),
				'price'          => (float) ( isset( $plan['price'] ) ? $plan['price'] : 0 ),
				'monthly_price'  => (float) ( isset( $plan['monthly_price'] ) ? $plan['monthly_price'] : 0 ),
				'yearly_price'   => (float) ( isset( $plan['yearly_price'] ) ? $plan['yearly_price'] : 0 ),
				'max_sites'      => absint( isset( $plan['max_sites'] ) ? $plan['max_sites'] : 1 ),
				'quota_images'   => absint( isset( $plan['quota_images'] ) ? $plan['quota_images'] : 0 ),
				'quota_mb'       => absint( isset( $plan['quota_mb'] ) ? $plan['quota_mb'] : 0 ),
				'extra_gb_price' => (float) ( isset( $plan['extra_gb_price'] ) ? $plan['extra_gb_price'] : 0 ),
				'max_upload_mb'  => absint( isset( $plan['max_upload_mb'] ) ? $plan['max_upload_mb'] : 0 ),
				'features'       => $features,
				'checkout_url'   => ! empty( $plan['checkout_url'] ) ? esc_url_raw( (string) $plan['checkout_url'] ) : '',
			);
		}
		return $out;
	}

	/**
	 * Stored license payload.
	 *
	 * @return array<string, mixed>
	 */
	public function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args(
			$stored,
			array(
				'key'          => '',
				'status'       => 'inactive',
				'token'        => '',
				'expires'      => 0,
				'checked'      => 0,
				'last_error'   => '',
				'site'         => '',
				'email'        => '',
				'plan'          => '',
				'billing'       => '',
				'quota_images'  => 0,
				'max_upload_mb' => 0,
			)
		);
	}

	/**
	 * Whether an optional paid plan is attached.
	 *
	 * @return bool
	 */
	public function is_pro() {
		$data = $this->get();
		if ( 'active' !== $data['status'] || '' === $data['key'] ) {
			return false;
		}
		$expires = (int) $data['expires'];
		if ( $expires > 0 && $expires < time() ) {
			return false;
		}
		return true;
	}

	/**
	 * How many unique images have been optimized on this site.
	 *
	 * @return int
	 */
	public function used_count() {
		$library = (int) PixCompress_Stats::instance()->get()['optimized'];
		$folders = 0;
		$manifest = get_option( 'pixcompress_custom_files', array() );
		if ( is_array( $manifest ) ) {
			foreach ( $manifest as $row ) {
				if ( is_array( $row ) && ! empty( $row['optimized'] ) ) {
					$folders++;
				}
			}
		}
		return $library + $folders;
	}

	/**
	 * Free images still available.
	 *
	 * @return int
	 */
	public function remaining_free() {
		if ( $this->has_paid_plan() ) {
			return -1;
		}
		$left = $this->free_limit() - $this->used_count();
		return $left > 0 ? $left : 0;
	}

	/**
	 * Checkout / storefront URL.
	 *
	 * @return string
	 */
	public function buy_url() {
		$cache = $this->store_cache();
		if ( ! empty( $cache['buy_url'] ) ) {
			return esc_url_raw( (string) $cache['buy_url'] );
		}
		if ( ! empty( $cache['checkout_url'] ) ) {
			return esc_url_raw( (string) $cache['checkout_url'] );
		}
		return 'https://licence.itsolutionspot.com/';
	}

	/**
	 * Whether new compression is blocked until they upgrade.
	 *
	 * @return bool
	 */
	public function limit_reached() {
		if ( $this->has_paid_plan() ) {
			return 0 === $this->remaining_quota();
		}
		return $this->used_count() >= $this->free_limit();
	}

	/**
	 * Copy + numbers for the in-plugin upgrade banner.
	 *
	 * @return array<string, mixed>
	 */
	public function quota_status() {
		$used       = $this->used_count();
		$limit      = $this->free_limit();
		$paid       = $this->has_paid_plan();
		$remaining  = $this->remaining_quota();
		$exhausted  = $this->limit_reached();
		$percent    = ( $limit > 0 ) ? (int) min( 100, round( ( $used / $limit ) * 100 ) ) : 0;
		if ( $paid && $remaining < 0 ) {
			$percent = 0;
		} elseif ( $paid && $remaining >= 0 ) {
			$quota = (int) $this->get()['quota_images'];
			$percent = $quota > 0 ? (int) min( 100, round( ( ( $quota - $remaining ) / $quota ) * 100 ) ) : 0;
		}
		if ( $exhausted ) {
			$title = $paid
				? __( 'Image quota used up', 'pixcompress' )
				: __( 'Lite limit used up', 'pixcompress' );
			$message = $paid
				? __( 'This plan’s image quota is used up. Get Premium or renew on the PixCompress site to keep compressing.', 'pixcompress' )
				: sprintf(
					/* translators: %d: free image cap */
					__( 'You used all %d free compressed images on this site. Get Plus or Unlimited to keep compressing.', 'pixcompress' ),
					$limit
				);
		} else {
			$left = $paid ? $remaining : max( 0, $limit - $used );
			$title = $paid
				? sprintf(
					/* translators: 1: used, 2: plan quota */
					__( 'Premium · %1$d of %2$d images used', 'pixcompress' ),
					max( 0, (int) $this->get()['quota_images'] - $remaining ),
					(int) $this->get()['quota_images']
				)
				: sprintf(
					/* translators: 1: used images, 2: free cap */
					__( 'Lite · %1$d of %2$d images used', 'pixcompress' ),
					$used,
					$limit
				);
			$message = $paid
				? __( 'Get a higher plan on the PixCompress site if you need more images or websites.', 'pixcompress' )
				: sprintf(
					/* translators: %d: images still available */
					__( '%d images left on Lite. Get Premium for unlimited images on more websites.', 'pixcompress' ),
					$left
				);
		}
		return array(
			'paid'       => $paid,
			'used'       => $used,
			'limit'      => $limit,
			'remaining'  => $paid ? $remaining : max( 0, $limit - $used ),
			'exhausted'  => $exhausted,
			'percent'    => $percent,
			'show'       => $exhausted || ! $paid,
			'title'      => $title,
			'message'    => $message,
			'buy_url'    => $this->buy_url(),
			'license_url'=> admin_url( 'admin.php?page=' . PixCompress_Admin::slug( 'license' ) ),
		);
	}

	/**
	 * Paid Plus / Unlimited key (not Lite).
	 *
	 * @return bool
	 */
	public function has_paid_plan() {
		if ( ! $this->is_pro() ) {
			return false;
		}
		$plan = sanitize_key( (string) $this->get()['plan'] );
		return ! in_array( $plan, array( '', 'starter' ), true );
	}

	/**
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $force         Re-optimize.
	 * @return true|WP_Error
	 */
	public function can_optimize( $attachment_id, $force = false ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id && get_post_meta( $attachment_id, '_pixcompress_optimized', true ) ) {
			return true;
		}
		if ( $this->limit_reached() ) {
			$notice = $this->quota_status();
			return new WP_Error(
				'pixcompress_free_limit',
				$notice['message'],
				array(
					'upgrade'     => true,
					'buy_url'     => $notice['buy_url'],
					'license_url' => $notice['license_url'],
				)
			);
		}
		unset( $force );
		return true;
	}

	/**
	 * @return true|WP_Error
	 */
	public function can_bulk() {
		return $this->can_optimize( 0, false );
	}

	/**
	 * @param string $path File path.
	 * @return true|WP_Error
	 */
	public function guard_file_size( $path ) {
		unset( $path );
		return true;
	}

	/**
	 * Remaining images for this billing month. -1 = unlimited.
	 *
	 * @return int
	 */
	public function remaining_quota() {
		if ( ! $this->has_paid_plan() ) {
			return $this->remaining_free();
		}
		$quota = (int) $this->get()['quota_images'];
		if ( $quota < 1 ) {
			return -1;
		}
		$left = $quota - $this->used_this_period();
		return $left > 0 ? $left : 0;
	}

	/**
	 * @return string
	 */
	public function usage_period() {
		return gmdate( 'Y-m' );
	}

	/**
	 * Images optimized in the current calendar month.
	 *
	 * @return int
	 */
	public function used_this_period() {
		$stored = get_option( 'pixcompress_usage', array() );
		if ( ! is_array( $stored ) || ( isset( $stored['period'] ) ? (string) $stored['period'] : '' ) !== $this->usage_period() ) {
			return 0;
		}
		return absint( isset( $stored['count'] ) ? $stored['count'] : 0 );
	}

	/**
	 * Count one successful optimize against the plan quota.
	 */
	public function record_optimize() {
		$period = $this->usage_period();
		$stored = get_option( 'pixcompress_usage', array() );
		if ( ! is_array( $stored ) || ( isset( $stored['period'] ) ? (string) $stored['period'] : '' ) !== $period ) {
			$stored = array(
				'period' => $period,
				'count'  => 0,
			);
		}
		$stored['count'] = absint( $stored['count'] ) + 1;
		update_option( 'pixcompress_usage', $stored, false );
	}

	/**
	 * Website signup form.
	 *
	 * @return string
	 */
	public function signup_url() {
		$cache = $this->store_cache();
		if ( ! empty( $cache['signup_url'] ) ) {
			return (string) $cache['signup_url'];
		}
		return 'https://licence.itsolutionspot.com/index.php?r=signup';
	}

	/**
	 * Auto-optimize follows the Settings toggle. A license is not required.
	 *
	 * @return bool
	 */
	public function can_auto_optimize() {
		return (bool) PixCompress_Settings::instance()->get( 'auto_optimize' );
	}

	/**
	 * Pull the current plan name from the seller site.
	 */
	public function sync_plan() {
		$data = $this->get();
		if ( empty( $data['key'] ) || 'active' !== $data['status'] ) {
			return;
		}
		if ( ( time() - (int) $data['checked'] ) < 12 * HOUR_IN_SECONDS ) {
			return;
		}
		$response = $this->request(
			'validate',
			array(
				'license_key' => $data['key'],
				'site_url'    => $this->site_url(),
				'token'       => isset( $data['token'] ) ? $data['token'] : '',
				'product'     => PIXCOMPRESS_PRODUCT_ID,
				'version'     => PIXCOMPRESS_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return;
		}
		$this->store(
			array(
				'plan'          => isset( $response['plan'] ) ? sanitize_key( $response['plan'] ) : $data['plan'],
				'billing'       => isset( $response['billing'] ) ? sanitize_key( $response['billing'] ) : $data['billing'],
				'expires'       => isset( $response['expires'] ) ? absint( $response['expires'] ) : (int) $data['expires'],
				'checked'       => time(),
				'quota_images'  => isset( $response['quota_images'] ) ? absint( $response['quota_images'] ) : (int) $data['quota_images'],
				'max_upload_mb' => isset( $response['max_upload_mb'] ) ? absint( $response['max_upload_mb'] ) : (int) $data['max_upload_mb'],
			)
		);
	}

	public function js_state() {
		$this->sync_plan();
		$data = $this->get();
		return array(
			'is_pro'         => $this->is_pro(),
			'locked'         => false,
			'status'         => $data['status'],
			'key_masked'     => $this->mask_key( $data['key'] ),
			'expires'        => (int) $data['expires'],
			'plan'           => $data['plan'],
			'plan_label'     => PixCompress_Helpers::attached_plan_label( $data['plan'] ),
			'billing'        => $data['billing'],
			'billing_label'  => PixCompress_Helpers::billing_label( $data['billing'] ),
			'email'          => $data['email'],
			'registered'     => is_email( $data['email'] ),
			'remaining_free' => $this->remaining_free(),
			'quota_images'   => (int) $data['quota_images'],
			'max_upload_mb'  => (int) $data['max_upload_mb'],
			'used_period'    => $this->used_this_period(),
			'remaining_quota'=> $this->remaining_quota(),
			'used'           => $this->used_count(),
			'limit'          => $this->free_limit(),
			'limit_reached'  => $this->limit_reached(),
			'quota'          => $this->quota_status(),
			'last_error'     => $data['last_error'],
			'buy_url'        => $this->buy_url(),
			'signup_url'     => $this->signup_url(),
		);
	}

	/**
	 * Activate a key against the license server.
	 *
	 * @param string $key License key.
	 * @return array<string, mixed>|WP_Error
	 */
	public function activate( $key, $email = '' ) {
		$key = strtoupper( preg_replace( '/[^A-Z0-9\-]/', '', (string) $key ) );
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			$email = sanitize_email( (string) $this->get()['email'] );
		}
		if ( ! preg_match( '/^(IFLX|PIXC)-[A-Z0-9]{5}(?:-[A-Z0-9]{5}){3}$/', $key ) ) {
			return new WP_Error( 'pixcompress_key', __( 'Enter a valid license key.', 'pixcompress' ) );
		}

		$response = $this->request(
			'activate',
			array(
				'license_key'    => $key,
				'site_url'       => $this->site_url(),
				'product'        => PIXCOMPRESS_PRODUCT_ID,
				'version'        => PIXCOMPRESS_VERSION,
				'customer_email' => $email,
				'token'          => (string) $this->get()['token'],
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->store(
				array(
					'key'        => $key,
					'status'     => 'invalid',
					'last_error' => $response->get_error_message(),
				)
			);
			return $response;
		}

		$this->store(
			array(
				'key'          => $key,
				'status'       => 'active',
				'token'        => isset( $response['token'] ) ? sanitize_text_field( $response['token'] ) : '',
				'expires'      => isset( $response['expires'] ) ? absint( $response['expires'] ) : 0,
				'checked'      => time(),
				'last_error'   => '',
				'site'         => $this->site_url(),
				'email'        => is_email( $email ) ? $email : (string) $this->get()['email'],
				'plan'          => isset( $response['plan'] ) ? sanitize_key( $response['plan'] ) : '',
				'billing'       => isset( $response['billing'] ) ? sanitize_key( $response['billing'] ) : '',
				'quota_images'  => isset( $response['quota_images'] ) ? absint( $response['quota_images'] ) : 0,
				'max_upload_mb' => isset( $response['max_upload_mb'] ) ? absint( $response['max_upload_mb'] ) : 0,
			)
		);
		return $this->get();
	}

	/**
	 * Release this site from the key.
	 *
	 * @return true|WP_Error
	 */
	public function deactivate() {
		$data = $this->get();
		if ( empty( $data['key'] ) ) {
			delete_option( self::OPTION );
			return true;
		}
		$this->request(
			'deactivate',
			array(
				'license_key' => $data['key'],
				'site_url'    => $this->site_url(),
				'token'       => $data['token'],
				'product'     => PIXCOMPRESS_PRODUCT_ID,
			)
		);
		delete_option( self::OPTION );
		return true;
	}

	/**
	 * @param array<string, mixed> $data Data.
	 */
	private function store( $data ) {
		$current = $this->get();
		update_option( self::OPTION, array_merge( $current, $data ), false );
	}

	/**
	 * @return string
	 */
	private function site_url() {
		return trailingslashit( home_url() );
	}

	/**
	 * @param string $key Key.
	 * @return string
	 */
	private function mask_key( $key ) {
		$key = (string) $key;
		if ( strlen( $key ) < 8 ) {
			return $key ? '••••' : '';
		}
		return substr( $key, 0, 5 ) . '••••' . substr( $key, -4 );
	}

	/**
	 * Register this site and optionally issue a Lite key.
	 *
	 * @param string $email   Email.
	 * @param string $name    Name.
	 * @param string $plan    Plan id.
	 * @param string $billing monthly|yearly.
	 * @return array<string, mixed>|WP_Error
	 */
	public function register_account( $email, $name = '', $plan = 'starter', $billing = 'monthly' ) {
		unset( $name, $plan, $billing );
		$email = sanitize_email( $email );
		if ( is_email( $email ) ) {
			$this->store( array( 'email' => $email ) );
		}
		return new WP_Error(
			'pixcompress_signup',
			sprintf(
				/* translators: %s: signup URL */
				__( 'Sign up on the website first, then verify the OTP sent to your email: %s', 'pixcompress' ),
				$this->signup_url()
			)
		);
	}

	/**
	 * Fetch a key issued after online payment (PayPal IPN / thank-you page).
	 *
	 * @param string $email Email used at checkout.
	 * @return array<string, mixed>|WP_Error
	 */
	public function fetch_paid_key( $email ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'pixcompress_email', __( 'Enter the email used at PayPal checkout.', 'pixcompress' ) );
		}
		$this->store( array( 'email' => $email ) );
		$found = $this->request(
			'lookup',
			array(
				'customer_email' => $email,
				'site_url'       => $this->site_url(),
				'product'        => PIXCOMPRESS_PRODUCT_ID,
				'version'        => PIXCOMPRESS_VERSION,
			)
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$key = isset( $found['license_key'] ) ? (string) $found['license_key'] : '';
		if ( '' === $key ) {
			return new WP_Error( 'pixcompress_key', __( 'Payment is still processing. Wait a few seconds and try again.', 'pixcompress' ) );
		}
		$this->store( array( 'email' => $email ) );
		return array(
			'license_key' => $key,
			'plan'        => isset( $found['plan'] ) ? sanitize_key( $found['plan'] ) : '',
			'billing'     => isset( $found['billing'] ) ? sanitize_key( $found['billing'] ) : '',
		);
	}

	/**
	 * Keys are issued on the author website, not from this plugin.
	 *
	 * @param string $email Email.
	 * @param string $name  Name.
	 * @return WP_Error
	 */
	public function request_and_activate( $email, $name = '' ) {
		unset( $email, $name );
		return new WP_Error(
			'pixcompress_signup',
			sprintf(
				/* translators: %s: signup URL */
				__( 'Create an account and get a key on the author website: %s', 'pixcompress' ),
				$this->signup_url()
			)
		);
	}

	/**
	 * @param string               $endpoint activate|deactivate|lookup.
	 * @param array<string, mixed> $body     Body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( $endpoint, $body ) {
		$primary = apply_filters( 'pixcompress_license_api', PIXCOMPRESS_LICENSE_API );
		$alts    = array_unique(
			array_filter(
				array(
					$primary,
					defined( 'PIXCOMPRESS_LICENSE_API_ALT' ) ? PIXCOMPRESS_LICENSE_API_ALT : '',
				)
			)
		);
		$args = array(
			'timeout'     => 20,
			'redirection' => 2,
			'sslverify'   => true,
			'user-agent'  => 'PixCompress/' . PIXCOMPRESS_VERSION,
			'headers'     => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'        => wp_json_encode( $body ),
		);
		$last = null;
		foreach ( $alts as $base ) {
			$url = trailingslashit( $base ) . $endpoint;
			$raw = wp_remote_post( $url, $args );
			if ( is_wp_error( $raw ) ) {
				$last = $raw;
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $raw );
			if ( 404 === $code || $code >= 500 ) {
				$last = new WP_Error( 'pixcompress_api', __( 'The license server returned an invalid response.', 'pixcompress' ) );
				continue;
			}
			$json = json_decode( (string) wp_remote_retrieve_body( $raw ), true );
			if ( ! is_array( $json ) ) {
				$last = new WP_Error( 'pixcompress_api', __( 'The license server returned an invalid response.', 'pixcompress' ) );
				continue;
			}
			if ( $code >= 400 || empty( $json['success'] ) ) {
				$message = isset( $json['message'] ) ? $json['message'] : __( 'License activation failed.', 'pixcompress' );
				if ( isset( $json['data']['message'] ) ) {
					$message = $json['data']['message'];
				}
				return new WP_Error( 'pixcompress_license', sanitize_text_field( (string) $message ) );
			}
			return isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
		}
		if ( $last instanceof WP_Error ) {
			return new WP_Error(
				'pixcompress_api',
				sprintf(
					/* translators: %s: error */
					__( 'Could not reach the license server. %s', 'pixcompress' ),
					$last->get_error_message()
				)
			);
		}
		return new WP_Error( 'pixcompress_api', __( 'Could not reach the license server.', 'pixcompress' ) );
	}
}
