# Promo codes

Admin-only GET and POST /api/admin/promo-codes, GET and PATCH /api/admin/promo-codes/{id}, DELETE to deactivate (204). Collection returns items and total. Create with code (1–64 ASCII letters, digits, dash or underscore), discountType (percentage or fixed_amount), discountValue (integer percent 1–100 or positive minor units). isActive defaults to true. Optional nullable integer fields are maxDiscountAmount (positive percentage cap), minCartTotal (nonnegative), startsAt and expiresAt (inclusive UTC epoch seconds), usageLimit and perCustomerLimit (positive). PATCH null clears optional values. Money fields use the current store currency. Server controls id, usedCount, createdAt and updatedAt.

The purchase itself is the redemption ledger. Its unique quote, owner, promoCodeId, placed timestamp and discount snapshot are committed with the usage increment under the customer, inventory and promo row locks described in [checkout contention](checkout-load.md). A placement consumes one use even if subsequently cancelled, refunded or unpaid. Deactivation and renaming preserve these counts. No capacity is reserved by quotes.

The currency at creation is retained. Codes from a different currency are not eligible. Legacy codes inherit the configured store currency during migration.
