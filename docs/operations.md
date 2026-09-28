# Running the submission period (admin)

## Who can do what

| Area | Permission | Roles (default) |
|---|---|---|
| Entries table, detail, duplicates (view) | `entries.view` | manager, finance, support |
| Reject / disqualify / restore, dismiss duplicate flags | `entries.moderate` | manager |
| Withdraw on the entrant's request | `entries.update` | manager |
| Entries export | `entries.export` | manager |
| Users (view) | `users.view` | manager, finance, support |
| Block / unblock | `users.block` | support (staff only by super-admin) |
| Resend verification | `users.update` | support |
| Impersonate | `users.impersonate` | support (never staff) |
| Roles | `users.assign-roles` | super-admin (staff roles always need a super-admin) |
| Finance reports / exports | `reports.view` / `reports.export` | finance (manager: view) |
| Activity log | `activity.view` | manager |

Super-admins pass every check. After changing `config/roles.php` run
`php artisan db:seed --class=RolesAndPermissionsSeeder`.

## Moderation

`App\Actions\Moderation\ModerateEntry` is the only way an entry changes status from the admin:

| Action | From | To |
|---|---|---|
| Reject | submitted | rejected |
| Disqualify | submitted | disqualified |
| Withdraw (on request) | submitted | withdrawn |
| Restore | rejected, disqualified, withdrawn | submitted |

A reason is required. It is saved on the entry, written to the activity log (`moderation`) and
emailed to the entrant (templates `entry.rejected`, `entry.disqualified`, `entry.withdrawn`,
`entry.restored`). Reason templates are in Settings → Moderation. When a rejected entry was paid
for, staff who can refund see a "consider refund" link to the order. Refunds stay a separate,
deliberate step. Bulk actions apply one action and reason to the selected entries and skip those
in the wrong status.

Rejecting, disqualifying or withdrawing an entry closes its open duplicate flags as "actioned".
Admin → Duplicates lists open flags (identical files first); "Not a duplicate" closes one.

## Users

- **Block**: the account is signed out on its next request (`EnsureNotBlocked`) and cannot log in.
  Sessions live in Redis, so they cannot be revoked immediately.
- **Impersonation** (`App\Services\Impersonation`): support logs in as an entrant to see what they
  see. An amber banner is shown on every page with "Back to admin". Start and stop are logged
  (`impersonation`). Anything logged meanwhile carries `impersonator_id`. Staff accounts and
  blocked accounts cannot be impersonated.

## Finance reports

Admin → Reports, for a date range (UTC):

- **Gross**: orders *paid* in the range, including ones refunded later.
- **Refunds**: refunds that *succeeded* in the range.
- **Net** = gross − refunds.

All figures are per currency and never added across currencies. Breakdowns: by day (by month
for ranges over 120 days), gateway (`free` for zero-total orders), country, category (entry fees
before discounts) and coupon.

## Exports

Report and entry exports are CSV (UTF-8 with BOM, for Excel) or XLSX, built with openspout on
the `exports` queue (Horizon supervisor `supervisor-exports`). They are stored on the private
`local` disk. The requester gets an `export.ready` email. The file can be downloaded only by its
owner (Admin → My exports) and is pruned after 7 days (`model:prune`, daily).
