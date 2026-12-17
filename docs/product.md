# Product

Belongs to a category. Prices are minor units, inventory is nonnegative. Ordered image identifiers refer to Media records. Archive by unpublishing.

Persisted fields: id, name, categoryId, description, price, currency, stock, unit, published, imageIds. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


See [tracking](fulfillment.md), [returns and inspection](return_request.md) and [refund records](refund.md) for post-sale rules and payloads.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.

MariaDB maintains sitemap_updated_at on insert and update for [catalog discovery](storefront-contract.md#search-and-discovery).
