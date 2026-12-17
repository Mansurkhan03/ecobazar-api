# Refund records

POST /api/admin/orders/{id}/refunds records an external refund for a delivered, collected order. Supply a unique Idempotency-Key, positive integer amount in the original currency's minor units (tiyin for UZS), provider, reason, status (pending, completed or failed), optional providerRefundId and optional returnId for a received or completed return on this order. Use cod for cash or manual for transfer on COD orders. Use payme and the external refund reference for completed Payme refunds. The original performed payment is linked and remains unchanged. No funds move through this endpoint. Reconcile and issue refunds externally before marking completed.

PATCH /api/admin/refunds/{id} resolves a pending record as completed or failed with optional providerRefundId. Pending records reserve funds. Completed records count as refunded. Failed records release their reservation. Order details include paid, refunded, pendingRefund and remainingRefundable in minor units. Original collections and gross analytics remain unchanged. Only Admin receives createdBy, paymentTransactionId and external refund references. Refunds never change inventory.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.
