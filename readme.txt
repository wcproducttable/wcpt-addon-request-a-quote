=== WCPT Addon: Request a Quote ===
Requires at least: 6.5
Requires PHP: 7.4
WC tested up to: 11.4.1
Stable tag: 1.0.0
License: GPL-2.0-or-later

Collect quote requests in WooCommerce Product Table PRO and price them under WooCommerce → Quotes.

== Setup ==

1. Activate WooCommerce, Product Table PRO 5.8.2 or newer, and this addon.
2. In the Product Table editor, add **Request quote button** to a product column and **Quote list (addon)** to the table navigation. Existing Request quote button elements work with the addon and keep their saved text, icon and styles. If YITH Request a Quote is active, the existing button still uses YITH; choose **Quote button (addon)** to use this addon. Keep the table's variation selector for variable products.
3. Go to Product Table → Settings → Request a Quote. Choose storefront placement, the quote page, and the optional Hide Price and Hide Add to Cart rules. Activation creates a page with [wcpt_quote_list]; the shortcode and floating drawer share one list.
4. Open WooCommerce → Settings → Emails to adjust quote notifications (new request, acknowledgement, offer sent, expiring, declined). Test with your storefront theme and payment gateway before launch.

== Adding several products at once ==

Place **Select for quote (addon)** in a product column and **Add selected to quote (addon)** in the table navigation. Add both to any custom phone or tablet layout that should support bulk requests. Customers select rows on the current table page and add them to the quote list in one action, without changing their shopping cart. For variable products they choose the options in the row first. The quote list lets them change quantities, save notes, remove individual items or clear the list before submitting.

== Processing a quote ==

Open WooCommerce → Quotes. A new request has no quoted price and does not reserve stock. Edit the line prices and, where needed, the billing/shipping addresses, shipping charge, and tax. Save the items. In Quote details choose an optional deadline and customer message. Use **Send quote to customer** from the actions menu. The email includes an order-pay link and links to accept or decline. To edit an active offer, run **Return quote to editing** first. An expired or declined quote cannot be paid; when a quote is paid or completed it graduates off Quotes onto the normal Orders list (with was-quote history). Customers can open open quotes under My Account → Quotes.

The quote form does not collect shipping addresses. Confirm shipping and taxes before sending an offer. WooCommerce and the configured gateway still apply their normal order-pay requirements, including customer verification, gateway availability and stock checks where applicable. Failed confirmation emails can be retried from Order actions without duplicating an order.

== Catalog and caching ==

Hide Price is a storefront display policy, not a way to make WooCommerce product pricing private in every feed or third-party API. Hide Add to Cart blocks supported WooCommerce add-to-cart handlers and does not prevent paying for an existing offer. Each product can override these rules in its General settings. Classic storefront hooks, WCPT, the WooCommerce Product Price and Product Button blocks, and the classic and block Cart entry points are supported. Theme templates and custom or experimental purchase blocks may need their own placement or styling.

After changing which visitors can see prices, purge existing page/CDN and WCPT caches. When guest-only rules are active, bypass outer page caches (including CDN rules that override origin headers) or configure a guest/account split. The addon bypasses Speed Boost's shared prebuilt table bodies when catalog rules are in use. Personalized list requests must stay uncached. If the list disappears after a redirect, check that the quote endpoint and shop share the same origin and can set WooCommerce's session cookie.

External app and snippet integration: see docs/developer-api.md.
