# Post-delivery returns

ReturnRequest belongs to Purchase. itemsJson stores the selected immutable order lines (orderItem identifies the purchased line, including negative variant IDs for non-default packs), snapshot name, quantity, reason, conditionStatus and restockedAt. Times are UTC Unix seconds. Customer notes and private inspection notes are separate.

POST /api/orders/{id}/returns accepts customerNotes and items, each with orderItem, quantity and reason. The authenticated owner must have a delivered order. The endpoint requires an Idempotency-Key header of 1–128 characters after trimming. The nullable unique key on shop_return_request is case sensitive. Historical rows retain null keys and still count toward the limit. Keys are private.

The first submission returns 201 and queues one customer email after commit. A retry with the same key, order, item selections, quantities, trimmed reasons and customer notes returns HTTP 200 with the original submission body without another write or email. Item ordering is immaterial. GET /api/orders/{id} shows current status, returns, refunds and returnableQuantity for each line. Changed payloads under the same key return 409. Missing, blank or oversized keys and malformed selections return 422.

Submission locks the purchase row before checking the key and availability. Pending, requested and approved requests block that entire line, including unused units. Rejection releases it. Received and completed returns consume only their actual quantities. An overlapping request or excess quantity returns 409 for the entire submission. Different lines remain independently returnable.

GET /api/admin/returns filters by status and q (order number), with page and limit. Open the referenced Admin order for full details. POST /api/admin/returns/{id}/transitions takes transition (approve, reject, receive or complete) and optional inspectionNotes. Only requested returns can be approved or rejected. Receipt requires an approved request and items containing every orderItem exactly once with conditionStatus resellable or damaged. No default disposition. Receipt atomically increments only sellable stock and stamps receivedAt and per-line restockedAt. A repeated receipt returns the stored result without another stock movement. Completion follows receipt. Emails follow successful commits.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.
