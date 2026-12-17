# Post-delivery returns

ReturnRequest belongs to Purchase. itemsJson stores the selected immutable order lines (orderItem is the purchased product ID, unique in the cart), snapshot name, quantity, reason, conditionStatus and restockedAt. Times are UTC Unix seconds. Customer notes and private inspection notes are separate.

POST /api/orders/{id}/returns accepts customerNotes and items, each with orderItem, quantity and reason. The authenticated owner must have a delivered order. All non-rejected requests reserve their quantities under the shop write lock. GET /api/orders/{id} includes returns, refunds and returnableQuantity for each line.

GET /api/admin/returns filters by status and q (order number), with page and limit. Open the referenced Admin order for full details. POST /api/admin/returns/{id}/transitions takes transition (approve, reject, receive or complete) and optional inspectionNotes. Only requested returns can be approved or rejected. Receipt requires an approved request and items containing every orderItem exactly once with conditionStatus resellable or damaged. No default disposition. Receipt atomically increments only sellable stock and stamps receivedAt and per-line restockedAt. A repeated receipt returns the stored result without another stock movement. Completion follows receipt. Emails follow successful commits.

See [variant selection and snapshots](product_variant.md) and [stock accounting](inventory_movement.md) for inventory behavior.
