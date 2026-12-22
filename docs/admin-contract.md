# Ecobazar Admin

The store owner's independent Vue 3 / Vite application. Use Node 22 and run `npm ci && npm run dev`, or `docker compose up dev`. Open http://localhost:5174. Copy .env.example to .env.local and set VITE_API_URL to the Symfony API base before development or build. The default /api requires a same-origin reverse proxy. For a different origin configure API CORS for this frontend, Authorization, the documented HTTP methods and file uploads. The bundle contains public configuration only.

Sign in with a backend-provisioned administrator. The application uses the storefront's login and logout endpoints, then reads roles and capabilities from /me. ROLE_ADMIN retains full access. Catalog, order and finance managers can sign in with their assigned permissions. Tokens stay in the current browser tab. Each privileged endpoint must independently enforce the role. An expired session removes the protected workspace. A forbidden action displays an access error. There is no default password or built-in production demo.

## Operator workflows

Use Overview to choose a reporting period. Each chart exposes the date or product, numerical value and currency beside its bar. In Categories and Products, search and filter records, choose Create new or Edit, then save. Product prices and fees are integer minor units of the supplied ISO currency. Use stock and publication controls to manage availability. Upload images, reorder previews and save the complete ordered selection. Delivery changes affect checkout quotes and leave historical orders intact.

Open an order to see its stored items, customer, delivery fee and payment state. Confirm an available fulfillment action to apply it. A conflict reloads the order. In Reviews, select a server-permitted moderation action. Store settings accepts only supported payment methods and public contact details. Store pages previews plain text and supports the same slugs used by the customer frontend.

## API contract

The Symfony backend serves the following operations. Resource paths below are relative to VITE_API_URL.

- POST /auth/login with email and password returns token. GET /me returns roles and display name. POST /auth/logout invalidates the bearer token. Unauthorized credentials or expired sessions return 401, insufficient privileges return 403. Validation errors return detail and violations with propertyPath and message.
- GET /admin/{categories,products,orders,reviews,delivery,delivery-zones,content} accepts q (literal substring), status, page (starting at 1) and limit (default 20, maximum 100). Results are ordered by ascending id. The response contains items for this page and total across all matching rows. GET the resource URL plus /{id} for detail. Include canDelete only when permitted. POST creates, PATCH edits, DELETE removes. Return validation or conflict details for referenced category deletion. Field names, data types and operation-specific writable inputs are listed in src/resources.js. Omit category hierarchy until the domain defines it.
- GET /admin/category-options returns all selectable id/name pairs. POST /admin/media takes multipart file and returns id/url for a staged image. On save products accept ordered imageIds. The API validates image content and size, atomically replaces associations, and cleans up abandoned uploads. Published products project to the customer API with category name and ordered image URLs.
- Order detail includes reference, customerName, customerEmail, items (id, name, quantity, line amount), currency, total, deliveryMethod, deliveryFee, address, paymentStatus, optional tracking, status, version and allowedTransitions. POST /admin/orders/{id}/transitions accepts transition and version. Return 409 when stale. The server enforces transitions and inventory effects. All monetary and address fields are purchase snapshots.
- Reviews include productName, author, rating, comment, status, allowedDecisions and canDelete. POST /admin/reviews/{id}/moderation accepts decision. The server updates public review visibility and rating summaries together.
- Delivery methods define fee, currency, deliveryZoneId (null for all) and enabled. Administrators manage /admin/delivery-zones with GET, POST and PATCH by id. Disable instead of deleting. Changing currency does not convert existing products, fees, promotions or orders. GET /admin/settings returns the editable settings plus availablePaymentMethods (id/name options). PATCH sends enabled IDs and public details only. Content uses slug/title/body/published and feeds GET /content/{slug} for published pages.
- GET /admin/analytics?from=YYYY-MM-DD&to=YYYY-MM-DD requires the administration capability (ROLE_ADMIN). The inclusive UTC range defaults to the last 30 days including today. All amounts are integer minor units in the selected store currency (tiyin for UZS).
  - Both the summary and each daily series entry report grossRevenue, refundedAmount and netRevenue. Gross counts non-cancelled paid orders on collection, using the final discounted total including delivery. Payme reversals cancel the sale and are excluded. Refunds count only completed records on their completion date, including partial refunds of earlier sales.
  - Net is gross minus completed refunds. It can be negative. A refund-only day appears in the series even without orders. The legacy revenue field aliases netRevenue for older dashboards.
  - The response includes timezone, currency, orders, units, series (date, orders and amounts) and products (id, name, units). Order and unit counts use non-cancelled placements, and product rankings use original quantities. Returns do not alter those counts.
