# Dashboard Optimization Plan

## Goal

Make dashboard navigation feel immediate while preserving financial accuracy, tenant isolation, permissions, and SPA behavior.

## Measured Baseline

| Route | Warm response time |
| --- | ---: |
| Admission Reports | 37-84 ms |
| Students | 63-487 ms |
| Executive/Admin Dashboard | 1,366-2,306 ms |
| Finance Dashboard | 8,114-9,655 ms |

The delay is server-side. The finance response is only about 71 KB, but PHP waits for full financial reports and ledger books before returning it.

## Root Causes

1. Finance loads the Executive Overview and Fee Operations Desk datasets together.
2. Cash Book and Bank Book fetch and transform complete ledger histories even though the dashboard only needs balances.
3. Recent Vouchers aggregates the complete voucher and ledger tables before applying `LIMIT 10`.
4. Executive/Admin rendering calculates storage from database rows and filesystem checks synchronously.
5. Activity Pulse scans five activity sources during initial render and is fetched again by the live-update request.
6. Dashboard aggregate queries run serially and several predicates do not use ideal composite indexes.

## Execution

### Phase 1 - Remove blocking work

- [x] Add a lightweight Daybook liquidity summary query.
- [x] Select recent vouchers first, then aggregate only those vouchers.
- [x] Load only the selected finance workspace dataset.
- [x] Move storage and activity pulse out of the initial Admin render.

### Phase 2 - Query efficiency

- [x] Limit each Activity Pulse source before combining results.
- [x] Replace non-sargable date expressions on dashboard paths.
- [x] Add only the composite indexes proven necessary by query plans.

### Phase 3 - Verification

- [x] Preserve tenant scoping and role/view authorization.
- [x] Run Dashboard, Finance, Daybook, and SPA regression tests.
- [x] Benchmark Admin, Finance Executive, Finance Desk, and ordinary pages.
- [x] Target warm server responses below 300 ms where practical and visible SPA transitions below 500 ms.

## Verified Result

Measured from clean authenticated SPA switches on the local XAMPP environment:

| Dashboard view | Before | After |
| --- | ---: | ---: |
| Executive/Admin | 1,366-2,306 ms | 194-284 ms |
| Finance Executive | 8,114-9,655 ms combined finance load | 196-250 ms |
| Finance Desk | 8,114-9,655 ms combined finance load | 283-421 ms |

Exact Executive liquidity, collection, and trend figures now load after first paint. Their authenticated endpoint remains tenant-scoped and returns HTTP 401 without a valid session.

Verification completed:

- PHP syntax checks passed for all changed PHP files.
- Dashboard access matrix: 30/30 passed.
- Dashboard live-update tenant isolation passed.
- Daybook reconciliation and tenant-isolation suite passed.
- Finance overview report suite: 6/6 passed.
- Finance Playwright suite: 14/14 passed.

## Non-Goals

- No dashboard redesign.
- No global cache framework.
- No stale financial values without a clear refresh/invalidation rule.
- No unrelated finance or admissions refactoring.
