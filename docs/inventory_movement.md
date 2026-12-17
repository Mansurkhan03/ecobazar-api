# Inventory ledger

Under the [checkout and inventory locks](checkout-load.md), every stock change records product, variant, SKU, signed delta, balances, reason, reference, optional actor and note, and UTC epoch seconds. Opening entries include zero balances. Historical sales before migration are represented by the opening balance. Sale, cancellation and inspected resellable receipts use the original variant even after archival.

POST /api/admin/variants/{id}/adjust-stock requires nonzero integer quantityDelta and reason (manual_restock, damaged_writeoff, inventory_count or manual_adjustment). Optional note. GET /api/admin/inventory/movements filters by productId, variantId, sku, reason, from and to (inclusive UTC YYYY-MM-DD), page and limit. GET /api/admin/inventory/low-stock returns active options at or below threshold, lowest first. Alerts appear in the inventory view.
