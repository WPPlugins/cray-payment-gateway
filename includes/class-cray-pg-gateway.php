<?php
/**
 * WooCommerce Payment Gateway implementation for Cray.
 *
 * @package Cray_Payment_Gateway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cray Payment Gateway for WooCommerce.
 */
class Cray_PG_Gateway extends WC_Payment_Gateway {

	/**
	 * Cray API Key ID.
	 *
	 * @var string
	 */
	protected $api_key_id = '';

	/**
	 * Cray API Secret.
	 *
	 * @var string
	 */
	protected $api_secret = '';

	/**
	 * Cray API Base URL.
	 *
	 * @var string
	 */
	protected $api_base_url = Cray_PG_Constants::DEFAULT_API_BASE_URL;

	/**
	 * Cray Merchant Dashboard URL.
	 *
	 * @var string
	 */
	protected $dashboard_url = Cray_PG_Constants::DEFAULT_DASHBOARD_URL;

	/**
	 * Connected Cray merchant display name.
	 *
	 * @var string
	 */
	protected $connected_merchant = '';

	/**
	 * Whether connected merchant is in Test Mode.
	 *
	 * @var bool
	 */
	protected $is_testnet = false;

	/**
	 * Whether admin consented to Cray data transmission.
	 *
	 * @var bool
	 */
	protected $data_transmission_consent = false;

