# ShebaFile Digital Store

Digital product store for Bangladesh (and international buyers): courses, templates, PDFs, e-books, software, themes and plugins. Every product is a one-time purchase.

- **Stack:** Laravel 13, Filament 5 admin, Blade. PHP 8.3+ and MySQL/MariaDB, built for Hostinger shared hosting (database queue drained by cron, file cache, no daemons).
- **Languages & currency:** Bangla-first, English optional. Visitors from Bangladesh get বাংলা + ৳ BDT; everyone else gets English + $ USD (admin-set exchange rate). The country comes from Cloudflare's `CF-IPCountry` header, else a cached IP lookup. Visitors can switch at any time (`?lang=en`, `?currency=USD`, or `/lang/{code}`, `/currency/{code}`); a manual choice always wins.
- **Fonts & brand:** admin panel in Inter (storefront font pair comes with the frontend design); Midnight Indigo `#1B1356`, Royal Purple `#771095`, Deep Violet `#402B99`, Lavender `#EFE3F6`.

## What is built (phase 1: foundation)

| Area | Details |
|---|---|
| Customer accounts | E-mail + password, Google, Facebook (no phone/OTP). E-mail verification (can be switched off), password reset, auto-link of social logins to an existing account with the same e-mail, protection against account pre-hijacking, passwordless accounts can set a first password. |
| Admin panel `/admin` | Own auth guard, **2FA required** for all staff (authenticator app with recovery codes, or e-mail code), Bangla or English per staff member. |
| Roles & permissions | Admin, Manager, Support, Content Editor, Accountant, Customer + custom roles, granular permissions (`config/shebafile.php`). |
| Settings | General, Language & currency, Currencies, Login (Google/Facebook keys), E-mail (SMTP + test), Features (membership off by default). Secrets are encrypted at rest. |
| Security | Activity log (logins, failed logins, changes), e-mail/domain/IP blocklist, rate limits, maintenance mode that works without SSH. |
| Customer dashboard | Profile, language/currency preference, marketing consent (e-mail and SMS/WhatsApp, with timestamps). Orders, downloads, courses, licenses, invoices and wishlist fill in with the next phases. |

## Phase 2: catalog, orders, old-shop import

| Area | Details |
|---|---|
| Catalog | Products (Bangla + English content, one-time BDT price with scheduled sale, optional fixed USD price, delivery files/links stored privately, download limit/expiry, lifetime or limited access, media, SEO), categories (nested), tags, variants, bundles and related products tables. Bangla-friendly slugs. |
| Orders | WooCommerce-style statuses, customer snapshot, attribution (UTM, fbclid, referrer, landing page, device), order notes, status changes from the admin with a note. Customers' orders on their user page. |
| Old shop | `php artisan shebafile:import-legacy` moves the old WooCommerce products, customers and orders once (no e-mails sent). See DEPLOY.md. |

## Phase 3: cart, checkout, EPS

| Area | Details |
|---|---|
| Cart | Session cart (no DB writes while browsing), coupons (percent/fixed, caps, minimum, dates, limits, products/categories, first order only), order bumps from product relations, `/buy/{product}` links for landing pages. |
| Checkout | Guest or signed-in; guests get a password-less account linked by e-mail and are never signed in by checkout. Double-submit safe (checkout token). Free orders complete without a gateway. Attribution (UTM, fbclid/gclid/ttclid, referrer, landing page) saved on the order. |
| Payments | Gateway abstraction (`app/Payments`); EPS built from EPS's API guide V5/V4 (token → InitializeEPS → CheckMerchantTransactionStatus, x-hash HMAC-SHA512). Orders are paid only after a server-side verification with amount check; idempotent and locked. Retry page, thank-you page, `payments:reconcile` every 5 min, unpaid orders cancelled after 24 h. Every request/callback is logged (`payment_events`). A fake test gateway exists for development only. |
| Admin | Coupons, Settings → Payments (EPS sandbox/live, encrypted secrets, "Test EPS connection"), Settings → Checkout, payment attempts and "Check payment with gateway" on the order page. |

## Phase 4: delivery, downloads, licenses

