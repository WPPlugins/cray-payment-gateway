<?php
/**
 * WooCommerce Cart & Checkout Blocks integration for Cray Payment Gateway.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers Cray as a payment method in WooCommerce Checkout Blocks.
 */
final class Cray_PG_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * Payment method name matching WC_Payment_Gateway::$id.
	 *
	 * @var string
	 */
	protected $name = Cray_PG_Constants::GATEWAY_ID;

	/**
	 * Cached gateway instance.
	 *
	 * @var Cray_PG_Gateway|null
	 */
	private $gateway = null;

	/**
	 * Initialize settings and gateway instance.
	 */
	public function initialize() {
		$this->settings = get_option( Cray_PG_Constants::OPTION_KEY, array() );
		$this->gateway  = cray_pg_get_gateway_instance();
	}

	/**
	 * Return whether this payment method is active for the current checkout.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( ! $this->gateway ) {
			return false;
		}
		return $this->gateway->is_available();
	}

	/**
	 * Register and return script handles for the Checkout Block frontend.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		$asset_path = CRAY_PG_PLUGIN_DIR . 'assets/js/cray-blocks.asset.php';
		$asset      = file_exists( $asset_path )
			? require $asset_path
			: array(
				'dependencies' => array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
				'version'      => CRAY_PG_VERSION,
			);

		wp_register_script(
			'cray-pg-blocks',
			CRAY_PG_PLUGIN_URL . 'assets/js/cray-blocks.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'cray-pg-blocks',
				'cray-payment-gateway'
			);
		}

		return array( 'cray-pg-blocks' );
	}

	/**
	 * Pass public display data to the Checkout Block JavaScript client.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$title       = $this->gateway ? $this->gateway->get_title() : __( 'Pay with Cray', 'cray-payment-gateway' );
		$description = $this->gateway ? $this->gateway->get_description() : '';

		return array(
			'title'       => $title,
			'description' => $description,
			'icon'        => CRAY_PG_PLUGIN_URL . 'assets/images/cray-logo.png',
			'supports'    => $this->gateway ? array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) : array( 'products' ),
		);
	}
}
