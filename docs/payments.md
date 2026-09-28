# Payments

## Flow

1. **Checkout** (`App\Actions\Orders\Checkout`): re-validates every cart entry, prices the cart
   again, and creates a `pending` order with the price locked in `price_snapshot`. Entries become
   `pending_payment` and the coupon is reserved until `expires_at` (`ORDER_TTL_MINUTES`, default 60).
   A zero total (fee waiver, 100% coupon) is completed at once.
2. **Gateway**: the entrant is sent to the chosen gateway (`GatewayManager::availableFor($currency)`).
3. **Return and IPN**: `payments/{gateway}/return/{success|fail|cancel}` and
   `payments/{gateway}/webhook`. Both are CSRF-exempt and need no login. The webhook is queued
   on `payments`. The browser's word is never trusted: the driver confirms server-side.
4. **Completion** (`App\Actions\Orders\CompleteOrder`) is the only way an order becomes paid:
   row-locked, idempotent, and it submits entries, closes the cart, records the coupon redemption
   and fires `OrderPaid` once.
5. **Reconciliation** (`payments:reconcile`, every 10 minutes): asks the gateway about payments open
   for 15+ minutes, then expires unpaid orders and gives entries and coupon holds back.

Every gateway call is logged to `storage/logs/payments-*.log`, secrets redacted (`PaymentLog`).

## SSLCommerz (BDT)

1. Get sandbox credentials at <https://developer.sslcommerz.com/registration/>.
2. `.env`:
   ```
   SSLCOMMERZ_ENABLED=true
   SSLCOMMERZ_SANDBOX=true
   SSLCOMMERZ_STORE_ID=...
   SSLCOMMERZ_STORE_PASSWORD=...
   ```
3. The IPN URL is sent with every session (`/payments/sslcommerz/webhook`); SSLCommerz must be able
   to reach it, so for local sandbox tests expose the site with a tunnel (e.g. ngrok) and set `APP_URL`.
4. A payment counts only after the validation API returns `VALID`/`VALIDATED` with the same
   `tran_id`, amount and currency.

## Trying it locally without credentials

Set `PAYMENTS_FAKE_ENABLED=true` (local only). The cart then offers "Test payment (no real money)":
a page with Approve / Decline / Cancel that runs the same return, verification and completion path.

## bKash (BDT)

Tokenized checkout v1.2.0-beta. `.env`: `BKASH_ENABLED=true`, `BKASH_SANDBOX=true`, `BKASH_APP_KEY`,
`BKASH_APP_SECRET`, `BKASH_USERNAME`, `BKASH_PASSWORD`.

- The id_token is cached (expires_in − 2 min) and renewed with the refresh token; a refused refresh
  falls back to a new grant.
- Callback `/payments/bkash/return/success?paymentID=…&status=success|failure|cancel`: on success the
  payment is **executed** server-side and amount/currency are checked. A repeated callback finds the
  payment completed via the status query; completion is idempotent. bKash sends no webhooks, so
  reconciliation covers lost callbacks.

## International cards (USD)

`InternationalCardGateway` is a **documented skeleton** until a provider is chosen (TODOs in the
class). Webhook signatures are real: header `X-Signature: t=<unix>,v1=<hex>`, HMAC-SHA256 of
`"<t>.<raw body>"` with `INTL_GATEWAY_WEBHOOK_SECRET`, 5-minute replay window; invalid → 400 before
anything is queued. Keep `INTL_GATEWAY_ENABLED=false` until the driver is implemented.

## Refunds

Admin → Orders → order → Refund (permission `refunds.issue`, finance). Full or partial, through the
original gateway's refund API. Partial → `partially_refunded`; everything back → `refunded` and the
entries are withdrawn. The refund window (Settings → Billing) only shows a warning.

## Invoices and credit notes

On `OrderPaid` an invoice is issued (`INV-<year>-000001`), its PDF rendered on the queue, and the
"payment received" email sent with the PDF attached. Every successful refund gets a credit note
(`CN-<year>-000001`) and a "refund processed" email. Numbers come from `App\Services\Sequences`: one
atomic `INSERT … ON DUPLICATE KEY UPDATE LAST_INSERT_ID(…)` inside the document's transaction, so
they never skip or repeat, even with parallel workers (tests/Integration). Organizer details:
Settings → Billing. PDFs live on the private `local` disk; entrants download their own from the
Payments page.
