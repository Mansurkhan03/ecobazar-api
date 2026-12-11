# Ecobazar API

The PHP 8.5 backend for the independent Vue storefront and Admin panel. It derives from the GPL-3.0-or-later kadirov/api-starter-kit revision 3f9a30e577f44869e2b4033a00d950ea0edf4980. The upstream remote tracks the template. The origin remote targets mansurkhan03/ecobazar-api. Keep the upstream copyright and license notices.

## Run locally

1. Run `bin/bootstrap` to generate private credentials, start Docker, install locked dependencies, generate JWT keys and apply migrations.
2. Provision the first owner using bin/compose exec -u www-data php bin/console shop:create-admin owner@example.com and enter a strong password at the prompt. The API ships without default accounts or sample sales.
3. Set VITE_API_URL=http://localhost:8507/api in both frontends and use localhost consistently for the browser origins. Open /api/health for readiness and /api/docs for API Platform documentation. Use the Admin panel to create visible categories, published stocked products and an enabled local delivery method. Set its serviceArea to an address substring or *.
4. For local password recovery run bin/compose --profile mail up -d and open the private development mailbox on localhost:8023. Set STOREFRONT_URL for the reset destination. Production requires a real SMTP relay and sender.

Use the pinned Composer lock on deployments. Do not run the template's ask:install, ask:deploy, or key replacement commands on a running shop.

## Contracts and checks

The [domain rules](docs/domain.md), [storefront contract](docs/storefront-contract.md) and [Admin contract](docs/admin-contract.md) define the endpoints, field shapes and permitted writes. Amounts never use floating-point calculation. The order key and immutable quote identify a checkout attempt. Server-side transactions protect inventory, cart consumption and transitions. Changing configuration never overwrites an existing receipt. The API returns an empty catalog and zero analytics until records exist.

The provider registry discovers PaymentProvider implementations. Cash on delivery is the initial active provider. A future Payme or Click integration must add provider transport, callback authentication, duplicate-event handling and order/amount/currency reconciliation before being enabled. No gateway credentials are needed for COD.

Run bin/test-commerce after local setup. It starts an isolated Compose project, migrates an empty MariaDB database, exercises the actual HTTP API, then removes the test project's volumes. Run bin/compose exec -T -u www-data php bin/console lint:container and composer audit before releases. See the [operations and recovery guide](docs/operations.md) for staging, backups and rollback.

To include both live Vue clients, install each sibling frontend’s locked Node dependencies and run `SHOP_TEST_CLIENTS=1 CHROME_BIN=/usr/bin/google-chrome bin/test-commerce`. The suite also drills database and media restoration using isolated volumes.


## Repository documentation and licensing

The GPL-3.0-or-later declaration in composer.json and upstream notices are retained. LICENSE contains the GPL v3 text. The imported starter revision did not include a standalone LICENSE file.

Shared project requirements are preserved in docs/project/index.md and docs/project/tech.md. The original implementation plans are in plans/. The sibling repositories are ecobazar-app and ecobazar-admin.

The private local .env is created from .env.example by bin/setup-local. Existing local configuration is preserved. Generated credentials belong in .env.compose.

The source design remains in the original workspace at ../docs/shopery.fig relative to this repository. It is 118 MB and is excluded from Git. For a separate checkout, place your own copy at docs/shopery.fig. See docs/project/README.md for the original location and checksum.
