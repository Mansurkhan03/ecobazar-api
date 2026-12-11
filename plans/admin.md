# Admin Implementation Plan

Build the store owner's Admin panel in its own `admin` Git repository using Vue.js, Vite, and Docker. Follow [the project concept](../docs/project/index.md) and [the technical specification](../docs/project/tech.md).

## Step-by-step actions

1. **Define Admin workflows and contracts.** List the dashboard, categories, products, orders, reviews, delivery settings, store settings, and content screens. Use the [API plan](api.md) to agree on editable fields, validation, pagination, status transitions, upload behavior, and analytics definitions. Document the superuser permissions and any unresolved business decisions.

2. **Initialize the separate repository.** Create `admin` with its own Git history and scaffold Vue.js with Vite. Configure routing, shared state, linting, formatting, environment examples, and setup documentation. Apply the frontend readability rules from `docs/tech.md`.

3. **Configure Docker and builds.** Inspect and adapt the [frontend Docker Compose template](https://github.com/kadirov/api-starter-kit/blob/master/docker-compose-front.yml). Use project names and ports distinct from `app` and `api`, and verify development reload, API connectivity, and production builds.

4. **Create the Admin design foundation.** Define a clear, responsive visual system consistent with the store's branding. Build the sidebar, header, page layouts, tables, filters, pagination, forms, confirmation dialogs, notifications, and loading, empty, and error states. Ensure keyboard accessibility and readable chart colors.

5. **Implement authentication and access handling.** Build Admin login, logout, session expiry, protected routes, and forbidden-access screens. Check the authenticated user's Admin role for navigation while relying on the API to enforce every permission. Use the account provisioned through the backend’s Admin setup procedure. Clear cached order and customer data on logout or session expiry.

6. **Build the shared API layer.** Centralize authenticated requests, validation messages, pagination, file uploads, and error handling. Send only the writable fields documented for each operation and map API validation errors to the corresponding form fields. Keep server secrets outside the frontend and handle expired or forbidden requests consistently.

7. **Implement category management.** Build category listing, creation, editing, visibility controls, and deletion where permitted. Support hierarchy only if agreed in the domain documentation. Show clear errors when products or child categories prevent removal.

8. **Implement product management.** Add searchable and filterable product lists and forms for categories, descriptions, prices, stock, availability, and publication state. Implement image uploads, previews, ordering, replacement, and removal according to API contracts. Use the API’s documented currency and amount format for price edits. Surface validation errors and protect against losing unsaved changes.

9. **Implement order management.** Show order lists and details with customer information, item and price snapshots, delivery details, payment state, and order totals. Display payment status as read-only and use the stored order snapshot for delivery fees and addresses. Submit fulfillment and cancellation through their documented operations. If the API rejects a transition because the order has changed, reload the order before offering another action. Let the backend apply stock adjustments. Show tracking information when supported.

10. **Implement review moderation.** List and filter comments and ratings, view the related product and author, and approve, reject, or remove reviews according to the documented policy. Confirm that moderation updates the storefront's visible reviews and rating summary.

11. **Implement delivery and store settings.** Build forms for delivery methods, fees, service areas, supported payment options, contact details, and other documented settings. Keep credentials and provider secrets in backend configuration. Explain settings that affect checkout and validate them through the API.

12. **Implement store content management.** Provide editing and publication controls for FAQs, delivery and return policies, and other agreed storefront content. Preview customer-visible text and handle safe rich-text rendering if rich text is supported.

13. **Build the graphical analytics dashboard.** Add date-range controls, summary cards, and charts for sales, revenue trends, order counts, and popular products. Use API aggregates with documented timezone, currency, and treatment of cancelled or refunded orders. Label metrics and show loading, empty, and failed-request states; verify displayed totals against known orders.

14. **Verify Admin workflows and permissions.** Test category and product changes, image handling, fulfillment transitions, review moderation, settings, and charts against the real API. Change a delivery fee in Admin after a customer receives a quote. Verify that checkout requests confirmation of the revised fee and that an existing order still shows its original fee. Unpublish a product and verify it remains manageable in Admin while its public listing and detail page become unavailable. Check that unauthenticated and non-Admin users cannot perform Admin operations, including direct requests. Verify responsive layouts, keyboard use, and useful validation feedback.

15. **Prepare release and handover.** Automate linting, relevant tests, and production builds. Document configuration, deployment, rollback, and everyday Admin workflows. Deploy to staging and verify that approved catalog, content, and settings changes appear correctly in `app` before production release.

## Completion criteria

The standalone `admin` repository runs through Docker and lets the authorized Admin manage the documented store features. The dashboard displays verified graphical analytics, and all privileged actions are enforced by the API.

