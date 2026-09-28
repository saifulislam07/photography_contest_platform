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
