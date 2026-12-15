<?php

/*
|--------------------------------------------------------------------------
| ShebaFile application config
|--------------------------------------------------------------------------
| Static config lives here. Anything an admin can change at runtime lives in
| the `settings` table and is read with setting('group.key'); the `defaults`
| below are the fallback values for those settings.
*/

return [

    // Admin panel URL path: https://shebafile.com/{admin_path}
    'admin_path' => env('ADMIN_PATH', 'admin'),

    'base_currency' => 'BDT',

    'locales' => [
        'bn' => ['name' => 'বাংলা', 'native' => 'বাংলা', 'dir' => 'ltr', 'hreflang' => 'bn-BD'],
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr', 'hreflang' => 'en'],
    ],

    // Typography. Admin panel: Inter. The storefront's Bangla + English pair is chosen with the
    // frontend design; until then the placeholder pages use Inter with the system Bangla font.
    'fonts' => [
        'admin' => 'Plus Jakarta Sans + Anek Bangla',
        'bn' => 'Inter',
        'en' => 'Inter',
        'google_fonts_url' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
    ],

    // Brand palette (used by the admin theme now and the storefront later).
    'brand' => [
        'midnight_indigo' => '#1B1356',
        'royal_purple' => '#771095',
        'deep_violet' => '#402B99',
        'lavender' => '#EFE3F6',
        'white' => '#FFFFFF',
    ],

    // Social login providers supported by the storefront.
    'social_providers' => ['google', 'facebook'],

    /*
    | Setting keys stored encrypted at rest (APP_KEY). Secrets typed in the admin
    | (API keys, passwords) are never saved as plain text in the database.
    */
    'encrypted_settings' => [
        'auth.google_client_secret',
        'auth.facebook_client_secret',
        'mail.password',
        'security.turnstile_secret',
        'mail.brevo_key',
        'mail.sender_key',
        'mail.mailjet_key',
        'mail.mailjet_secret',
        'mail.mailtrap_key',
        'mail.resend_key',
        'locale.geo_api_key',
        'payments.eps_password',
        'delivery.drive_service_account',
        'payments.eps_hash_key',
        'tracking.fb_access_token',
        'tracking.ga4_api_secret',
        'tracking.tiktok_access_token',
        'tracking.pinterest_access_token',
        'tracking.snapchat_access_token',
    ],

    /*
    | Default values for every settings group. The admin screens edit these.
    */
    'defaults' => [
        'general' => [
            'site_name' => ['bn' => 'শেবাফাইল', 'en' => 'ShebaFile'],
            'tagline' => ['bn' => 'বাংলাদেশের ডিজিটাল প্রোডাক্ট মার্কেটপ্লেস', 'en' => 'Digital products for Bangladesh and beyond'],
            'support_email' => 'support@shebafile.com',
            'support_phone' => null,
            'whatsapp' => null,
            'address' => null,
            // Social profiles shown in the footer (empty = hidden).
            'social' => ['facebook' => null, 'youtube' => null, 'instagram' => null, 'linkedin' => null, 'tiktok' => null, 'telegram' => null, 'x' => null],
            'logo' => null,
            'logo_dark' => null,
            'favicon' => null,
            'timezone' => 'Asia/Dhaka',
            'date_format' => 'd M Y',
            'maintenance' => false,
            'maintenance_message' => [
                'bn' => 'সাইটে কিছু কাজ চলছে। একটু পরে আবার আসুন।',
                'en' => 'We are doing some maintenance. Please check back shortly.',
            ],
            'admin_order_alert_emails' => [],   // every paid order is e-mailed here (empty = bell only)
            'new_order_bell' => true,           // "New order" in the admin bell for staff who see orders
            'order_status_emails' => true,      // e-mail the customer when an order is cancelled or its payment fails
        ],

        'locale' => [
            'default' => 'bn',             // used when the country is unknown
            'geo_detect' => true,          // choose language + currency from the visitor's country
            // Country → language/currency. Bangladesh gets Bangla + BDT;
            // every other country gets the "international" pair below.
            'country_rules' => [
                'BD' => ['locale' => 'bn', 'currency' => 'BDT'],
            ],
            'international_locale' => 'en',
            'international_currency' => 'USD',
            'geo_provider' => 'https://ipwho.is/{ip}?fields=country_code',
            'geo_api_key' => null,
            'bangla_digits' => true,       // show ১২৩ instead of 123 on the Bangla site
            'admin_locale' => 'en',        // default admin panel language (each staff user can override)
        ],

        'auth' => [
            'registration_enabled' => true,
            'require_email_verification' => true,
            'google_enabled' => false,
            'google_client_id' => null,
            'google_client_secret' => null,
            'facebook_enabled' => false,
            'facebook_client_id' => null,
            'facebook_client_secret' => null,
            'auto_link_social_accounts' => true,
            'guest_checkout' => true,
            'auto_create_account_after_guest_checkout' => true,
        ],

        // E-mail (Admin → Settings → E-mail). Drivers: env (.env file) | smtp (your mailbox on the website's
        // server, like WP Mail SMTP) | php (PHP mail(), WordPress's default) | providers (e-mail APIs with failover).
        'mail' => [
            'driver' => null,              // null = "smtp" when the old override switch is on, else "env"
            'marketing_driver' => 'same',  // campaigns / automations can use another driver (e.g. the API providers)
            'template_style' => 'classic', // layout of the store's own e-mails: classic, banner, minimal, receipt, colored, midnight, lavender, framed, stripe, spotlight, headline, edge
            'template_align' => 'left',    // text and buttons: left or center
            'template_theme' => 'light',   // light or dark version
            'template_menu' => false,      // centred link row (shop, tools, account, help) under the logo
            'override' => false,           // old switch, kept for saved settings
            'host' => 'smtp.hostinger.com',
            'port' => 465,
            'scheme' => 'smtps',
            'username' => null,
            'password' => null,
            'from_address' => 'hello@shebafile.com',
            'from_name' => 'ShebaFile',
            'reply_to' => null,
            // API providers: keys (encrypted) and, per provider, on/off, priority slot (1 = primary) and limits
            // (daily, monthly, unique contacts; 0 = no limit). Defaults come from EmailProviders::PROVIDERS.
            'brevo_key' => null,
            'sender_key' => null,
            'mailjet_key' => null,
            'mailjet_secret' => null,
            'mailtrap_key' => null,
            'resend_key' => null,
            'providers' => [],
            'dkim_selector' => null,
        ],

        // Feature switches. Every product is a one-time purchase; there are no subscriptions.
        // Membership (one-time-priced access passes) is optional and off by default.
        'features' => [
            'membership' => false,
            'affiliates' => true,
            'gift_cards' => true,
            'wishlist' => true,
            'reviews' => true,
            'product_qa' => true,
            'blog' => true,
            'knowledge_base' => true,
            'social_proof' => false,
            'multi_currency' => true,
        ],

        // Payments: EPS is the only live gateway. "test" is a fake gateway for local development
        // (it can never be used in production).
        'payments' => [
            'gateway' => 'eps',
            'eps_enabled' => false,
            'eps_mode' => 'sandbox',        // sandbox | live
            'eps_merchant_id' => null,
            'eps_store_id' => null,
            'eps_username' => null,
            'eps_password' => null,
            'eps_hash_key' => null,
            'eps_title' => ['bn' => 'বিকাশ, নগদ, রকেট, কার্ড (EPS)', 'en' => 'bKash, Nagad, Rocket, cards (EPS)'],
            'test_gateway' => false,
        ],

        'checkout' => [
            'auto_complete_digital' => true,    // paid orders of digital products go straight to Completed
            'pending_expiry_hours' => 24,       // unpaid orders are cancelled after this many hours
            'require_phone' => true,
            'terms_page_url' => null,
        ],

        // Delivery is by e-mail only (SMS/WhatsApp are for marketing).
        'delivery' => [
            'send_email' => true,       // e-mail the download page link after payment
            'order_link_days' => 30,    // how long the link in the e-mail works (customers can ask for a fresh one)
            'file_link_minutes' => 60,  // each file link on the download page
        ],

        // Pixels: the browser pixel and the server-side API send the same event_id, so each platform counts once.
        'tracking' => [
            'fb_enabled' => false,
            'fb_pixel_id' => null,
            'fb_access_token' => null,        // Conversions API
            'fb_test_event_code' => null,     // Events Manager → Test events (remove when live)
            'fb_graph_version' => 'v26.0',
            'ga4_enabled' => false,
            'ga4_measurement_id' => null,     // G-XXXXXXX
            'ga4_api_secret' => null,         // Measurement Protocol (server-side)
            'gtm_id' => null,                 // GTM-XXXXXX (optional, in addition to the tags above)
            'gads_id' => null,                // AW-XXXXXXX
            'gads_purchase_label' => null,    // conversion label for Purchase
            'tiktok_enabled' => false,
            'tiktok_pixel_id' => null,
            'tiktok_access_token' => null,    // Events API
            'tiktok_test_event_code' => null,
            'clarity_id' => null,
            'hotjar_id' => null,
            'consent_required' => false,      // true: ads/analytics wait for the cookie banner (Consent Mode v2)
            'events' => ['PageView', 'ViewContent', 'ViewCategory', 'Search', 'AddToCart', 'AddToWishlist',
                'InitiateCheckout', 'AddPaymentInfo', 'Purchase', 'Lead', 'CompleteRegistration'],
            'debug_log' => true,              // keep server event answers (Admin → Tracking log, 14 days)
        ],

        // Marketing only: SMS and WhatsApp never carry product delivery.
        'marketing' => [
            'utm_source' => 'shebafile',
            'sends_per_minute' => 60,         // campaign speed (shared hosting mail limits)
            'quiet_start' => 22,              // no marketing SMS / WhatsApp from 10 PM …
            'quiet_end' => 9,                 // … to 9 AM (Bangladesh time)
            'double_opt_in' => true,          // newsletter sign-ups confirm by e-mail first
            'abandoned_after_minutes' => 30,  // a checkout counts as abandoned after this
        ],

        // Reviews and questions (switch them off in Features).
        'reviews' => [
            'buyers_only' => true,          // only customers who bought the product can review it
            'auto_approve' => false,        // false = staff approve each review before it shows
            'auto_approve_min_rating' => 4, // with auto_approve: verified reviews with at least this many stars go live at once
            'questions_auto_publish' => false,
        ],

        // Own SMS / WhatsApp gateway (no third-party provider): the Android SMS app with your SIM and the WhatsApp
        // server on this hosting fetch the queued messages (Admin → Marketing → Senders; docs/sms-gateway-api.md).
        // Social proof toasts ("Rahim from Dhaka bought …"). Real paid orders only; switched on in Features.
        'social_proof' => [
            'days' => 14,              // only orders paid in the last N days
            'limit' => 15,             // newest N orders
            'names' => 'first',        // first | initial | none
            'show_place' => true,      // city / district from the order
            'min_age_minutes' => 2,    // wait a little after payment before showing
            'first_delay' => 8,        // seconds before the first toast
            'interval' => 25,          // seconds between toasts
            'per_page_max' => 4,       // toasts per page view
            'hide_on' => ['checkout', 'cart'],
        ],

        'sms' => [
            'enabled' => false,             // send SMS through paired Android phones
            'whatsapp_enabled' => false,    // send WhatsApp through the linked number
            'default_per_minute' => 6,      // new SMS phone limits (operators block bursts)
            'default_per_day' => 200,
            'whatsapp_per_minute' => 3,     // new WhatsApp number limits: start low, raise slowly
            'whatsapp_per_day' => 100,
            'poll_seconds' => 20,
            'heartbeat_seconds' => 300,
            'send_gap_ms' => 3000,
            'claim_batch' => 5,
            'claim_timeout_minutes' => 10,  // unreported messages go back to the queue
            'max_attempts' => 3,
            'ttl_hours' => 48,              // a message nobody could send in time is dropped
            'pairing_minutes' => 15,
            'stop_keywords' => 'stop,unsubscribe,বন্ধ',
            'start_keywords' => 'start,চালু',
            'marketing_footer' => ['bn' => 'বন্ধ করতে STOP লিখুন', 'en' => 'Reply STOP to opt out'],
        ],

        // Invoices (PDF from the order page, the account and the admin; attached to the delivery e-mail).
        'invoice' => [
            'prefix' => 'INV-',
            'company_name' => null,   // empty = site name
            'address' => null,        // empty = general address
            'bin' => null,            // VAT registration (BIN), printed when set
            'vat_rate' => 0,          // % already included in prices; 0 = no VAT line
            'footer' => ['bn' => null, 'en' => null],
            'logo' => null,           // empty = site logo
            'attach_to_email' => true,
        ],

        // Affiliate program (switch it off in Features).
        'affiliates' => [
            'auto_approve' => false,   // false = staff approve each application
            'commission_rate' => 10,   // % of what the customer paid; can be changed per affiliate
            'cookie_days' => 30,       // a ?ref= link counts for purchases within this many days (last click wins)
            'hold_days' => 14,         // commissions wait this long (refund window) before they can be paid out
            'min_payout' => 500,       // BDT
            'terms_url' => null,
        ],

        'gift_cards' => [
            'valid_days' => 365,       // 0 = never expires
        ],

        // Support tickets.
        'support' => [
            'allow_guests' => true,     // visitors without an account can open a ticket (they get a private link)
            'notify_email' => null,     // new tickets and customer replies go here (empty = general.support_email)
            'auto_close_days' => 7,     // answered tickets close after this many days without a reply (0 = never)
        ],

        'seo' => [
            'title_separator' => ' | ',
            'default_description' => [
                'bn' => 'টেমপ্লেট, সফটওয়্যার, কোর্স ও ডিজিটাল প্রোডাক্ট: বিকাশ, নগদ বা কার্ডে কিনে সাথে সাথে ডাউনলোড করুন।',
                'en' => 'Templates, software, courses and digital products: pay with bKash, Nagad or card and download instantly.',
            ],
            'og_image' => null,
            'google_verification' => null,
            'bing_verification' => null,
            'noindex_site' => false,          // true on a staging copy: search engines are asked not to index anything
            'robots_extra' => null,           // extra lines for robots.txt
        ],

        'theme' => [
            'primary' => '#771095',
            'secondary' => '#402B99',
            'dark' => '#1B1356',
            'soft' => '#EFE3F6',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles & permissions
    |--------------------------------------------------------------------------
    | `php artisan shebafile:sync-roles` (also run by the installer) creates every
    | permission below and gives each built-in role its set. Admins pass every
    | check. Admins can create more roles from the panel.
    */
    'permissions' => [
        'dashboard' => ['view'],
        'products' => ['view', 'create', 'update', 'delete', 'import_export'],
        'orders' => ['view', 'create', 'update', 'refund', 'resend_delivery', 'export'],
        'customers' => ['view', 'update', 'delete', 'export'],
        'coupons' => ['view', 'manage'],
        'gift_cards' => ['view', 'manage'],
        'affiliates' => ['view', 'manage', 'payouts'],
        'reviews' => ['view', 'moderate'],
        'support' => ['view', 'reply'],
        'content' => ['view', 'manage'],          // pages, blog, menus, banners, media, knowledge base
        'marketing' => ['view', 'manage', 'send'], // campaigns, automations, SMS / WhatsApp / e-mail
        'reports' => ['view', 'export'],
        'seo' => ['manage'],
        'tracking' => ['manage'],
        'settings' => ['view', 'manage'],
        'payments' => ['manage'],                 // gateway credentials
        'users' => ['view', 'manage'],            // staff accounts
        'roles' => ['manage'],
        'activity' => ['view'],
        'system' => ['manage'],                   // backups, cache, queue, logs
        'integrations' => ['manage'],             // REST API keys, webhooks (n8n, Zapier)
    ],

    'roles' => [
        'admin' => [
            'label' => ['bn' => 'অ্যাডমিন', 'en' => 'Admin'],
            'staff' => true,
            'permissions' => '*',
        ],
        'manager' => [
            'label' => ['bn' => 'ম্যানেজার', 'en' => 'Manager'],
            'staff' => true,
            'permissions' => [
                'dashboard.*', 'products.*', 'orders.*', 'customers.*', 'coupons.*', 'gift_cards.*',
                'affiliates.view', 'affiliates.manage', 'reviews.*', 'support.*', 'content.*',
                'marketing.*', 'reports.*', 'seo.manage', 'tracking.manage', 'activity.view',
            ],
        ],
        'support' => [
            'label' => ['bn' => 'সাপোর্ট', 'en' => 'Support'],
            'staff' => true,
            'permissions' => [
                'dashboard.view', 'orders.view', 'orders.resend_delivery', 'customers.view',
                'reviews.*', 'support.*', 'products.view',
            ],
        ],
        'content-editor' => [
            'label' => ['bn' => 'কন্টেন্ট এডিটর', 'en' => 'Content Editor'],
            'staff' => true,
            'permissions' => ['dashboard.view', 'products.view', 'products.update', 'content.*', 'seo.manage', 'reviews.view'],
        ],
        'accountant' => [
            'label' => ['bn' => 'অ্যাকাউন্ট্যান্ট', 'en' => 'Accountant'],
            'staff' => true,
            'permissions' => [
                'dashboard.view', 'orders.view', 'orders.refund', 'orders.export', 'customers.view',
                'reports.*', 'affiliates.view', 'affiliates.payouts', 'coupons.view', 'gift_cards.view',
            ],
        ],
        'customer' => [
            'label' => ['bn' => 'কাস্টমার', 'en' => 'Customer'],
            'staff' => false,
            'permissions' => [],
        ],
    ],

    // Tools (/tools). Personal income tax: Finance Act 2026, income years 2025-26 and 2026-27.
    'tax' => [
        'free' => ['general' => 400000, 'women' => 450000, 'disabled' => 525000, 'fighter' => 550000],
        // [band size in BDT (null = the rest), rate %] after the tax-free limit
        'slabs' => [[300000, 10], [400000, 15], [500000, 20], [2000000, 25], [null, 30]],
        'minimum' => 5000,
    ],

    // Built-in paid tools: defaults (each tool's "Settings" in Admin → Tools can override a value).
    'tool_defaults' => [
        // House construction cost: ৳ per sq ft by quality (Dhaka area, 2026), share of each work, materials per sq ft.
        'construction-cost' => [
            'rate_standard' => 2600, 'rate_good' => 3200, 'rate_premium' => 4200,
            'share_foundation' => 12, 'share_structure' => 30, 'share_masonry' => 14, 'share_finishing' => 18,
            'share_electric' => 10, 'share_doors' => 8, 'share_labour' => 8,
            'cement' => 0.4, 'rod' => 0.0038, 'brick' => 9, 'sand' => 1.8, 'stone' => 1.35,
        ],
        'loan-emi' => ['rate' => 12, 'years' => 5, 'amount' => 500000],
    ],
];
