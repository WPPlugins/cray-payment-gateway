<?php
/**
 * One-click "Connect with Cray" OAuth-style onboarding flow for WordPress/WooCommerce.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles starting, completing, and disconnecting one-click Cray merchant connections.
 */
class Cray_PG_Connect {

	/**
	 * Register WordPress admin-post hooks.
	 */
	public static function init() {
		add_action( 'admin_post_cray_pg_connect_start', array( __CLASS__, 'handle_connect_start' ) );
		add_action( 'admin_post_cray_pg_connect_callback', array( __CLASS__, 'handle_connect_callback' ) );
		add_action( 'admin_post_cray_pg_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	/**
	 * Return the WooCommerce settings URL for the Cray gateway.
	 *
	 * @param array $extra_args Optional query args to append.
	 * @return string
	 */
	public static function get_settings_url( $extra_args = array() ) {
		$base = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Cray_PG_Constants::GATEWAY_ID );
		if ( ! empty( $extra_args ) ) {
			return add_query_arg( $extra_args, $base );
		}
		return $base;
	}

	/**
	 * Redirect back to Cray settings with a transient error notice.
	 *
	 * @param string $message Human-readable error message.
	 */
	protected static function redirect_with_error( $message ) {
		set_transient( 'cray_pg_connect_error_' . get_current_user_id(), $message, 120 );
		wp_safe_redirect( self::get_settings_url( array( 'cray_status' => 'connect_error' ) ) );
		exit;
	}

	/**
	 * Start one-click connection with the Cray Merchant Dashboard.
	 */
	public static function handle_connect_start() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store administrators can connect Cray accounts.', 'cray-payment-gateway' ), 403 );
		}

		check_admin_referer( 'cray_pg_connect_start' );

