# Quote

Owned, expiring checkout snapshot. Order placement reconstructs it from current records.

Persisted fields: id, owner, deliveryZoneId, address, delivery, payment, fingerprint, expires, promoCode and promoCodeId. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.

Zone id and name participate in the fingerprint. The selected name is appended to the recorded delivery address at placement. The placement transaction checks expectedTotal and the full fingerprint before any order mutation. Only the explicit price revision response can commit a replacement quote on HTTP 409. It receives a separate ID so repeating the old request cannot implicitly accept the revision.
