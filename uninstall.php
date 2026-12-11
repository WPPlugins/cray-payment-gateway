<?php
/**
 * Uninstall routine for Cray Payment Gateway for WooCommerce.
 *
 * Removes plugin settings and temporary connect transients while preserving
 * historical WooCommerce order metadata.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'woocommerce_cray_settings' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clean up dynamic per-user connect transients and order locks on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_cray_pg_connect_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cray_pg_connect_' ) . '%',
		$wpdb->esc_like( '_site_transient_cray_pg_connect_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_cray_pg_connect_' ) . '%',
		$wpdb->esc_like( 'cray_pg_order_lock_' ) . '%'
	)
);