| Area | Details |
|---|---|
| Access | Paying an order (EPS or staff marking it paid) creates download rights per product (bundles give every product inside) with the product's download limit and expiry. Refunded/cancelled/failed/on-hold orders lose access; completing them again gives it back. |
| Delivery | E-mail only: a queued e-mail in the customer's language links to the order's download page (signed, 30 days by default). Each file there is a signed link valid for 60 minutes that checks limit/expiry, counts once per 15 minutes per IP, and is logged. Expired e-mail links let the customer ask for a fresh one. Private files are streamed from `storage/app/private`; never public. |
| Licenses | Products with "Issue a license key" get one key per unit (`SF-XXXXX-XXXXX-XXXXX-XXXXX`), activation limit (variant or product) and validity. License API: `POST /api/v1/licenses/activate`, `/deactivate`, `/check` with `key`, `instance` (domain/device) and optional `product` (id or SKU). |
| Customer | Account → Orders, order details with downloads, Downloads, Licenses. Guest orders show in the account once the e-mail is verified. |
| Admin | Order page: downloads/licenses section, "Resend delivery e-mail", "Reset downloads" (optionally extend days). Licenses (list, issue by hand, revoke, free activations). Product: license settings and "E-mail buyers about an update" for new versions. Settings → Delivery. |
| Old shop | `shebafile:grant-access` gives the imported paid orders download access counted from the import day, with no e-mails; the importer runs it automatically. |

## Phase 4b: courses

| Area | Details |
|---|---|
| Curriculum | Course products get Sections and Lessons tabs on the product page: video, text or file lessons, free preview lessons, drip (opens N days after purchase), drag to reorder, drafts. |
| Video | YouTube (unlisted, no-cookie embed), Vimeo (private, domain-locked), Bunny Stream (token-signed embed links), or a privately uploaded MP4 streamed with seeking through a signed link (4 h). Student's e-mail shown over the video. |
| Learning | `/learn/{course}` continues at the next unfinished lesson; mark done/not done; progress %; Account → Courses. Purchase = enrolment, so refunds remove access. |
| Certificate | Issued when every published lesson is done (global and per-course switch), printable, verifiable at `/certificate/{code}`. |
| Admin | Students tab (progress, access), Settings → Courses (watermark, certificates, Bunny Stream library + encrypted token key). |

## Phase 5: pixels & tracking

| Area | Details |
|---|---|
| Platforms | Meta Pixel + Conversions API, GA4 (gtag) + Measurement Protocol, Google Ads conversion with enhanced conversions, GTM, TikTok Pixel + Events API, Microsoft Clarity, Hotjar. All set in Settings → Pixels & tracking; API tokens are encrypted. |
| Events | PageView, ViewContent, ViewCategory, Search, AddToCart, AddToWishlist, InitiateCheckout, AddPaymentInfo, Purchase, Lead, CompleteRegistration, each switchable. Browser and server copies share one `event_id` for deduplication. GA4 gets only Purchase server-side (it does not deduplicate other events). |
| Purchase | Sent once from the server when EPS confirms (OrderPaid), with the browser ids saved at checkout (fbp, fbc from fbclid, GA client id, ttp/ttclid, IP, user agent) and hashed e-mail/phone; the thank-you page sends the browser copy once. Free orders send Lead. |
| Privacy | Optional Consent Mode v2 with a cookie banner: pixels and server events wait for consent. |
| Debug | Admin → System → Tracking log keeps each server event and the platform's answer for 14 days; "Send a test event" button. |
| Feeds | `/feeds/facebook.xml`, `/feeds/google.xml` (RSS + g: namespace, `?lang=en`, `?currency=USD`), cached 1 hour. |

Storefront pages call the tracker like this (the design phase adds ViewContent/ViewCategory/Search on product, category and search pages):

```php
app(\App\Services\Tracking\Tracker::class)->track('ViewContent', Tracker::productData($product), identity: Identity::fromRequest($request));
```

The storefront views are placeholders until the design references arrive.

## Phase 6: marketing automation

