# App Implementation Plan

Build the customer storefront in its own `app` Git repository using Vue.js, Vite, and Docker. Follow [the project concept](../docs/project/index.md) and [the technical specification](../docs/project/tech.md).

## Step-by-step actions

1. **Define storefront behavior and API contracts.** List the routes, customer journeys, data requirements, and loading, empty, and error states. Coordinate authentication, catalog queries, carts, checkout, wishlists, reviews, and customer accounts with the [API plan](api.md). Record unresolved choices such as payment provider, delivery rules, currency, and guest checkout before implementing dependent features.

2. **Review the Figma design.** Open the [Shopery reference](https://www.figma.com/design/CDuihdfTqNg7jB2QHroRHp/Shopery---Organic-eCommerce-Shop-Website-Figma-Template--Community---Community---Copy-?node-id=521-988&m=dev&t=HK5PNDri7ZmtJsjm-1), inventory relevant pages and assets, and document colors, typography, spacing, components, and responsive behavior. Design consistent states and pages where the reference provides no coverage.

3. **Initialize the separate repository.** Create `app` with its own Git history, scaffold Vue.js with Vite, and configure routing, shared application state, linting, formatting, and environment examples. Keep secrets out of the frontend bundle. Write setup instructions and apply the simplicity and readability rules from `docs/tech.md` wherever applicable.

4. **Configure Docker.** Adapt the specified [frontend Docker Compose template](https://github.com/kadirov/api-starter-kit/blob/master/docker-compose-front.yml). Inspect its actual services and paths before adapting it. Assign distinct project names and ports for `app`, `admin`, and `api`; verify local hot reload, API connectivity, and the production build process.

5. **Build the shared visual foundation.** Implement design tokens, responsive layouts, navigation, header, footer, buttons, forms, dialogs, product cards, pagination, and feedback messages. Include accessible labels, visible focus, keyboard navigation, and suitable image descriptions.

6. **Create the API integration layer.** Centralize requests, authentication handling, validation errors, pagination, and unauthorized responses. Send only the writable fields defined for each operation and map API validation errors to the corresponding form fields. Use agreed contracts for temporary development data and replace it with live API calls as endpoints become available.

7. **Implement product discovery.** Build the homepage, category navigation, catalog, search, filtering, sorting, and pagination. Preserve applicable query state in the URL and show useful empty results and unavailable-product states.

8. **Implement product detail pages.** Add image galleries, descriptions, prices, stock availability, quantity controls, wishlist actions, ratings, and reviews. Support direct links and missing products; use API values for price and availability.

9. **Implement customer access.** Build registration, login, logout, password recovery, and account access flows supported by the API. Handle expired sessions consistently and preserve the intended destination after login. Clear cached customer data on logout or session expiry before another customer can use the storefront.

10. **Implement likes and wishlists.** Add save/remove actions, product-card indicators, and a wishlist page. Define signed-out behavior and synchronize saved products with the API without creating duplicate entries.

11. **Implement the cart.** Add products, change quantities, remove items, and display totals. Define cart persistence and any guest-to-account merge behavior with the API. Handle stock limits, changed prices, and unavailable items using server responses.

12. **Implement checkout.** Build address entry, delivery selection, payment selection, order review, and confirmation.

    - Fetch eligible delivery methods for the current address and cart. If none apply, explain how to revise the address or cart. Show payment methods enabled by the API.
    - Refresh the quote when checkout inputs change. Display the API's item totals, fees, currency, and final amount. If submission returns a changed quote, show what changed and require the customer to confirm it before proceeding.
    - Prevent repeat submissions while a request is in progress. If the response is lost, use the API's idempotent retry contract for the same checkout attempt and open the order it returns.
    - Follow the selected provider's payment flow. On return or reload, retrieve payment status from the API. Show a pending state while confirmation is outstanding and display success, failure, or cancellation according to the recorded outcome.

13. **Implement customer account pages.** Add profile editing, saved addresses, order history, and order details with status tracking. Render purchased items, prices, and delivery details from the order snapshot so later catalog or address edits do not change the receipt. Limit available actions to those supported by backend authorization and order state.

14. **Implement reviews and store information.** Add review submission and moderation feedback, contact information, FAQs, and delivery and return policies. Display only published content and approved reviews returned by the API.

15. **Verify the complete shopping journey.** Test browsing through checkout and order history against the real API, including failed payments, stock changes, wishlist persistence, session expiry, and invalid input. Change a delivery fee after order review and verify that checkout requests fresh confirmation. Retry after a lost order response and verify that order history contains one order. Simulate a delayed payment confirmation and verify that the storefront stays pending until the API confirms payment. Check responsive layouts against Figma, keyboard use, image loading, basic page metadata, and production performance.

16. **Prepare release and handover.** Automate linting, relevant tests, and production builds. Document deployment settings, API URLs, startup commands, and rollback steps; deploy to staging and complete a final purchase smoke test before production release.

## Completion criteria

The standalone `app` repository runs through Docker, follows the Figma direction, and supports the documented customer journeys using the real API. Critical shopping flows pass verification, and setup and deployment documentation is current.

