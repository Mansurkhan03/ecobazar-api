# Operate the store API

Set SHOP_CURRENCY to the initial three-letter ISO currency. UZS is the development default and amounts use tiyin (100 tiyin per som). An administrator can PATCH currency on /api/admin/settings. Configure catalog prices and delivery fees for that currency before accepting checkouts. Changing currency does not convert historical values. Cash on delivery is enabled by default. See [Payme setup](payment_transaction.md) for online payments. Confirming delivery records collection at that time. Deliver only after collecting the exact order total.

Configure the recovery sender and a working SMTP relay before enabling account recovery. Local runs may use the optional mail profile, whose mailbox is bound to loopback. Production requires SMTP credentials supplied via the process environment and an HTTPS STOREFRONT_URL. Do not log tokens, SMTP passwords or full customer records. Use an HTTPS reverse proxy, narrow CORS_ALLOW_ORIGIN to the two client origins, and preserve the public origin for generated media URLs. Only trusted proxies should supply forwarding headers. Keep MariaDB on its private network. Apply the login rate limit at the outermost proxy when deploying multiple replicas.

Monitor /api/health, Nginx 5xx responses, SMTP failures, database free space, write latency, order conflict rates and pending COD orders. Assign someone to investigate failures. Schedule bin/console shop:prune daily. It prunes expired recovery tokens, expired unused quotes and unreferenced media older than one day.

## Backup and recovery

Run bin/backup /secure/path/new-backup to create a private archive directory with a consistent MariaDB dump, uploaded images and checksums. Pause writes and the media cleanup job during backup and restoration so database and image references agree. Encrypt backups before off-site transfer. Back up .env.compose and config/jwt separately in restricted secret storage. Restore to an empty isolated Compose project with bin/restore /secure/path/new-backup. The command refuses a nonempty database or uploads directory. Verify the restored catalog, media, order snapshots and outstanding COD payments before switching traffic. Define retention, acceptable data loss and maximum recovery time with the operator.

Deploy a pinned API commit, composer.lock, migration version and compatible client builds together. Install production dependencies, back up, run migrations and check readiness before directing traffic to the new version. For an incompatible schema rollback, restore the previous backup and matching artifacts. Reconcile any orders placed since the backup before reopening checkout. Stage and verify with dedicated accounts before production.

### Rehearse the delivery zone migration

Run `bin/test-migration` from a prepared development checkout with Docker Compose,
the installed PHP dependencies and the local PHP image. The drill starts two
isolated projects with disposable database and upload volumes. It uses the
12 migrations shared with API main at `e6e1f6a` through `Version20261218000300`
and synthetic fixtures only. No production dump or credentials are needed.

The drill backs up the old schema and two WebP files, restores them into the
second project and compares the full logical dumps. It applies pending migrations
including `Version20261222000100`. Check for two orders totaling 3,000,001,400
minor units, unchanged addresses and media hashes, a single zone for the two
North methods, a separate lowercase north zone and no zone for global delivery.
Promo codes inherit USD from the fixture store and UZS on a repeat upgrade
without store settings.

The down migration drops zone assignments, store address and promo currency.
The drill compares the rolled-back schema and data to the baseline before
accepting any new writes. For a release rollback, pause writes and media jobs,
restore the pre-upgrade archive to an empty project, compare order counts,
totals, addresses and upload checksums, then start the matching previous API.
Reconcile intervening writes and verify checkout before switching traffic.

## Production Compose

Point API_HOST's DNS record at the deployment host. Allow inbound TCP 80 and 443. Set API_HOST, COMPOSE_FILE=docker-compose.yml:compose.production.yml, STOREFRONT_URL, SHOP_CURRENCY, CORS_ALLOW_ORIGIN and SMTP settings in the private .env.compose file. Run bin/bootstrap on the server. The override publishes only Caddy, uses persistent TLS storage and runs Symfony in production mode. Set PUBLIC_MEDIA_ORIGIN to the HTTPS API origin, without a trailing slash. Set SHOP_SECURE_COOKIES=1. Use storefront and API hostnames under the same site for the guest cookie. Keep the release directory and uploaded images on durable storage. Set secrets before starting the stack and keep the deployment checkout inaccessible to other host users.

## Release checks

Run the locked PHP style checker with bin/compose exec -T php vendor/bin/php-cs-fixer check. Review entity factories, ownership, boolean expressions, typed business inputs and block spacing when changing a workflow. The upstream dependency doctrine/common currently has abandoned status. Check its dependency chain and Composer advisories when updating the locked runtime. Validate both fresh and upgraded schemas and repeat the browser and restore tests before deploying.

## Monitoring and scheduled recovery

GET /api/health checks the database sentinel and returns status ok. Set METRICS_TOKEN to a random 32-byte hex secret in api/.env.compose, recreate php and give the same token to the host monitor. GET /api/metrics requires X-Metrics-Token and fails closed without configuration. Restrict this path at the proxy, disable caching and redact the header from logs. The summary reports database readiness, SMTP greeting readiness (not delivery), and attempts, failures and fractional failure rate for POST /api/checkout/quote and /api/orders in the current and previous 14 UTC minute buckets. Responses with status 400 or higher count, including validation and stale quotes. Counts are local to the writable var directory, reset on replacement and exclude requests that never reach Symfony. Monitor each replica separately.

