<?php

namespace App\Marketing;

use App\Models\Automation;
use App\Models\MessageTemplate;
use App\Models\Segment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ready-made templates, segments and automations so the marketing screens are not empty on a new store.
 * Safe to run again: existing items (matched by name) are left as staff edited them. Every automation is
 * created switched OFF, so nothing is ever sent until staff turn one on (and automations only look 2 days back).
 */
class DefaultMarketing
{
    public static function install(): array
    {
        $created = ['templates' => 0, 'segments' => 0, 'automations' => 0];
        $templates = [];

        // An older migration runs this before message_templates had the e-mail design columns.
        $designed = Schema::hasColumn('message_templates', 'html_mode');
        foreach (static::templates() as $key => $t) {
            if ($designed) {
                $model = MessageTemplate::query()->firstOrCreate(['name' => $t['name']], $t);
                $created['templates'] += (int) $model->wasRecentlyCreated;
            } elseif (empty($t['html_mode'])) {
                $id = DB::table('message_templates')->where('name', $t['name'])->value('id');
                if (! $id) {
                    $id = DB::table('message_templates')->insertGetId(['name' => $t['name'], 'channel' => $t['channel'],
                        'subject' => isset($t['subject']) ? json_encode($t['subject']) : null, 'body' => json_encode($t['body']),
                        'created_at' => now(), 'updated_at' => now()]);
                    $created['templates']++;
                }
                $model = (new MessageTemplate)->forceFill(['id' => $id, 'channel' => $t['channel']]);
                $model->exists = true;
            } else {
                continue;
            }
            $templates[$key] = $model;
        }

        foreach (static::segments() as $s) {
            $created['segments'] += (int) Segment::query()->firstOrCreate(['name' => $s['name']], $s)->wasRecentlyCreated;
        }

        foreach (static::automations() as $a) {
            $template = $templates[$a['template']] ?? null;
            if (! $template) {
                continue;
            }
            $created['automations'] += (int) Automation::query()->firstOrCreate(['name' => $a['name']], [
                'trigger' => $a['trigger'], 'delay_minutes' => $a['delay'], 'channel' => $template->channel,
                'template_id' => $template->id, 'require_consent' => true, 'is_active' => false,
            ])->wasRecentlyCreated;
        }

        return $created;
    }

    /** Ready-made e-mails each get their own branded layout (the link lines become buttons). */
    protected static function email(string $name, array $subject, array $body, string $style = 'classic', ?string $align = null): array
    {
        return ['name' => $name, 'channel' => 'email', 'style' => $style, 'align' => $align, 'subject' => $subject, 'body' => $body];
    }

    protected static function short(string $name, string $channel, array $body): array
    {
        return ['name' => $name, 'channel' => $channel, 'subject' => null, 'body' => $body];
    }