| Area | Details |
|---|---|
| Channels | E-mail (Markdown templates, open pixel, signed click tracking, UTM tags, Gmail/Yahoo one-click unsubscribe), SMS through Bangladeshi HTTP gateways (BulkSMSBD, sms.net.bd or any custom URL) and WhatsApp Business Cloud API templates. SMS/WhatsApp are marketing only and always need phone consent; delivery stays on e-mail. |
| Templates | Bangla + English text with variables such as `{name}`, `{coupon}`, `{cart_url}`, `{pay_url}`, `{downloads_url}`, `{unsubscribe_url}`; "Send test" button. |
| Segments | Rules: bought / did not buy a product, bought from a category, total spent, number of orders, no order or ordered in N days, signed up in N days, language, country, sign-up source, abandoned checkout; match all or any; live count; CSV export (needs `customers.export`). |
| Campaigns | Draft → schedule or send now → sending → sent; spread out at Settings → "messages per minute"; never twice to the same person; results: sent, failed, opened, clicked, orders and revenue from the campaign's `utm_campaign`. |
| Automations | Checkout abandoned, order not paid, after purchase (optionally only for some products / above a value), access about to expire, win-back. Each sends once per cart / order / customer and only looks two days back, so switching one on never mails old customers. |
| Abandoned checkout | The checkout page saves e-mail/phone as they are typed; reminder links (`/cart/recover/{token}`) refill the cart; the order marks it recovered. |
| Newsletter | `POST /subscribe` (email, name; honeypot field `website`) with double opt-in by e-mail. |
| Quiet hours | No SMS / WhatsApp between 22:00 and 09:00 (Bangladesh time) by default. |

`marketing:dispatch` runs every five minutes from the scheduler (campaigns + automations).

## Phase 7: reports, SEO, system health

| Area | Details |
|---|---|
| Dashboard | Revenue today and this month (with change), orders, new customers, unpaid orders, revenue/orders chart (7/30/90 days), latest orders, best sellers. Revenue widgets need `reports.view`. |
| Sales report | Admin → Sales → Sales report: any date range or preset; revenue, orders, average, items, discounts, new customers, refunds; best sellers, traffic sources (utm_source / fbclid / gclid / referrer), payment methods, by day; CSV export (`reports.export`). |
| SEO | `sitemap.xml` (products, categories, bn/en alternates), `robots.txt` from settings, meta description / canonical / Open Graph / Search Console verification on every page, redirects (301/302, CSV import, automatic when a product or category URL changes, no chains), list of pages not found with one-click redirect. |
| System | Admin → System health: cron heartbeat, queue backlog, failed jobs (retry / delete), nightly database backup in plain PHP (`shebafile:backup`, keeps 7, download from the panel), clear cache, recent errors from the log. |

## Phase 8: reviews, questions, wishlist

| Area | Details |
|---|---|
| Reviews | One review per customer per product (1 to 5 stars, title, text). Only buyers by default (checked against their downloads; refunded orders do not count); "Bought it" badge. Every review waits for approval unless auto-approve is on (buyers only, minimum stars set in Settings → Reviews & questions). The product's star average counts approved reviews only. Admin → Catalog → Reviews: approve, hide, public reply, bulk actions, pending count in the menu. JSON for the product page: `GET /product/{slug}/reviews?sort=&stars=&page=`. |
| Questions | Anyone can ask on a product page (honeypot, rate limited). Admin → Catalog → Product questions: answering publishes it and e-mails the customer once. |
| Wishlist | Heart button `POST /wishlist/{product}` (signed-in customers), list at `/account/wishlist`; fires the AddToWishlist pixel event. |

## Phase 9: pages, blog, help center, support tickets

| Area | Details |
|---|---|
| Pages | Admin → Content → Pages: About, policies, landing pages built from sections (hero, text, features, image, video, gallery, FAQ, testimonials, call to action, products, buy box, numbers, steps, countdown), Bangla + English. Served at `/{slug}` through the fallback route, so a page never hides a store route (store addresses are refused as slugs). Footer / legal placement for the menus. |
| Product landing | Products have the same section builder (tab "Landing page"), shown under the buy box. |
| Blog | `/blog`, `/blog/category/{slug}`, `/blog/{slug}`: categories, cover image, scheduled posts, reading time, view count, products promoted at the end. |
| Help center | `/help`, `/help/{category}/{article}`, instant search (`/help/search?q=`), "was this helpful?" votes. |
| Support tickets | `/support` form (guests too, honeypot, up to 3 attachments stored privately), private link by e-mail, conversation page, replies; customers see their tickets at `/account/tickets`. Admin → Support: reply (e-mailed), internal notes, assign, priority, close; open count in the menu; new tickets and replies e-mailed to the support inbox; answered tickets close after 7 quiet days (`support:close-stale`, daily). |
| SEO | Pages, posts and help articles are in `sitemap.xml`; renamed or moved ones redirect automatically. |

