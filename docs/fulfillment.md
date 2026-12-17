# Shipment tracking

On POST /api/admin/orders/{id}/transitions send version, transition ship and optional carrier, trackingNumber and trackingUrl. Use transition tracking with the current version while shipped to edit these fields. Omitted values are preserved and null clears a field. Only absolute HTTP(S) links without credentials are valid. shippedAt is recorded once in UTC Unix seconds. Shipment email includes the carrier details and storefront link. Order details and summaries include orderUrl for the storefront and trackingUrl for the carrier with the storefront link as fallback.

A successful deliver transition queues a delivery confirmation with the order number, UTC transition time and clean order link. Stale or repeated delivery commands return 409 and queue no additional email.
