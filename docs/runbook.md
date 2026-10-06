# Runbook

What to do, step by step, for the situations that come up around a submission deadline.
Server layout and first-time setup: [`deploy/README.md`](../deploy/README.md). Commands run
on the app server from `/var/www/photo-contest/current` as the deploy user unless noted.

**Where to look first**

| What | Where |
|---|---|
| Is everything up? | `https://<host>/health?token=<HEALTH_TOKEN>`, or Admin → **Operations** (same checks, plus backups) |
| Errors | Sentry (server and browser, grouped by release) |
| Queues | `/horizon` (super-admins): wait times, failed jobs. Long waits are emailed to `OPS_ALERT_EMAIL` |
| Payments | Admin → Orders (filter *pending*), `storage/logs/payments-*.log`, the gateway's merchant panel |
| Who changed what | Admin → Activity log (kill switches are logged as `operations`) |

---

## Deploy

1. Merge to `master`; CI must be green (tests, lint, analyse, Horizon smoke, backup/restore rehearsal).
2. On the server: `deploy/deploy.sh master` (or press *Deploy* in Forge/Ploi).
   The script builds a new release folder, migrates, caches, switches the `current` symlink,
   reloads PHP-FPM and restarts Horizon. Traffic never sees a half-built release.
3. Watch Sentry and Admin → Operations for ten minutes.

**Rules for migrations**, because old and new code briefly run against the same database:
add before you remove (new column → deploy → code stops using the old column → deploy → drop it);
no renames in one step; big data changes run as queued jobs, not inside the migration.

**Freeze**: no deploys in the 48 hours before a deadline except fixes for a live problem.

## Roll back

1. `deploy/rollback.sh` (previous release) or `deploy/rollback.sh 20271104-213000`.
2. Migrations are not reverted (see the rules above, the previous code works on the newer schema).
   If a migration itself is the problem, fix forward with a new migration.
3. Check `/health`, then tell the team which release is live (`cat current/RELEASE`).

## Scale up before a deadline

Do this **two days before** the deadline, not on the night.

1. Look at last year's numbers / the load test results (`docs/load-test-results.md`).
2. Web: raise `pm.max_children` in `/etc/php/8.4/fpm/pool.d/contest.conf` (≈ free RAM / 60 MB),
   `sudo systemctl reload php8.4-fpm`. Bigger machine or a second web server if CPU was above 70 %
   in the load test.
3. Queues: in `shared/.env` raise `HORIZON_MEDIA_PROCESSES` (image processing; each may need
   1.5 GB) and `HORIZON_DEFAULT_PROCESSES`; then `php artisan config:cache && php artisan horizon:terminate`.
4. Database / Redis: check free memory and connections (`max_connections` ≥ PHP workers + Horizon processes + 20).
5. Mail: tell the provider about the expected volume; check `MAIL_RATE_LIMIT_PER_MINUTE`.
6. Cloudflare: make sure the site is proxied and "Under Attack" mode is off.
7. Run the smoke load test against production-like staging once more.
8. After the deadline (and the results emails), scale back down.

## Rotate payment gateway keys

1. Create the new key/password in the gateway's merchant panel (keep the old one valid).
2. Put the new values in `shared/.env` (`SSLCOMMERZ_*`, `BKASH_*`, `INTL_GATEWAY_*`).
3. `php artisan config:cache && sudo systemctl reload php8.4-fpm && php artisan horizon:terminate`.
4. Make a small real payment (or a sandbox one on staging) and refund it.
5. Revoke the old key in the merchant panel. Note the rotation in the activity log / ops notes.

Webhook secrets (`INTL_GATEWAY_WEBHOOK_SECRET`, `MAIL_WEBHOOK_SECRET`): set the new secret in the
provider and `.env` at the same time; requests signed with the old secret fail until both match.

## A payment gateway is down

Symptoms: Sentry errors from a gateway driver, many orders stuck in *pending*, entrants writing in.

1. Confirm on the gateway's status page or by a test payment.
2. Admin → **Operations** → *Payment methods*: tick the broken method, **Save**. It disappears from
   checkout at once; payments already started are still verified (callbacks, webhooks and the
   10-minute reconciliation keep running). When every method for a currency is paused, the cart
   tells entrants to try again soon and keeps their entries.