## Phase 10: affiliates, gift cards

| Area | Details |
|---|---|
| Affiliates | Customers apply at `/affiliate` (staff approve, or auto-approve). Links `?ref=CODE` on any page (cookie 30 days, last click wins, clicks counted) and affiliate coupons (a coupon beats a link; set "Affiliate" on the coupon). Commission = rate % of what the customer paid (gift-card purchases excluded, no self-referrals), held for the refund window (14 days, `affiliates:approve-due` daily), then payable. Affiliates add bKash / Nagad / Rocket / bank details and request a payout from the minimum; staff send the money and enter the transaction ID. Refunds cancel unpaid commissions or take paid ones back from the next payout. Admin → Marketing → Affiliates / Commissions / Affiliate payouts; Settings → Affiliate program. |
| Gift cards | Sell them as products with type "Gift card" (price = value); the buyer gets the code by e-mail and can send it to someone from Account → Gift cards. Staff can create and send cards (prizes, apologies), adjust balances (logged) and disable cards. At checkout a card pays all or part of the order (`POST /cart/gift-card`); fully covered orders complete at once, the rest goes to EPS. Cancelled / refunded orders give the balance back. Balance check: `GET /gift-card/balance?code=`. |

## Phase 11: invoices, staff alerts, REST API, webhooks

- **Invoice / receipt PDF** (mPDF, Bangla shaping with the bundled FreeSerif): admin order page → *Invoice*, customer account and order page (`route('order.invoice', [$order, 'key' => $order->order_key])`), and attached to the order e-mail. Seller details, BIN, VAT % (included in prices) and footer in *Settings → Invoices & VAT*.
- **New-order alerts**: the admin bell (database notifications, polled every 60 s) for admins and staff with `orders.view`, plus e-mails to *Settings → General → New-order alert e-mails*. New tickets ring the bell for support staff.
- **REST API v1** (`/api/v1`, Bearer key from *System → API keys*, 120 calls/min per key). Keys are stored as SHA-256 hashes and shown once.

  | Method | Path | Permission |
  |---|---|---|
  | GET | `/me` | any key |
  | GET | `/orders?status=&email=&paid=1&updated_since=&page=&per_page=` · `/orders/{number}` | `orders:read` |
  | PATCH | `/orders/{number}` `{status, note, note_to_customer}` | `orders:write` |
  | GET | `/products` · `/products/{id or slug}` | `products:read` |
  | GET | `/customers?email=` · `/customers/{id}` (with order count and total spent) | `customers:read` |
  | GET / POST | `/coupons` | `coupons:read` / `coupons:write` |
  | GET | `/tickets?status=` | `tickets:read` |
  | GET | `/reports/sales?from=&to=` | `reports:read` |

- **Webhooks** (*System → Webhooks*): signed JSON POSTs for `order.created`, `order.paid`, `order.refunded`, `order.cancelled`, `customer.created`, `subscriber.confirmed`, `ticket.created`, `ticket.replied`, `review.submitted`, `affiliate.applied`, `gift_card.issued` (or `*`). Header `X-ShebaFile-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<body>">`; also `X-ShebaFile-Event` and `X-ShebaFile-Delivery` (same id on a resend, to de-duplicate). Queued, retried 6 times over ~8 hours, switched off after 20 failures in a row; deliveries kept 30 days with *Send test* and *Send again*. In n8n use a *Webhook* trigger node; in Zapier *Webhooks by Zapier → Catch Hook*.

## Phase 12: own SMS / WhatsApp gateway, e-mail drivers

