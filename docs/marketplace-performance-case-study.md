# Queens Art Marketplace Performance Monitoring

This document describes the three implemented Marketplace metrics, the verified
hosted LogRocket dashboard configuration, and the evidence collected so far. It
also records a repeatable plan for the controlled case study.

## Metrics and event payloads

| Metric/event | Start point | End point | Payload |
| --- | --- | --- | --- |
| `marketplace_catalogue_ms` | Before `GET /api/artworks` | Catalogue response is applied to the Angular signal | `duration_ms`, `success` |
| `marketplace_add_cart_ms` | Add-to-cart click/request | Confirmed cart response is applied | `duration_ms`, `success` |
| `marketplace_checkout_ms` | Checkout request | Confirmed receipt or handled failure | `duration_ms`, `success` |

The events deliberately exclude request bodies, response bodies, prices,
artwork IDs, URLs with identifiers, names, emails, passwords, card data and
session tokens. If a LogRocket public App ID is configured, authenticated
sessions are identified only by an opaque account ID and role.

## Objective

Measure the browser-observed latency of the backend catalogue, cart addition,
and simulated checkout flows without collecting user or payment data. The
measurements are intended to identify a slow step for a later controlled
comparison, not to represent production load performance.

## Methodology

The benchmark used an isolated Chrome profile, the seeded demo student users,
Angular on `127.0.0.1:4201`, and Laravel on `127.0.0.1:8000` backed by the
separate `queens_art_marketplace_test` MySQL database. It accepted consent only
through the explicit `MARKETPLACE_SMOKE_CONSENT=accepted` opt-in. Ten
sequential normal-network runs and ten Slow 3G runs each created one temporary
listing, completed one simulated checkout, and removed its fixture and sale in
cleanup. Slow 3G used 400 ms latency and 50 KB/s upload/download limits. The
timings below are browser Resource Timing values from those successful runs.

## Configuration

The approved public project ID `asmqep/artspace` is configured in both
`src/environments/environment.ts` and `src/environments/environment.prod.ts`.
An empty ID remains a safe opt-out for other deployments: the application then
does not download or initialize the SDK. The ID is public configuration, not a
personal API token. Cookie consent must be `accepted` before initialization or
event transmission.

## Live verification (10 December 2026)

One local Chrome session was used with Angular at `127.0.0.1:4201` and Laravel
at `127.0.0.1:8000`. After accepting cookie consent, LogRocket reported
**Receiving data**, and the session replay visibly contained these custom
events:

| Event | Observed result | Evidence and limitation |
| --- | --- | --- |
| `marketplace_catalogue_ms` | Confirmed delivered (1 event) | Gallery loaded the backend catalogue; the replay listed the event name. The numeric payload was not extracted. |
| `marketplace_add_cart_ms` | Confirmed delivered (1 event) | Ocean Waves was added and the replay listed the event name. The numeric payload was not extracted. |
| `marketplace_checkout_ms` | Confirmed delivered (1 event) | The isolated authenticated smoke run completed simulated checkout and the replay listed the event name. Numeric payload drill-down was unavailable. |

| Flow | Samples | Average | Median | p95 | Result |
| --- | ---: | ---: | ---: | --- | --- |
| Catalogue | 10 | 377.0 ms | 285.2 ms | 534.5 ms | All ten successful |
| Add to cart | 10 | 273.6 ms | 271.2 ms | 283.5 ms | All ten successful |
| Checkout | 10 | 1654.5 ms | 1736.6 ms | 1821.8 ms | All ten simulated purchases successful |

The hosted dashboard `Queens Art Marketplace` was verified and contains three
charts: `Marketplace Catalogue Performance` for `marketplace_catalogue_ms`,
`Marketplace Add-to-Cart Performance` for `marketplace_add_cart_ms`, and
`Marketplace Checkout Performance` for `marketplace_checkout_ms`. Each chart
uses numeric `duration_ms` and the 50th percentile (p50). The local benchmark
uses linear interpolation for percentiles. The new multi-sample harness performs
only three login POSTs per run (seller, buyer, seller verification), avoiding the
old one-flow-per-process rate-limit problem without bypassing authentication.

## Independent local verification (12 December 2026)

