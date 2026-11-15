# Operate the store API

Set SHOP_CURRENCY to the initial three-letter ISO currency. UZS is the development default and amounts use tiyin (100 tiyin per som). An administrator can PATCH currency on /api/admin/settings. Configure catalog prices and delivery fees for that currency before accepting checkouts. Changing currency does not convert historical values. Cash on delivery is the only installed provider. Confirming delivery records collection at that time. Deliver only after collecting the exact order total.

Configure the recovery sender and a working SMTP relay before enabling account recovery. Local runs may use the optional mail profile, whose mailbox is bound to loopback. Production requires SMTP credentials supplied via the process environment and an HTTPS STOREFRONT_URL. Do not log tokens, SMTP passwords or full customer records. Use an HTTPS reverse proxy, narrow CORS_ALLOW_ORIGIN to the two client origins, and preserve the public origin for generated media URLs. Only trusted proxies should supply forwarding headers. Keep MariaDB on its private network. Apply the login rate limit at the outermost proxy when deploying multiple replicas.

Monitor /api/health, Nginx 5xx responses, SMTP failures, database free space, write latency, order conflict rates and pending COD orders. Assign someone to investigate failures. Schedule bin/console shop:prune daily. It prunes expired recovery tokens, expired unused quotes and unreferenced media older than one day.

## Backup and recovery

Run bin/backup /secure/path/new-backup to create a private archive directory with a consistent MariaDB dump, uploaded images and checksums. Pause writes and the media cleanup job during backup and restoration so database and image references agree. Encrypt backups off-host. Back up .env.compose and config/jwt separately in restricted secret storage. Restore to an empty isolated Compose project with bin/restore /secure/path/new-backup. The command refuses a nonempty database or uploads directory. Verify the restored catalog, media, order snapshots and outstanding COD payments before switching traffic. Define retention, acceptable data loss and maximum recovery time with the operator.

Deploy a pinned API commit, composer.lock, migration version and compatible client builds together. Install production dependencies, back up, run migrations and check readiness before directing traffic to the new version. For an incompatible schema rollback, restore the previous backup and matching artifacts. Reconcile any orders placed since the backup before reopening checkout. Stage and verify with dedicated accounts before production.

## Production Compose

Point API_HOST's DNS record at the deployment host. Allow inbound TCP 80 and 443. Set API_HOST, COMPOSE_FILE=docker-compose.yml:compose.production.yml, STOREFRONT_URL, SHOP_CURRENCY, CORS_ALLOW_ORIGIN and SMTP settings in the private .env.compose file. Run bin/bootstrap on the server. The override publishes only Caddy, uses persistent TLS storage and runs Symfony in production mode. Set PUBLIC_MEDIA_ORIGIN to the HTTPS API origin, without a trailing slash. Set SHOP_SECURE_COOKIES=1. Use storefront and API hostnames under the same site for the guest cookie. Keep the release directory and uploaded images on durable storage. Set secrets before starting the stack and keep the deployment checkout inaccessible to other host users.

## Release checks

Run the locked PHP style checker with bin/compose exec -T php vendor/bin/php-cs-fixer check. Review entity factories, ownership, boolean expressions, typed business inputs and block spacing when changing a workflow. The upstream dependency doctrine/common currently has abandoned status. Check its dependency chain and Composer advisories when updating the locked runtime. Validate both fresh and upgraded schemas and repeat the browser and restore tests before deploying.
