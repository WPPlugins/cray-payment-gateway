<?php
/**
 * Script dependency manifest for WooCommerce Checkout Blocks integration.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array(
		'wc-blocks-registry',
		'wc-settings',
		'wp-element',
		'wp-html-entities',
		'wp-i18n',
	),
	'version'      => '1.0.0',
);