- **No SMS or WhatsApp provider.** Same design and API as the owner's GeckoX site (`docs/sms-gateway-api.md`, `docs/whatsapp-gateway-api.md`):
  - **SMS** from the owner's Android phone and SIM. The existing GeckoX Android app pairs with this site too: *Marketing → SMS & WhatsApp senders → Add SMS phone → Pair*, then scan the QR. The QR type stays `geckox-sms` so the app accepts it.
  - **WhatsApp** from the owner's own number through the built-in Node server (`whatsapp-server/`, Baileys, `dist/shebafile-wa.mjs` built with `npm run build`). It is kept alive on Hostinger by a second per-minute cron job, `/bin/sh …/whatsapp-server/run.sh`. To link the number: *Link WhatsApp*, then scan the QR in WhatsApp → Linked devices.
  - Campaigns, abandoned-cart and other automations queue into the **outbox** (`sms_messages`). Senders claim messages within per-minute and per-day limits, then report sent, delivered, read (WhatsApp blue ticks, which counts as opened) or failed. Failed messages are retried after 2, 4 and 8 minutes. The marketing quiet hours apply, and *Send now* overrides them.
  - A reply of **STOP / বন্ধ** opts the number out of all marketing on both channels and switches off the customer's phone consent. **START / চালু** opts it back in. Paid orders credit the messages the buyer got in the last 7 days ("Bought").
  - Admin pages: *Senders*, *Outbox* (with stats and *Send a message*), *Replies*, *Opt-outs*, *Settings → SMS & WhatsApp*. Housekeeping runs every minute through `shebafile:sms-maintain` and `shebafile:whatsapp`.
- **E-mail drivers** (*Settings → E-mail*):
  - Options are the website server through your own mailbox (SMTP, recommended), the website server through PHP `mail()` (WordPress default, with the envelope sender set for SPF), **e-mail API providers** (Brevo, Sender.net, Mailjet, Mailtrap, Resend) in a priority order with daily, monthly and unique-contact limits and automatic failover, or `.env`.
  - Marketing e-mail can use a different driver from order e-mail.
  - A **spam check** reads MX, SPF (merged includes for Hostinger, Brevo and others), DKIM, DMARC and the From alignment, and shows the exact record to add.
  - Marketing mail carries one-click `List-Unsubscribe`.

## Phase 13: admin audit gaps (menus, analytics, needs attention, CSV)

- **Menus** (*Content → Menus*): header extras, mobile, three footer columns and the footer bottom line. A link points to a page, category, product, blog post, store page or any URL, with Bangla and English text, a badge and one level of sub-links (mega menu column). A draft, hidden or deleted target makes its link disappear. Pages with *Link in: footer / legal* are added to footer column 3 / the bottom line. Views read `menu('footer_1')` → `['title' => …, 'items' => [['label', 'url', 'new_tab', 'icon', 'badge', 'children']]]`. The result is cached and refreshed whenever a menu, page, category, product or post is saved.
- **Social profiles** (*Settings → General*): `setting('general.social')` for Facebook, YouTube, Instagram, LinkedIn, TikTok, Telegram and X.
- **Analytics** (*Sales → Analytics*): views → add to cart → paid conversion funnel; each product's views, carts, orders, revenue and conversion (sortable); products viewed but not bought; new vs returning buyers, repeat rate and average spend; best customers; coupons; devices and countries; CSV export. Views and carts are written to `product_daily_stats` after the response is sent (no bots, no staff). The product page calls `ProductDailyStat::view($product)`; the cart counts by itself. Rows are pruned after two years.
- **Dashboard → Needs attention**: tickets waiting for a reply, orders on hold, reviews and questions to moderate, affiliate applications and payout requests, failed webhooks, waiting SMS/WhatsApp, offline senders and failed jobs. Each item links to its screen and only shows to staff who can open it. The counts are cached for a minute.
- **CSV**: *Export CSV* on Orders, Users and Products exports exactly what the table shows (tab, search, filters), streamed 500 rows at a time with a UTF-8 BOM so Excel keeps Bangla. Formula-like cells are escaped. *Import CSV* on Products uses the same columns and matches by id, sku or slug; new rows become drafts and empty cells keep the old value. It has a check-only mode, and a file with errors saves the good rows and lists the bad lines. Permissions: `orders.export`, `customers.export`, `products.import_export`.

