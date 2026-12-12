# Hostinger-এ ডিপ্লয় (shebafile.com)

Hostinger শেয়ার্ড/ক্লাউড হোস্টিংয়ের (Premium/Business/Cloud) জন্য গাইড। সার্ভারে Node লাগবে না; অ্যাডমিন প্যানেলের CSS/JS রেপোতেই আছে।
English summary at the end.

## ১. hPanel-এ প্রস্তুতি

1. **PHP:** Websites → shebafile.com → Advanced → PHP Configuration থেকে **PHP 8.3** (বা নতুন)। Extensions-এ `intl`, `fileinfo`, `pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`, `sodium` চালু আছে কিনা দেখুন।
2. **ডাটাবেস:** Databases → MySQL Databases থেকে নতুন ডাটাবেস ও ইউজার তৈরি করুন।
3. **SSH:** Advanced → SSH Access চালু করুন (প্রস্তাবিত)।
4. **ইমেইল:** Emails থেকে `hello@shebafile.com` (বা অন্য) মেইলবক্স তৈরি করুন। ডেলিভারি ইমেইল এখান থেকেই যাবে।

## ২. কোড সার্ভারে তোলা

**পদ্ধতি A (প্রস্তাবিত, SSH + Git):**

```bash
cd ~/domains/shebafile.com
git clone https://github.com/ariflinkon/Shebafile-Digital-Store.git shebafile
cd shebafile
composer install --no-dev --optimize-autoloader
mv ~/domains/shebafile.com/public_html ~/domains/shebafile.com/public_html_old
ln -s ~/domains/shebafile.com/shebafile/public ~/domains/shebafile.com/public_html
```

**পদ্ধতি B (SSH ছাড়া):** নিজের কম্পিউটারে `bash scripts/build-release.sh` চালালে `release/shebafile.zip` তৈরি হয় (vendor সহ)। File Manager দিয়ে zip-এর `shebafile` ফোল্ডারের ভেতরের সবকিছু `public_html`-এ আপলোড করে extract করুন। রুটের `.htaccess` সব রিকোয়েস্ট `public/`-এ পাঠায় এবং `.env` সহ বাকি ফাইল ওয়েব থেকে বন্ধ রাখে।

## ৩. `.env`

`.env.example` কপি করে `.env` বানান:

```dotenv
APP_NAME=ShebaFile
APP_ENV=production
APP_DEBUG=false
APP_URL=https://shebafile.com
APP_LOCALE=bn
APP_TIMEZONE=Asia/Dhaka
ADMIN_PATH=admin

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=u000000000_shebafile
DB_USERNAME=u000000000_shebafile
DB_PASSWORD=ডাটাবেস-পাসওয়ার্ড

SESSION_DRIVER=file   # faster than database on shared hosting
CACHE_STORE=file
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=hello@shebafile.com
MAIL_PASSWORD=ইমেইল-পাসওয়ার্ড
MAIL_FROM_ADDRESS=hello@shebafile.com
MAIL_FROM_NAME=ShebaFile
```

`.env` কখনো GitHub-এ দেবেন না। SMTP পরে অ্যাডমিন → Settings → E-mail থেকেও বদলানো যায়।

## ৪. ইনস্টল

```bash
php artisan shebafile:install --email=আপনার-ইমেইল --name="আপনার নাম"
php artisan optimize
```

এটা অ্যাপ কী তৈরি করে, টেবিল বানায়, রোল/পারমিশন ও কারেন্সি (BDT, USD) যোগ করে এবং প্রথম অ্যাডমিন অ্যাকাউন্ট খোলে। এরপর `https://shebafile.com/admin`-এ লগইন করুন। **প্রথম লগইনেই টু-ফ্যাক্টর (2FA) সেট করতে হবে**: Google Authenticator/Authy অ্যাপ (প্রস্তাবিত) অথবা ইমেইল কোড। রিকভারি কোডগুলো নিরাপদ জায়গায় রেখে দিন।

