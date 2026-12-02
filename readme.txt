=== Acrirail Hosted Checkout for WooCommerce ===
Contributors: vanthq
Tags: woocommerce, payments, hosted checkout, paystack, flutterwave
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
WC requires at least: 8.0
WC tested up to: 10.2
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hosted checkout for WooCommerce with Cray, Paystack, Flutterwave and Dodo Payments. An order is marked paid only after server-side verification.

== Description ==

Acrirail Hosted Checkout gives your WooCommerce store one place to configure hosted checkout that works with Cray, Paystack, Flutterwave and Dodo Payments. Customers pay on the provider's hosted checkout. The plugin marks an order paid only after it has verified the payment on the server.

Acrirail Pro, available at vanthq.io, adds currency routing and fallback, CSV exports, daily balances, and settlement bookkeeping.

**What it does**

* Supports hosted checkout with Cray, Paystack, Flutterwave and Dodo Payments.
* Verifies payments on the server, accepts signed webhooks, locks resolution, and protects a paid order status.
* Keeps attempt references, failure reasons, basic insights and redacted logs.
* Can import settings and orders from the Cray Secure Payments plugin, including a webhook alias for the move.

== External services ==

Acrirail Hosted Checkout sends data only to the provider selected by the merchant. Depending on the provider, this can include the order amount, currency, merchant reference, order ID, customer name, billing email, phone, and billing address. This data is sent when hosted checkout is initialized and the merchant reference or provider transaction reference is sent when payment status is verified. Webhook payloads are received from the provider and stored locally in redacted form. Card details are collected by the provider's hosted checkout and are not sent to this plugin.

* Cray (API served from pay.connectramp.com): Creates the hosted checkout, verifies payment status, processes refunds when supported, and sends signed webhook events to the store. At checkout start, the plugin sends the order reference, amount, currency, customer name, customer email, customer phone and callback URL. During payment verification, it sends the order reference; when a refund is requested, it sends the provider transaction reference, refund amount and currency. Signed webhook events are received from Cray when the provider reports payment activity. Terms: [https://cray.pro/terms-of-service/](https://cray.pro/terms-of-service/). Privacy: [https://cray.pro/privacy-policy/](https://cray.pro/privacy-policy/).
* Paystack: Creates hosted checkout sessions, verifies transactions, processes refunds, and sends signed webhook events. The plugin sends the order amount in minor units, currency, merchant reference, order ID, customer name, email, phone, billing address and selected payment channels when checkout starts; it sends the transaction reference when verifying or refunding. This happens when checkout starts, status is checked, a refund is requested, or a webhook is received. Terms: [https://paystack.com/terms](https://paystack.com/terms). Privacy: [https://support.paystack.com/en/articles/2132162](https://support.paystack.com/en/articles/2132162).
* Flutterwave: Creates hosted checkout sessions, verifies transactions, processes refunds, and sends signed webhook events. The plugin sends the order amount, currency, merchant reference, order ID, customer name, email, phone and billing data when checkout starts; it sends the transaction reference when verifying or refunding. This happens when checkout starts, status is checked, a refund is requested, or a webhook is received. Terms: [https://flutterwave.com/us/terms](https://flutterwave.com/us/terms). Privacy: [https://flutterwave.com/us/privacy-notice](https://flutterwave.com/us/privacy-notice).
* Dodo Payments: Creates hosted checkout sessions, verifies payments, processes refunds, and sends signed webhook events. The plugin sends the product ID, order amount in minor units, currency, merchant reference, order ID, customer name and email when checkout starts; it sends the payment reference when verifying or refunding. This happens when checkout starts, status is checked, a refund is requested, or a webhook is received. Terms: [https://dodopayments.com/terms-of-use](https://dodopayments.com/terms-of-use). Privacy: [https://dodopayments.com/privacy-policy.html](https://dodopayments.com/privacy-policy.html).

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Acrirail Hosted Checkout for WooCommerce.
3. Open WooCommerce > Acrirail, select a test environment, add provider credentials and save.
4. Add each displayed webhook URL to the matching provider dashboard.
5. Complete a sandbox order before enabling a live provider.

== Data and privacy ==

Provider credentials are encrypted before storage and are never displayed after saving. Webhook events are stored for diagnosis with sensitive values redacted. Transactions and payment order meta are retained on uninstall as accounting records unless you explicitly enable deletion of all data.

== Changelog ==

= 1.0.2 =
* Prefix plugin-owned PHP symbols, options, metadata, hooks, gateway IDs, REST namespace, assets and admin slugs with the Acrirail Hosted Checkout prefix.
* Scope the conflict notice to the plugin's own admin page and make it dismissible. Update WordPress compatibility metadata and external service disclosures.

= 1.0.1 =
* Currency routing and fallback, CSV exports, daily balances, and settlement bookkeeping now ship in the separate Acrirail Pro add-on (vanthq.io). Hosted checkout, server-side verification, webhooks, the 72-hour reconcile, failure reasons and basic insights stay in this plugin.

= 1.0.0 =
* First public release as Acrirail Hosted Checkout for WooCommerce.
