<?php
/**
 * Cray Merchant Payment Gateway API Client & Security Utilities.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exception raised when a Cray API request or validation fails.
 */
class Cray_PG_API_Exception extends Exception {

	/**
	 * HTTP status code if available.
	 *
	 * @var int|null
	 */
	protected $status_code;

	/**
	 * Truncated response body if available.
	 *
	 * @var string
	 */
	protected $response_body;

	/**
	 * Constructor.
	 *
	 * @param string   $message       Error message.
	 * @param int|null $status_code   HTTP status code.
	 * @param string   $response_body Response body preview.
	 */
	public function __construct( $message, $status_code = null, $response_body = '' ) {
		parent::__construct( $message );
		$this->status_code   = $status_code;
		$this->response_body = $response_body;
	}

	/**
	 * Get HTTP status code.
	 *
	 * @return int|null
	 */
	public function get_status_code() {
		return $this->status_code;
	}

	/**
	 * Get response body preview.
	 *
	 * @return string
	 */
	public function get_response_body() {
		return $this->response_body;
	}
}

/**
 * Thin HTTP client and cryptographic/validation helper for Cray Merchant API.
 */
class Cray_PG_API_Client {

	/**
	 * Cray API Key ID.
	 *
	 * @var string
	 */
	protected $api_key_id;

	/**
	 * Cray API Secret.
	 *
	 * @var string
	 */
	protected $api_secret;

	/**
	 * Cray API Base URL (without trailing slash).
	 *
	 * @var string
	 */
	protected $base_url;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	protected $timeout;

	/**
	 * Optional callable HTTP transport for testing.
	 * Signature: function( string $url, array $args ): array|\WP_Error
	 *
	 * @var callable|null
	 */
	protected $http_transport;

	/**
	 * Constructor.
	 *
	 * @param string        $api_key_id     Cray API Key ID.
	 * @param string        $api_secret     Cray API Secret.
	 * @param string|null   $base_url       Cray API Base URL.
	 * @param int           $timeout        Request timeout in seconds.
	 * @param callable|null $http_transport Optional transport override for unit tests.
	 * @throws Cray_PG_API_Exception When base URL is invalid.
	 */
	public function __construct(
		$api_key_id,
		$api_secret,
		$base_url = null,
		$timeout = Cray_PG_Constants::REQUEST_TIMEOUT_SECONDS,
		$http_transport = null
	) {
		$this->api_key_id     = trim( (string) $api_key_id );
		$this->api_secret     = trim( (string) $api_secret );
		$this->base_url       = self::validate_http_url(
			$base_url ? $base_url : Cray_PG_Constants::DEFAULT_API_BASE_URL,
			'Cray API Base URL'
		);
		$this->timeout        = max( 1, (int) $timeout );
		$this->http_transport = $http_transport;
	}

