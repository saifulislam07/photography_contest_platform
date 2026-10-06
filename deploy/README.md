# Deployment

Production: Ubuntu 24.04 VPS(es), Cloudflare in front, R2 for files, MySQL 8, Redis.
These files work as they are for a manual server, and their contents can be pasted into
Forge or Ploi (deploy script, daemon, scheduler, Nginx template). Day-to-day operations
are in [`docs/runbook.md`](../docs/runbook.md).

| File | Goes to |
|---|---|
| `deploy.sh` | run by the deploy user (or pasted into Forge/Ploi as the deploy script) |
| `rollback.sh` | run by the deploy user |
| `nginx/photo-contest.conf` | `/etc/nginx/sites-available/photo-contest` |
| `nginx/cloudflare-real-ip.conf` | `/etc/nginx/conf.d/` |
| `php/fpm-pool.conf` | `/etc/php/8.4/fpm/pool.d/contest.conf` |
| `php/opcache.ini` | `/etc/php/8.4/fpm/conf.d/99-contest-opcache.ini` |
| `supervisor/horizon.conf` | `/etc/supervisor/conf.d/horizon.conf` |
| `cron/scheduler` | `/etc/cron.d/photo-contest` |

## Server layout

```
/var/www/photo-contest/
  releases/<UTC time>/     one folder per deploy (last 5 kept)
  shared/.env              production settings (never in git)
  shared/storage/          logs, private files, framework cache
  current -> releases/…    Nginx serves current/public
```

## First-time setup (once per server)

1. Packages: `nginx php8.4-fpm php8.4-{cli,mysql,redis,gd,imagick,intl,mbstring,xml,zip,bcmath,curl} mysql-client redis-tools supervisor git unzip`, Composer, Node 24 (build only).
   `mysql-client` provides `mysqldump`/`mysql` for backups and the restore test.
2. A deploy user with an SSH deploy key for the repository and `sudo systemctl reload php8.4-fpm` allowed without a password.
3. `mkdir -p /var/www/photo-contest/shared/storage` and create `shared/.env` from `.env.example`
   (production values: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`,
   `SETTINGS_CACHE_ENABLED=true`, `REDIS_CLIENT=phpredis`, R2 / mail / gateway / Sentry keys,
   `HEALTH_TOKEN`, `OPS_ALERT_EMAIL`, `BACKUP_ARCHIVE_PASSWORD`).
4. Copy the files from the table above, then `sudo nginx -t`, reload Nginx, PHP-FPM and Supervisor.
5. Cloudflare: proxied DNS record, SSL mode **Full (strict)**, an Origin certificate in
   `/etc/ssl/cloudflare/`, "Always use HTTPS" on. Leave caching of HTML off (pages are per user).
6. First deploy: `deploy/deploy.sh master`, then `php artisan app:create-super-admin` from `current/`.
7. Uptime monitor on `https://<host>/health` (alert when the body is not `{"status":"ok"}`),
   and a second one with `?token=<HEALTH_TOKEN>` for the details.

## Scaling

- **Web**: more PHP-FPM workers (`pm.max_children`) or more web servers behind a load
  balancer; sessions, cache and queues are in Redis, files in R2, so web servers hold no state.
- **Queues**: `HORIZON_*_PROCESSES` in `.env` + `php artisan horizon:terminate`. Run Horizon on
  a separate worker server when image processing competes with web requests for CPU.
- **Scheduler**: the cron line may run on every server (tasks use `onOneServer()`).
