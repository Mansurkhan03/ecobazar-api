# Ecobazar storefront

Use Node 22 and run `npm ci && npm run dev`, or run `docker compose up dev` on port 5173. Development with no API URL supplies a six-product sample market in USD. Sample carts and wishlists persist in this browser. Live accounts, editable store information, reviews, checkout and orders require the API.

Copy `.env.example` to `.env.local` and set VITE_API_URL to the customer API base before starting Vite or building. The URL becomes public bundle configuration. Allow the storefront origin for credentialed requests on the API. Live guest carts assume an API-managed cookie and server-side merge on login. Live wishlists and checkout assume a signed-in customer.  Payment provider, service area, available methods, currency and fees come from API responses.

## Integration contract

These JSON operations are implemented by the Symfony API. Paths are relative to VITE_API_URL. Keep credentials, catalog visibility, review moderation, inventory, pricing and order ownership under server control.

- GET /categories returns an array of category names. GET /products accepts q, category, sort (price or default) and page (12 per page) and returns items and total. GET /products/{id} returns one product. Products carry id, name, category, price in minor units, currency, stock, unit, images (ordered URLs), description and approved reviews. POST /products/{id}/reviews accepts rating and comment.
- POST /auth/login takes email and password and returns token. Send it as a bearer token. Registration accepts email and password, recovery accepts email, and reset accepts token and password. Logout invalidates the session. Field validation responses carry violations with propertyPath and message.
- GET /me and PATCH /me return id, name, email, roles, capabilities and addresses. PATCH accepts name. Fetch order summaries separately via GET /orders?page=1&limit=10. POST /me/addresses and PUT /me/addresses/{id} accept address text. DELETE removes an address. GET /wishlist returns products. PUT or DELETE /wishlist/{productId} sets membership.
- GET /cart and successful PUT /cart/items/{productId} return the current cart, including product, variantId and quantity per line. PUT sets quantity (zero removes), with optional variantId and expectedQuantity. The storefront sends the last confirmed quantity for the selected variant (zero for an absent line). A mismatch returns 409 without changing the cart. Deploy the updated API before the storefront.
- POST /checkout/quote accepts address and selected delivery and payment IDs. Return eligible deliveries and payments as id/name pairs, selected IDs, item and fee lines with label and amount, total, currency and a quote id. POST /orders accepts quoteId and an Idempotency-Key. Return 409 with detail when reconfirmation is required. Retries with the original key and quote must recover the same order. Return id and optionally the provider's HTTPS paymentUrl. Configure the provider return address to open /orders/{id}.
- GET /orders/{id} returns reference, status, paymentStatus, immutable items (name, quantity and amount), deliveryFee, address, total and currency. Pending payment is checked again while the order page is open. GET /content/{slug} supplies the published title and plain-text body for contact, FAQ, privacy, delivery and returns.

GET /settings returns public contact details, the store name and effective currency.

## Verification and release

Run npm run check and npm test (install Chromium with npx playwright install chromium or set CHROME_BIN). Build with npm run build or docker compose --profile build run --rm generate. Serve dist over HTTPS. Hash routes support direct product and receipt links on static hosting. Keep the previous dist and its matching API configuration for rollback.

On staging use the real API and provider test environment. Exercise registration and recovery, account isolation after logout, review moderation, a changed delivery fee, an interrupted order response and delayed payment confirmation. Check that each retry yields one order and the receipt retains its original details. Promote the tested build against a compatible API and restore the previous build if smoke checks fail.

The storefront follows the fourth Shopery homepage (Figma frame 500:1101), including its Best Deal section (521:988). Static design assets and Poppins are served locally. Set VITE_DEAL_END to an ISO timestamp with timezone to display a countdown for an active promotion. Live catalog images, prices, and availability come from the API.

GET /orders?page=1&limit=10 returns the signed-in customer's orders newest first. See [purchase summaries and notification links](purchase.md). The storefront account history is at /account/orders. A detail link opens /orders/{id} after sign-in.

Pending Payme orders include paymentUrl and paymentTestMode. Order summaries include payment and paymentStatus. Refresh GET /orders/{id} on return.