	/**
	 * Whether debug logging is enabled.
	 *
	 * @var bool
	 */
	protected $debug = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = Cray_PG_Constants::GATEWAY_ID;
		$this->icon               = CRAY_PG_PLUGIN_URL . 'assets/images/cray-logo.png';
		$this->has_fields         = false;
		$this->method_title       = __( 'Cray', 'cray-payment-gateway' );
		$this->method_description = __( 'Accept fast digital payments via Cray hosted checkout with automatic webhook confirmation.', 'cray-payment-gateway' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title                     = $this->get_option( 'title', __( 'Pay with Cray', 'cray-payment-gateway' ) );
		$this->description               = $this->get_option( 'description', __( 'You will be redirected to Cray to complete your payment securely.', 'cray-payment-gateway' ) );
		$this->enabled                   = $this->get_option( 'enabled', 'no' );
		$this->api_key_id                = trim( (string) $this->get_option( 'api_key_id', '' ) );
		$this->api_secret                = trim( (string) $this->get_option( 'api_secret', '' ) );
		$this->api_base_url              = trim( (string) $this->get_option( 'api_base_url', Cray_PG_Constants::DEFAULT_API_BASE_URL ) );
		$this->dashboard_url             = trim( (string) $this->get_option( 'dashboard_url', Cray_PG_Constants::DEFAULT_DASHBOARD_URL ) );
		$this->connected_merchant        = trim( (string) $this->get_option( 'connected_merchant', '' ) );
		$this->is_testnet                = 'yes' === $this->get_option( 'is_testnet', 'no' );
		$this->data_transmission_consent = 'yes' === $this->get_option( 'data_transmission_consent', 'no' );
		$this->debug                     = 'yes' === $this->get_option( 'debug', 'no' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Define WooCommerce gateway settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'data_transmission_consent' => array(
				'title'       => __( 'Data Transmission Consent', 'cray-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'I consent to transmitting store name, callback URLs, payment amount, currency, and WooCommerce order reference to Cray.', 'cray-payment-gateway' ),
				'default'     => 'no',
				'description' => sprintf(
					/* translators: %s: Cray privacy policy URL */
					__( 'Required before connecting or enabling Cray payments. No customer personal data (name, email, phone, or address) is transmitted. Privacy Policy: %s', 'cray-payment-gateway' ),
					'<a href="' . esc_url( Cray_PG_Constants::PRIVACY_POLICY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( Cray_PG_Constants::PRIVACY_POLICY_URL ) . '</a>'
				),
			),
			'enabled'                   => array(
				'title'   => __( 'Enable/Disable', 'cray-payment-gateway' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Cray Payment Gateway', 'cray-payment-gateway' ),
				'default' => 'no',
			),
			'title'                     => array(
				'title'       => __( 'Title', 'cray-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'Payment method title displayed to customers during checkout.', 'cray-payment-gateway' ),
				'default'     => __( 'Pay with Cray', 'cray-payment-gateway' ),
				'desc_tip'    => true,
			),
			'description'               => array(
				'title'       => __( 'Description', 'cray-payment-gateway' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description displayed to customers during checkout.', 'cray-payment-gateway' ),
				'default'     => __( 'You will be redirected to Cray to complete your payment securely.', 'cray-payment-gateway' ),
				'desc_tip'    => true,
			),
			'credentials_section'       => array(
				'title'       => __( 'API Credentials (Manual Configuration)', 'cray-payment-gateway' ),
				'type'        => 'title',
				'description' => __( 'Populated automatically when you use Connect with Cray above, or enter credentials manually from your Cray Merchant Dashboard.', 'cray-payment-gateway' ),
			),
			'api_key_id'                => array(
				'title'       => __( 'Cray API Key ID', 'cray-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'The API Key ID generated in the Cray Merchant Dashboard.', 'cray-payment-gateway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'api_secret'                => array(
				'title'       => __( 'Cray API Secret', 'cray-payment-gateway' ),
				'type'        => 'password',
				'description' => __( 'The API Secret generated in the Cray Merchant Dashboard (also used to verify webhook signatures).', 'cray-payment-gateway' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'webhook_url'               => array(
				'title'             => __( 'Webhook URL', 'cray-payment-gateway' ),
				'type'              => 'text',
				'default'           => $this->get_webhook_url(),
				'description'       => __( 'If configuring API keys manually, paste this URL into the Webhook URL field in your Cray Merchant Dashboard.', 'cray-payment-gateway' ),
				'custom_attributes' => array(
					'readonly' => 'readonly',
				),
				'class'             => 'cray-pg-webhook-input',
			),
			'advanced_section'          => array(
				'title'       => __( 'Advanced Settings', 'cray-payment-gateway' ),
				'type'        => 'title',
				'description' => __( 'Default endpoints work for production and Test Mode accounts. Only change these for custom environments.', 'cray-payment-gateway' ),
			),
			'api_base_url'              => array(
				'title'       => __( 'Cray API Base URL', 'cray-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'Base URL for the Cray Merchant API (default: https://merchant-api.cray.pro).', 'cray-payment-gateway' ),
				'default'     => Cray_PG_Constants::DEFAULT_API_BASE_URL,
				'desc_tip'    => true,
			),
			'dashboard_url'             => array(
				'title'       => __( 'Cray Dashboard URL', 'cray-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'URL of the Cray Merchant Dashboard used for one-click connection (default: https://merchant.cray.pro).', 'cray-payment-gateway' ),
				'default'     => Cray_PG_Constants::DEFAULT_DASHBOARD_URL,
				'desc_tip'    => true,
			),
			'debug'                     => array(
				'title'       => __( 'Debug Log', 'cray-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable debug logging', 'cray-payment-gateway' ),
				'default'     => 'no',
				'description' => __( 'Log Cray API and webhook events to WooCommerce → Status → Logs (secrets are never logged).', 'cray-payment-gateway' ),
			),
		);
	}

	/**
	 * Enqueue admin scripts and styles on the Cray WooCommerce settings screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		if ( $this->id !== $section ) {
			return;
		}

		wp_enqueue_style(
			'cray-pg-admin',
			CRAY_PG_PLUGIN_URL . 'assets/css/cray-admin.css',
			array(),
			CRAY_PG_VERSION
		);

		wp_enqueue_script(
			'cray-pg-admin',
			CRAY_PG_PLUGIN_URL . 'assets/js/cray-admin.js',
			array(),
			CRAY_PG_VERSION,
			true
		);

		wp_localize_script(
			'cray-pg-admin',
			'crayPgAdmin',
			array(
				'connectUrl'       => admin_url( 'admin-post.php' ),
				'connectAction'    => 'cray_pg_connect_start',
				'connectNonce'     => wp_create_nonce( 'cray_pg_connect_start' ),
				'disconnectAction' => 'cray_pg_disconnect',
				'disconnectNonce'  => wp_create_nonce( 'cray_pg_disconnect' ),
				'copyLabel'        => __( 'Copy URL', 'cray-payment-gateway' ),
				'copiedLabel'      => __( 'Copied!', 'cray-payment-gateway' ),
				'consentRequired'  => __( 'Please check "Data Transmission Consent" before connecting with Cray.', 'cray-payment-gateway' ),
				'disconnectPrompt' => __( 'Disconnect this store from Cray and remove saved API credentials?', 'cray-payment-gateway' ),
			)
		);
	}

	/**
	 * Render the gateway settings screen including the One-Click Connect panel.
	 */
	public function admin_options() {
		$is_connected   = $this->is_connected();
		$store_currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$connect_url    = wp_nonce_url(
			admin_url( 'admin-post.php?action=cray_pg_connect_start' ),
			'cray_pg_connect_start'
		);

		echo '<h2>' . esc_html( $this->get_method_title() ) . '</h2>';
		echo wp_kses_post( wpautop( $this->get_method_description() ) );

		$this->render_admin_status_notices( $store_currency );

		?>
		<div class="cray-pg-notice-box">
			<strong><?php esc_html_e( 'External Service & Data Notice:', 'cray-payment-gateway' ); ?></strong>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: 1: Cray API domain, 2: Terms of Service link, 3: Privacy Policy link */
					__( 'Cray is an external payment service (%1$s). Connecting or processing payments transmits your store name, callback URLs, payment amount, currency, and WooCommerce order reference to Cray. No customer personal data (name, email, phone, or address) is sent. Terms of Service: %2$s | Privacy Policy: %3$s', 'cray-payment-gateway' ),
					'<code>merchant-api.cray.pro</code>',
					'<a href="' . esc_url( Cray_PG_Constants::TERMS_OF_SERVICE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( Cray_PG_Constants::TERMS_OF_SERVICE_URL ) . '</a>',
					'<a href="' . esc_url( Cray_PG_Constants::PRIVACY_POLICY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( Cray_PG_Constants::PRIVACY_POLICY_URL ) . '</a>'
				)
			);
			?>
		</div>

		<div class="cray-pg-connect-card">
			<div class="cray-pg-connect-card__header">
				<img
					src="<?php echo esc_url( $this->icon ); ?>"
					alt="<?php esc_attr_e( 'Cray', 'cray-payment-gateway' ); ?>"
					class="cray-pg-connect-card__logo"
				/>
				<div class="cray-pg-connect-card__meta">
					<h3><?php esc_html_e( 'One-Click Connection', 'cray-payment-gateway' ); ?></h3>
					<p>
						<?php
						if ( $is_connected ) {
							if ( '' !== $this->connected_merchant ) {
								printf(
									/* translators: %s: Connected Cray merchant name */
									esc_html__( 'Connected to Cray account: %s', 'cray-payment-gateway' ),
									esc_html( $this->connected_merchant )
								);
							} else {
								esc_html_e( 'Your store has Cray API credentials configured.', 'cray-payment-gateway' );
							}
						} else {
							esc_html_e( 'Connect your Cray Merchant Dashboard in one click to automatically configure your API credentials and webhook URL.', 'cray-payment-gateway' );
						}
						?>
					</p>
				</div>
				<div class="cray-pg-connect-card__badges">
					<?php if ( $is_connected ) : ?>
						<span class="cray-pg-badge cray-pg-badge--success">
							<?php esc_html_e( 'Connected', 'cray-payment-gateway' ); ?>
						</span>
						<?php if ( $this->is_testnet ) : ?>
							<span class="cray-pg-badge cray-pg-badge--warning">
								<?php esc_html_e( 'Test Mode', 'cray-payment-gateway' ); ?>
							</span>
						<?php endif; ?>
					<?php else : ?>
						<span class="cray-pg-badge cray-pg-badge--neutral">
							<?php esc_html_e( 'Not Connected', 'cray-payment-gateway' ); ?>
						</span>
					<?php endif; ?>
				</div>
			</div>

			<div class="cray-pg-connect-card__actions">
				<a
					href="<?php echo esc_url( $connect_url ); ?>"
					class="<?php echo esc_attr( 'button ' . ( $is_connected ? 'button-secondary' : 'button-primary' ) . ' cray-pg-connect-btn' ); ?>"
					id="cray-pg-connect-btn"
				>
					<?php echo $is_connected ? esc_html__( 'Reconnect Cray', 'cray-payment-gateway' ) : esc_html__( 'Connect with Cray', 'cray-payment-gateway' ); ?>
				</a>

				<?php if ( $is_connected ) : ?>
					<button
						type="button"
						class="button button-link-delete cray-pg-disconnect-btn"
						id="cray-pg-disconnect-btn"
					>
						<?php esc_html_e( 'Disconnect', 'cray-payment-gateway' ); ?>
					</button>
				<?php endif; ?>
			</div>
		</div>

		<table class="form-table">
			<?php $this->generate_settings_html(); ?>
		</table>
		<?php
	}

	/**
	 * Render status notices for connect callback results and currency warnings.
	 *
	 * @param string $store_currency Active WooCommerce currency code.
	 */
	protected function render_admin_status_notices( $store_currency ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status query flags set on redirect.
		$connect_status = isset( $_GET['cray_status'] ) ? sanitize_key( wp_unslash( $_GET['cray_status'] ) ) : '';

		if ( 'connected' === $connect_status ) {
			echo '<div class="notice notice-success inline"><p>';
			echo esc_html__( 'Successfully connected to Cray! Your API credentials and webhook URL have been configured automatically.', 'cray-payment-gateway' );
			echo '</p></div>';
		} elseif ( 'disconnected' === $connect_status ) {
			echo '<div class="notice notice-info inline"><p>';
			echo esc_html__( 'Disconnected from Cray and cleared saved API credentials.', 'cray-payment-gateway' );
			echo '</p></div>';
		} elseif ( 'connect_error' === $connect_status ) {
			$error_key = 'cray_pg_connect_error_' . get_current_user_id();
			$error_msg = get_transient( $error_key );
			delete_transient( $error_key );
			echo '<div class="notice notice-error inline"><p>';
			echo esc_html(
				is_string( $error_msg ) && '' !== $error_msg
					? $error_msg
					: __( 'Could not complete Cray connection. Please try again.', 'cray-payment-gateway' )
			);
			echo '</p></div>';
		}

		if ( ! in_array( strtoupper( $store_currency ), Cray_PG_Constants::SUPPORTED_CURRENCIES, true ) ) {
			echo '<div class="notice notice-warning inline"><p>';
			printf(
				/* translators: 1: current store currency, 2: supported currencies */
				esc_html__( 'Your store currency (%1$s) is not currently supported by Cray. Cray checkout is only shown for: %2$s.', 'cray-payment-gateway' ),
				esc_html( $store_currency ),
				esc_html( implode( ', ', Cray_PG_Constants::SUPPORTED_CURRENCIES ) )
			);
			echo '</p></div>';
		}
	}

	/**
	 * Validate and persist admin settings, enforcing consent and valid URLs.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();

		// Always keep the computed webhook URL synced and preserve internal connect metadata.
		$this->settings['webhook_url']        = $this->get_webhook_url();
		$this->settings['connected_merchant'] = $this->connected_merchant;
		$this->settings['is_testnet']         = $this->is_testnet ? 'yes' : 'no';

		update_option( $this->get_option_key(), $this->settings, 'yes' );

		return $saved;
	}

	/**
	 * Enforce data transmission consent before enabling the gateway.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Submitted value.
	 * @return string
	 */
	public function validate_enabled_field( $key, $value ) {
		$enabled   = ! is_null( $value ) ? 'yes' : 'no';
		$post_data = $this->get_post_data();
		$consented = ! empty( $post_data[ $this->get_field_key( 'data_transmission_consent' ) ] );

		if ( 'yes' === $enabled && ! $consented ) {
			WC_Admin_Settings::add_error(
				__( 'Please confirm consent to Cray data transmission before enabling the Cray payment gateway.', 'cray-payment-gateway' )
			);
			return 'no';
		}

		return $enabled;
	}

	/**
	 * Validate Cray API Base URL setting field.
	 *
	 * @param string $key   Field key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function validate_api_base_url_field( $key, $value ) {
		$current = $this->api_base_url ? $this->api_base_url : Cray_PG_Constants::DEFAULT_API_BASE_URL;
		if ( ! current_user_can( 'manage_options' ) ) {
			return $current;
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return Cray_PG_Constants::DEFAULT_API_BASE_URL;
		}
		try {
			return Cray_PG_API_Client::validate_http_url( $value, __( 'Cray API Base URL', 'cray-payment-gateway' ) );
		} catch ( Cray_PG_API_Exception $exc ) {
			WC_Admin_Settings::add_error( $exc->getMessage() );
			return $current;
		}
	}

	/**
	 * Validate Cray Dashboard URL setting field.
	 *
	 * @param string $key   Field key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function validate_dashboard_url_field( $key, $value ) {
		$current = $this->dashboard_url ? $this->dashboard_url : Cray_PG_Constants::DEFAULT_DASHBOARD_URL;
		if ( ! current_user_can( 'manage_options' ) ) {
			return $current;
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return Cray_PG_Constants::DEFAULT_DASHBOARD_URL;
		}
		try {
			return Cray_PG_API_Client::validate_http_url( $value, __( 'Cray Dashboard URL', 'cray-payment-gateway' ) );
		} catch ( Cray_PG_API_Exception $exc ) {
			WC_Admin_Settings::add_error( $exc->getMessage() );
			return $current;
		}
	}

	/**
	 * Keep the Webhook URL read-only and always computed from the current site URL.
	 *
	 * @param string $key   Field key.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public function validate_webhook_url_field( $key, $value ) {
		return $this->get_webhook_url();
	}

	/**
	 * Whether Cray API credentials are configured.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return '' !== $this->api_key_id && '' !== $this->api_secret;
	}

	/**
	 * Return the public WooCommerce webhook URL for Cray.
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		if ( function_exists( 'WC' ) && WC() ) {
			return WC()->api_request_url( 'cray_pg_webhook' );
		}
		return home_url( '/wc-api/cray_pg_webhook' );
	}

	/**
	 * Build a configured Cray API client instance.
	 *
	 * @return Cray_PG_API_Client
	 * @throws Cray_PG_API_Exception When API base URL is invalid.
	 */
	public function get_api_client() {
		return new Cray_PG_API_Client(
			$this->api_key_id,
			$this->api_secret,
			$this->api_base_url ? $this->api_base_url : Cray_PG_Constants::DEFAULT_API_BASE_URL
		);
	}

	/**
	 * Check whether the gateway is available for the current checkout.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( ! $this->data_transmission_consent ) {
			return false;
		}
		if ( ! $this->is_connected() ) {
			return false;
		}
		$currency = strtoupper( (string) get_woocommerce_currency() );
		if ( ! in_array( $currency, Cray_PG_Constants::SUPPORTED_CURRENCIES, true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Create a Cray hosted checkout session and redirect the shopper.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Unable to find your order. Please try again.', 'cray-payment-gateway' ), 'error' );
			return array( 'result' => 'failure' );
		}

		if ( ! $this->data_transmission_consent ) {
			wc_add_notice( __( 'Cray payments are not currently enabled for this store.', 'cray-payment-gateway' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$return_url = add_query_arg(
			array(
				'order_id' => $order->get_id(),
				'key'      => $order->get_order_key(),
			),
			WC()->api_request_url( 'cray_pg_return' )
		);

		try {
			$client     = $this->get_api_client();
			$order_data = $client->create_order(
				(float) $order->get_total(),
				$order->get_currency(),
				$return_url,
				array(
					'wc_order_id'     => $order->get_id(),
					'wc_order_number' => $order->get_order_number(),
					'wc_order_key'    => $order->get_order_key(),
				),
				'PG'
			);
		} catch ( Cray_PG_API_Exception $exc ) {
			$this->log(
				sprintf( 'Failed to create Cray payment order for WC order #%d: %s', $order->get_id(), $exc->getMessage() ),
				'error'
			);
			wc_add_notice(
				__( 'Unable to start Cray checkout right now. Please try again or choose another payment method.', 'cray-payment-gateway' ),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		$cray_order_id = $order_data['order_id'];
		$payment_url   = $order_data['url'];

		$order->set_transaction_id( $cray_order_id );
		$order->update_meta_data( Cray_PG_Constants::META_CRAY_ORDER_ID, $cray_order_id );
		$order->update_meta_data( Cray_PG_Constants::META_CRAY_STATUS, Cray_PG_Constants::STATUS_INITIALIZED );
		$order->save();

		$order->add_order_note(
			sprintf(
				/* translators: %s: Cray Order ID */
				__( 'Cray hosted checkout initialized (Cray Order ID: %s).', 'cray-payment-gateway' ),
				$cray_order_id
			)
		);

		$this->log( sprintf( 'Created Cray order %s for WC order #%d.', $cray_order_id, $order->get_id() ) );

		return array(
			'result'   => 'success',
			'redirect' => $payment_url,
		);
	}

	/**
	 * Handle authoritative server-to-server webhook notifications from Cray.
	 *
	 * Expected JSON payload:
	 *   {"_id": "<orderId>", "status": "<status>"}
	 * Expected Header:
	 *   Authorization: <hmac-sha1-hex>
	 */
	public function handle_webhook() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			$this->send_plain_response( 'Method not allowed', 405 );
		}

		$content_length = isset( $_SERVER['CONTENT_LENGTH'] ) ? absint( $_SERVER['CONTENT_LENGTH'] ) : 0;
		if ( $content_length > Cray_PG_Constants::MAX_WEBHOOK_BODY_BYTES ) {
			$this->send_plain_response( 'Payload too large', 413 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading raw HTTP POST body stream for HMAC-SHA1 verification; WP_Filesystem cannot read php://input.
		$raw_body = file_get_contents( 'php://input' );
		if ( false === $raw_body ) {
			$raw_body = '';
		}
		if ( strlen( $raw_body ) > Cray_PG_Constants::MAX_WEBHOOK_BODY_BYTES ) {
			$this->send_plain_response( 'Payload too large', 413 );
		}

		$signature = $this->get_authorization_header();

		// Verify HMAC signature before JSON parsing or order lookup to prevent probing & order ID enumeration.
		if ( ! Cray_PG_API_Client::verify_hmac( $this->api_secret, $raw_body, $signature ) ) {
			$this->log( 'Cray webhook HMAC verification failed.', 'warning' );
			$this->send_plain_response( 'Invalid signature', 403 );
		}

		$payload = json_decode( $raw_body, true );
		if ( ! is_array( $payload ) ) {
			$this->log( 'Cray webhook received invalid JSON body.', 'warning' );
			$this->send_plain_response( 'Invalid JSON payload', 400 );
		}

		$raw_order_id = '';
		if ( isset( $payload['_id'] ) && '' !== (string) $payload['_id'] ) {
			$raw_order_id = (string) $payload['_id'];
		} elseif ( isset( $payload['orderId'] ) && '' !== (string) $payload['orderId'] ) {
			$raw_order_id = (string) $payload['orderId'];
		}

		$status = isset( $payload['status'] ) ? trim( (string) $payload['status'] ) : '';
		if ( '' === $raw_order_id || '' === $status ) {
			$this->log( 'Cray webhook missing _id or status.', 'warning' );
			$this->send_plain_response( 'Missing order ID or status', 400 );
		}

		try {
			$cray_order_id = Cray_PG_API_Client::validate_order_id( $raw_order_id );
		} catch ( Cray_PG_API_Exception $exc ) {
			$this->log( 'Cray webhook received invalid order ID format.', 'warning' );
			$this->send_plain_response( 'Invalid order ID', 400 );
		}

		$order = $this->find_order_by_cray_id( $cray_order_id );
		if ( ! $order ) {
			$this->log( sprintf( 'Cray webhook matched no WooCommerce order for Cray order %s.', $cray_order_id ), 'warning' );
			$this->send_plain_response( 'Order not found', 404 );
		}

		$stored_order_id = (string) $order->get_meta( Cray_PG_Constants::META_CRAY_ORDER_ID );
		if ( '' === $stored_order_id || $stored_order_id !== $cray_order_id ) {
			$this->log(
				sprintf( 'Cray order ID mismatch on WC order #%d: expected=%s got=%s', $order->get_id(), $stored_order_id, $cray_order_id ),
				'warning'
			);
			$this->send_plain_response( 'Order ID mismatch', 400 );
		}

		$this->apply_cray_status( $order, $status, 'webhook' );
		$this->send_plain_response( 'ok', 200 );
	}

	/**
	 * Handle customer browser return from Cray hosted checkout.
	 *
	 * Return query parameters are never trusted for payment status or order ID overrides;
	 * status is verified server-side against Cray's Status API using the stored Cray Order ID.
	 */
	public function handle_return() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public return URL authenticated by WooCommerce order key.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public return URL authenticated by WooCommerce order key.
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		$order = $order_id ? wc_get_order( $order_id ) : false;
		if (
			! $order ||
			$this->id !== $order->get_payment_method() ||
			'' === $order_key ||
			! hash_equals( $order->get_order_key(), $order_key )
		) {
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$stored_order_id = (string) $order->get_meta( Cray_PG_Constants::META_CRAY_ORDER_ID );

		if ( '' !== $stored_order_id && ! $order->is_paid() ) {
			try {
				$client      = $this->get_api_client();
				$status_data = $client->get_order_status( $stored_order_id );
				$this->apply_cray_status( $order, $status_data['status'], 'return' );
				// Reload order after status transition.
				$order = wc_get_order( $order->get_id() );
			} catch ( Cray_PG_API_Exception $exc ) {
				$this->log(
					sprintf( 'Could not verify Cray order %s status on return: %s', $stored_order_id, $exc->getMessage() ),
					'warning'
				);
			}
		}

		if ( $order->has_status( array( 'failed', 'cancelled' ) ) ) {
			wc_add_notice(
				__( 'Your Cray payment was not completed. Please try again or choose another payment method.', 'cray-payment-gateway' ),
				'error'
			);
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		wp_safe_redirect( $this->get_return_url( $order ) );
		exit;
	}

	/**
	 * Apply a verified Cray order status to a WooCommerce order idempotently.
	 *
	 * Uses a short atomic per-order lock to prevent duplicate completion when
	 * Cray's webhook and the customer's return redirect arrive simultaneously.
	 *
	 * @param WC_Order $order  WooCommerce order.
	 * @param string   $status Cray status string.
	 * @param string   $source Source label ('webhook' or 'return').
	 */
	public function apply_cray_status( WC_Order $order, $status, $source = 'webhook' ) {
		$order_id = $order->get_id();
		$locked   = $this->acquire_order_lock( $order_id );
		if ( ! $locked ) {
			$this->log(
				sprintf( 'Skipped concurrent Cray status "%s" (%s) while another update is in flight for WC order #%d.', $status, $source, $order_id )
			);
			return;
		}

		try {
			// Reload fresh order state inside the lock when running under WordPress/WooCommerce.
			if ( function_exists( 'wc_get_order' ) ) {
				$fresh_order = wc_get_order( $order_id );
				if ( $fresh_order instanceof WC_Order ) {
					$order = $fresh_order;
				}
			}

			// Never regress an already paid order.
			if ( $order->is_paid() ) {
				$this->log(
					sprintf( 'Ignoring Cray status "%s" (%s) for already paid WC order #%d.', $status, $source, $order->get_id() )
				);
				return;
			}

			$cray_order_id = (string) $order->get_meta( Cray_PG_Constants::META_CRAY_ORDER_ID );
			$bucket        = Cray_PG_API_Client::classify_status( $status );

			$order->update_meta_data( Cray_PG_Constants::META_CRAY_STATUS, $status );
			$order->save();

			$this->log(
				sprintf(
					'Processing Cray status "%s" (bucket=%s, source=%s) for WC order #%d (Cray order %s).',
					$status,
					$bucket,
					$source,
					$order->get_id(),
					$cray_order_id
				)
			);

			switch ( $bucket ) {
				case 'complete':
					$order->payment_complete( $cray_order_id );
					$order->add_order_note(
						sprintf(
							/* translators: 1: Cray Order ID, 2: confirmation source */
							__( 'Cray payment completed (Cray Order ID: %1$s, verified via %2$s).', 'cray-payment-gateway' ),
							$cray_order_id,
							$source
						)
					);
					break;

				case 'cancel':
					if ( ! $order->has_status( 'cancelled' ) ) {
						$order->update_status(
							'cancelled',
							__( 'Payment was cancelled on Cray.', 'cray-payment-gateway' )
						);
					}
					break;

				case 'fail':
					if ( ! $order->has_status( 'failed' ) ) {
						$order->update_status(
							'failed',
							sprintf(
								/* translators: %s: Cray status */
								__( 'Cray payment did not complete (status: %s).', 'cray-payment-gateway' ),
								$status
							)
						);
					}
					break;

				case 'pending':
					$order->add_order_note(
						sprintf(
							/* translators: %s: Cray status */
							__( 'Cray payment status update: %s.', 'cray-payment-gateway' ),
							$status
						)
					);
					break;

				default:
					$this->log(
						sprintf( 'Received unrecognized Cray status "%s" for WC order #%d.', $status, $order->get_id() ),
						'warning'
					);
					break;
			}
		} finally {
			$this->release_order_lock( $order_id );
		}
	}

	/**
	 * Acquire a short atomic per-order lock via wp_options unique key (with stale lock recovery).
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return bool True if lock was acquired.
	 */
	protected function acquire_order_lock( $order_id ) {
		if ( ! function_exists( 'add_option' ) ) {
			return true;
		}

		$lock_key = 'cray_pg_order_lock_' . absint( $order_id );
		$now      = time();
		$ttl      = 15;

		if ( add_option( $lock_key, $now, '', false ) ) {
			return true;
		}

		// Recover from a stale lock if a previous PHP process terminated unexpectedly.
		$existing_ts = (int) get_option( $lock_key, 0 );
		if ( $existing_ts > 0 && ( $now - $existing_ts ) > $ttl ) {
			delete_option( $lock_key );
			return (bool) add_option( $lock_key, $now, '', false );
		}

		return false;
	}

	/**
	 * Release a per-order lock acquired by acquire_order_lock().
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	protected function release_order_lock( $order_id ) {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( 'cray_pg_order_lock_' . absint( $order_id ) );
		}
	}

	/**
	 * Locate a WooCommerce order by its stored Cray Order ID (HPOS-compatible, indexed lookup).
	 *
	 * @param string $cray_order_id Validated Cray Order ID.
	 * @return WC_Order|null
	 */
	protected function find_order_by_cray_id( $cray_order_id ) {
		$orders = wc_get_orders(
			array(
				'limit'          => 1,
				'transaction_id' => $cray_order_id,
				'payment_method' => $this->id,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( ! empty( $orders ) && $orders[0] instanceof WC_Order ) {
			return $orders[0];
		}

		return null;
	}

	/**
	 * Read the incoming Authorization header across Apache, Nginx, and FastCGI servers.
	 *
	 * @return string
	 */
	protected function get_authorization_header() {
		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) );
		}
		if ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) );
		}
		if ( function_exists( 'getallheaders' ) ) {
			$headers = getallheaders();
			if ( is_array( $headers ) ) {
				foreach ( $headers as $name => $value ) {
					if ( 0 === strcasecmp( (string) $name, 'Authorization' ) ) {
						return trim( sanitize_text_field( (string) $value ) );
					}
				}
			}
		}
		return '';
	}

	/**
	 * Send a plain-text HTTP response and terminate execution.
	 *
	 * @param string $message     Response body.
	 * @param int    $status_code HTTP status code.
	 */
	protected function send_plain_response( $message, $status_code ) {
		status_header( (int) $status_code );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $message );
		exit;
	}

	/**
	 * Write a message to the WooCommerce logger when debug mode is enabled or level is error/warning.
	 *
	 * @param string $message Log message (must never contain secrets).
	 * @param string $level   PSR-3 log level.
	 */
	protected function log( $message, $level = 'info' ) {
		if ( ! $this->debug && ! in_array( $level, array( 'warning', 'error', 'critical' ), true ) ) {
			return;
		}
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => 'cray-payment-gateway' ) );
		}
	}
}
