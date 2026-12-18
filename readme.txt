=== Pabilo Payment Gateway for WooCommerce ===
Contributors: Pabilo
Donate link: https://pabilo.app
Tags: woocommerce, payment gateway, venezuela, bank transfer, pago movil
Requires at least: 5.0
Tested up to: 7.0
Stable tag: 1.1.0
Requires PHP: 7.4
Requires Plugins: woocommerce
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Accept Pago Móvil, bank transfers and Binance with one or more receiving accounts on a single Pabilo payment link.

== Description ==

Pabilo Payment Gateway lets WooCommerce stores accept payments from major Venezuelan banks through a simple, verified flow.

This plugin connects your store to the [Pabilo](https://pabilo.app) payment service. When you configure your API key, you consent to sending order data (amount, description, order ID) to Pabilo to generate payment links and verify transactions. See [Pabilo Terms of Use](https://pabilo.app/terms) for data handling details.

Choose one or more receiving accounts. With multiple accounts, buyers choose their payment method on Pabilo. A single account opens the payment form directly. Every method uses the WooCommerce order total. Pabilo converts it into each account's settlement currency.

The plugin verifies payments through the Pabilo API before completing the order. A compatible pending link is reused when the customer retries. An updated total is sent to that link. Changing the accounts or order currency requires a new link. During verification or manual review, reopening the order returns to the existing payment status.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/pabilo-payment-gateway-for-woocommerce`, or install via the Plugins screen in WordPress.
2. Activate the plugin from the Plugins screen.
3. Go to WooCommerce > Settings > Payments > Pabilo Payment Gateway to configure.
4. Save a Pabilo API key with permission to read accounts and create payment links. The WordPress profile supports both permissions. Include each desired account in the key's scope.
5. Under Cuentas de cobro select one or more accounts, then save changes. When replacing a key, select the accounts again.
6. To update from an earlier version, install the ZIP over the existing plugin. A previously selected account is retained.

== Frequently Asked Questions ==

= Do I need a Pabilo account? =

Yes. Sign up at [pabilo.app](https://pabilo.app) to get your API credentials.

= Which banks are supported? =

Available accounts include Binance and supported banks such as Banco de Venezuela, Mercantil, Banesco and Provincial. Disabled, blocked, trashed and linked backup accounts are hidden.

= Which currency does the payment link use? =

The link uses the WooCommerce order currency: USD, EUR, USDT or Venezuelan bolívares. The WooCommerce code VES is sent as VEF, the equivalent code expected by the Pabilo API. The plugin sends the original order amount; Pabilo manages conversion into the receiving account settlement currency. The plugin does not add a currency selector. For USDT, the order currency must already be USDT through your existing currency configuration.

= Why can the bank list load while payment link creation is rejected? =

Reading bank accounts and creating payment links require different access. Use the manual Pabilo access check in the gateway settings to identify authentication and route restrictions. The integration needs permission to create links for the selected receiving account. The check uses the saved key and an empty request that cannot create a link; reaching the route does not validate the bank account or guarantee a real checkout payment.

== Screenshots ==

1. Plugin settings in WooCommerce.
2. Payment option at checkout.

== Changelog ==

= 1.1.0 =
* Select multiple receiving accounts on one Pabilo V2 payment link.
* Show Binance and other eligible accounts without relying on the old payment_link flag.
* Preserve existing account settings and validate the paid account against the order.
* Keep the same link while Pabilo is verifying a payment or awaiting manual review.

= 1.0.8 =
* Fix: Record HTTP status and a safe API reason in private order notes when link creation fails.
* Feature: Add a manual administrator access check without generating payment links.
* Privacy: Keep credentials, personal data and raw API responses out of diagnostics.

= 1.0.7 =
* Fix: Send the order currency explicitly and verify link amounts, retries and every webhook state.
* Fix: Include runtime checkout JavaScript in release packages; keep directory artwork separate.
* Fix: Render payment labels safely in the block checkout and editor.
* Fix: Isolate checkout scripts and register the correct versioned asset.
* Fix: Validate bank account configuration and show actionable connection errors.

= 1.0.6 =
* Fix: Prevent fatal error in filemtime when JS build file is missing.
* Compatibility: Tested up to WordPress 7.0.

= 1.0.5 =
* Feature: Reuse existing payment link when the customer goes back and clicks Pay again (avoids duplicate payment links).
* Feature: When the order total changes (e.g. cart edited), update the same link via Pabilo PATCH API instead of creating a new one.

= 1.0.4 =
* Feature: Support for WooCommerce Blocks Checkout (new checkout experience).
* Security: Enhanced webhook verification (Payment Link ID check).
* Security: Validate payment link ownership against store admin account.
* Fix: Prevented fatal error in Blocks checkout during payment processing.

= 1.0.3 =
* Verify webhook with Pabilo API before marking order paid (security).
* WordPress.org compatibility: Requires Plugins, Requires PHP, Tested up to 6.9.
* Privacy and Terms of Use documentation.

= 1.0.2 =
* Full Spanish translation.
* Pago Móvil and bank transfer messaging.

= 1.0.1 =
* Description and icon improvements.
* Webhook verification logic updated.

= 1.0.0 =
* Initial release.
