# Purchase

Customer order and payment aggregate. Items are immutable JSON snapshots. Reference is public to owner/Admin only. Version controls fulfillment.

Persisted fields: id, owner, reference, customerName, customerEmail, address, deliveryMethod, deliveryFee, currency, total, itemsJson, status, paymentStatus, payment, version, placed, collected, quoteId, requestKey. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


The total is a 64-bit integer in minor units. Checkout accepts totals up to 9007199254740991 so browser clients can represent them exactly.

GET /api/orders requires a signed-in customer. Both the count and page query filter by the authenticated owner. Sort by placement time descending, then id descending. Page starts at 1 and limit defaults to 10 (maximum 100). The response contains items, total, page and limit. Each summary contains id, number (the existing immutable reference), status, total in minor units, currency, itemsCount (sum of quantities), items (purchased name, quantity and variantLabel per line, null label for legacy snapshots), createdAt (UTC ISO 8601) and trackingUrl. Detail and Admin responses retain reference and expose the same number and trackingUrl.

Placement, shipment and delivery each produce one Symfony event after database commit. Placement mail includes the exact total in major currency units and payment instructions for cash on delivery or Payme. Delivery mail includes the UTC transition timestamp. Retries of a completed checkout and rejected transitions generate no notifications. Symfony Mailer sends the snapshot customer email the order number, status and STOREFRONT_URL/orders/{id}. Authentication and ownership checks apply to the link. SMTP failures are logged without customer data and do not invalidate an accepted order. Delivery is best effort with no automatic retry.

Payme order summaries also expose payment and paymentStatus. Pending details include paymentUrl and paymentTestMode. A committed payment emits one paid confirmation through the existing event listener. See [ledger](payment_transaction.md).

See [tracking](fulfillment.md), [returns and inspection](return_request.md) and [refund records](refund.md) for post-sale rules and payloads.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.

deliveryZoneId is a nullable snapshot reference. The recorded address and currency are not changed by zone or settings edits.
