# Request a Quote integration API

## PHP

Use the addon’s public function and named hooks. The `WCPT\Quote` classes, AJAX protocol, storage format, and DOM attributes are implementation details.

```php
add_action( 'wcpt_raq_quote_requested', function ( int $order_id ) {
    $quote = wcpt_raq_get_quote( $order_id );
    if ( ! is_wp_error( $quote ) ) {
        // Enqueue your integration using $quote['id'] as the deduplication key.
    }
} );
```

`wcpt_raq_get_quote(int $id): array|WP_Error` returns the redacted representation below or `wcpt_raq_not_found` (404), including for ordinary orders and **graduated** (paid) former quotes. This is a trusted PHP API; callers must apply their own permissions if they expose the data to visitors. Check `function_exists()` if your code can run without the addon.

### Hooks

- `wcpt_raq_quote_requested(int $order_id)` — after the order and lines are saved and initial notification attempts complete. Retries return the same reference without firing again.
- `wcpt_raq_quote_sent(int $order_id)` — after WooCommerce accepts the offer email for delivery (including resends). Does not confirm inbox delivery.
- `wcpt_raq_quote_status_changed(int $order_id, string $from, string $to)` — after a saved status transition (no `wc-` prefix). A deadline can make `effective_status` expired before a transition is recorded.
- `wcpt_raq_quote_graduated(int $order_id)` — after payment moves a quote to Orders: `_wcpt_raq_is_quote` is cleared, `_wcpt_raq_was_quote=yes` remains for audit/Origin.
- `wcpt_raq_quotes_expired` — after a cron expiry batch changes at least one quote.
- `wcpt_raq_product_eligible(bool $eligible, WC_Product $product): bool` — exclude products; cannot admit unpublished, password-protected, or unsupported types. Results are reused for the current request.
- `wcpt_raq_form_fields(array $fields): array` — change labels, require optional fields, add up to ten `extra_*` fields (`text`/`textarea`/`email`/`tel`). Name and email stay required.

Listeners should queue slow work, tolerate documented repeats, and avoid throwing or sending responses from a hook.

### Lifecycle

Unpaid quotes live under **WooCommerce → Quotes**. When status becomes `processing` or `completed` (typically after payment), the quote **graduates** to a normal order (marker cleared). Quote statuses are excluded from WooCommerce Analytics; paid graduated orders count like any other order.

Expiry is persisted by a **batched daily cron** (max 50 per run, follow-up events if more remain). Status tab counts use a **60s cache** with stampede locking.

### My Account

Customers get a **Quotes** endpoint (`/my-account/quotes/`). Open quotes are hidden from the standard Orders list via a marker meta exclude.

### Print

Signed print URLs (`Quote_Orders::print_url`) render an on-demand HTML offer suitable for Print / Save as PDF. No files are stored.

## Outbound webhooks

Optional URL + secret in Request a Quote settings. Events are **queued** (`wp_schedule_single_event`) and never block submit/admin:

| Event | When |
|-------|------|
| `quote.requested` | New request committed |
| `quote.sent` | Offer emailed successfully |
| `quote.status_changed` | Status transition (`extra.from` / `extra.to`) |
| `quote.graduated` | Paid quote moved to Orders |

POST body is JSON. If a secret is set, `X-WCPT-RAQ-Signature` is HMAC-SHA256 of the raw body. Timeout 5s, up to 2 retries; failures add an order note (no secret) and a log entry.

## REST v1 (read-only)

Use an integration account with the `read_wcpt_quotes` capability and a WordPress Application Password over HTTPS. Activation grants this capability to administrators and shop managers on the current site; grant it separately for a dedicated integration account. Browser clients making authenticated REST requests use standard WordPress REST cookie authentication and `X-WP-Nonce`.

```sh
curl --user "$WP_LOGIN:$WP_APP_PASSWORD" \
  'https://store.example/wp-json/wcpt-quote/v1/quotes?status=quote-requested&per_page=20&page=1'
```

- `GET /wp-json/wcpt-quote/v1/quotes`: newest first; optional `status` without `wc-`. `per_page` default 20, max 50. Totals in `X-WP-Total` / `X-WP-TotalPages`.
- `GET /wp-json/wcpt-quote/v1/quotes/{id}`: one open quote, or 404 for missing / ordinary / graduated orders.

```json
{
  "id": 345,
  "number": "345",
  "status": "quote-sent",
  "effective_status": "quote-sent",
  "created_at": "2026-03-19T13:15:00+00:00",
  "expires_at": "2026-03-31T23:59:59+00:00",
  "currency": "USD",
  "total": "150.00",
  "items": [{ "product_id": 42, "variation_id": 0, "quantity": 3 }]
}
```

Dates are UTC or `null`. `effective_status` reflects elapsed deadlines. v1 excludes customer details, notes, order keys, payment URLs and extension fields. Responses are private and non-cacheable. Remote writes are not part of v1 (use outbound webhooks).

## Browser event

Listen on `document` for `wcpt:quote-list-updated`. `event.detail.count` is the number of distinct confirmed list lines. It fires after initial hydration and when the confirmed line count changes; it contains no item or session data.

```js
document.addEventListener('wcpt:quote-list-updated', ({ detail }) => {
  const counter = document.querySelector('#my-quote-counter');
  if (counter) counter.textContent = String(detail.count);
});
```

## Verification

On an activated Local copy, run `wp eval-file wp-content/plugins/wcpt-addon-request-a-quote/tests/smoke.php`. Repeat with `WCPT_RAQ_HPOS=1` for the HPOS store. The suite creates and removes fixtures and covers variation validation, bulk add and rollback, list edits, login merge, quote retries, price/stock transitions, expiry, graduation, analytics exclusion, count cache, honeypot, My Account exclude, REST permissions and WCPT rendering.

Email is intercepted by default. To exercise Local's SMTP transport, run with `WCPT_RAQ_MAILPIT=1` and a Mailpit instance listening on `127.0.0.1:10149`.

On a staging copy, also exercise your theme's product and Cart blocks, WCPT editor layouts and AJAX filters with your actual caching stack, and a sandbox payment through the gateway you will offer customers.
