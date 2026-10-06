# Load test results

How to run: [`tests/load/README.md`](../tests/load/README.md). Add a section per run, newest first.

> **Status (2026-10-06):** the scripts have only been run on a developer machine. The capacity
> run on staging (`PROFILE=deadline`) is still to do — it needs a staging server with the
> production layout (PHP-FPM, Horizon, a real R2 bucket). Fill in the table at the end then.

---

## 2026-10-06 — developer machine, `PROFILE=local` (after the rate-limit fix)

**Setup.** Windows 11 laptop. PHP 8.4.24 built-in server (**one request at a time**) with OPcache,
config not cached, `APP_DEBUG=false`, settings cache on. MySQL 8.0.30, Redis 5 (predis), one
`queue:work` process for all queues, SeaweedFS 4.48 as the S3 bucket. k6 2.3.0 on the same machine.
Demo data from `DemoSeeder` (517 users, 140 entries). 3 minutes: 3 page views/s, 6 sign-ups/min,
3 entrants looping log in → 30 MB upload → entry → checkout.

| Metric | Result | Target |
|---|---|---|
| Requests | 1,171 (6.0/s) | |
| Failed requests | **0 %** | < 1 % |
| Checks passed | **100 %** (879/879) | > 99 % |
| Paid orders | 23 | |
| Page p95 | 1.93 s | < 800 ms ✗ |
| API p95 | 1.82 s | < 500 ms ✗ |
| Upload (30 MB, 3 parts, browser → bucket) p95 | 8.7 s | < 60 s |
| Processing (complete → ready, media queue) avg / p95 | 8.2 s / 12.0 s | < 120 s |
| Checkout (cart → paid) p95 | 7.8 s | < 5 s ✗ |

The latency targets are missed because the single-process server was saturated: at ~180 ms per
request it can serve ~5.5 requests/s, and the test offered 6/s, so requests queued. Unloaded
latency is the number to look at on this machine (below).

## 2026-10-06 — developer machine, `PROFILE=local` (before the fix)

Same machine, with `php artisan optimize` (cached config, routes, views) as on production.

| Metric | Result |
|---|---|
| Requests | 1,557 (8.2/s), page p95 572 ms, API p95 563 ms |
| Upload p95 / processing avg / checkout p95 | 3.0 s / 10.1 s / 2.2 s |
| Paid orders | 26 |
| **Failed** | **12 checkouts answered 429 Too Many Requests** |

**Bug found:** Laravel keys a plain `throttle:N,M` limit by user or IP only, so all such routes
shared one counter. An entrant who saved entries and added them to the cart had used up the
checkout's 10-per-minute allowance; the sponsor impression beacon sent on every page view
counted against the gateway return URL. Fixed with `App\Http\Middleware\ThrottleRequests`
(each plain limit counts per route; test: `tests/Feature/Hardening/RateLimitTest.php`).
Also found and fixed while preparing the test: duplicate detection created flags quadratic in
the number of copies of a picture (now the closest 25 matches only).

## What the local runs tell us

- **The whole deadline flow works under concurrency**: sign-up, login, direct-to-bucket multipart
  upload of 30 MB, processing, entry, cart, checkout and payment confirmation, with no errors.
- **Production settings matter a lot** — one `/categories` request, unloaded, on this machine:

  | Setup | Time |
  |---|---|
  | no OPcache, nothing cached | ~850 ms |
  | OPcache | ~180 ms |
  | OPcache + `php artisan optimize` | ~100 ms |

  `deploy/deploy.sh` and `deploy/php/opcache.ini` set up the last row.
- **Image processing is the slowest step**: ~8–10 s per 30 MB photo per media worker, i.e. 6–7 photos
  a minute per worker. For 2,000 uploads in the busiest hour (~33 a minute) that is at least
  5–6 media workers; `HORIZON_MEDIA_PROCESSES=8` before the deadline leaves headroom
  (8 × 1.5 GB memory → a 16 GB worker server).
- Page latency on this laptop says nothing about production capacity: one process, and k6 ran
  on the same machine.

## Staging capacity run — to do

`PROFILE=deadline` (≈ 27 min, up to 60 page views/s, 2 sign-ups/s, 150 concurrent entrants) against
staging with the production layout. Record here: server sizes, PHP-FPM workers, Horizon processes,
every threshold row above, CPU/RAM/MySQL connections at peak, media queue wait from Horizon, and
the settings changed afterwards.

| Metric | Result | Target |
|---|---|---|
| Page p95 | | < 800 ms |
| API p95 | | < 500 ms |
| Failed requests | | < 1 % |
| Upload p95 | | < 60 s |
| Processing p95 | | < 120 s |
| Checkout p95 | | < 5 s |
| Peak CPU web / worker / DB | | < 70 % |