`storage` ও `bootstrap/cache`-এ লেখার অনুমতি লাগবে (`chmod -R 775 storage bootstrap/cache`)।

## ৫. Cron (বাধ্যতামূলক)

ডেলিভারি ইমেইল, রিট্রাই, রিমাইন্ডার ও মার্কেটিং অটোমেশন কিউ থেকে চলে। hPanel → Advanced → Cron Jobs-এ **প্রতি মিনিটে**:

```
cd ~/domains/shebafile.com/shebafile && php artisan schedule:run >> /dev/null 2>&1
```

শিডিউলার প্রতি মিনিটে কিউ খালি করে (সর্বোচ্চ ৫৫ সেকেন্ড), তাই আলাদা কিউ ওয়ার্কার লাগে না।

**WhatsApp সার্ভার (নিজের নম্বর থেকে WhatsApp পাঠাতে চাইলে):** দ্বিতীয় একটা cron job, এটাও **প্রতি মিনিটে**:

```
/bin/sh ~/domains/shebafile.com/shebafile/whatsapp-server/run.sh
```

এটা হোস্টিংয়ের Node.js 22 দিয়ে বিল্ট-ইন WhatsApp সার্ভার চালু রাখে, বন্ধ হয়ে গেলে আবার চালু করে। তারপর অ্যাডমিনে **Settings → SMS & WhatsApp**-এ WhatsApp চালু করুন, **Marketing → SMS & WhatsApp senders → Add WhatsApp number** দিয়ে নম্বর যোগ করুন, **Link WhatsApp** চাপুন আর ফোনের WhatsApp → Linked devices দিয়ে QR স্ক্যান করুন।

**SMS (নিজের সিম থেকে):** অ্যান্ড্রয়েড ফোনে GeckoX অ্যাপটা (একই অ্যাপ একাধিক ওয়েবসাইট চালায়) খুলে **Marketing → SMS & WhatsApp senders → Add SMS phone → Pair**-এর QR স্ক্যান করুন। কোনো SMS প্রোভাইডার লাগে না।

**ইমেইল:** **Settings → E-mail**-এ পাঠানোর সার্ভিস বাছুন (নিজের মেইলবক্স SMTP, PHP mail, অথবা Brevo/Sender.net/Mailjet/Mailtrap/Resend API — ক্রম ও লিমিট অনুযায়ী অটো ফেইলওভার) আর **Spam check**-এ যে DNS রেকর্ড Missing দেখায় সেগুলো hPanel → DNS-এ যোগ করুন।

## ৫ক. পুরোনো WooCommerce ডেটা আনা (শুধু একবার)

পুরোনো সাইটের প্রোডাক্ট, কাস্টমার ও অর্ডার (আসল স্ট্যাটাসসহ) নতুন ডাটাবেজে আনতে, ইনস্টলের পরে **একবার** চালান। কোনো কাস্টমারকে কোনো ইমেইল যাবে না।

1. দুটো CSV (`wc-products.csv`, `orders_full.csv`) File Manager দিয়ে `~/import/` ফোল্ডারে রাখুন (public_html-এর বাইরে)।
2. চালান:

```bash
cd ~/domains/shebafile.com/shebafile
php artisan shebafile:import-legacy \
  --products=~/import/wc-products.csv --orders=~/import/orders_full.csv \
  --wp-uploads=~/domains/shebafile.com/public_html_old/wp-content/uploads
```

`--wp-uploads` দিলে পুরোনো প্রোডাক্টের ছবি ও ডাউনলোড ফাইল নতুন সাইটে কপি হয়। আগে দেখে নিতে চাইলে শেষে `--dry-run` যোগ করুন (কিছু সেভ হয় না)। দুবার চালালেও ডুপ্লিকেট হয় না।