		$settings = get_option( Cray_PG_Constants::OPTION_KEY, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		// Allow consenting inline when clicking Connect before saving settings.
		$posted_consent = isset( $_POST['cray_pg_consent'] )
			? sanitize_text_field( wp_unslash( $_POST['cray_pg_consent'] ) )
			: '';

		if ( 'yes' === $posted_consent ) {
			$settings['data_transmission_consent'] = 'yes';
		}

		if ( empty( $settings['data_transmission_consent'] ) || 'yes' !== $settings['data_transmission_consent'] ) {
			self::redirect_with_error(
				__( 'Please confirm consent to Cray data transmission before connecting with Cray.', 'cray-payment-gateway' )
			);
		}

		// Preserve custom URLs entered in the settings form before clicking Connect (Administrators only).
		if ( current_user_can( 'manage_options' ) && isset( $_POST['cray_pg_api_base_url'] ) ) {
			$posted_api_base = trim( esc_url_raw( wp_unslash( $_POST['cray_pg_api_base_url'] ) ) );
			if ( '' !== $posted_api_base ) {
				try {
					$settings['api_base_url'] = Cray_PG_API_Client::validate_http_url( $posted_api_base, 'Cray API Base URL' );
				} catch ( Cray_PG_API_Exception $exc ) {
					self::redirect_with_error( $exc->getMessage() );
				}
			}
		}

		if ( current_user_can( 'manage_options' ) && isset( $_POST['cray_pg_dashboard_url'] ) ) {
			$posted_dashboard = trim( esc_url_raw( wp_unslash( $_POST['cray_pg_dashboard_url'] ) ) );
			if ( '' !== $posted_dashboard ) {
				try {
					$settings['dashboard_url'] = Cray_PG_API_Client::validate_http_url( $posted_dashboard, 'Cray Dashboard URL' );
				} catch ( Cray_PG_API_Exception $exc ) {
					self::redirect_with_error( $exc->getMessage() );
				}
			}
		}

		update_option( Cray_PG_Constants::OPTION_KEY, $settings, 'yes' );

		$raw_dashboard_url = ! empty( $settings['dashboard_url'] )
			? (string) $settings['dashboard_url']
			: Cray_PG_Constants::DEFAULT_DASHBOARD_URL;

		try {
			$dashboard_url = Cray_PG_API_Client::validate_http_url( $raw_dashboard_url, 'Cray Dashboard URL' );
		} catch ( Cray_PG_API_Exception $exc ) {
			self::redirect_with_error( $exc->getMessage() );
		}

		try {
			$state = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $exc ) {
			$state = wp_generate_password( 64, false, false );
		}

		$user_id = get_current_user_id();
		set_transient(
			self::get_state_transient_key( $user_id ),
			array(
				'state'      => $state,
				'expires_at' => time() + Cray_PG_Constants::CONNECT_STATE_TTL_SECONDS,
			),
			Cray_PG_Constants::CONNECT_STATE_TTL_SECONDS
		);

		$return_url  = admin_url( 'admin-post.php?action=cray_pg_connect_callback' );
		$webhook_url = function_exists( 'WC' ) && WC()
			? WC()->api_request_url( 'cray_pg_webhook' )
			: home_url( '/wc-api/cray_pg_webhook' );
		$store_name  = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		if ( '' === trim( $store_name ) ) {
			$store_name = 'WordPress';
		}

		$query = http_build_query(
			array(
				'return_url'  => $return_url,
				'webhook_url' => $webhook_url,
				'state'       => $state,
				'store_name'  => $store_name,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		$redirect_url   = $dashboard_url . '/?' . $query . '#wordpress-connect';
		$dashboard_host = wp_parse_url( $dashboard_url, PHP_URL_HOST );

		if ( is_string( $dashboard_host ) && '' !== $dashboard_host ) {
			add_filter(
				'allowed_redirect_hosts',
				function ( $hosts ) use ( $dashboard_host ) {
					$hosts[] = $dashboard_host;
					return $hosts;
				}
			);
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Complete one-click connection from the Cray Merchant Dashboard.
	 */
	public static function handle_connect_callback() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store administrators can complete Cray connection.', 'cray-payment-gateway' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Protected by one-time user-bound CSRF state token.
		$code = isset( $_GET['code'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['code'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Protected by one-time user-bound CSRF state token.
		$state = isset( $_GET['state'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['state'] ) ) ) : '';

		if ( '' === $code || '' === $state ) {
			self::redirect_with_error( __( 'Missing Cray connection code or state.', 'cray-payment-gateway' ) );
		}

		$user_id       = get_current_user_id();
		$transient_key = self::get_state_transient_key( $user_id );
		$saved_state   = get_transient( $transient_key );

		// Consume the one-time state immediately to prevent replay.
		delete_transient( $transient_key );

		if (
			! is_array( $saved_state ) ||
			empty( $saved_state['state'] ) ||
			! hash_equals( (string) $saved_state['state'], $state )
		) {
			self::redirect_with_error(
				__( 'Invalid or already used Cray connection state. Please click "Connect with Cray" again.', 'cray-payment-gateway' )
			);
		}

		$expires_at = isset( $saved_state['expires_at'] ) ? (int) $saved_state['expires_at'] : 0;
		if ( $expires_at < time() ) {
			self::redirect_with_error(
				__( 'Cray connection request expired. Please click "Connect with Cray" again.', 'cray-payment-gateway' )
			);
		}

		$settings = get_option( Cray_PG_Constants::OPTION_KEY, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$current_base_url = ! empty( $settings['api_base_url'] )
			? rtrim( trim( (string) $settings['api_base_url'] ), '/' )
			: Cray_PG_Constants::DEFAULT_API_BASE_URL;

		try {
			$creds = Cray_PG_API_Client::exchange_connect_code( $current_base_url, $code, $state );
		} catch ( Cray_PG_API_Exception $exc ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning(
					'Cray connect code exchange failed: ' . $exc->getMessage(),
					array( 'source' => 'cray-payment-gateway' )
				);
			}
			self::redirect_with_error(
				__( 'Failed to complete Cray connection. Check WooCommerce logs and verify Cray API Base URL.', 'cray-payment-gateway' )
			);
		}

		// Preserve custom local/staging API base URLs instead of overwriting with default production endpoint.
		$effective_base_url = ( Cray_PG_Constants::DEFAULT_API_BASE_URL === $current_base_url )
			? $creds['api_base_url']
			: $current_base_url;

		$webhook_url = function_exists( 'WC' ) && WC()
			? WC()->api_request_url( 'cray_pg_webhook' )
			: home_url( '/wc-api/cray_pg_webhook' );

		$settings['api_key_id']                = $creds['api_key_id'];
		$settings['api_secret']                = $creds['api_secret'];
		$settings['api_base_url']              = $effective_base_url;
		$settings['webhook_url']               = $webhook_url;
		$settings['connected_merchant']        = $creds['merchant_name'];
		$settings['is_testnet']                = $creds['testnet'] ? 'yes' : 'no';
		$settings['data_transmission_consent'] = 'yes';
		$settings['enabled']                   = 'yes';

		if ( empty( $settings['title'] ) ) {
			$settings['title'] = __( 'Pay with Cray', 'cray-payment-gateway' );
		}
		if ( empty( $settings['description'] ) ) {
			$settings['description'] = __( 'You will be redirected to Cray to complete your payment securely.', 'cray-payment-gateway' );
		}

		update_option( Cray_PG_Constants::OPTION_KEY, $settings, 'yes' );

		wp_safe_redirect( self::get_settings_url( array( 'cray_status' => 'connected' ) ) );
		exit;
	}

	/**
	 * Disconnect the store from Cray and remove stored credentials.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store administrators can disconnect Cray accounts.', 'cray-payment-gateway' ), 403 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Method not allowed.', 'cray-payment-gateway' ), 405 );
		}

		check_admin_referer( 'cray_pg_disconnect' );

		$settings = get_option( Cray_PG_Constants::OPTION_KEY, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['api_key_id']         = '';
		$settings['api_secret']         = '';
		$settings['connected_merchant'] = '';
		$settings['is_testnet']         = 'no';
		$settings['enabled']            = 'no';

		update_option( Cray_PG_Constants::OPTION_KEY, $settings, 'yes' );

		wp_safe_redirect( self::get_settings_url( array( 'cray_status' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * Build the user-scoped transient key for one-click connect state.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	protected static function get_state_transient_key( $user_id ) {
		return 'cray_pg_connect_state_' . absint( $user_id );
	}
}
