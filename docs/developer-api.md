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

`wcpt_raq_get_quote(int $id): array|WP_Error` returns the redacted representation below or `wcpt_raq_not_found` (404), including for ordinary orders. This is a trusted PHP API; callers must apply their own permissions if they expose the data to visitors. Check `function_exists()` if your code can run without the addon.

- `wcpt_raq_quote_requested(int $order_id)` fires after the order and its lines are saved and the initial notification attempts have completed. Normal retries return the same reference without firing the action again.
- `wcpt_raq_quote_sent(int $order_id)` fires after WooCommerce accepts the offer email for delivery, including successful manual resends. It does not confirm the recipient received the message.
- `wcpt_raq_quote_status_changed(int $order_id, string $from, string $to)` fires after a saved WooCommerce status transition. Status names do not include the `wc-` prefix. A deadline can make `effective_status` expired before a status transition is recorded.
- `wcpt_raq_product_eligible(bool $eligible, WC_Product $product): bool` can exclude otherwise eligible products. It cannot admit unpublished, password-protected, or unsupported product types. Results are reused for the current request.
- `wcpt_raq_form_fields(array $fields): array` can change core labels, require optional fields, and add up to ten `extra_` fields, keyed by lowercase letters, digits and underscores. Extras support `label`, `type` (`text`, `textarea`, `email`, or `tel`), and `required`. They appear in Quote details in WooCommerce, not in REST. Name and email are always required. The same field definition is used on the page, in the drawer, and on submission.

Listeners should queue slow work, tolerate repeats where documented, and avoid throwing or sending responses from a hook. Hooks and routes are versioned compatibility surfaces; breaking REST changes use a new namespace, and deprecated PHP surfaces are documented before removal.

## REST v1 (read-only)

Use an integration account with the `read_wcpt_quotes` capability and a WordPress Application Password over HTTPS. Activation grants this capability to administrators and shop managers on the current site; grant it separately for a dedicated integration account. Browser clients making authenticated REST requests use standard WordPress REST cookie authentication and `X-WP-Nonce`.

```sh
curl --user "$WP_LOGIN:$WP_APP_PASSWORD" \
  'https://store.example/wp-json/wcpt-quote/v1/quotes?status=quote-requested&per_page=20&page=1'
```

- `GET /wp-json/wcpt-quote/v1/quotes`: newest first; optional `status` uses the saved WooCommerce status without its `wc-` prefix. `per_page` defaults to 20 and is capped at 50. `page` starts at 1. Counts are available in `X-WP-Total` and `X-WP-TotalPages`.
- `GET /wp-json/wcpt-quote/v1/quotes/{id}`: one quote, or 404 for a missing or ordinary order. Authentication failures use standard 401/403 responses.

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

Dates are UTC or `null`. `effective_status` reflects elapsed deadlines. v1 excludes customer details, notes, order keys, payment URLs and extension fields. Responses are private and non-cacheable. Remote writes and outbound webhooks are not part of v1.

## Browser event

Listen on `document` for `wcpt:quote-list-updated`. `event.detail.count` is the number of distinct confirmed list lines. It fires after initial hydration and when the confirmed line count changes; it contains no item or session data.

```js
document.addEventListener('wcpt:quote-list-updated', ({ detail }) => {
  const counter = document.querySelector('#my-quote-counter');
  if (counter) counter.textContent = String(detail.count);
});
```

## Verification

On an activated Local copy, run `wp eval-file wp-content/plugins/wcpt-addon-request-a-quote/tests/smoke.php`. Repeat with `WCPT_RAQ_HPOS=1` for the HPOS store. The suite creates and removes fixtures and covers variation validation, bulk add and rollback, list edits, login merge, quote retries, price/stock transitions, expiry, REST permissions and WCPT rendering.

Email is intercepted by default. To exercise Local's SMTP transport, run with `WCPT_RAQ_MAILPIT=1` and a Mailpit instance listening on `127.0.0.1:10149`. Search Mailpit for the emitted fixture tag; expect one staff request, one customer acknowledgement, and one priced offer with a payment link. This test uses `.invalid` recipients and doesn't verify external delivery.

On a staging copy, also exercise your theme's product and Cart blocks, WCPT editor layouts and AJAX filters with your actual caching stack, and a sandbox payment through the gateway you will offer customers. The test suite verifies WooCommerce's order and stock transitions without charging a card.
