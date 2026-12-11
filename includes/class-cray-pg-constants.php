<?php
/**
 * Constants for Cray Payment Gateway.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared constants matching the Cray Merchant Payment Gateway API.
 */
class Cray_PG_Constants {

	const GATEWAY_ID = 'cray';

	const DEFAULT_API_BASE_URL  = 'https://merchant-api.cray.pro';
	const DEFAULT_DASHBOARD_URL = 'https://merchant.cray.pro';
	const PRIVACY_POLICY_URL    = 'https://cray.pro/privacy-policy/';
	const TERMS_OF_SERVICE_URL  = 'https://cray.pro/terms-of-service';
	const DOCS_URL              = 'https://cray.pro/docs';

	const CONNECT_STATE_TTL_SECONDS = 600;
	const REQUEST_TIMEOUT_SECONDS   = 15;
	const MAX_WEBHOOK_BODY_BYTES    = 65536;
	const ORDER_ID_PATTERN          = '/^[A-Za-z0-9_-]{8,64}$/';

	const SUPPORTED_CURRENCIES = array(
		'USD',
		'AED',
		'EUR',
		'INR',
	);

	const STATUS_INITIALIZED = 'Initialized';
	const STATUS_PROCESSING  = 'Processing';
	const STATUS_COMPLETED   = 'Completed';
	const STATUS_FAILED      = 'Failed';
	const STATUS_CANCELLED   = 'Cancelled';
	const STATUS_QR_SCANNED  = 'QR_Scanned';
	const STATUS_QR_EXPIRED  = 'QR_Expired';
	const STATUS_QR_REJECTED = 'QR_Rejected';
	const STATUS_LOW_BALANCE = 'Low_Balance';

	const PENDING_STATUSES = array(
		self::STATUS_INITIALIZED,
		self::STATUS_PROCESSING,
		self::STATUS_QR_SCANNED,
	);

	const FAILED_STATUSES = array(
		self::STATUS_FAILED,
		self::STATUS_QR_REJECTED,
		self::STATUS_QR_EXPIRED,
		self::STATUS_LOW_BALANCE,
	);

	const TERMINAL_STATUSES = array(
		self::STATUS_COMPLETED,
		self::STATUS_FAILED,
		self::STATUS_CANCELLED,
	);

	const META_CRAY_ORDER_ID = '_cray_order_id';
	const META_CRAY_STATUS   = '_cray_payment_status';
	const OPTION_KEY         = 'woocommerce_cray_settings';
}
