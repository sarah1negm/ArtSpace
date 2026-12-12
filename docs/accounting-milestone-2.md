# Queens Art: Person 4 Milestone 2 (Accounting and performance monitoring)

Branch: `person-4/milestone-2-accounting`. Accounting now reads and writes MySQL through Laravel instead of browser storage.
Everything lives in the files listed at the end. Shared files touched: `backend/routes/web.php` (one route group) and
`src/app/app.config.ts` (one provider).

## What changed

| Area | Before | Now |
| --- | --- | --- |
| Accounting tables | none (browser storage) | migration `2026_12_05_000000_create_accounting_tables` |
| Dashboard figures | mock months in the browser | `GET /api/accounting/dashboard`, calculated on the server |
| Payroll, allowances, deductions | localStorage | `staff_members`, `staff_adjustments`, CRUD API, net salary on the server |
| Monthly salary report (JSON) | built in the browser | saved per month in `payroll_reports`, returned as JSON |
| Seller payouts and commission | mock sales | real rows of `artwork_sales` (written by Marketplace checkout), 15% integer commission |
| Department budget | localStorage | `ledger_entries` + live sales commission, profit per month |
| Charts | mock numbers | same Chart.js charts fed from the API |
| Performance monitoring | none for Accounting | three LogRocket custom events (see below) |

Unit tests still run against the browser-record service. The running app switches to Laravel with the
`USE_ACCOUNTING_API` token set in `app.config.ts`, the same pattern as Student and Marketplace.

## Roles and authorization

Shared Laravel login already exists (`SessionController`). Accounting routes use `auth:web` plus the new
`RequireAccounting` middleware: guests get 401, students get 403, accountants and admins get access. Angular's
`roleGuard('accountant', 'admin')` and the navbar only hide screens; the server is the real check.
Create accounts on the server (the password is prompted, never stored in Git):

```
php artisan artspace:create-user accountant_demo accountant@example.test accountant
php artisan artspace:create-user admin_demo admin@example.test admin
```

## Money rules

- Stored as integer piasters (`*_minor`). The API returns EGP numbers rounded to 2 decimals. Input accepts at most 2 decimals.
- Commission per sale: `intdiv(price_minor * 15 + 50, 100)` (the shared marketplace contract, `config/artspace.php`).
  Gallery income sums the per-sale commissions. Student earnings = price - commission.
- Net salary = base + allowances - deductions. A change that would make it negative is refused (422) and rolled back.
- A payout sets `artwork_sales.paid_on` to the server date. Repeating it changes nothing (`changed: false`).
- School income per month = baseline tuition/studio (`monthly_financials`) + paid student invoices (`invoice_payments`)
  + Gallery income. School expenses = payroll + operating baseline + Gallery expenses. A saved payroll report for a month
  is used as that month's payroll expense; months without one use the current payroll.
- The dashboard shows the last 6 months ending with the current month.

## Endpoints (all under `/api/accounting`, JSON, accountant or admin session)

| Method and path | Purpose |
| --- | --- |
| `GET dashboard` | Monthly income, expenses, net, totals, Gallery totals, pending payouts |
| `GET payroll` | Staff with allowances, deductions, net salary, total payroll |
| `POST payroll/staff` | Create staff (`name`, `role` Teacher/Staff, `title`, `baseSalary`) |
| `PATCH / DELETE payroll/staff/{id}` | Update base salary or details / remove staff |
| `POST payroll/staff/{id}/adjustments` | Add an allowance or deduction (`kind` allowance/deduction, `label`, `amount`) |
| `PATCH / DELETE payroll/adjustments/{id}` | Change amount or label / remove |
| `GET payroll/reports` | Saved report months |
| `POST payroll/reports` | Generate or regenerate the JSON report for `month` (`YYYY-MM`, not in the future). 201 first time, 200 after |
| `GET payroll/reports/{month}` | The saved JSON report |
| `GET payouts` | Sales with commission, earnings and status, per-student summary, totals |
| `POST payouts/{id}/pay` | Simulated payout for one sale |
| `POST payouts/process` | Simulated payouts for every pending sale, or one seller with `sellerId` |
| `GET budget` | Gallery months (gross, commission, other income, expenses, profit), totals, entries |
| `POST budget/entries`, `PATCH/DELETE budget/entries/{id}` | Manage Gallery income and expense entries |

Feedback codes used by the screens: 200/201/204 success, 401 sign in again, 403 not allowed, 404 record not found,
422 validation message from the server, 429 too many requests, network failure shows a retry button.

## Data storage (for the report)