	/**
	 * Validate that a URL uses http/https with a valid host and no control characters.
	 *
	 * @param mixed  $url        URL to validate.
	 * @param string $field_name Friendly field label for error messages.
	 * @return string Normalized URL without trailing slash.
	 * @throws Cray_PG_API_Exception When URL is invalid.
	 */
	public static function validate_http_url( $url, $field_name = 'URL' ) {
		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: %s: URL field name */
					esc_html__( '%s is required.', 'cray-payment-gateway' ),
					esc_html( $field_name )
				)
			);
		}

		$cleaned = trim( $url );
		if ( preg_match( '/[\s\x00-\x1F\x7F]/', $cleaned ) ) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: %s: URL field name */
					esc_html__( '%s contains invalid whitespace or control characters.', 'cray-payment-gateway' ),
					esc_html( $field_name )
				)
			);
		}

		$parsed = wp_parse_url( $cleaned );
		if (
			! is_array( $parsed ) ||
			empty( $parsed['scheme'] ) ||
			! in_array( strtolower( $parsed['scheme'] ), array( 'http', 'https' ), true ) ||
			empty( $parsed['host'] )
		) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: %s: URL field name */
					esc_html__( '%s must be a valid http:// or https:// URL.', 'cray-payment-gateway' ),
					esc_html( $field_name )
				)
			);
		}

		return rtrim( $cleaned, '/' );
	}

	/**
	 * Validate a Cray order ID to prevent path traversal or URL injection.
	 *
	 * @param mixed $order_id Order ID to validate.
	 * @return string Validated order ID.
	 * @throws Cray_PG_API_Exception When order ID format is invalid.
	 */
	public static function validate_order_id( $order_id ) {
		$cleaned = is_scalar( $order_id ) ? trim( (string) $order_id ) : '';
		if ( ! preg_match( Cray_PG_Constants::ORDER_ID_PATTERN, $cleaned ) ) {
			throw new Cray_PG_API_Exception( esc_html__( 'Invalid Cray order ID format.', 'cray-payment-gateway' ) );
		}
		return $cleaned;
	}

	/**
	 * Compute hex-encoded HMAC-SHA1 signature matching Cray's webhook signer.
	 *
	 * Cray signs webhooks with:
	 *   crypto.createHmac("sha1", apiSecret).update(JSON.stringify(payload)).digest("hex")
	 *
	 * @param string $api_secret  Cray API Secret.
	 * @param string $raw_payload Raw JSON request body bytes.
	 * @return string Lowercase hex HMAC-SHA1 digest, or empty string if secret is empty.
	 */
	public static function compute_hmac( $api_secret, $raw_payload ) {
		if ( '' === (string) $api_secret ) {
			return '';
		}
		return hash_hmac( 'sha1', (string) $raw_payload, (string) $api_secret );
	}

	/**
	 * Constant-time verification of Cray's Authorization header HMAC-SHA1 signature.
	 *
	 * @param string $api_secret         Cray API Secret.
	 * @param string $raw_payload        Raw JSON request body bytes.
	 * @param string $received_signature Received Authorization header value.
	 * @return bool
	 */
	public static function verify_hmac( $api_secret, $raw_payload, $received_signature ) {
		if ( '' === (string) $api_secret || '' === trim( (string) $received_signature ) ) {
			return false;
		}

		$expected  = self::compute_hmac( $api_secret, $raw_payload );
		$signature = trim( (string) $received_signature );

		if ( 0 === stripos( $signature, 'bearer ' ) ) {
			$signature = trim( substr( $signature, 7 ) );
		}

		return hash_equals( strtolower( $expected ), strtolower( $signature ) );
	}

	/**
	 * Map a Cray order status to a WooCommerce action bucket.
	 *
	 * @param string $status Raw Cray status string.
	 * @return string One of: 'complete', 'pending', 'cancel', 'fail', 'unknown'.
	 */
	public static function classify_status( $status ) {
		if ( Cray_PG_Constants::STATUS_COMPLETED === $status ) {
			return 'complete';
		}
		if ( in_array( $status, Cray_PG_Constants::PENDING_STATUSES, true ) ) {
			return 'pending';
		}
		if ( Cray_PG_Constants::STATUS_CANCELLED === $status ) {
			return 'cancel';
		}
		if ( in_array( $status, Cray_PG_Constants::FAILED_STATUSES, true ) ) {
			return 'fail';
		}
		return 'unknown';
	}

	/**
	 * Create a hosted checkout payment order on Cray.
	 *
	 * @param float       $amount       Payment amount (> 0).
	 * @param string      $currency     ISO currency code (USD, AED, EUR, INR).
	 * @param string|null $redirect_url Customer redirect URL after checkout.
	 * @param array|null  $metadata     Optional non-PII metadata.
	 * @param string      $order_type   Cray order type ('PG').
	 * @param int|null    $expire_after Optional expiration timestamp/seconds.
	 * @return array{order_id: string, url: string, raw: array}
	 * @throws Cray_PG_API_Exception On validation, network, or API errors.
	 */
	public function create_order(
		$amount,
		$currency = 'USD',
		$redirect_url = null,
		$metadata = null,
		$order_type = 'PG',
		$expire_after = null
	) {
		if ( ! is_numeric( $amount ) || (float) $amount <= 0 ) {
			throw new Cray_PG_API_Exception( esc_html__( 'Payment amount must be strictly greater than zero.', 'cray-payment-gateway' ) );
		}

		$currency_code = strtoupper( trim( (string) $currency ) );
		if ( ! in_array( $currency_code, Cray_PG_Constants::SUPPORTED_CURRENCIES, true ) ) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: 1: currency code, 2: comma-separated list of supported currencies */
					esc_html__( 'Currency "%1$s" is not supported by Cray. Supported currencies: %2$s.', 'cray-payment-gateway' ),
					esc_html( $currency_code ),
					esc_html( implode( ', ', Cray_PG_Constants::SUPPORTED_CURRENCIES ) )
				)
			);
		}

		$payload = array(
			'amount'    => round( (float) $amount, 6 ),
			'currency'  => $currency_code,
			'orderType' => (string) $order_type,
		);

		if ( $redirect_url ) {
			$payload['redirectUrl'] = self::validate_http_url( $redirect_url, 'Redirect URL' );
		}
		if ( is_array( $metadata ) && ! empty( $metadata ) ) {
			$payload['metadata'] = $metadata;
		}
		if ( null !== $expire_after ) {
			$payload['expireAfter'] = $expire_after;
		}

		$data = $this->request( 'POST', '/payment-gateway/order', $payload, array(), true );

		$raw_order_id = '';
		if ( isset( $data['orderId'] ) && '' !== (string) $data['orderId'] ) {
			$raw_order_id = (string) $data['orderId'];
		} elseif ( isset( $data['_id'] ) && '' !== (string) $data['_id'] ) {
			$raw_order_id = (string) $data['_id'];
		}

		if ( '' === $raw_order_id ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray create order response did not contain an order ID.', 'cray-payment-gateway' )
			);
		}

		$order_id    = self::validate_order_id( $raw_order_id );
		$payment_url = isset( $data['url'] ) ? (string) $data['url'] : '';

		if ( '' === $payment_url ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray did not return a hosted checkout URL.', 'cray-payment-gateway' )
			);
		}

		self::validate_http_url( $payment_url, 'Cray Payment URL' );

		return array(
			'order_id' => $order_id,
			'url'      => $payment_url,
			'raw'      => $data,
		);
	}

	/**
	 * Poll the current status of a Cray order using ?sse=false.
	 *
	 * @param string $order_id Cray Order ID.
	 * @return array{order_id: string, status: string, raw: array}
	 * @throws Cray_PG_API_Exception On validation, network, or API errors.
	 */
	public function get_order_status( $order_id ) {
		$clean_id = self::validate_order_id( $order_id );
		$safe_id  = rawurlencode( $clean_id );

		$data = $this->request(
			'GET',
			'/payment-gateway/order/' . $safe_id,
			null,
			array( 'sse' => 'false' ),
			false
		);

		$status = isset( $data['status'] ) ? (string) $data['status'] : '';
		if ( '' === $status ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray status response did not contain a status field.', 'cray-payment-gateway' )
			);
		}

		return array(
			'order_id' => $clean_id,
			'status'   => $status,
			'raw'      => $data,
		);
	}

	/**
	 * Exchange a single-use Cray WordPress connect code for merchant API credentials.
	 *
	 * @param string        $base_url       Cray API Base URL.
	 * @param string        $code           Single-use connection code.
	 * @param string        $state          CSRF state token.
	 * @param int           $timeout        Request timeout in seconds.
	 * @param callable|null $http_transport Optional transport override for unit tests.
	 * @return array{api_key_id: string, api_secret: string, api_base_url: string, webhook_url: string, merchant_name: string, testnet: bool}
	 * @throws Cray_PG_API_Exception On network, HTTP, or response errors.
	 */
	public static function exchange_connect_code(
		$base_url,
		$code,
		$state,
		$timeout = Cray_PG_Constants::REQUEST_TIMEOUT_SECONDS,
		$http_transport = null
	) {
		$clean_base = self::validate_http_url(
			$base_url ? $base_url : Cray_PG_Constants::DEFAULT_API_BASE_URL,
			'Cray API Base URL'
		);
		$url        = $clean_base . '/payment-gateway/wordpress/exchange';

		$args = array(
			'method'  => 'POST',
			'timeout' => max( 1, (int) $timeout ),
			'headers' => array(
				'Content-Type' => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'code'  => (string) $code,
					'state' => (string) $state,
				)
			),
		);

		$response = is_callable( $http_transport )
			? call_user_func( $http_transport, $url, $args )
			: wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: %s: error message */
					esc_html__( 'Unable to reach Cray API: %s', 'cray-payment-gateway' ),
					esc_html( $response->get_error_message() )
				)
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );

		if ( $status_code >= 400 || $status_code < 200 ) {
			$preview = substr( trim( $raw_body ), 0, 500 );
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: 1: HTTP status code, 2: error preview */
					esc_html__( 'Cray connection exchange failed (HTTP %1$d): %2$s', 'cray-payment-gateway' ),
					absint( $status_code ),
					'' !== $preview ? esc_html( $preview ) : esc_html__( 'Request failed', 'cray-payment-gateway' )
				),
				absint( $status_code ),
				esc_html( $preview )
			);
		}

		$data = json_decode( $raw_body, true );
		if ( ! is_array( $data ) ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray connection exchange returned invalid JSON.', 'cray-payment-gateway' ),
				absint( $status_code ),
				esc_html( substr( $raw_body, 0, 500 ) )
			);
		}

		$api_key_id = isset( $data['apiKeyId'] ) ? trim( (string) $data['apiKeyId'] ) : '';
		$api_secret = isset( $data['apiSecret'] ) ? trim( (string) $data['apiSecret'] ) : '';

		if ( '' === $api_key_id || '' === $api_secret ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray connection exchange response is missing API credentials.', 'cray-payment-gateway' )
			);
		}

		$returned_base  = isset( $data['apiBaseUrl'] ) ? trim( (string) $data['apiBaseUrl'] ) : '';
		$validated_base = '' !== $returned_base
			? self::validate_http_url( $returned_base, 'Cray API Base URL' )
			: $clean_base;

		return array(
			'api_key_id'    => $api_key_id,
			'api_secret'    => $api_secret,
			'api_base_url'  => $validated_base,
			'webhook_url'   => isset( $data['webhookUrl'] ) ? (string) $data['webhookUrl'] : '',
			'merchant_name' => isset( $data['merchantName'] ) ? (string) $data['merchantName'] : '',
			'testnet'       => ! empty( $data['testnet'] ),
		);
	}

	/**
	 * Execute an HTTP request against the Cray API.
	 *
	 * @param string     $method        HTTP method.
	 * @param string     $path          Relative API path.
	 * @param array|null $payload       Optional JSON body array.
	 * @param array      $query_params  Optional query parameters.
	 * @param bool       $authenticated Whether to send Authorization header.
	 * @return array Decoded JSON response array.
	 * @throws Cray_PG_API_Exception On network, HTTP, or JSON decode errors.
	 */
	protected function request( $method, $path, $payload = null, $query_params = array(), $authenticated = true ) {
		$url = $this->base_url . '/' . ltrim( (string) $path, '/' );
		if ( ! empty( $query_params ) ) {
			$url = add_query_arg( $query_params, $url );
		}

		$headers = array();
		if ( $authenticated ) {
			if ( '' === $this->api_key_id || '' === $this->api_secret ) {
				throw new Cray_PG_API_Exception( esc_html__( 'Cray API Key ID and API Secret are required.', 'cray-payment-gateway' ) );
			}
			$headers['Authorization'] = 'Bearer ' . $this->api_key_id . ':' . $this->api_secret;
		}

		$args = array(
			'method'  => strtoupper( (string) $method ),
			'timeout' => $this->timeout,
			'headers' => $headers,
		);

		if ( null !== $payload ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $payload );
		}

		$response = is_callable( $this->http_transport )
			? call_user_func( $this->http_transport, $url, $args )
			: wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: %s: error message */
					esc_html__( 'Unable to reach Cray API: %s', 'cray-payment-gateway' ),
					esc_html( $response->get_error_message() )
				)
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );

		if ( $status_code >= 400 || $status_code < 200 ) {
			$preview = substr( trim( $raw_body ), 0, 500 );
			throw new Cray_PG_API_Exception(
				sprintf(
					/* translators: 1: HTTP status code, 2: error preview */
					esc_html__( 'Cray API error (HTTP %1$d): %2$s', 'cray-payment-gateway' ),
					absint( $status_code ),
					'' !== $preview ? esc_html( $preview ) : esc_html__( 'Request failed', 'cray-payment-gateway' )
				),
				absint( $status_code ),
				esc_html( $preview )
			);
		}

		$decoded = json_decode( $raw_body, true );
		if ( ! is_array( $decoded ) ) {
			throw new Cray_PG_API_Exception(
				esc_html__( 'Cray API returned an invalid JSON response.', 'cray-payment-gateway' ),
				absint( $status_code ),
				esc_html( substr( $raw_body, 0, 500 ) )
			);
		}

		return $decoded;
	}
}
