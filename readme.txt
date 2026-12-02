=== PayGate.to Card Payments for Easy Digital Downloads ===
Contributors: paygatedotto
Tags: easy digital downloads, edd, payment gateway, credit card, apple pay
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 1.0.1
Requires PHP: 7.4
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Accept Visa, Mastercard, Apple Pay and Google Pay in Easy Digital Downloads with instant payouts in USDC to your own wallet. No KYC.

== Description ==

Sell digital downloads by card without a merchant account. Customers pay on PayGate.to's secure hosted page, which shows every card provider that works for their country, amount and currency. Every payment is paid out instantly to your own USDC (Polygon) wallet.

= Features =

* Instant approval: no sign up, no merchant account, no API keys, no KYC.
* Visa, Mastercard, Apple Pay, Google Pay, SEPA and local bank transfers.
* Instant payouts to your own USDC (Polygon) wallet.
* Zero chargebacks: all payments are final.
* Signed payment confirmations, checked against the bundled PayGate.to public key.
* Orders complete automatically; underpaid or unexpected payments are put on hold with a note.
* Your own white-label checkout domain and free dedicated API endpoint (both required).
* Fees: 1% + provider fees.

Step-by-step guide: https://paygate.to/instant-payment-gateway/easy-digital-downloads/

The service through the [PayGate.to Instant Payment Gateway API](https://paygate.to/instant-payment-gateway/) is subject to the [service terms](https://paygate.to/info/terms/) and [Privacy Policy](https://paygate.to/info/privacy-policy/).

== Installation ==

1. Upload the plugin ZIP in Plugins > Add New Plugin > Upload Plugin and activate it.
2. Go to Downloads > Settings > Payments > General and switch on PayGate.to Card Payments under Active Gateways.
3. Open the PayGate.to Card tab, paste your USDC (Polygon) wallet address and save.

= Minimum Requirements =

* Easy Digital Downloads 3.7 or newer (free or Pro)
* WordPress 6.2 or newer
* PHP 7.4 or newer with OpenSSL

== Frequently Asked Questions ==

= Do I need to sign up as a merchant? =

No. Your wallet address is all you need.

= When will I receive payouts? =

Instantly, with every order, to your own wallet.

= The customer paid but the order is still pending? =

Open the order notes. If there is no PayGate.to note, the payment confirmation could not reach your site; check that index.php?edd-listener=paygate_card is reachable from the internet.

= Are there any restricted businesses? =

If your website falls under the [prohibited business list](https://paygate.to/instant-payment-gateway/#prohibited) your domain will be blocked.

== Screenshots ==

1. Card gateway settings.
2. Payment methods at checkout.
3. A completed order with its blockchain transaction id.

== Changelog ==

= 1.0.1 =
* Changed: your own dedicated API endpoint and your own checkout domain are now required. The shared api.paygate.to and checkout.paygate.to no longer accept store payments, so there is no longer a default.
* Changed: until both are set, the gateway sends customers back to checkout with a clear message and creates no payment, and an admin notice explains what to add.
* Changed: "Tested up to" is now only in readme.txt and lists the major WordPress version, as WordPress.org requires. Passes the WordPress Plugin Check.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
Action required: add your free dedicated API endpoint and your own checkout domain in Downloads > Settings > Payments. The shared PayGate addresses no longer accept store payments.
