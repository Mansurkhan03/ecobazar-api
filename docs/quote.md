# Quote

Owned, expiring checkout snapshot. Order placement reconstructs it from current records.

Persisted fields: id, owner, address, delivery, payment, fingerprint, expires. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.
