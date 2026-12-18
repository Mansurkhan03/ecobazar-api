# Inventory ledger

Under the [checkout and inventory locks](checkout-load.md), every stock change records product, variant, SKU, signed delta, balances, reason, reference, optional actor and note, and UTC epoch seconds. Opening entries include zero balances. Historical sales before migration are represented by the opening balance. Sale, cancellation and inspected resellable receipts use the original variant even after archival.

POST /api/admin/variants/{id}/adjust-stock requires nonzero integer quantityDelta and reason (manual_restock, damaged_writeoff, inventory_count or manual_adjustment). Optional note. GET /api/admin/inventory/movements filters by productId, variantId, sku, reason, from and to (inclusive UTC YYYY-MM-DD), page and limit. GET /api/admin/inventory/low-stock returns active options at or below threshold, lowest first. Alerts appear in the inventory view.

## Manual adjustment retries

Each manual adjustment requires a unique, case-sensitive `Idempotency-Key` header (1–128 characters after trimming). The ledger stores it in a nullable unique column. Earlier entries, product editor stock counts and automatic movements keep null keys.

Under the variant lock the server checks the key against the administrator, variant, signed delta, reason and trimmed note. An exact replay returns HTTP 200 with the original movement and balances and the current stock. A different request using that key returns HTTP 409. The unique index also protects concurrent requests for different variants. The first write produces one variant.stock_adjusted audit entry, including when the default variant updates the product stock mirror. Replays produce none.
