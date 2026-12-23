# Response contracts

[responses.yml](responses.yml) is the OpenAPI 3.1 source for checkout, order,
catalog, variant, validation error and list responses. Paths are relative to
`/api`. ShopDocumentation adds the same schemas and status-specific responses to
API Platform's export. [operations.yml](operations.yml) still describes request
fields. A route must appear there to enter the published document.

## Regenerate in a recursive checkout

Use Node 22 at the parent repository root.

```sh
npm ci --prefix api/tools/openapi --ignore-scripts
node api/tools/openapi/generate.mjs
node api/tools/openapi/generate.mjs --check
```

The generator uses openapi-typescript 7.10.1 and the tool directory's lockfile.
To update one consumer, run `npm run api:generate` inside app or admin.
Commit both generated/shop.d.ts files alongside the corresponding API change
and update the parent submodule pins. Each client can build independently using
its checked-in declarations. Regeneration requires the sibling API checkout.

## Verification

The parent dev and release workflows regenerate in memory and fail on missing
or stale declarations. Run `npm run api:check` and `npm run typecheck` inside
each client. Compile-time regression cases live in tests/types/contracts.ts.

In a prepared API checkout run `SHOP_TEST_CONTRACTS=1 bin/test-commerce` after
installing the tool dependencies. The API workflow and parent dev integration
run this check. It compares the API Platform export with the generator input
and validates matching HTTP samples with Ajv. Only the isolated test stack
supplies samples. No response fixtures are written to disk.

- Quote requires an id even when its value is null. Delivery can be an integer
  or the empty string before selection.
- OrderPage includes page and limit. CatalogPage and most admin lists only
  include items and total.
- OrderReceipt is the placement or transition response. Detail reads add
  returnable quantities and return records. Payment history and refund fields
  in AdminOrderDetail depend on staff permissions.
- ApiError is the JSON body. HTTP status, Retry-After and client field maps
  belong to the local error wrappers.
