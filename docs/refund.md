# Refund records

POST /api/admin/orders/{id}/refunds records an external refund for a delivered, collected order. Supply a unique Idempotency-Key, positive integer amount in the original currency's minor units (tiyin for UZS), provider, reason, status (pending, completed or failed), optional providerRefundId and optional returnId for a received or completed return on this order. Use cod for cash or manual for transfer on COD orders. Use payme and the external refund reference for completed Payme refunds. The original performed payment is linked and remains unchanged. No funds move through this endpoint. Reconcile and issue refunds externally before marking completed.

PATCH /api/admin/refunds/{id} resolves a pending record as completed or failed with optional providerRefundId. Pending records reserve funds. Completed records count as refunded. Failed records release their reservation. Order details include paid, refunded, pendingRefund and remainingRefundable in minor units. Original collections and gross analytics remain unchanged. Only Admin receives createdBy, paymentTransactionId and external refund references. Refunds never change inventory.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.

## Retry and balance rules

Admin and finance staff must send a case-sensitive Idempotency-Key of 1–128 characters after trimming. Missing or invalid keys return 422. The initial write returns 201. Retrying the same order, amount, currency, method, reason, status, settlement reference and optional return with the same key returns 200 and the original creation response, even if the pending refund has since been resolved. Read the order for current status. Replays create no additional audit entries or messages. Changed payloads or orders return 409. JSON field order, optional nulls and surrounding whitespace on text fields do not change new request identities.

The globally unique nullable idempotency_key reserves each key across orders. Migration preserves the existing per-order request_key and fingerprint. For keys historically shared across orders, one row reserves the key globally and each earlier order retains its own retry lookup. Existing exact request fingerprints remain valid.

Under the purchase row lock, pending and completed amounts together cannot exceed the discounted paid order total, including shipping. A received return can have only one pending or completed refund. An identical order-only cash or transfer entry with no external reference also conflicts while pending or completed. For separate payments of the same amount and reason, supply a distinct settlement reference. These conflicts and excess amounts return 409. Failed refunds release reservations. A new attempt after failure needs a fresh key.
