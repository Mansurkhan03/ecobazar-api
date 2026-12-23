# Checkout contention

## Order history and retries (P1-24)

After taking the customer lock, checkout looks up the owner's request key.
A match for another quote always returns 409, even when the requested quote
already has its own order. On a key miss it checks the same owner's quote.
Either match for the requested quote returns the saved order without adjusting
inventory again. A miss on both paths continues to quote ownership validation.

Run `bin/test-commerce` to repeat the check in `tests/checkout_history.py`.
The fixture adds cancelled orders to a buyer with one real order. Each sample
replays that order five times over HTTP. The baseline used API `8bd0b9c`
with the same probe before adding the regression assertions.

| Orders | Median before (ms) | Median after (ms) | DB bytes before | DB bytes after |
| ---: | ---: | ---: | ---: | ---: |
| 10 | 40.93 | 43.36 | 29,523 | 23,758 |
| 1,000 | 71.87 | 44.16 | 676,693 | 23,758 |
| 10,000 | 362.06 | 39.63 | 6,707,668 | 24,532 |

These local timings vary with load. Bytes are the MariaDB global
`Bytes_sent` delta over all five requests, including any health checks on
the disposable database. The test allows 256 KiB per batch to accommodate
background activity while catching a return to loading the full history.
It also checks the key-miss path with 10,000 orders.

On MariaDB 11.7.2, `EXPLAIN` on the two equivalent single-row selects
reported `const` access and one estimated row each. The request-key query
used the existing unique `owner` index on `(owner, request_key)`. The quote
query used unique `quote_id` and still filtered by owner. No migration is
needed.

## Load test setup

Run `bin/load-test-checkout --baseline` (archived API 3a8e345, requires Git history) then `bin/load-test-checkout` (current tracked files) from a development checkout with Docker, vendor dependencies, the PHP image and Python 3. The runner creates a disposable copy with independent keys, MariaDB volume, Mailpit and a random loopback port. Only the copy relaxes the login rate limit and instruments DBAL. It uses 30 static FPM workers with debug off.

Baseline Transactions::beginWrite at request priority 12 starts a transaction before authentication for every unsafe main request under /api/. SELECT id FROM shop_write_lock WHERE id = 1 FOR UPDATE takes an exclusive InnoDB record lock. All writers queue on that row. This is not a named advisory lock. The response handler at priority 100 rolls back errors (>=400), otherwise flushes and commits, then dispatches queued notifications. Intermediate flushes stay in the transaction. The common first lock prevents cycles between cooperating writers while unrelated work, even login and quote computation, can block the entire queue.

Orders::place recalculates, redeems the promo, saves the purchase, calls Inventory::move for sale and removes cart lines. Orders::cancel restores stock for admin, Payme and shop:prune (which takes the same lock explicitly). Returns::transition checks receivedAt and only restocks resellable lines. Inventory::adjust covers manual and product editor counts. Inventory::move records both balances and mirrors default stock to the product. Promotions checks the counter and customer purchases before incrementing usedCount.

Each sample is one simultaneous burst of prequoted COD POST /orders attempts. Setup, assertions and cleanup are excluded. Throughput includes business rejections. Nearest-rank p50/p95/p99 include HTTP and synchronous email time. Locking SELECT durations include round trips and execution. InnoDB global row-wait deltas isolate blocked time in milliseconds summed across sessions. No retries. Investigate when disjoint p95 locking time exceeds 10 ms and 20% of HTTP p95.

## Concurrent placement and adjustment

POST /orders, POST /orders/{id}/returns, POST /admin/orders/{id}/refunds and POST /admin/variants/{id}/adjust-stock opt into a shared lock on the coordination row. Other writes including quotes, cart edits, settings, role changes, cancellation, return transitions, product edits and prune retain the exclusive lock. This keeps them mutually exclusive with the parallel paths. Never opt in a writer without defining its resource locks. Single-transaction READ COMMITTED lets Doctrine see the latest committed balances after waiting, even if JWT validation read the user earlier. Lock resources before loading their managed entities.

Return and refund submissions take an exclusive lock on the purchase row before reading existing records and available quantities or refundable balances. Refund resolution keeps the exclusive coordination lock. Different orders can proceed concurrently. A unique index arbitrates cross-order key collisions.

Placement locks the customer row before the retry lookup, serializing carts and idempotency keys for one owner. After quote ownership validation, lock variant primary keys in numeric order, then product primary keys in numeric order (exclusive for default stock mirrors, shared for movement foreign keys), then the one quoted promo ID before recalculation. Manual adjustments take the same variant and product locks. This avoids inverted cart order and shared-to-exclusive product lock upgrades. No cross-customer lock on unrelated SKUs. Overlapping carts and a single coupon still queue by design. This ordering reduces cycles, not a guarantee against deadlocks from other indexes or external writers. Retry failed transactions only with the same order key after rollback.

A fourth correctness check mixes 10 two-product checkouts (alternating cart order) with 20 manual restocks. It verifies every intermediate balance and the product mirrors.

## Local measurements

Final paired run on MariaDB 11.7.2, one fresh stack per version. Each row is one burst. These small samples show contention, not sustained capacity or a production SLO. With 20–30 attempts the nearest-rank p99 is the maximum.

| Scenario | Version | Attempts/s | HTTP p50 / p95 / p99 ms | Lock SQL p50 / p95 / p99 ms | InnoDB waits / sum ms |
|---|---|---:|---|---|---|
| Disjoint | Baseline | 28.07 | 346.62 / 680.22 / 710.91 | 241.39 / 576.32 / 613.00 | 19 / 5492 |
| Disjoint | Row locks | 126.75 | 147.70 / 153.42 / 155.77 | 1.54 / 9.60 / 14.08 | 0 / 0 |
| Hot SKU | Baseline | 36.35 | 475.36 / 788.04 / 821.01 | 420.98 / 751.77 / 767.18 | 29 / 12082 |
| Hot SKU | Row locks | 87.22 | 209.08 / 327.48 / 338.19 | 147.02 / 263.90 / 273.51 | 29 / 4289 |
| Shared promo | Baseline | 36.12 | 298.61 / 519.97 / 550.74 | 251.89 / 471.35 / 501.34 | 19 / 5081 |
| Shared promo | Row locks | 71.56 | 165.67 / 266.24 / 277.23 | 115.43 / 211.66 / 220.89 | 19 / 2321 |

Both versions accepted 20/20 disjoint orders, 10/30 hot orders (20 availability conflicts, HTTP 409) and 5/20 promo orders (15 exhausted, HTTP 422). No unexpected failures, retries, deadlocks, overselling or ledger gaps. The hot SKU finished at zero. The mixed check added 40 correct movements per version. The initial exploratory pair also showed disjoint p95 lock SQL falling from 609.00 to 6.59 ms with InnoDB waits dropping from 19 to zero. The hot SKU and shared coupon still require exclusive access to the same records.