POST /orders/{id}/returns requires a unique Idempotency-Key per submission. Retry the unchanged request with that key after a lost response. Expect 201 on creation and 200 with the original record on replay. On 409 refresh the order to check open returns and remaining quantities. Submit only positive quantities up to returnableQuantity.

See [tracking](fulfillment.md), [returns and inspection](return_request.md) and [refund records](refund.md) for post-sale rules and payloads.

## Search and discovery

GET /api/sitemap.xml is public. Proxy it at /sitemap.xml on the storefront origin. Set STOREFRONT_URL to that origin, without a path. The sitemap includes the home page, visible categories at /shop?category=..., and published products in the current currency with visible categories and active packs at /product/{id}. Out-of-stock packs remain discoverable. HTTP caches may reuse the XML for five minutes. Last modification timestamps come from catalog rows, including changes to pack availability. Migration 20261217000400 establishes their initial timestamp.

Recovery links use /reset#token=... to keep credentials out of HTTP requests. Payme callbacks to the browser and order emails use /orders/{id}. The storefront must serve its entry HTML for direct page requests.

Buyurtmalarim renders each order summary’s items array with quantity, product name and the purchased variantLabel when available. Older summaries without items still display the order header and item count.

## Checkout discounts

POST /checkout/quote accepts optional promoCode alongside address, delivery and payment. Omit the field to remove it. The response includes promoCode (trimmed uppercase string or null), subtotalBeforeDiscount, discountAmount (positive savings or zero), deliveryFee and total. All amounts are integer minor units. The minimum applies to merchandise only. Percentage savings round down to whole minor units before applying the optional cap. Savings cannot exceed merchandise. Shipping is then added. Item amounts remain undiscounted.

Render the checkout receipt exclusively from the latest quote. Each `items` entry includes productId, variantId, sku, title, variantLabel, quantity, optional imageUrl, unitPrice and lineTotal (unitPrice × quantity). The aliases id, name, price and amount remain available. All monetary fields are integer minor units (tiyin for UZS). subtotal is the sum of lineTotal. total = subtotal − discountAmount + shippingFee. subtotalBeforeDiscount and deliveryFee are compatibility aliases.

POST /orders accepts quoteId, expectedTotal (last displayed total) and optional matching promoCode. Older clients can omit expectedTotal. It is a comparison only. The API always rechecks the saved fingerprint and recalculates under row locks. Reuse the same Idempotency-Key, quoteId and expectedTotal for transport retries. A completed attempt returns its original order.

HTTP 409 with code PRICE_CHANGED, message, detail and a fresh quote requires explicit reconfirmation. Replace all lines, choices and totals from quote, retain billing inputs and show the old and new total. Submit its new id and total with a new key only after confirmation. If id is null, select eligible delivery and payment options first. A conflict creates no order, stock movement or redemption. Expired quotes, unavailable stock or mismatching codes can also return a generic 409 requiring a new quote request. Promo errors return HTTP 422 with code and detail. Codes are promo_invalid, promo_inactive, promo_not_started, promo_expired, promo_minimum, promo_exhausted and promo_customer_limit. Remove the code or correct it before continuing. Customer order summaries and both order detail views preserve promoCode, discountAmount and subtotalBeforeDiscount. See [administration and redemption rules](promo_code.md).

### Public offers and live order status

Public product price, stock, unit, variantId, variantLabel and sku describe the first in-stock active variant in default-first, sortOrder, id order. If all active packs are sold out the first active pack is shown with zero stock. Without active packs there is no purchasable offer. The price sort uses the same in-stock offer before pagination, puts unavailable products last and breaks ties by product id. Always submit the chosen variantId to the cart. Admin product fields still describe the default pack.

Order detail checks pending payments every 5 seconds and active fulfillment, returns or refunds every 30 seconds, using the shortest applicable interval. Temporary read failures keep the last result and retry with backoff. Authorization and missing-order failures stop automatic reads. Only GET is retried.
Allowed storefront origins can read the Retry-After response header for rate-limited requests.

New orders include the selected zone name in their recorded delivery address. GET /settings provides storeName, storeAddress, contactEmail, contactPhone and currency. GET /delivery-zones lists active zones in display order. Send deliveryZoneId as a positive integer on saved addresses and POST /checkout/quote. Missing or null only permits universal delivery. The quote retains the ID and placement checks it again. Existing orders keep their address and currency.