3. Admin → Operations → *Site banner*: e.g. *"bKash payments are temporarily unavailable. Please use
   a card or try again later — your entries are saved."* Level **warning**, optional end time.
4. If the outage overlaps the deadline, consider extending it (below).
5. When the gateway is back: untick the method, switch the banner off, then Admin → Orders →
   *pending* → **Verify** on orders from the outage window (or wait for reconciliation).

## Restore a backup

Backups: daily at 01:30 UTC, database only, encrypted zip in the `R2_BACKUP_BUCKET`, kept 30 days.
Photos live in R2 and are not part of the backup. `backup:monitor` emails `OPS_ALERT_EMAIL` when the
newest backup is older than a day.

**Rehearsal (monthly, and after changing backup settings)** — safe on production, never touches the
live database:

```
php artisan backup:restore-test
```

It downloads the newest backup, imports it into `<database>_restore_test`, compares row counts of
the main tables with the live database, drops the scratch database and records the result
(Admin → Operations → Backups). The database user needs `CREATE`/`DROP` on that scratch database.

**Real restore** (data loss or corruption):

1. Put the site in maintenance: `php artisan down --render="errors::503" --retry=60`.
2. Pause queues: `php artisan horizon:pause`.
3. List backups: `php artisan backup:list`; download the chosen zip from the bucket
   (Cloudflare dashboard or `aws s3 cp --endpoint-url $R2_ENDPOINT s3://$R2_BACKUP_BUCKET/photo-contest/<file>.zip .`).
4. `unzip -P "$BACKUP_ARCHIVE_PASSWORD" <file>.zip` → `db-dumps/mysql-<db>.sql`.
5. Keep the broken database for investigation: `mysqldump <db> > broken-$(date +%F).sql`.
6. `mysql -e 'DROP DATABASE <db>; CREATE DATABASE <db> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'`
   then `mysql <db> < db-dumps/mysql-<db>.sql`.
7. `php artisan migrate --force` (if the backup predates the last deploy), `php artisan optimize`,
   `php artisan settings:clear-cache`, `php artisan cache:clear`.
8. Payments made after the backup exist only at the gateway: Admin → Orders → reconcile with the
   gateway's transaction export for the gap and re-create missing orders by hand.
9. `php artisan horizon:continue`, `php artisan up`. Write down what was lost and tell entrants if needed.

## Extend a deadline safely

1. Decide the new moment **in the edition's timezone** and announce it in one place.
2. Admin → Editions → *the edition* → **Timeline**: move the end of the current submission phase
   (and every later phase that would now overlap) — never edit dates in the database directly.
   The phase engine (`editions:sync-phase`, every minute) picks it up; prices follow the phase.
3. Check the public site: countdown, *Fees & deadlines*, the entry form still open.
4. Deadline reminders are sent once per user and reminder; send an announcement from Admin → Emails if needed.
5. Site banner (Admin → Operations): *"The deadline has been extended to 15 March, 23:59 Dhaka time."*
   Set its end time to the new deadline.
6. Judging rounds and result dates are not moved automatically — adjust them in the Timeline too.
7. If the deadline already passed and the edition moved to *closed*, use **Force phase** on the edition
   to reopen submissions, then clear the force once the new timeline is in place.

## Other kill switches

- **Site banner** for any announcement (Admin → Operations).
- **Maintenance**: `php artisan down --render="errors::503" --secret=<bypass>`; staff can use
  `https://<host>/<bypass>` to get in. `php artisan up` to end.
- **Uploads**: they close with the submission phase; to stop them early, force the edition's phase.
- **Bots / traffic spike**: Cloudflare → Security → "Under Attack" mode or a rate-limiting rule
  on `/register`, `/login`.

## Check before each season

- [ ] Cloudflare IP ranges unchanged (`config/security.php`, `deploy/nginx/cloudflare-real-ip.conf`).
- [ ] `php artisan backup:restore-test` passes.
- [ ] Sentry DSN and alert rules work (trigger a test error from staging).
- [ ] Gateway credentials valid; one real test payment + refund.
- [ ] Load test re-run on staging with this year's expected numbers.
- [ ] `HEALTH_TOKEN`, `OPS_ALERT_EMAIL`, `BACKUP_ARCHIVE_PASSWORD` set; the archive password is stored outside the server.