| Data | Where | Why |
| --- | --- | --- |
| Payroll, allowances, deductions, saved reports, payouts, budget entries, sales | MySQL | Financial records must be shared, durable and checked on the server. The browser is never trusted for money |
| Login session | Laravel HttpOnly session cookie (database driver) | Not readable by scripts, so an injected script cannot steal it |
| CSRF token | readable `XSRF-TOKEN` cookie | Angular copies it into the `X-XSRF-TOKEN` header on writes |
| Accounting figures on screen | Angular memory (signals), reloaded after each change | Nothing sensitive is left in localStorage; signing out clears it |
| Cookie consent | cookie | Monitoring only starts after consent |

Browser-stored accounting demo data is no longer used by the running app. It remains only for the unit tests.

## Performance monitoring (LogRocket)

Reuses Person 2's consent-aware, privacy-restricted LogRocket setup (no DOM, input, network body, console or user
identification is sent; URLs are sanitised). `AccountingMonitoring` only adds three event names. Each event carries
`duration_ms` (number) and `success` (boolean) and nothing else, so no salary, name or amount ever leaves the browser.

| Event | Measures |
| --- | --- |
| `accounting_dashboard_load_ms` | Opening Accounting until the dashboard, payroll, payouts and budget requests have all returned |
| `accounting_payroll_report_ms` | Generating the monthly salary report (request to saved JSON response) |
| `accounting_payout_process_ms` | Processing a seller payout (one, per student or all) |

### Manual steps (needs your LogRocket account)

1. In LogRocket create or open the project. Copy its public app ID (looks like `org/project`). Never use an API token.
   Add it once, together with Person 2, in `app.config.ts`:
   `{ provide: LOGROCKET_APP_ID, useValue: 'your-org/your-project' }` (import from `core/services/marketplace-monitoring`).
2. Run the app, accept the cookie notice, reload (consent applies on reload), sign in as the accountant.
3. Do each action at least 10 times: open Accounting (reload the page), generate a salary report, process a payout.
   Re-seed or create new sales to have pending payouts.
4. In LogRocket open Metrics/Dashboards, create a dashboard named "Queens Art Accounting" with three charts, one per
   custom event, aggregating `duration_ms` (average, p50, p95), and a split by `success`.
5. Repeat the same 10 actions with Chrome DevTools Network throttling set to Slow 3G. Screenshot both dashboards.

### Case study (fill in with your own measurements)

Do not write numbers you did not measure. Suggested structure:

1. **Question.** Does opening Accounting stay fast on a slow connection? The dashboard needs four requests
   (dashboard, payroll, payouts, budget), which run in parallel.
2. **Method.** Browser and version, normal network vs Slow 3G, at least 10 samples each, data size (staff, sales, entries).
3. **Observations.** Table of p50 and p95 per metric, normal vs Slow 3G, and the success rate.

   | Metric | Normal p50 | Normal p95 | Slow 3G p50 | Slow 3G p95 | Failures |
   | --- | --- | --- | --- | --- | --- |
   | accounting_dashboard_load_ms | | | | | |
   | accounting_payroll_report_ms | | | | | |
   | accounting_payout_process_ms | | | | | |

4. **Bottleneck.** Which metric is slowest and why (for example the dashboard waits for the slowest of its four requests,
   and every payout or edit reloads all four).
5. **Proposed or applied change.** For example: return only the changed figures after a payout instead of reloading all
   four endpoints; cache the month totals on the server; show the page as each request finishes instead of waiting for all.
   If you apply one, measure again and report before and after.
6. **Limits.** Local server, few records, one machine, plan limits of the LogRocket account.

## Testing

- Laravel: `php artisan test` (`tests/Feature/AccountingTest.php`): authorization for guest/student/accountant/admin,
  net salary maths, rejected input and negative net pay, JSON report create/regenerate/read, commission rounding
  (EGP 1.50 gives 0.23), idempotent single and bulk payouts, Gallery profit, and the dashboard combining baseline,
  live payments, live sales, budget and payroll.
- Angular: `ng test --watch=false --browsers=ChromeHeadless` (`accounting-api.service.spec.ts`,
  `accounting-monitoring.spec.ts`; the earlier Accounting specs still run unchanged).
- Bruno: `bruno/Accounting dashboard without login.bru` expects 401.

## Files

New: `backend/app/Services/AccountingLedger.php`, four `Accounting*Controller.php`, `RequireAccounting.php`, five models,
the migration, `AccountingDemoSeeder.php`, `AccountingTest.php`, `accounting-api.token.ts`, `accounting.async.ts`,
`accounting-monitoring.ts` (+ spec), `services/accounting-api.service.ts` (+ spec), the Bruno request, this document.
Changed (Accounting folder): `accounting.routes.ts`, `accounting.models.ts`, `services/accounting.service.ts`
(one optional parameter), payroll, seller-payouts and department-budget pages (they now wait for the server).
Changed (shared): `backend/routes/web.php`, `src/app/app.config.ts`.
