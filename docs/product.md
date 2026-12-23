# Product

Belongs to a category. Prices are minor units, inventory is nonnegative. Ordered image identifiers refer to Media records. Archive by unpublishing.

Persisted fields: id, name, categoryId, description, price, currency, stock, unit, published, imageIds. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


See [tracking](fulfillment.md), [returns and inspection](return_request.md) and [refund records](refund.md) for post-sale rules and payloads.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.

MariaDB maintains sitemap_updated_at on insert and update for [catalog discovery](storefront-contract.md#search-and-discovery).

## Public catalog query count

Run `bin/test-commerce` to reproduce the check in [catalog_queries.py](../tests/catalog_queries.py).
The fixture uses distinct categories, shared and unique images, active variants and
moderated reviews. It requests `GET /api/products?q=BatchProbe&sort=price` with
and without `&category=Group1` on an isolated MariaDB instance.

| Products | Before (b50d4bb) | After batching | Median before → after |
| --- | --- | --- | --- |
| 1 | 11, 9, 9 | 7, 7, 9 | 9 → 7 |
| 12 | 64, 66, 64 | 7, 7, 7 | 64 → 7 |

Each sample is the change in MariaDB's global `Com_select` counter around one HTTP
request. The test compares medians and allows two extra statements for background
health checks. This measures statement count, not latency or rows examined.

The seven reads cover settings, total, ordered IDs with category names, products,
active variants, approved reviews and media. Pages without images skip the media
query. Empty pages stop after the first three reads.