    public static function templates(): array
    {
        return [
            'cart_email' => static::email('Abandoned cart (e-mail)',
                ['bn' => '{first_name}, আপনার কার্টে পণ্য অপেক্ষা করছে', 'en' => '{first_name}, you left something in your cart'],
                ['bn' => "হ্যালো {first_name},\n\nআপনি {site}-এ কিছু পণ্য কার্টে রেখেছিলেন কিন্তু অর্ডার শেষ করেননি। আপনার কার্ট এখনো রাখা আছে, এক ক্লিকেই শেষ করতে পারবেন:\n\n{cart_url}\n\nকোনো সমস্যা হলে এই ইমেইলের উত্তর দিন, আমরা সাহায্য করব।",
                    'en' => "Hi {first_name},\n\nYou left a few things in your cart at {site}. It is saved for you, finish in one click:\n\n{cart_url}\n\nAny trouble paying? Just reply to this e-mail and we will help."], 'spotlight', 'center'),
            'cart_whatsapp' => static::short('Abandoned cart (WhatsApp)', 'whatsapp',
                ['bn' => "হ্যালো {first_name}, {site}-এ আপনার কার্টের পণ্যগুলো এখনো রাখা আছে। অর্ডার শেষ করুন: {cart_url}\nপেমেন্টে সমস্যা হলে এখানেই জানান।",
                    'en' => "Hi {first_name}, your cart at {site} is still saved. Finish your order: {cart_url}\nTrouble paying? Reply here."]),
            'cart_sms' => static::short('Abandoned cart (SMS)', 'sms',
                ['bn' => '{site}: আপনার কার্ট রাখা আছে। অর্ডার শেষ করুন {cart_url}', 'en' => '{site}: your cart is saved. Finish your order {cart_url}']),
            'pending_email' => static::email('Payment not finished (e-mail)',
                ['bn' => 'অর্ডার #{order_number}-এর পেমেন্ট বাকি আছে', 'en' => 'Your order #{order_number} is waiting for payment'],
                ['bn' => "হ্যালো {first_name},\n\nআপনার অর্ডার #{order_number} ({order_total}) তৈরি হয়েছে কিন্তু পেমেন্ট শেষ হয়নি। এখান থেকে আবার চেষ্টা করুন:\n\n{pay_url}\n\nপেমেন্ট হলেই সাথে সাথে ইমেইলে ফাইল পেয়ে যাবেন।",
                    'en' => "Hi {first_name},\n\nYour order #{order_number} ({order_total}) is placed but the payment did not finish. Try again here:\n\n{pay_url}\n\nYour files arrive by e-mail the moment it is paid."], 'receipt'),
            'review_email' => static::email('Review request (e-mail)',
                ['bn' => '{product} কেমন লাগলো?', 'en' => 'How do you like {product}?'],
                ['bn' => "হ্যালো {first_name},\n\n{product} কিনেছেন কিছুদিন হলো। আপনার ছোট্ট একটা রিভিউ অন্য ক্রেতাদের অনেক সাহায্য করবে:\n\n{review_url}\n\nধন্যবাদ, {site}",
                    'en' => "Hi {first_name},\n\nYou have had {product} for a few days now. A short review helps other buyers a lot:\n\n{review_url}\n\nThank you, {site}"], 'lavender', 'center'),
            'expiring_email' => static::email('Access ending soon (e-mail)',
                ['bn' => '{product}-এর অ্যাক্সেস {expires_on} শেষ হবে', 'en' => 'Your access to {product} ends on {expires_on}'],
                ['bn' => "হ্যালো {first_name},\n\n{product}-এর ডাউনলোড/কোর্স অ্যাক্সেস {expires_on} শেষ হবে। প্রয়োজনীয় ফাইলগুলো এখনই ডাউনলোড করে রাখুন:\n\n{downloads_url}",
                    'en' => "Hi {first_name},\n\nYour download/course access to {product} ends on {expires_on}. Save your files now:\n\n{downloads_url}"], 'stripe'),
            'winback_email' => static::email('We miss you, with coupon (e-mail)',
                ['bn' => '{first_name}, আপনার জন্য বিশেষ ছাড়', 'en' => '{first_name}, a special discount for you'],
                ['bn' => "হ্যালো {first_name},\n\nঅনেকদিন দেখা নেই! {site}-এ নতুন অনেক পণ্য এসেছে। আপনার জন্য কুপন: {coupon}\n\n{site_url}\n\nআর ইমেইল না চাইলে: {unsubscribe_url}",
                    'en' => "Hi {first_name},\n\nIt has been a while! There is a lot new at {site}. Your coupon: {coupon}\n\n{site_url}\n\nDon't want these e-mails? {unsubscribe_url}"], 'colored', 'center'),
            'winback_sms' => static::short('We miss you, with coupon (SMS)', 'sms',
                ['bn' => '{site}: আপনার জন্য বিশেষ ছাড়! কুপন {coupon} {site_url}', 'en' => '{site}: a special discount for you! Coupon {coupon} {site_url}']),
            'launch_email' => static::email('New product announcement (e-mail)',
                ['bn' => 'নতুন: {product}', 'en' => 'New: {product}'],
                ['bn' => "হ্যালো {first_name},\n\n{site}-এ নতুন এসেছে {product}। বিস্তারিত দেখুন:\n\n{product_url}\n\nআর ইমেইল না চাইলে: {unsubscribe_url}",
                    'en' => "Hi {first_name},\n\nNew at {site}: {product}. See the details:\n\n{product_url}\n\nDon't want these e-mails? {unsubscribe_url}"], 'headline', 'center'),
            'offer_email' => static::email('Festival / sale offer (e-mail)',
                ['bn' => 'বিশেষ অফার: সব পণ্যে ছাড়, কুপন {coupon}', 'en' => 'Special offer: use coupon {coupon}'],
                ['bn' => "হ্যালো {first_name},\n\nসীমিত সময়ের অফার! চেকআউটে কুপন {coupon} দিন।\n\n{site_url}\n\nআর ইমেইল না চাইলে: {unsubscribe_url}",
                    'en' => "Hi {first_name},\n\nLimited-time offer! Use coupon {coupon} at checkout.\n\n{site_url}\n\nDon't want these e-mails? {unsubscribe_url}"], 'banner', 'center'),
            'thanks_email' => ['name' => 'Thank you + login details (e-mail, custom HTML)', 'channel' => 'email', 'style' => 'spotlight', 'align' => 'center',
                'html_mode' => true,
                'subject' => ['bn' => 'ধন্যবাদ {first_name}! অর্ডার #{order_number}', 'en' => 'Thank you {first_name}! Order #{order_number}'],
                'preheader' => ['bn' => 'আপনার ফাইল আর লগইন তথ্য ভেতরে।', 'en' => 'Your files and login details are inside.'],
                'body' => ['bn' => 'ধন্যবাদ {first_name}!', 'en' => 'Thank you {first_name}!'],
                'html' => [
                    'bn' => '<h1 class="sf-h1">ধন্যবাদ, {first_name}!</h1><p>অর্ডার <strong>#{order_number}</strong> ({order_total}) সম্পন্ন হয়েছে। ফাইলগুলো আপনার অ্যাকাউন্টে আছে।</p>'
                        .'<p><a class="sf-btn" href="{downloads_url}">আমার ডাউনলোড</a></p>{login_box}'
                        .'<div class="sf-box"><p class="sf-label">পরের কেনাকাটায়</p><p>কুপন <span class="sf-code">{coupon}</span> দিয়ে ছাড় নিন।</p><a class="sf-btn-secondary" href="{site_url}">স্টোরে যান</a></div>',
                    'en' => '<h1 class="sf-h1">Thank you, {first_name}!</h1><p>Order <strong>#{order_number}</strong> ({order_total}) is complete. Your files are in your account.</p>'
                        .'<p><a class="sf-btn" href="{downloads_url}">My downloads</a></p>{login_box}'
                        .'<div class="sf-box"><p class="sf-label">Next time</p><p>Save with coupon <span class="sf-code">{coupon}</span>.</p><a class="sf-btn-secondary" href="{site_url}">Visit the store</a></div>',
                ]],
            'offer_sms' => static::short('Festival / sale offer (SMS)', 'sms',
                ['bn' => '{site} অফার! কুপন {coupon} দিয়ে ছাড় নিন {site_url}', 'en' => '{site} offer! Use coupon {coupon} {site_url}']),
            'offer_whatsapp' => static::short('Festival / sale offer (WhatsApp)', 'whatsapp',
                ['bn' => "হ্যালো {first_name}, {site}-এ সীমিত সময়ের অফার চলছে! কুপন {coupon}\n{site_url}", 'en' => "Hi {first_name}, limited-time offer at {site}! Coupon {coupon}\n{site_url}"]),
        ];
    }

