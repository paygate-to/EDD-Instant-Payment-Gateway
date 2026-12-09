# Instant Payment Gateway Easy Digital Downloads
Instant Easy Digital Downloads payment gateway to accept credit or debit cards, Google Pay or Apple Pay. Every payment is paid out instantly to your USDC wallet.

> 🪙 **Want crypto too?** Our free [Easy Digital Downloads crypto plugin](https://github.com/paygate-to/EDD-Crypto-Payment-Gateway) is the only crypto payment gateway with instant payouts for Solana, Monero, Zcash and Bitcoin.

## Features

- Accept **Visa, Mastercard, Apple Pay, Google Pay**, SEPA and local bank transfers for your digital downloads.
- **Instant approval**: no sign up, no merchant account, no API keys and no KYC for you.
- **Instant payouts** to your own USDC (Polygon) wallet with every payment.
- **Zero chargebacks**: all payments are final.
- Multi-provider hosted payment page that picks the best provider for each customer's country, or one provider of your choice.
- **Secure confirmations**:
  - every payment confirmation is signed by PayGate.to and checked against the bundled public key;
  - every callback URL is signed with a secret kept in your database;
  - repeated and simultaneous confirmations are recorded once;
  - when PayGate.to lists the payout addresses, at least 90% of the payout must go to your wallet;
  - the amount received is compared with the order total as it is at that moment, and recorded on the order.
- Requires your own checkout domain and a free dedicated API endpoint ([custom domain guide](https://paygate.to/white-label-api-custom-domain-guide/)). The shared api.paygate.to and checkout.paygate.to no longer accept store payments.
- No domain name? Use the free `workers.dev` address of a Cloudflare worker as your checkout domain, for example `paygate-api.your-subdomain.workers.dev` ([no-domain setup with screenshots](https://paygate.to/white-label-api-custom-domain-guide/#no-domain)).
- Fees: **1% + provider fees**.

📘 **Step-by-step guide:** [https://paygate.to/instant-payment-gateway/easy-digital-downloads/](https://paygate.to/instant-payment-gateway/easy-digital-downloads/)

![Card gateway settings in Easy Digital Downloads: USDC (Polygon) wallet, dedicated API endpoint and checkout domain](screenshots/settings.png)

## Requirements

- **Easy Digital Downloads 3.7 or newer** (free or Pro) and WordPress 6.2 or newer. Tested on EDD 3.7.1.1 and WordPress 7.1.3.
- PHP 7.4 or newer with the OpenSSL extension.
- Your site reachable at its public **https** address. Payment confirmations are sent to `https://your-site/index.php?edd-listener=paygate_card`.
- A USDC (Polygon) wallet address.
- A free [dedicated API endpoint](https://paygate.to/white-label-api-custom-domain-guide/#dedicated-endpoint) and your own checkout domain, or the free `workers.dev` address of a Cloudflare worker if you have no domain ([custom domain guide](https://paygate.to/white-label-api-custom-domain-guide/), [no-domain setup](https://paygate.to/white-label-api-custom-domain-guide/#no-domain)).

## Installation

1. **Get your payout wallet.**
   - Card payments are paid out to a **USDC wallet on Polygon**, an address that starts with `0x`.
   - Payouts usually arrive as USDC on Polygon. Some providers pay out USDC or USDT on another EVM chain, or ETH, POL or BNB; the same address receives all of them.
   - Use a **self-custodial wallet** you control (Trust Wallet, MetaMask, Rabby, a hardware wallet).
   - **Never use an exchange deposit address**, and never paste the USDC token contract address.
2. **Download** [EDD-Instant-Payment-Gateway-main.zip](https://github.com/paygate-to/EDD-Instant-Payment-Gateway/archive/refs/heads/main.zip). Keep it zipped.
3. **Install it.** In WordPress, go to **Plugins › Add New Plugin**, click **Upload Plugin**, choose the ZIP, click **Install Now**, then **Activate Plugin**.

   ![Upload Plugin in WordPress](screenshots/upload.png)

4. **Turn it on.** Go to **Downloads › Settings › Payments › General**. Switch on **PayGate.to Card Payments** under **Active Gateways** (and choose it as **Default Gateway** if you like), then click **Save Changes**.

   ![Active Gateways in Easy Digital Downloads](screenshots/gateways.png)

5. **Enter your wallet, endpoint and checkout domain.** Open the **PayGate.to Card** tab on the same page and fill in:

   | Field | What to enter |
   |---|---|
   | USDC (Polygon) wallet for payouts (required) | Your Polygon address (`0x...`) |
   | Provider | Leave empty for the hosted page with every available provider (recommended). Enter a provider id such as `wert` or `stripe` to send customers straight to it (provider list: `control/provider-status` on your API endpoint). |
   | Fees tolerance | Share of the order total (in USD) that must arrive for the order to complete. Default 60%, because card providers take their fee from the payment. A customer who edits the amount on the payment page can pay down to this share, so raise it (for example to 80% or 90%) once you know the fees of the providers your customers use. |
   | Dedicated API endpoint | Required: your free endpoint, e.g. `api-yourshop-1a2b3c4d5e6f7a8b9c0d1e2f.paygate.to`, or your own API domain |
   | Checkout domain | Required: your own checkout domain, e.g. `checkout.yourdomain.com` |
   | Colour, logo URL | Optional white-label settings for the hosted page |

   Click **Save Changes**.
6. **Test with an order.** At checkout the customer chooses **Credit / debit card** and clicks **Purchase**. They are sent to the secure payment page. When the payment is confirmed, the order is marked **Completed** and the download links are emailed as usual.

![Payment methods at checkout](screenshots/checkout.png)

## Where to see payments

Open the order under **Downloads › Orders**. A completed card payment shows its blockchain **Transaction ID**, and every confirmation is written to the order's **Notes**.

| Order | Meaning |
|---|---|
| *Completed*, note "received … TXID in …" | The order was paid. |
| *On Hold*, note "underpaid" | Less than your fees tolerance arrived. The funds are in your wallet: settle with the customer. |
| *On Hold*, note "on the card payment address" | An unexpected token arrived. Check it before releasing the order. |
| *On Hold*, note "payout did not go to the wallet configured here" | The payment was not paid out to your wallet, so the order was not completed. Contact support if you see this. |
| *On Hold*, note "while the order is On Hold" | You put the order on hold yourself. The payment is recorded but the order was not completed: check it, then complete the order by hand. |
| Note "extra payment" | The order was already completed or refunded, for example the customer paid twice. Refund the customer if needed. |

Confirmations that are not genuine, or were changed, are refused and nothing is recorded. USDC and USDT payouts count one for one as US dollars on any chain; when a provider pays out in POL, ETH or BNB, the amount is priced in USD before it is compared.

![A completed order with its transaction id](screenshots/order.png)

## Updating

Upload the new ZIP the same way. WordPress offers to **Replace current with uploaded**; your settings are kept.

## Troubleshooting

- **The gateway is not at checkout.** Check that it is switched on under **Active Gateways** and that the wallet is filled in.
- **The customer paid but the order is still pending.**
  - Open the order's **Notes**.
  - If there is no PayGate.to note, the confirmation could not reach your site: check that WordPress uses its public https address (**Settings › General**) and that nothing (maintenance mode, a firewall, IP allow-lists, a security plugin) blocks `index.php?edd-listener=paygate_card`.
  - Otherwise the note says why; see the table above.
- **"Payment could not be started".** Check the wallet address. It must be your own Polygon address starting with `0x`.
- **Minimum amounts** vary by provider (about $1 to $30): [see the minimums](https://paygate.to/instant-payment-gateway/#minimumorder).

Full product page: [https://paygate.to/instant-payment-gateway/](https://paygate.to/instant-payment-gateway/) · Support: [Telegram](https://t.me/PayGate_to)
