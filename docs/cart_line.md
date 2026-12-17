# CartLine

One quantity per cart owner and product. Owner is a user key or the digest of a random guest cookie. Quantity zero removes the item.

Persisted fields: id, owner, productId, quantity. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.