- Payment providers, delivery regions, currency, order transitions, refund policy, content publication rules and reporting timezone require backend/business configuration. Keep provider credentials in backend settings.

## Verification and release

Run npm run check and npm test. Install Chromium with npx playwright install chromium, or point CHROME_BIN at an installed Chrome. Browser tests intercept HTTP requests with deterministic fixtures. CI runs lint, formatting, build and browser tests. Docker Compose uses the frontend template's separate dev and generate services with isolated dependencies and an Admin-specific port/project. Build with docker compose --profile build run --rm generate. Serve dist over HTTPS from the Admin host. Set the URL at build time and retain the previous artifact and compatible API configuration for rollback.

For staging, provision Admin and ordinary test accounts, deploy a compatible API and both frontend artifacts, and verify direct protected calls return 401/403 for unauthorized callers. Create a category and product, change images and unpublish it. Check public catalog and direct product visibility. Moderate a review and inspect the public rating. Change a delivery fee during checkout and require reconfirmation while preserving a past receipt. Compare dashboard totals with known orders including cancellations/refunds. Verify settings and published policies from the storefront. Capture deployment versions and promote the tested bundle. If a release fails, restore the previous bundle against its matching API.

Order lists and detail display number, an alias of reference. The ship transition from packing triggers the customer shipment email after commit.

GET /admin/orders/{id} includes transactions with the ledger fields in [payment transactions](payment_transaction.md). Use allowedTransitions to gate fulfillment.

See [tracking](fulfillment.md), [returns and inspection](return_request.md) and [refund records](refund.md) for post-sale rules and payloads.

See [promo codes](promo_code.md) and [checkout discounts](storefront-contract.md#checkout-discounts). Payment and refundable balances use the final discounted order total including shipping.

## Staff authorization

GET /me returns id, roles and capabilities. ROLE_ADMIN grants every capability. Catalog managers have catalog and promos. Order managers have orders, fulfillment and customers. Finance managers have orders, payments, refunds, promos and audit. Roles combine. Only administrators have staff and administration (settings, overview, delivery, reviews and pages).
GET /admin/staff lists active staff accounts. Supply email for an exact account lookup to grant a first role. PATCH /admin/staff/{id}/roles replaces managed roles using a roles array, including [] to revoke access. Changes revoke existing tokens. Self-demotion is forbidden. GET /admin/customers lists customer contacts. Lists accept page and limit (1–100).
See [audit history](audit_log.md).

## Manual inventory adjustments

POST /api/admin/variants/{id}/adjust-stock requires an Idempotency-Key header and the [stock adjustment fields](inventory_movement.md). Generate one UUID per intent and reuse it on retry. Missing, blank or oversized keys return 422. A conflicting reuse returns 409. HTTP 200 retains the variant fields including current stockQuantity and adds movement, stockBefore and stockAfter. The balances refer to the original adjustment even after intervening sales.

## Refund retries

Use one UUID per refund. Send it in Idempotency-Key with POST /admin/orders/{id}/refunds. A 201 creates the record and 200 replays it. On 409 check the order ledger and linked return before recording another refund. See [refund records](refund.md) for balance and duplicate rules.
