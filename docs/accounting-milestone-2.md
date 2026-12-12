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

## Accounting performance case study (Milestone 2)

**Tool:** LogRocket (project `asmqep/artspace`), custom events from `AccountingMonitoring`.
**Dashboard:** `Queens Art Accounting`.
**Events measured:** `accounting_dashboard_load_ms`, `accounting_payroll_report_ms`, `accounting_payout_process_ms`. Each event carries `duration_ms` and `success` only. No personal or financial data is sent.
**Browsers:** Microsoft Edge and Google Chrome, local development build (Angular on `localhost:4200`, Laravel on `php artisan serve`, MySQL on XAMPP).
**Throttling:** DevTools "3G" preset (called "Slow 3G" in older browsers).

### What was measured

| Event | What it times |
|---|---|
| `accounting_dashboard_load_ms` | Loading the Accounting data: four API requests (dashboard, payroll, payouts, budget) sent together, finishing when the last one returns. |
| `accounting_payroll_report_ms` | One request that generates and saves the monthly JSON payroll report. |
| `accounting_payout_process_ms` | One request that marks a seller payout as paid. |

### Results recorded in LogRocket (50th percentile, milliseconds)

LogRocket's chart groups data by hour, so each value below is the p50 of everything recorded in that hour.

**Dashboard load, p50 by browser**

| Hour (12 Dec 2026) | Edge | Chrome |
|---|---|---|
| 11:00–12:00 | 416 | no data |
| 12:00–13:00 (3G in both browsers) | 346 | 386 |
| 13:00–14:00 | 360 | 458 |
| 16:00–17:00 | no data | 523 |

**Payroll report, p50 (all browsers together)**

| Hour (12 Dec 2026) | p50 |
|---|---|
| 11:00–12:00 | 187 ms |
| 12:00–13:00 (3G) | 126 ms |
| 13:00–14:00 | 356 ms |

### What the results show

- Under every condition recorded, the median time for the dashboard load stayed between **346 and 523 ms**, and the median payroll report time between **126 and 356 ms**. Both are well under one second.
- The two 3G hours (346 ms and 386 ms for the dashboard) were **not clearly slower** than the other hours (360 to 523 ms). In this data, 3G throttling did not produce a visible slowdown in the median.
- The dashboard load is slower than the payroll report in every comparable hour. This matches how the code works: the dashboard waits for four requests, so it takes as long as the slowest one, while the payroll report is a single request.

### Possible reasons (not verified)

- The timer covers only the API requests on a local server. It does not include downloading the Angular application itself, which is where most of the delay on a slow connection occurs.
- The responses are small, so a slow connection adds little to them.

These explanations were not tested.

### Improvement ideas

1. Return the dashboard, payroll, payouts and budget data from a single endpoint, so the page waits for one request instead of four.
2. Cache the dashboard data for a short period, because it changes only when payroll, payouts or the budget change.
3. Repeat the measurement on a deployed build instead of localhost, where network time would matter more.

### Limitations (honest notes)

- **Hourly grouping.** LogRocket's chart in this plan only groups by hour. The batches of normal and 3G samples could not be separated cleanly, because some of them fell in the same hour, and one Edge batch was run on 3G by mistake. The only hour known to be 3G is 12:00–13:00.
- **No 95th percentile.** p95 values were not exported, so only p50 is reported.
- **Payout process not reported.** No `accounting_payout_process_ms` measurements are included here. Payouts need new pending sales for every sample, and these were not completed in time.
- **Sample counts.** The aim was 10 samples per event for each condition. Exact per-batch counts were not recorded, so no count is claimed.
- **Single machine.** All data comes from one laptop and two browsers, so the values show a rough size, not a benchmark.

### How to repeat the measurement

1. Start MySQL, `php artisan serve` and `npm start`. Accept the cookie banner, reload, and log in as an accountant.
2. Reload `/accounting` 10 times, click **Generate report** on Payroll 10 times, and pay 10 pending payouts on Seller payouts, with throttling set to **No throttling**.
3. Repeat with DevTools throttling set to **3G**, in a different hour or a different browser.
4. In LogRocket, chart each event on `duration_ms` with the 50th and 95th percentiles.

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