3. শেষ হলে `~/import/` ফোল্ডারের CSV মুছে দিন (এতে কাস্টমারের ব্যক্তিগত তথ্য আছে)।

ইমপোর্ট শেষে পুরোনো পেইড অর্ডারের কাস্টমাররা নিজে থেকেই ডাউনলোড অ্যাক্সেস পান (ইমেইল যায় না; ডাউনলোডের মেয়াদ ইমপোর্টের দিন থেকে গোনা হয়)। পরে প্রোডাক্টে ফাইল যোগ করলে আবার চালাতে পারেন: `php artisan shebafile:grant-access`

ইমপোর্ট করা কাস্টমারদের পাসওয়ার্ড নেই; তারা Google/Facebook দিয়ে অথবা "পাসওয়ার্ড ভুলে গেছি" থেকে লগইন করবেন। যে অর্ডারের প্রোডাক্ট পুরোনো ক্যাটালগে আর নেই, সেগুলো "Draft + Hidden" প্রোডাক্ট হিসেবে তৈরি হয়; অ্যাডমিন → Products-এ Source = import ফিল্টারে দেখা যাবে।

## ৬. লাইভের আগে অ্যাডমিনে যা সেট করবেন

| জায়গা | কী করবেন |
|---|---|
| Settings → General | সাইটের নাম, লোগো, সাপোর্ট ইমেইল/ফোন, নতুন অর্ডারের অ্যালার্ট ইমেইল |
| Settings → Language & currency | দেশভিত্তিক নিয়ম (ডিফল্ট: BD → বাংলা + ৳, বাকি সবাই → English + $) |
| Settings → Currencies | USD-এর আসল এক্সচেঞ্জ রেট (১ USD = কত টাকা) |
| Settings → Login | Google ও Facebook অ্যাপের Client ID/Secret; পেজে দেখানো রিডাইরেক্ট URI ওই অ্যাপে বসান |
| Settings → E-mail | SMTP (না দিলে `.env` ব্যবহার হবে), "Send test e-mail" দিয়ে যাচাই |
| Settings → Payments | EPS-এর Merchant ID, Store ID, User name, Password, Hash key। প্রথমে Sandbox মোডে "Test EPS connection" ও একটা টেস্ট অর্ডার, তারপর Live |
| Settings → Checkout | পেমেন্ট না হলে কত ঘণ্টা পর অর্ডার বাতিল, মোবাইল নম্বর বাধ্যতামূলক কিনা, শর্তাবলি পেজ |
| Settings → Delivery | ইমেইলের ডাউনলোড লিংক কত দিন কাজ করবে (ডিফল্ট ৩০), প্রতিটি ফাইলের লিংক কত মিনিট (ডিফল্ট ৬০), লাইসেন্স কী-এর শুরুর অক্ষর |
| Settings → Courses | ভিডিওর উপর শিক্ষার্থীর ইমেইল, সার্টিফিকেট, Bunny Stream (ঐচ্ছিক: Library ID ও Token key) |
| Settings → Pixels & tracking | Facebook Pixel ID + Conversions API token, GA4 Measurement ID + API secret, Google Ads ID/লেবেল, TikTok Pixel ID + token। "Send a test event" দিয়ে যাচাই করুন, তারপর System → Tracking log দেখুন। Facebook/Google ক্যাটালগে ফিড দিন: `https://shebafile.com/feeds/facebook.xml` |
| Settings → SMS, WhatsApp & marketing | SMS গেটওয়ে (BulkSMSBD / sms.net.bd / অন্য যেকোনো URL), API key, Sender ID; WhatsApp Cloud API-র Phone number ID ও টোকেন। "Send test SMS" দিয়ে যাচাই করুন। SMS/WhatsApp শুধু মার্কেটিংয়ে, ডেলিভারি সবসময় ইমেইলে। Hostinger-এর ইমেইল লিমিট মাথায় রেখে "messages per minute" কম রাখুন |
| Settings → SEO | Google Search Console ও Bing-এর ভেরিফিকেশন কোড, ডিফল্ট ডিসক্রিপশন, শেয়ার ইমেজ। তারপর Search Console-এ `https://shebafile.com/sitemap.xml` সাবমিট করুন। পুরোনো WooCommerce লিংক বদলে গেলে Content → Redirects-এ CSV ইমপোর্ট করুন |
| System → System health | ক্রন চলছে কিনা (সবুজ দেখাবে), ব্যাকআপ। প্রতি রাতে ডাটাবেস ব্যাকআপ হয়; মাঝে মাঝে একটা ডাউনলোড করে নিজের কাছে রাখুন |
| Users → Roles | স্টাফদের রোল: Admin, Manager, Support, Content Editor, Accountant |

