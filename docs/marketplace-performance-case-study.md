# Queens Art Marketplace Performance Monitoring

This document describes the three implemented Marketplace metrics. It is a
repeatable plan and evidence template; it does not claim that a hosted
LogRocket dashboard exists.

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

## Configuration

Set the public project ID in `src/environments/environment.ts` for local
development or `src/environments/environment.prod.ts` for a production build.
Leave it empty when no approved LogRocket project exists; the application then
does not download or initialize the SDK. The ID is public configuration, not a
personal API token. Cookie consent must be `accepted` before initialization or
event transmission.

## Dashboard instructions

After configuring an approved App ID and accepting consent:

1. Create a dashboard named `Queens Art Marketplace`.
2. Add one custom-event chart for each event above.
3. Use numeric `duration_ms` as the measure and inspect p50 and p95.
4. Split or filter by `success` to compare successful and failed requests.
5. Record the browser, version, network profile and sample count for every run.

The dashboard must be verified in the team's own LogRocket account before it
is mentioned as a completed deliverable.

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

| Condition | Samples | Catalogue p50/p95 | Add p50/p95 | Checkout p50/p95 | Failure rate | Notes |
| --- | ---: | --- | --- | --- | --- | --- |
| Normal network |  |  |  |  |  |  |
| Slow 3G |  |  |  |  |  |  |

The table remains blank until the controlled runs and hosted dashboard have
actually been completed.
