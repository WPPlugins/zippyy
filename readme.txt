=== Zippyy ===
Contributors: zippyy
Tags: woocommerce, shipping, orders, webhook, logistics
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect your WooCommerce store to the Zippyy shipping platform. New and updated orders are sent to Zippyy automatically.

== Description ==

Zippyy is a shipping and order-management platform. This plugin connects your WooCommerce store to your Zippyy account so that orders appear in Zippyy as soon as they are placed or change status.

**Features**

* Sends new and updated WooCommerce orders to Zippyy automatically.
* Failed deliveries are retried with back-off using Action Scheduler (bundled with WooCommerce).
* Optional request signing (HMAC-SHA256, same scheme as native WooCommerce webhooks) when a webhook secret is entered in the plugin settings. Not required for orders to be delivered.
* Optional order weight calculation (sum of quantity x product weight), shown in the admin order and product lists and in the REST API.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).

A Zippyy account is required: https://in.app.zippyy.ai/

= Third-party service =

This plugin sends data to the Zippyy service (https://zippyy.ai), operated by the plugin author, hosted on Amazon Web Services (Mumbai region). The service is required for the plugin to function.

* **What is sent:** the order snapshot as returned by the WooCommerce REST API for the order: order id, number, status, totals, line items, shipping method, billing and shipping name, address, phone and email, customer note, and the store URL. If a webhook secret is configured, a signature of the request body is sent in the `X-WC-Webhook-Signature` header. The secret itself is never sent.
* **When it is sent:** when an order is placed and every time its status changes.
* **Where it is sent:** to the Zippyy API endpoint built into the plugin (`https://external.zippyy.ai/in/woocommerce/webhook`).

Terms of use: https://zippyy.ai/terms-and-conditions/
Privacy policy: https://zippyy.ai/privacy-policy/

== Installation ==

1. WooCommerce must be installed and active.
2. Upload the `zippyy` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
3. Activate **Zippyy** through the Plugins screen.
4. Go to **WooCommerce > Settings > Zippyy**.
5. Optional: if you have a webhook secret, paste it into the secret field and save. Orders are delivered without it.
6. Optionally switch on **Push weight & Dimension**.

== Frequently Asked Questions ==

= Do I need a Zippyy account? =

Yes. Sign up at https://in.app.zippyy.ai/ and connect your store there using the WooCommerce REST API keys.

= Is the webhook secret required? =

No. It is optional. Without it, orders are still delivered, but the requests are not signed.

= Does it work with HPOS? =

Yes.

== Changelog ==

= 1.1.0 =
* Orders are now delivered immediately after the request finishes, with automatic retries on failure.
* Optional HMAC-SHA256 request signing with the saved webhook secret.
* Zippyy endpoint (external.zippyy.ai) set as default.
* HPOS compatibility declared.
* Settings text domain changed to `zippyy`.

== Upgrade Notice ==

= 1.1.0 =
Faster, more reliable order delivery. Deactivate and delete any older copy of this plugin before installing.