    public static function segments(): array
    {
        $one = fn (string $type, mixed $value = null) => ['type' => $type, 'value' => $value];

        return [
            ['name' => 'All buyers', 'description' => 'Everyone with at least one paid order.', 'rules' => [$one('orders_count_gte', 1)]],
            ['name' => 'Repeat buyers', 'description' => 'Two or more paid orders.', 'rules' => [$one('orders_count_gte', 2)]],
            ['name' => 'Big spenders (৳5,000+)', 'description' => 'Spent 5,000 taka or more in total.', 'rules' => [$one('total_spent_gte', 5000)]],
            ['name' => 'Bought in the last 30 days', 'description' => 'Recent buyers: good for upsells.', 'rules' => [$one('ordered_in_days', 30)]],
            ['name' => 'No order in 90 days', 'description' => 'Bought before, quiet for 90 days: win-back.', 'rules' => [$one('orders_count_gte', 1), $one('no_order_in_days', 90)]],
            ['name' => 'Signed up, never bought', 'description' => 'Accounts without a paid order.', 'rules' => [$one('no_order_in_days', 36500)]],
            ['name' => 'Left a cart', 'description' => 'Has an abandoned cart that was not recovered.', 'rules' => [$one('abandoned_cart')]],
            ['name' => 'Bangla speakers', 'description' => 'Site language Bangla.', 'rules' => [$one('locale', 'bn')]],
            ['name' => 'English speakers', 'description' => 'Site language English.', 'rules' => [$one('locale', 'en')]],
            ['name' => 'Customers from the old site', 'description' => 'Imported from the old shop. Ask before mailing them in bulk.', 'rules' => [$one('source', 'import')]],
        ];
    }

    public static function automations(): array
    {
        return [
            ['name' => 'Abandoned cart: e-mail after 1 hour', 'trigger' => 'cart_abandoned', 'delay' => 60, 'template' => 'cart_email'],
            ['name' => 'Abandoned cart: WhatsApp after 3 hours', 'trigger' => 'cart_abandoned', 'delay' => 180, 'template' => 'cart_whatsapp'],
            ['name' => 'Payment not finished: e-mail after 30 minutes', 'trigger' => 'payment_pending', 'delay' => 30, 'template' => 'pending_email'],
            ['name' => 'Review request: 5 days after purchase', 'trigger' => 'order_paid', 'delay' => 5 * 1440, 'template' => 'review_email'],
            ['name' => 'Access ending: 3 days before', 'trigger' => 'access_expiring', 'delay' => 3 * 1440, 'template' => 'expiring_email'],
            ['name' => 'Win back: 90 days without a purchase', 'trigger' => 'win_back', 'delay' => 90 * 1440, 'template' => 'winback_email'],
        ];
    }
}
