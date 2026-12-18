# CartLine

One quantity per owner and variant. The owner is a user key or the digest of a random guest cookie. Persisted fields are id, owner, productId, variantId and quantity.

PUT /api/cart/items/{productId} sets an absolute quantity. Zero removes the line. Omit variantId to use the default variant. Older callers can omit expectedQuantity to set the quantity unconditionally.

The storefront supplies expectedQuantity for additions, changes and removals. The existing [exclusive shop write lock](checkout-load.md) covers the comparison, stock validation and write. A missing line counts as zero. A mismatch returns 409 before any change. For example, two tabs incrementing from 2 both ask to set 3 with expectedQuantity 2. One succeeds. The other refreshes the cart and asks to set 4 with expectedQuantity 3. A stale absolute edit or removal requires user review.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.
