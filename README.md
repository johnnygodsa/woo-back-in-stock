# Back in Stock Notifier for WooCommerce

Shoppers leave their email on a sold-out product and get one message when it is available again.

This is a demonstration project, not client work. All products and addresses in the demo are fictional.

![Sold-out product page with the alert form](docs/product-page.png)
![Admin list of subscriptions](docs/admin-list.png)

## Features

- Alert form on sold-out simple products and on individual sold-out variations
- Double opt-in with signed, expiring confirmation links (can be turned off)
- Batched sending through Action Scheduler; each request is emailed once
- Unsubscribe link in every message
- Admin list with status and product filters, email search, deletion and CSV export (formula-injection safe)
- Editable form and email text
- WordPress personal data export and erase tools
- HPOS compatible; translatable strings; data removed on uninstall unless you choose to keep it

## Quick start

**In the browser (WordPress Playground):**
[open the demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/johnnygodsa/woo-back-in-stock/main/blueprint.json).
This link needs the repository to be public on the `main` branch and has **not been verified yet**.

**Locally** (Node 22+, no PHP or Docker):

```bash
npm start
# http://127.0.0.1:9400/?product=ceramic-pour-over-kettle
```

The demo server listens on 127.0.0.1 only and logs visitors in as admin. Stop it with Ctrl+C.

Outgoing mail is captured, not sent: **Tools > Demo mail log**. To try the full loop, subscribe, open the confirmation link from the log, set the kettle to "In stock", then run the queued `wbis_send_batch` action under **WooCommerce > Status > Scheduled Actions** (or wait for the queue).

**On a real site:** copy this folder to `wp-content/plugins/woo-back-in-stock` and activate it. Settings are under **WooCommerce > Back in stock**.

Requires PHP 7.4+, WordPress 6.4+, WooCommerce 8+.

## How it works

1. The product page posts to `admin-ajax.php`. The request is checked for a nonce, a honeypot field, a per-address rate limit, consent and a valid email.
2. A row goes into `{prefix}wbis_subscriptions`. A unique key on product, variation and email prevents duplicates.
3. Confirm and unsubscribe links carry an HMAC token. Opening a link shows a button; only the button changes anything, so mail scanners cannot confirm or unsubscribe.
4. A stock status change queues a `wbis_send_batch` job (50 rows per batch, filter `wbis_batch_size`).
5. Each row is claimed with a conditional update before sending, so two workers cannot email it twice.

| Status | Meaning |
| --- | --- |
| pending | waiting for confirmation |
| active | will be emailed on restock |
| sending | claimed by a batch |
| notified | emailed; a new request starts over |
| unsubscribed | never emailed unless the shopper asks again |

## Limitations

- Delivery uses `wp_mail`. No real mail service was tested; production sites should use an SMTP or transactional mail plugin.
- If PHP stops in the middle of a send, that row stays `sending` and is not retried (no duplicates, possibly one missed email).
- A send that `wp_mail` reports as failed is retried at the next restock, not before.
- The form needs JavaScript. Full-page caching can serve an expired nonce; exclude product pages or keep the cache lifetime under 12 hours.
- The rate limit uses `REMOTE_ADDR`, so visitors behind one proxy share it (filter `wbis_rate_limit`).
- Stock changes written directly to the database bypass WooCommerce hooks and send nothing.
- Emails are plain text. Multisite uninstall only cleans the current site.

## Tests

```bash
npm test
node scripts/playground.mjs test --php=7.4 --wp=6.4 --wc=8.6.1
composer install && composer lint
```

The integration tests run inside WordPress Playground with `wp_mail` intercepted: subscribe, duplicates, confirmation, bad and expired tokens, send-once on restock, batching, variations, unsubscribe, access control, CSV, privacy tools and uninstall. The first run downloads WordPress and WooCommerce.

Last run locally: 37 checks passed on PHP 8.3 / WordPress 7.2 / WooCommerce 11.4.1 and on PHP 7.4 / WordPress 6.4 / WooCommerce 8.6.1.

## License

GPL-2.0-or-later, by johnnygodsa.

Built with AI coding tools (Claude Code), reviewed and tested before release.
