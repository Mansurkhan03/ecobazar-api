# EcoBazar · Commerce API

The PHP 8.5 and Symfony backend shared by the storefront and admin dashboard. It connects product availability, delivery quotes, orders and payment records so both applications work with the same inventory.

[Storefront](https://github.com/Mansurkhan03/ecobazar-app) · [Commerce API](https://github.com/Mansurkhan03/ecobazar-api) · [Admin dashboard](https://github.com/Mansurkhan03/ecobazar-admin)

## Follow a purchase

| Stage | Design and implementation notes |
| --- | --- |
| Select a product | [Product variants](docs/product_variant.md) and [cart lines](docs/cart_line.md) describe what goes into a basket. |
| Confirm the total | A [quote](docs/quote.md) captures the checkout terms. The order key identifies a retry of the same attempt. |
| Place the order | [Purchase rules](docs/purchase.md) cover how the backend records the order and updates stock. |
| Handle changes | [Inventory movements](docs/inventory_movement.md) and [refunds](docs/refund.md) document adjustments after checkout. |

**Stack** · Symfony, API Platform, Doctrine ORM, MariaDB, Docker Compose

## Run locally

Use a POSIX shell with Docker Compose, OpenSSL and Git. From a fresh checkout, run the following commands. The first prepares the local environment, installs dependencies, generates JWT keys and applies migrations. The second prompts for an owner password. Replace the example email with your local account address.

```sh
bin/bootstrap
bin/compose exec -u www-data php bin/console shop:create-admin owner@example.com
```

- **Check startup.** Open [API health](http://localhost:8507/api/health) and [interactive documentation](http://localhost:8507/api/docs). A fresh database has no sample orders or products.
- **Connect both clients.** Set `VITE_API_URL=http://localhost:8507/api` in each frontend's `.env.local`. Use `localhost` consistently for all three services.
- **Try checkout.** In the admin dashboard, create a visible category, a published product with stock and an enabled delivery method. Set `serviceArea` to an address substring or `*` for local testing.
- **Test password recovery.** Start the local mailbox with `bin/compose --profile mail up -d`, visit [localhost:8023](http://localhost:8023) and set `STOREFRONT_URL` for the reset destination. Production requires a real SMTP relay and sender.

Use the pinned Composer lock on deployments. Do not run the template's ask:install, ask:deploy, or key replacement commands on a running shop.

## Deploy to Render with Aiven MySQL

To check the production entrypoint locally, run `docker build -t ecobazar-render:test .`,
`docker pull mariadb:11.7.2` and `sh tests/render.sh ecobazar-render:test`.
The test starts an isolated MariaDB instance and checks admin login, the JWT,
both sample products and the guest cart before and after restarting Apache's
container. It removes the test containers and volumes on exit.

Create a Render Docker Web Service from this repository. Use the root `Dockerfile` and set the health check path to `/api/health`. The container runs Doctrine migrations before Apache binds to `PORT` (default `10000`). Use a MySQL user with migration privileges.

- Add Aiven's project CA certificate to Render Secret Files as `aiven-ca.pem` and set `MYSQL_SSL_CA=/etc/secrets/aiven-ca.pem`. Doctrine uses this CA to verify the MySQL server certificate.
- Set `DATABASE_URL` to `mysql://USER:PASSWORD@HOST:PORT/DB?serverVersion=8.4.8`. Use your Aiven host, port, database, and actual MySQL 8 version. Percent-encode the username and password separately.
- Set a production `APP_SECRET`. Upload existing production JWT keys as Render Secret Files and set `JWT_SECRET_KEY=/etc/secrets/jwt-private.pem`, `JWT_PUBLIC_KEY=/etc/secrets/jwt-public.pem`, and `JWT_PASSPHRASE`.
- When both JWT key settings are omitted, the image generates a private key pair at startup under `config/jwt`. Use Render Secret Files for stable keys across deploys or replicas. Startup checks that the configured pair can sign and verify a token before accepting traffic.
- For one-time owner provisioning, set `ECOBAZAR_BOOTSTRAP_ADMIN_EMAIL` and `ECOBAZAR_BOOTSTRAP_ADMIN_PASSWORD` in Render. Use a password of 8–72 bytes and remove both variables after verifying sign-in. Bootstrap verifies an existing administrator with those credentials without changing their account. You can also run `php bin/console shop:create-admin owner@example.com` interactively in a Render shell.
- On Render startup, an empty product table is populated with two clearly labeled sample products. Set `ECOBAZAR_SEED_EMPTY_CATALOG=0` to opt out.
- The image allows HTTPS origins under `*.netlify.app` by default. To restrict access to your storefront and admin sites, set `CORS_ALLOW_ORIGIN` to an anchored regex for their hostnames. Set `STOREFRONT_URL` and `PUBLIC_MEDIA_ORIGIN` to the public HTTPS storefront and API origins respectively. Set `SHOP_SECURE_COOKIES=1` and configure `SMTP_*` and `RECOVERY_FROM` for email delivery.
- For durable product uploads, mount a persistent disk at `/var/www/html/public/uploads`.

## Contracts and checks

The [domain rules](docs/domain.md), [storefront contract](docs/storefront-contract.md) and [Admin contract](docs/admin-contract.md) define the endpoints, field shapes and permitted writes. Amounts never use floating-point calculation. The order key and immutable quote identify a checkout attempt. Server-side transactions protect inventory, cart consumption and transitions. Changing configuration never overwrites an existing receipt. The API returns an empty catalog and zero analytics until records exist.

The provider registry discovers PaymentProvider implementations. Cash on delivery is the initial active provider. For UZS online checkout, see [Payme configuration and ledger](docs/payment_transaction.md). No gateway credentials are needed for COD.

Run bin/test-commerce after local setup. It starts an isolated Compose project, migrates an empty MariaDB database, exercises the actual HTTP API, then removes the test project's volumes. Run bin/compose exec -T -u www-data php bin/console lint:container and composer audit before releases. See the [operations and recovery guide](docs/operations.md) for staging, backups and rollback.

To include both live Vue clients, install each sibling frontend’s locked Node dependencies and run `SHOP_TEST_CLIENTS=1 CHROME_BIN=/usr/bin/google-chrome bin/test-commerce`. The suite also drills database and media restoration using isolated volumes.


## Repository documentation and licensing

The GPL-3.0-or-later declaration in composer.json and upstream notices are retained. LICENSE contains the GPL v3 text. The imported starter revision did not include a standalone LICENSE file.

Shared project requirements are preserved in docs/project/index.md and docs/project/tech.md. The original implementation plans are in plans/. The sibling repositories are ecobazar-app and ecobazar-admin.

On first setup, `bin/setup-local` installs the tracked defaults from `.env.example` as `.env` (0644) so the container's `www-data` user can read them. Keep credentials in `.env.compose` (created with mode 0600). Existing files and their permissions are preserved. If an older checkout fails the bootstrap read check, inspect the bind mount and grant the container's PHP user read access to `.env` only. Keep private overrides out of the shared defaults.

The source design remains in the original workspace at ../docs/shopery.fig relative to this repository. It is 118 MB and is excluded from Git. For a separate checkout, place your own copy at docs/shopery.fig. See docs/project/README.md for the original location and checksum.

## Attribution

This project derives from the GPL-3.0-or-later kadirov/api-starter-kit revision 3f9a30e577f44869e2b4033a00d950ea0edf4980. The upstream remote tracks the template. The origin remote targets mansurkhan03/ecobazar-api. Keep the upstream copyright and license notices.
