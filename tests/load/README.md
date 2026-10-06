# Load tests (k6)

Deadline night in one script: visitors browsing, people signing up, and entrants who log in,
upload a 30 MB photo straight to the bucket (presigned multipart, as the browser does), save
the entry, and pay with the fake gateway. Results go in [`docs/load-test-results.md`](../../docs/load-test-results.md).

**Run against staging, never production** (the fake gateway and the test accounts only exist
outside production; uploads land in the staging bucket).

## Staging preparation

1. `.env` on staging:
   ```
   APP_ENV=staging
   PAYMENTS_FAKE_ENABLED=true        # the test gateway (refused in production)
   TURNSTILE_ENABLED=false           # k6 cannot solve challenges
   LOADTEST_EXEMPT_IPS=<k6 machine IP>   # skips per-IP sign-up/login limits (staging only)
   R2_PRIVATE_BUCKET=<staging bucket>   # with the CORS rules from docs/storage.md
   ```
   then `php artisan config:cache && php artisan horizon:terminate`. Staging uses the production
   Horizon layout (`config/horizon.php`), so queue numbers are comparable.
2. An edition in a submission phase (early bird / regular / late) with an open, single-image,
   colour category whose file limit is at least 30 MB.
3. Test accounts: `php artisan loadtest:prepare --users=300 --password='<long password>'`
   (`loadtest-1@loadtest.invalid` … — verified, terms accepted). Use at least as many accounts as the
   peak number of `submit` VUs.
4. The photo: `php tests/load/make-fixture.php 30 tests/load/fixtures/photo-30mb.jpg`
   (random noise, ~30 MB, 4900 px wide).

## Running

```
k6 run -e BASE_URL=https://staging.example.com -e LOADTEST_PASSWORD='<password>' -e USERS=300 tests/load/deadline-night.js
```

- `-e PROFILE=smoke` — 1–2 users for a minute: proves the script and the setup before the real run.
- `-e PROFILE=local` — 3 minutes at a pace a developer machine can serve (3 page views/s, 3 entrants).
- `-e FILE=./fixtures/other.jpg` — another photo.
- `--out json=tests/load/results/run.json` keeps the raw data (ignored by git).

Watch during the run: `/horizon` (media queue wait), Admin → Operations, server CPU/RAM, MySQL
connections, Sentry.

Afterwards: `php artisan loadtest:prepare --remove` deletes the test accounts and their entries,
orders and uploads (the uploaded files are cleaned by `uploads:cleanup` / the bucket lifecycle rule).

## Scenarios and targets

The `deadline` profile (≈ 27 minutes) ramps to:

| Scenario | Load | What it does |
|---|---|---|
| `browse` | 60 requests/s | home, categories, fees, prizes, jury, FAQ |
| `register` | 2 sign-ups/s | sign-up form and account creation (sends the verification email) |
| `submit` | 150 concurrent entrants | log in → start upload → sign 3 parts → `PUT` 3 × 10 MB to R2 → complete → wait for processing → save entry and add to cart → checkout → approve at the fake gateway |

Targets (k6 thresholds — the run fails when one is missed):

| Metric | Target | Why |
|---|---|---|
| `http_req_failed` | < 1 % | |
| page responses (`kind:page`) p95 | < 800 ms | |
| API responses (`kind:api`) p95 | < 500 ms | upload signing, status polling |
| `upload_time` p95 | < 60 s | 30 MB from the k6 machine; depends on its bandwidth |
| `processing_time` p95 | < 120 s | media queue: from "complete" to "ready" (derivatives, hashes, duplicate search) |
| `checkout_time` p95 | < 5 s | cart → gateway → paid order |
| `checks` | > 99 % | every step succeeded |

The stages assume roughly 2,000 submissions and 1,000 payments in the busiest hour. That is an
assumption, not a measurement: replace it with real numbers (last edition's analytics, the
marketing forecast) and adjust the stages before the season's run.