Use the matching parent RELEASE.md for Linux installation and CI. Keep host secrets outside the checkout in /etc/ecobazar/ops.env (0600). Set PRODUCTION_HEALTH_URL to the full HTTPS /api/health URL, METRICS_TOKEN as above, ALERT_WEBHOOK_URL to a Slack or JSON webhook, BACKUP_ENCRYPTION_KEY to an independent high-entropy one-line passphrase and BACKUP_REMOTE_URI to a dedicated rclone remote:path. Escrow the key separately. Never put backup credentials in the PHP environment.

From the parent, install ops/systemd/ecobazar-* under /etc/systemd/system, reload systemd and enable both timers, or install ops/cron/ecobazar.cron instead. With the host environment loaded run bin/health-alert --test, bin/health-alert, bin/backup-offsite and bin/restore-drill. Check the alert destination, timestamps, restored counts and media verification. The drill always uses disposable volumes. For actual disaster recovery use bin/restore-drill --extract /secure/new-directory to verify and retain plaintext, then run api/bin/restore against a separately provisioned empty recovery stack. Remove plaintext promptly.

These backups cover the Compose db service and public/uploads only. Do not use them as evidence of a Render/Aiven or external object storage backup. Schedule during a write and pruning pause as described above. Use private encrypted scratch storage for plaintext, track backup age, and test access to the remote and escrowed key before a release.

## Catalog transfers

Apply migration `Version20261223000100` before enabling the new admin controls.
Users with catalog access can open **Products → Import and export products**.
Create a category first. Download a template or export the current search and
publication filters across all pages. Narrow the filters for more than 500 variants.
The template contains a sample SKU. Replace it before importing real data.

Use a UTF-8 comma-separated CSV or the first worksheet of a plain XLSX file.
Keep the seven headers in order and use at most 500 data rows and 562 KB per file.
Use text for SKUs with leading zeros. Formulas are rejected in XLSX. CSV exports
prefix spreadsheet formula markers with an apostrophe. XLSX exports use text cells.

| Column | Meaning |
| --- | --- |
| sku | Unique pack code, normalized to uppercase |
| name | Product name shared by its packs |
| categoryId | Existing category ID shared by its packs |
| price | Integer minor units, e.g. 12500 for 125 UZS |
| currency | Current store currency |
| stock | Absolute quantity for this pack |
| unit | Pack unit |

Select the file to preview row errors and counts. Unknown SKUs become new
unpublished products. Existing SKUs retain publication state, media and other
packs. Changes to name and category affect all packs of the same product.
Stock changes appear in the inventory ledger. Correct every error before confirming.
If stock or product data has changed since preview, download fresh data and review it.

API clients GET `/api/admin/catalog/export?format=xlsx&q=Apple&status=published`
or append `template=1`. POST the base64 `file` and `format` to
`/api/admin/catalog/import` and check `errors`. Resubmit both fields with the
returned `revision` after confirmation. Only `applied: true` indicates a commit.
HTTP 409 requires another review.

## Telegram order and inventory alerts

Use a separate test bot and private test chat during staging. Configure the following
in private `.env.compose` or deployment secrets for both PHP and the worker.
Never put real tokens in a tracked file, client build, chat message or command line.

- `TELEGRAM_BOT_TOKEN` is the server-side bot credential.
- `TELEGRAM_CHAT_ID` is the single numeric recipient, including a minus sign for groups.
- `SHOP_ADMIN_URL` is the HTTPS admin base URL without a hash route or query.

After backup and migration, recreate PHP to load changed environment variables,
then enable **Store settings → Telegram alerts** as an administrator. Choose order
events and optionally **Low stock**. Save the settings. All topics start disabled.
An unconfigured bot skips new events. Run from the API checkout.

```sh
bin/compose up -d php nginx
bin/compose --profile alerts up -d alerts
bin/compose --profile alerts logs --tail 20 alerts
```

Alternatively schedule `bin/console shop:send-alerts` once per minute.
The worker scans 25 due messages per pass. Disabled topics pause queued items.
Changing the destination never forwards old alerts to a different chat.
Failed attempts back off for 30, 60, 120, 240 and 480 seconds. After six failures
inspect the failed count, chat membership, bot permissions and server configuration.
Delivery logs report counts only. Stop workers before restoring backups and
reconcile pending events before restarting to avoid replaying old notifications.

For a staging smoke test, place a test order, retry with the same checkout key
and verify one message with the order number, status, amount in minor units and
admin link. No customer name, address or phone is included. Adjust a test SKU
with threshold 5 through 6 → 5 → 4 → 6 → 5. Expect two stock messages with
SKU, name, remaining quantity and the inventory link. Active variants with no
custom threshold use 5. A committed event has a unique key and workers claim it
before sending. A network interruption after Telegram accepts a message but
before acknowledgment can still cause a duplicate on retry.
