<?php

namespace App\Services\Mail;

/**
 * Starting points for custom HTML e-mails (the "Download sample JSON" file). They use the reusable classes
 * (sf-btn, sf-box, sf-creds …) and placeholders; on download they are compiled to pre-inlined HTML.
 * The built-in e-mails (BrandedMail) follow the same design, so a store that never customises still gets it.
 */
class EmailTemplateSamples
{
    public static function all(): array
    {
        return [
            'order_delivery' => [
                'style' => 'spotlight',
                'align' => 'center',
                'subject' => ['bn' => 'অর্ডার {order_number}: আপনার ফাইল প্রস্তুত', 'en' => 'Order {order_number}: your files are ready'],
                'preheader' => ['bn' => 'Google Drive লিংক আর লগইন তথ্য ভেতরে আছে।', 'en' => 'Google Drive links and your login details are inside.'],
                'html' => [
                    'bn' => <<<'HTML'
<p class="sf-label">অর্ডার {order_number} · পেমেন্ট সম্পন্ন</p>
<h1 class="sf-h1">{customer_name}, আপনার ফাইল প্রস্তুত</h1>
<p>{site_name} থেকে কেনার জন্য ধন্যবাদ। নিচের বাটন থেকে সরাসরি Google Drive-এ ফাইল খুলুন। ডাউনলোড পেজটিও রেখে দিন, পরে কাজে লাগবে।</p>
<p class="sf-label">আপনার ফাইল</p>
{drive_links}
{credentials_box}
<p class="sf-label">অর্ডারের বিবরণ</p>
{product_list}
<p class="sf-muted sf-small">কোনো সমস্যা হলে এই ইমেইলের উত্তর দিন অথবা লিখুন {support_email} ঠিকানায়।</p>
HTML,
                    'en' => <<<'HTML'
<p class="sf-label">Order {order_number} · paid</p>
<h1 class="sf-h1">Your files are ready, {customer_name}</h1>
<p>Thanks for buying from {site_name}. Open your files in Google Drive with the buttons below, and keep the downloads page for later.</p>
<p class="sf-label">Your files</p>
{drive_links}
{credentials_box}
<p class="sf-label">Order summary</p>
{product_list}
<p class="sf-muted sf-small">Stuck on something? Reply to this e-mail or write to {support_email}.</p>
HTML,
                ],
            ],
            'order_cancelled' => [
                'style' => 'minimal',
                'subject' => ['bn' => 'অর্ডার {order_number} বাতিল হয়েছে', 'en' => 'Order {order_number} was cancelled'],
                'preheader' => ['bn' => 'এই অর্ডারের জন্য কোনো টাকা কাটা হয়নি।', 'en' => 'Nothing was charged for this order.'],
                'html' => [
                    'bn' => <<<'HTML'
<h1 class="sf-h1">অর্ডার {order_number} বাতিল হয়েছে</h1>
<p>প্রিয় {customer_name}, আপনার অর্ডারটি বাতিল করা হয়েছে। পেমেন্ট করে থাকলে টাকা একই অ্যাকাউন্টে ফেরত যাবে।</p>
{product_list}
<div class="sf-box"><p class="sf-small" style="margin:0">প্রোডাক্টগুলো এখনো চান? যেকোনো সময় আবার অর্ডার করতে পারবেন।</p></div>
<a class="sf-btn-secondary" href="{shop_url}">স্টোরে ফিরে যান</a>
HTML,
                    'en' => <<<'HTML'
<h1 class="sf-h1">Order {order_number} was cancelled</h1>
<p>Hi {customer_name}, your order has been cancelled. If you paid for it, the money goes back to the same account.</p>
{product_list}
<div class="sf-box"><p class="sf-small" style="margin:0">Still want these products? You can order again any time.</p></div>
<a class="sf-btn-secondary" href="{shop_url}">Back to the store</a>
HTML,
                ],
            ],
            'order_failed' => [
                'style' => 'colored',
                'align' => 'center',
                'subject' => ['bn' => 'অর্ডার {order_number}-এর পেমেন্ট সম্পন্ন হয়নি', 'en' => 'Payment for order {order_number} did not go through'],
                'preheader' => ['bn' => 'অর্ডার সংরক্ষিত আছে, এক ক্লিকে আবার পেমেন্ট করুন।', 'en' => 'Your order is saved. Retry the payment in one click.'],
                'html' => [
                    'bn' => <<<'HTML'
<div class="sf-alert"><p style="margin:0"><b>পেমেন্ট সম্পন্ন হয়নি।</b> কোনো টাকা কাটা হয়নি।</p></div>
<p>প্রিয় {customer_name}, অর্ডার {order_number} সংরক্ষিত আছে। নিচের বাটনে আবার পেমেন্ট করলেই ফাইল সাথে সাথে ইমেইলে চলে আসবে।</p>
{product_list}
{retry_button}
<p class="sf-muted sf-small">টাকা কেটে থাকলে ট্রানজেকশন আইডিসহ {support_email} ঠিকানায় লিখুন।</p>
HTML,
                    'en' => <<<'HTML'
<div class="sf-alert"><p style="margin:0"><b>The payment did not go through.</b> Nothing was charged.</p></div>
<p>Hi {customer_name}, order {order_number} is saved. Pay again with the button below and your files arrive by e-mail straight away.</p>
{product_list}
{retry_button}
<p class="sf-muted sf-small">If the money left your account, write to {support_email} with the transaction ID.</p>
HTML,
                ],
            ],
            'new_order_alert' => [
                'style' => 'headline',
                'theme' => 'dark',
                'subject' => ['bn' => 'New order {order_number} · {order_total}', 'en' => 'New order {order_number} · {order_total}'],
                'preheader' => ['bn' => '{customer_name} · {payment_method}', 'en' => '{customer_name} · {payment_method}'],
                'html' => [
                    'en' => <<<'HTML'
<p class="sf-label">New paid order</p>
<h1 class="sf-h1">{order_number} · {order_total}</h1>
<div class="sf-success"><p style="margin:0">{customer_name} · {customer_email} · {customer_phone}<br><span class="sf-muted sf-small">{payment_method} · {order_date}</span></p></div>
{product_list}
<a class="sf-btn" href="{admin_order_url}">Open the order</a>
HTML,
                ],
            ],
        ];
    }
}