## Phase 14: waitlist, pre-orders, social proof, popups, membership, product links

- **Waitlist and pre-orders.** A product can be a pre-order: it sells now, files unlock on the release date, and buyers get the delivery e-mail then. Coming-soon (scheduled) and pre-order products can show a "notify me" form (`POST /waitlist/{slug}`). Each person gets one e-mail when the product can be bought. Admin: *Catalog → Waitlist*. Both run through `shebafile:release-products` every 10 minutes.
- **Social proof** (*Settings → Social proof*, switched on in *Features*): `GET /social-proof` returns recent **real** paid orders. Each item has a first name or initial, a district or city, the product, its URL and the time ago. It never includes e-mail, phone, surname or amounts, and imported orders are excluded. There is no made-up mode. Checkout now accepts an optional `district` field.
- **Popups and bars** (*Marketing → Popups & bars*): a popup can be a modal, a slide-in or a top announcement bar. Triggers are delay, scroll, exit intent or immediate. Options cover pages (by kind or path pattern), audience, device, schedule, frequency, an optional coupon (the popup hides when the coupon ends) and a newsletter sign-up. Views, clicks and sign-ups are tracked. Views read `popups()`.
- **Blocks:** the countdown block has a `mode` of fixed or evergreen (with `hours` per visitor). There is a new `custom_html` block (html, css, js).
- **Product form:**
  - Linked products: related, frequently bought together, order bump, upsell, cross-sell and downsell, each with an optional special price.
  - Bundle contents.
  - Coming soon / pre-order section.
  - File `released_at` and a `changelog` in `{bn, en}`, one change per line.
- **Membership** (off by default, *Settings → Features*): a product of type *membership* is a one-time-priced pass. It covers chosen products, chosen categories or the whole store, for the product's access period. Products added later to included categories are granted nightly (`shebafile:sync-memberships`).

## Phase 15: admin menu, price tiers, manual orders, offers, security, e-mail templates

- **Admin menu** grouped by job (Sales, Catalog, Customers, Marketing, Channels, Affiliates, Content, Reports, SEO, Settings, System) with sub-menus; one map in `App\Filament\Support\AdminNavigation`. E-mail, SMS and WhatsApp sit together under *Channels*.
- **Price tiers** (variable products): Products → Price tiers. Cart keys are `product:variant`; files can be limited to one tier (`Entitlement::files()`).
- **Manual orders** (Orders → New manual order), **partial / full refunds** with per-item access removal, bulk status / resend delivery / invoice ZIP.
- **Custom HTML description** per product (`$product->descriptionHtml()`; scripts and on* handlers are stripped).
- **Automatic offers**: a coupon with *Automatic offer* on is taken off by itself; the biggest fitting one wins, a typed code replaces it.
- **Security & fraud** (Settings): Cloudflare Turnstile CAPTCHA on checkout, sign-up, log-in, support and reviews (`captcha('checkout')` in views); limits per connection / unpaid orders per e-mail; throw-away e-mail domains refused.
- **Checkout fields**: phone / district / note required, optional or hidden, plus own questions (`checkout_fields()`; answers in `orders.meta.fields`).
- **Store e-mail templates** and an **e-mail log** (90 days) under Channels → E-mail settings.
- **Default marketing**: 12 templates, 10 segments and 6 automations are installed by a migration. All automations start switched off.
- **Category clean-up**: `php artisan shebafile:merge-categories --dry-run` reads `database/data/category-merge-plan.json`; run without `--dry-run` only after the owner approves. Products are moved, never deleted, and old links redirect.

## Local development

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan shebafile:install --email=you@example.com --name="You"
php artisan serve
```

Site: http://127.0.0.1:8000 · Admin: http://127.0.0.1:8000/admin · Tests: `php artisan test`

Helpers: `setting('group.key')`, `feature('membership')`, `t($translatableArray)`, `money($amountInBdt)`, `bn_digits()`, `visitor()`.

## Deploying

See [DEPLOY.md](DEPLOY.md) (Bangla and English).