## ৭. Cloudflare (প্রস্তাবিত)

ডোমেইন Cloudflare-এর মাধ্যমে চালালে `CF-IPCountry` হেডার থেকে ভিজিটরের দেশ সাথে সাথে পাওয়া যায় (বাড়তি কোনো API কল নেই) এবং স্ট্যাটিক ফাইল CDN থেকে যায়। Cloudflare না থাকলে একটা ফ্রি IP-লুকআপ (ipwho.is) ব্যবহার হয়, প্রতি IP-র ফলাফল ৩০ দিন ক্যাশ থাকে।

## ৮. পরে আপডেট করা

```bash
cd ~/domains/shebafile.com/shebafile
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan shebafile:sync-roles
php artisan optimize
php artisan up
```

---

## English summary

1. hPanel: PHP 8.3+ with intl/fileinfo/pdo_mysql/mbstring/openssl/zip/gd/sodium, a MySQL database, SSH on, a mailbox for sending.
2. Clone into `~/domains/shebafile.com/shebafile`, `composer install --no-dev -o`, symlink `public_html` → `shebafile/public`. Without SSH, run `scripts/build-release.sh` locally and upload the zip into `public_html`; the root `.htaccess` serves `public/` and blocks everything else.
3. `.env` as above: `APP_DEBUG=false`, MySQL, `CACHE_STORE=file`, `QUEUE_CONNECTION=database`, Hostinger SMTP.
4. `php artisan shebafile:install --email=you@shebafile.com`, then `php artisan optimize`. Staff must set up 2FA at first sign-in.
5. Cron every minute: `php artisan schedule:run` (drains the database queue; no daemon needed).
5a. One-time import of the old WooCommerce shop (no e-mails are sent): put the two CSVs in `~/import/`, run `php artisan shebafile:import-legacy --products=~/import/wc-products.csv --orders=~/import/orders_full.csv --wp-uploads=~/domains/shebafile.com/public_html_old/wp-content/uploads` (add `--dry-run` to preview), then delete the CSVs. The import also gives the old paid orders download access (counted from the import day, no e-mails); re-run `php artisan shebafile:grant-access` after adding files to products.
6. In `/admin`: General, Language & currency, Currencies (real USD rate), Login (Google/Facebook keys), E-mail, Payments (EPS credentials: test in Sandbox with "Test EPS connection" and one order, then switch to Live), Checkout.
7. Cloudflare in front is recommended (free country header, CDN).

## Speed checklist (after every deploy)

1. `php artisan optimize` (config, routes, views, events, Filament components and icons are cached; without it the admin is much slower).
2. hPanel → Advanced → PHP Configuration: PHP 8.3+ with **OPcache on**; `memory_limit` 256M.
3. `.env`: `APP_DEBUG=false`, `CACHE_STORE=file`, `SESSION_DRIVER=file`, `LOG_LEVEL=warning`.
4. hPanel → Performance → turn on the **LiteSpeed / CDN** cache for static files only (not for HTML: carts and logins are per visitor).
5. `public/.htaccess` already compresses text files and lets browsers keep CSS/JS/fonts for a year (their URLs change on deploy) and images for 30 days.
