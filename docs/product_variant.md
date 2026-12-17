# Product variants

Every product has one permanent default. Its price, stock and unit mirror the legacy fields. Migration creates ECO-{productId} with the previous stock, price and unit and binds existing carts. SKU is globally unique, uppercase and editable. Archive by setting isActive false. Historical references remain valid. Prices use product currency in minor units.

GET or POST /api/admin/products/{id}/variants lists or creates options. PATCH /api/admin/variants/{id} edits sku, label, unit, price, lowStockThreshold (null means 5), isActive and sortOrder. stockQuantity is initial stock only. Product writes also accept a variants array for atomic edits. Unsent variants remain unchanged. Public products expose active variants. PUT /api/cart/items/{productId} accepts optional variantId and quantity. Omission selects the default. Requote carts after upgrade.

Orders snapshot variantId, sku, variantLabel, price and product id. Use orderItem for returns (product id for defaults and legacy lines, negative variant id for additional options). Never infer the variant from the current SKU.

MariaDB maintains sitemap_updated_at on insert and update for [catalog discovery](storefront-contract.md#search-and-discovery).
