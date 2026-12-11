=== Cray Payment Gateway for WooCommerce ===
Contributors: craytechnology
Tags: woocommerce, payment gateway, cray, checkout, payments
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept fast digital payments in WooCommerce using Cray hosted checkout, one-click merchant onboarding, and HMAC-SHA1 verified webhooks.

== Description ==

**Cray Payment Gateway for WooCommerce** connects your WooCommerce store to [Cray](https://cray.pro/) so customers can pay seamlessly through Cray's hosted checkout page.

= Key Features =

* **One-Click Connect with Cray** — Connect your Cray Merchant Dashboard (`https://merchant.cray.pro`) in a single click to automatically create API credentials and register your store's webhook URL.
* **Manual API Key Fallback** — Prefer manual setup? Enter your Cray API Key ID and API Secret directly and copy your store's Webhook URL from the settings screen.
* **Hosted Redirect Checkout** — Customers are redirected to Cray's hosted checkout to pay and automatically returned to your WooCommerce Order Received page.
* **HMAC-SHA1 Verified Webhooks** — Server-to-server payment notifications are cryptographically verified using constant-time HMAC-SHA1 validation, with server-side status verification on customer return.
* **Modern WooCommerce Ready** — Supports both **Classic Checkout** and **WooCommerce Checkout Blocks**, plus **High-Performance Order Storage (HPOS)**.
* **Supported Currencies** — `USD`, `AED`, `EUR`, `INR`.

= External Services & Data Privacy =

This plugin connects to Cray's external payment services to onboard merchants and process hosted checkout payments:

* **Cray Merchant API** (`https://merchant-api.cray.pro`) — Used to create hosted checkout orders, verify order payment statuses, and exchange single-use one-click connection codes for API credentials.
* **Cray Merchant Dashboard** (`https://merchant.cray.pro`) — Used when a store administrator clicks **Connect with Cray** to authorize the store connection.
* **Cray Hosted Checkout** (`https://payment.cray.pro`) — The hosted checkout page customers are redirected to when paying for an order.

No data is transmitted to Cray until a store administrator explicitly consents and enables or connects the plugin. When active, only the operational payment data required to process payments is sent:

* **One-Click Connect**: Store name, WordPress callback URL, and WooCommerce webhook URL.
* **Hosted Checkout Orders**: Payment amount, currency code, WooCommerce order ID/number/key reference, and return URL.
* **No customer personal data** (name, email, phone number, or billing/shipping address) is transmitted to Cray.

For more information, please review Cray's documentation ([https://cray.pro/docs](https://cray.pro/docs)), Terms of Service ([https://cray.pro/terms-of-service](https://cray.pro/terms-of-service)), and Privacy Policy ([https://cray.pro/privacy-policy/](https://cray.pro/privacy-policy/)).

== Installation ==

1. Ensure **WooCommerce** (8.0 or later) is installed and active.
2. Upload the `cray-payment-gateway` folder to `/wp-content/plugins/` or install the plugin ZIP via **Plugins → Add New → Upload Plugin**.
3. Activate **Cray Payment Gateway for WooCommerce**.
4. Navigate to **WooCommerce → Settings → Payments → Cray**.
5. Review the External Service & Data Notice, check **Data Transmission Consent**, and click **Connect with Cray** (recommended) — or manually enter your Cray API Key ID and API Secret and paste your store's Webhook URL into the Cray Merchant Dashboard.

== Frequently Asked Questions ==

= Which currencies are supported? =

Cray currently supports `USD`, `AED`, `EUR`, and `INR`. The Cray payment method is automatically hidden at checkout if your store uses another currency.

= Does this plugin support WooCommerce Checkout Blocks and HPOS? =

Yes. Both Cart/Checkout Blocks and High-Performance Order Storage (HPOS) are fully supported and declared.

= Does Cray support automated refunds or saved cards inside WooCommerce? =

Cray uses hosted redirect checkout. Tokenization, manual capture, and automated in-WooCommerce refunds are not supported.

= Does this plugin send customer personal information to Cray? =

No. Only the order amount, currency, WooCommerce order reference, and callback URLs are sent.

== Screenshots ==

1. WooCommerce Payments settings screen showing One-Click Connection with Cray, External Service & Data Notice, and Data Transmission Consent.
2. API Credentials (manual configuration fallback), copyable Webhook URL, and Advanced Settings in WooCommerce.
3. WooCommerce Checkout Blocks displaying the Pay with Cray payment option with logo and checkout description.

== Changelog ==

= 1.0.0 =
* Initial release.
* Hosted redirect checkout for Classic Checkout and WooCommerce Checkout Blocks.
* One-Click Connect with Cray Merchant Dashboard + manual API credential configuration.
* HMAC-SHA1 verified webhook endpoint and server-side return status verification.
* Full WooCommerce HPOS compatibility.

== Upgrade Notice ==

= 1.0.0 =
Initial release of Cray Payment Gateway for WooCommerce.