One additional consent-accepted run was executed from the current checkout using
the existing guarded Chrome smoke harness. Angular was served at
`127.0.0.1:4200`, Laravel at `127.0.0.1:8000`, and the configured local MySQL
application database was `queens_art_local`. The run covered catalogue browsing,
search, details, loaded artwork images, add-to-cart animation, cart reload,
unique-quantity enforcement, mobile and desktop layout checks, simulated
checkout, sold-item exclusion, student sales/commission output, and CSRF
rejection. It completed with zero uncaught browser exceptions.

| Flow | Samples | Browser Resource Timing | Result |
| --- | ---: | ---: | --- |
| Catalogue | 1 | 549.3 ms | Passed |
| Add to cart | 1 | 273.2 ms | Passed |
| Checkout | 1 | 366.6 ms | Passed |

The harness removed one temporary artwork and its sale. A subsequent read-only
query found zero rows with the smoke-test title pattern in both `artworks` and
`artwork_sales`. The run exercised the consent-gated monitoring code path, but
hosted LogRocket event delivery and dashboard rendering were not independently
re-opened during this verification; the dashboard statements above remain based
on the prior dated account evidence. This single sample is not a replacement for
the documented ten-sample normal/Slow 3G benchmark.

## Hosted dashboard configuration (verified)

The team's LogRocket project contains the dashboard `Queens Art Marketplace`:

| Chart | Custom event | Measure | Percentile |
| --- | --- | --- | --- |
| Marketplace Catalogue Performance | `marketplace_catalogue_ms` | `duration_ms` | 50th percentile (p50) |
| Marketplace Add-to-Cart Performance | `marketplace_add_cart_ms` | `duration_ms` | 50th percentile (p50) |
| Marketplace Checkout Performance | `marketplace_checkout_ms` | `duration_ms` | 50th percentile (p50) |

The local Resource Timing measurements below are separate from the hosted chart
values. For future runs, record the browser, version, network profile and sample
count, and split or filter by `success` when the account interface supports it.

## Controlled case-study procedure

Run at least 10 clean samples on normal network conditions and at least 10 on
the browser's Slow 3G profile. Keep the catalogue, account and fixture data
constant. Capture:

- p50/p95 for each event in both conditions;
- the count and percentage of failed events;
- a sanitized event-payload screenshot;
- browser/version, network profile and sample size;
- the observed bottleneck and the correction or proposed correction;
- limitations, including that this is a development prototype and not a
  production load test.

Do not include screenshots containing passwords, payment information, email
addresses, session cookies or private artwork identifiers.

## Evidence table

| Condition | Samples | Catalogue average / median / p95 | Add average / median / p95 | Checkout average / median / p95 | Failure rate | Notes |
| --- | ---: | --- | --- | --- | --- | --- |
| Normal local MySQL | 10 | avg 377.0 / median 285.2; p95 534.5 | avg 273.6 / median 271.2; p95 283.5 | avg 1654.5 / median 1736.6; p95 1821.8 | 0/10 failures (10/10 successful flows) | Clean authenticated flows; all temporary records removed. |
| Slow 3G (400 ms / 50 KB/s) | 10 | avg 557.7 / median 546.2; p95 613.3 | avg 486.4 / median 481.5; p95 510.8 | avg 1489.3 / median 1576.5; p95 1730.1 | 0/10 failures (10/10 successful flows) | Clean authenticated flows; all temporary records removed. |

## Analysis

Slow 3G increased catalogue average latency from 377.0 ms to 557.7 ms and
add-to-cart average latency from 273.6 ms to 486.4 ms. Checkout was dominated
by server-side session and transaction work in both conditions; its Slow 3G
average (1489.3 ms) was lower than the normal average (1654.5 ms), so this
sample does not support claiming a network-only slowdown. The p95 values show
the same variability and should be treated as development observations, not
capacity or production-load measurements.

## Conclusion and limitations

The three events are emitted and the authenticated Marketplace flow is
measurable under both network profiles. The controlled ten-sample benchmark is
complete locally, with zero failed flows and cleanup of all 20 temporary
listings and sales. The hosted dashboard `Queens Art Marketplace` is configured
and verified with the three p50 `duration_ms` charts. Raw event-payload
inspection remains a separate optional check, and the results should be repeated
with a production-like load test before making capacity claims.
