<?php
/**
 * Plugin Name:       Cray Payment Gateway for WooCommerce
 * Plugin URI:        https://cray.pro/docs
 * Description:       Accept instant digital payments in WooCommerce via Cray Payment Gateway with hosted checkout, one-click merchant onboarding, and HMAC-SHA1 verified webhooks.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Cray
 * Author URI:        https://cray.pro
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cray-payment-gateway
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRAY_PG_VERSION', '1.0.0' );
define( 'CRAY_PG_PLUGIN_FILE', __FILE__ );
define( 'CRAY_PG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRAY_PG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once CRAY_PG_PLUGIN_DIR . 'includes/class-cray-pg-constants.php';
require_once CRAY_PG_PLUGIN_DIR . 'includes/class-cray-pg-api-client.php';

/**
 * Declare compatibility with WooCommerce HPOS and Cart/Checkout Blocks.
 */
function cray_pg_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			CRAY_PG_PLUGIN_FILE,
			true
		);
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'cart_checkout_blocks',
			CRAY_PG_PLUGIN_FILE,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'cray_pg_declare_wc_compatibility' );

/**
 * Display an admin notice when WooCommerce is not active.
 */
function cray_pg_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Cray Payment Gateway for WooCommerce requires WooCommerce to be installed and active.', 'cray-payment-gateway' );
	echo '</p></div>';
}

/**
 * Initialize the plugin after all plugins are loaded.
 */
function cray_pg_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', 'cray_pg_missing_woocommerce_notice' );
		return;
	}

	require_once CRAY_PG_PLUGIN_DIR . 'includes/class-cray-pg-gateway.php';
	require_once CRAY_PG_PLUGIN_DIR . 'includes/class-cray-pg-connect.php';

	Cray_PG_Connect::init();

	add_filter( 'woocommerce_payment_gateways', 'cray_pg_register_gateway' );
	add_filter( 'plugin_action_links_' . plugin_basename( CRAY_PG_PLUGIN_FILE ), 'cray_pg_plugin_action_links' );

	// Register WC API endpoints at plugin init so they always resolve even before gateways are instantiated.
	add_action( 'woocommerce_api_cray_pg_webhook', 'cray_pg_dispatch_webhook' );
	add_action( 'woocommerce_api_cray_pg_return', 'cray_pg_dispatch_return' );
}
add_action( 'plugins_loaded', 'cray_pg_init', 11 );

/**
 * Register the Cray payment gateway with WooCommerce.
 *
 * @param array $gateways Existing WooCommerce payment gateways.
 * @return array
 */
function cray_pg_register_gateway( $gateways ) {
	$gateways[] = 'Cray_PG_Gateway';
	return $gateways;
}

/**
 * Add a direct Settings link on the WordPress Plugins page.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function cray_pg_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cray' );
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( $settings_url ),
		esc_html__( 'Settings', 'cray-payment-gateway' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}

/**
 * Retrieve the active Cray_PG_Gateway instance.
 *
 * @return Cray_PG_Gateway|null
 */
function cray_pg_get_gateway_instance() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return null;
	}
	$gateways = WC()->payment_gateways()->payment_gateways();
	if ( isset( $gateways['cray'] ) && $gateways['cray'] instanceof Cray_PG_Gateway ) {
		return $gateways['cray'];
	}
	if ( class_exists( 'Cray_PG_Gateway' ) ) {
		return new Cray_PG_Gateway();
	}
	return null;
}

/**
 * Dispatch incoming Cray webhook requests.
 */
function cray_pg_dispatch_webhook() {
	$gateway = cray_pg_get_gateway_instance();
	if ( $gateway ) {
		$gateway->handle_webhook();
	}
}

/**
 * Dispatch returning customer redirects from Cray hosted checkout.
 */
function cray_pg_dispatch_return() {
	$gateway = cray_pg_get_gateway_instance();
	if ( $gateway ) {
		$gateway->handle_return();
	}
}

/**
 * Register WooCommerce Cart & Checkout Blocks payment method support.
 */
function cray_pg_register_blocks_support() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	require_once CRAY_PG_PLUGIN_DIR . 'includes/class-cray-pg-blocks-support.php';

	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function ( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
			if ( ! class_exists( 'Cray_PG_Gateway' ) ) {
				return;
			}
			$payment_method_registry->register( new Cray_PG_Blocks_Support() );
		}
	);
}
add_action( 'woocommerce_blocks_loaded', 'cray_pg_register_blocks_support' );
