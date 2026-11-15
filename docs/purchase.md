# Purchase

Customer order and payment aggregate. Items are immutable JSON snapshots. Reference is public to owner/Admin only. Version controls fulfillment.

Persisted fields: id, owner, reference, customerName, customerEmail, address, deliveryMethod, deliveryFee, currency, total, itemsJson, status, paymentStatus, payment, version, placed, collected, quoteId, requestKey. See [commerce behavior](domain.md) and the client contracts for operations and permissions.


The total is a 64-bit integer in minor units. Checkout accepts totals up to 9007199254740991 so browser clients can represent them exactly.
