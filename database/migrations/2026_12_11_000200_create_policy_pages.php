<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

// Refund policy, privacy policy and terms: published pages linked in the footer's bottom line (editable in Admin → Content → Pages).
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->pages() as $slug => [$title, $bn, $en]) {
            if (Page::withTrashed()->where('slug', $slug)->exists()) {
                continue;
            }
            Page::query()->create([
                'title' => $title, 'slug' => $slug, 'status' => 'published', 'published_at' => now(),
                'template' => 'default', 'placement' => 'legal', 'sort' => array_search($slug, array_keys($this->pages()), true),
                'blocks' => [['type' => 'rich_text', 'data' => ['content' => ['bn' => $bn, 'en' => $en]]]],
            ]);
        }
    }

    public function down(): void {}

    protected function pages(): array
    {
        return [
            'refund-policy' => [['bn' => 'রিফান্ড পলিসি', 'en' => 'Refund policy'], <<<'BN'
<p>ShebaFile-এর সব প্রোডাক্ট ডিজিটাল: পেমেন্টের পরপরই ডাউনলোড লিংক বা কোর্স অ্যাক্সেস ইমেইলে পাঠানো হয়। তাই কোন ক্ষেত্রে টাকা ফেরত দেওয়া হয়, তা নিচে পরিষ্কার করে লেখা হলো।</p>
<h2>যেসব ক্ষেত্রে পুরো টাকা ফেরত পাবেন</h2>
<ul>
<li>পেমেন্ট সফল হওয়ার ২৪ ঘণ্টার মধ্যে প্রোডাক্ট বা অ্যাক্সেস না পেলে এবং আমরা সমাধান করতে না পারলে।</li>
<li>ফাইল নষ্ট বা খোলা না গেলে এবং আমরা ঠিক ফাইল দিতে না পারলে।</li>
<li>প্রোডাক্ট পেজের বর্ণনার সাথে আসল প্রোডাক্ট বড়ভাবে না মিললে।</li>
<li>একই প্রোডাক্ট ভুল করে দুইবার কিনলে (দ্বিতীয়টির টাকা)।</li>
</ul>
<h2>যেসব ক্ষেত্রে টাকা ফেরত হয় না</h2>
<ul>
<li>ফাইল ডাউনলোড বা কোর্সের বড় অংশ দেখার পর মত বদলালে।</li>
<li>নিজের কম্পিউটার বা সফটওয়্যারের সমস্যার কারণে প্রোডাক্ট ব্যবহার করতে না পারলে, যা প্রোডাক্ট পেজে উল্লেখ করা ছিল।</li>
<li>প্রোডাক্ট পেজে "রিফান্ড প্রযোজ্য নয়" লেখা অফার বা ফ্রি প্রোডাক্টে।</li>
</ul>
<h2>কীভাবে আবেদন করবেন</h2>
<p>কেনার ৭ দিনের মধ্যে <a href="/support">সাপোর্ট পেজ</a> থেকে অর্ডার নম্বর আর সমস্যার বিবরণ দিয়ে টিকিট খুলুন। আমরা সাধারণত ২ কার্যদিবসের মধ্যে উত্তর দিই। রিফান্ড মঞ্জুর হলে যে মাধ্যমে পেমেন্ট করেছিলেন (bKash, Nagad, কার্ড ইত্যাদি) সেখানেই ৭ থেকে ১০ কার্যদিবসের মধ্যে টাকা ফেরত যায়, আর প্রোডাক্টের অ্যাক্সেস বন্ধ হয়ে যায়।</p>
BN, <<<'EN'
<p>Every ShebaFile product is digital: the download link or course access is e-mailed right after payment. This page explains when you can get your money back.</p>
<h2>You get a full refund when</h2>
<ul>
<li>You did not receive the product or access within 24 hours of a successful payment and we could not fix it.</li>
<li>A file is broken or will not open and we cannot give you a working one.</li>
<li>The product is materially different from its description on the product page.</li>
<li>You bought the same product twice by mistake (the second purchase).</li>
</ul>
<h2>No refund when</h2>
<ul>
<li>You change your mind after downloading the files or watching a large part of a course.</li>
<li>The product cannot be used because of your own device or software, when the requirements were stated on the product page.</li>
<li>The offer or free product says "no refund" on its page.</li>
</ul>
<h2>How to ask for a refund</h2>
<p>Within 7 days of purchase, open a ticket on the <a href="/support">support page</a> with your order number and what went wrong. We usually reply within 2 working days. Approved refunds go back to the method you paid with (bKash, Nagad, card…) within 7–10 working days, and access to the product is removed.</p>
EN],
            'privacy-policy' => [['bn' => 'প্রাইভেসি পলিসি', 'en' => 'Privacy policy'], <<<'BN'
<p>আপনার তথ্য কীভাবে সংগ্রহ, ব্যবহার আর সুরক্ষিত রাখা হয়, এই পেজে তা বলা হয়েছে।</p>
<h2>যে তথ্য আমরা নিই</h2>
<ul>
<li>অর্ডারের সময়: নাম, ইমেইল, মোবাইল নম্বর এবং আপনি যা লিখে দেন (যেমন অর্ডার নোট)।</li>
<li>অ্যাকাউন্ট খুললে: লগইনের তথ্য; Google বা Facebook দিয়ে লগইন করলে শুধু নাম আর ইমেইল।</li>
<li>সাইট ব্যবহারের তথ্য: কোন পেজ দেখেছেন, ডিভাইস ও ব্রাউজার, কুকি।</li>
</ul>
<p>কার্ড বা মোবাইল ব্যাংকিংয়ের তথ্য আমরা দেখি বা রাখি না; পেমেন্ট হয় EPS পেমেন্ট গেটওয়ের নিরাপদ পেজে।</p>
<h2>তথ্য যে কাজে লাগে</h2>
<ul>
<li>প্রোডাক্ট ও অ্যাক্সেস ইমেইলে পাঠাতে, ইনভয়েস দিতে আর সাপোর্ট দিতে।</li>
<li>অনুমতি দিলে নতুন প্রোডাক্ট ও অফারের খবর ইমেইল, SMS বা WhatsApp-এ পাঠাতে। যেকোনো সময় বন্ধ করা যায়।</li>
<li>সাইট উন্নত করতে আর প্রতারণা ঠেকাতে।</li>
</ul>
<h2>কার সাথে শেয়ার হয়</h2>
<p>আমরা আপনার তথ্য বিক্রি করি না। শুধু পেমেন্ট (EPS), ইমেইল পাঠানো এবং বিজ্ঞাপনের ফলাফল মাপার সেবার (যেমন Meta, Google) সাথে যতটুকু দরকার ততটুকু শেয়ার হয়, অথবা আইন অনুযায়ী বাধ্য হলে।</p>
<h2>আপনার অধিকার</h2>
<p>নিজের তথ্য দেখতে, ঠিক করতে বা অ্যাকাউন্ট মুছে ফেলতে <a href="/support">সাপোর্ট পেজে</a> যোগাযোগ করুন। আইনগতভাবে যতদিন রাখা দরকার (যেমন অর্ডার ও হিসাবের রেকর্ড) ততদিনই তথ্য রাখা হয়।</p>
BN, <<<'EN'
<p>This page explains what information we collect, how we use it and how we keep it safe.</p>
<h2>What we collect</h2>
<ul>
<li>When you order: name, e-mail, mobile number and anything you type in (such as an order note).</li>
<li>When you create an account: your login details; with Google or Facebook login, only your name and e-mail.</li>
<li>How you use the site: pages viewed, device and browser, cookies.</li>
</ul>
<p>We never see or store card or mobile-banking details: payment happens on the secure page of the EPS payment gateway.</p>
<h2>How we use it</h2>
<ul>
<li>To deliver your products and access by e-mail, send invoices and give support.</li>
<li>With your permission, to send news about products and offers by e-mail, SMS or WhatsApp. You can stop this at any time.</li>
<li>To improve the site and prevent fraud.</li>
</ul>
<h2>Who we share it with</h2>
<p>We do not sell your data. We share only what is needed with payment (EPS), e-mail delivery and ad-measurement services (such as Meta and Google), or when the law requires it.</p>
<h2>Your rights</h2>
<p>To see, correct or delete your data or account, contact us on the <a href="/support">support page</a>. We keep data only as long as needed, including records the law requires (orders and accounts).</p>
EN],
            'terms-and-conditions' => [['bn' => 'শর্তাবলি', 'en' => 'Terms and conditions'], <<<'BN'
<p>ShebaFile.com ব্যবহার বা কেনাকাটা করলে আপনি নিচের শর্তগুলো মেনে নিচ্ছেন।</p>
<h2>প্রোডাক্ট ও লাইসেন্স</h2>
<ul>
<li>প্রতিটি প্রোডাক্ট শুধু আপনার নিজের বা আপনার প্রতিষ্ঠানের ব্যবহারের জন্য। ফাইল, কোর্স বা লাইসেন্স কী আবার বিক্রি, শেয়ার বা অনলাইনে প্রকাশ করা যাবে না।</li>
<li>সফটওয়্যারের ক্ষেত্রে প্রোডাক্ট পেজে লেখা লাইসেন্সের শর্ত প্রযোজ্য।</li>
<li>অ্যাক্সেসের মেয়াদ প্রোডাক্ট পেজে লেখা থাকে (আজীবন বা নির্দিষ্ট দিন)।</li>
</ul>
<h2>দাম ও পেমেন্ট</h2>
<ul>
<li>সব দাম বাংলাদেশি টাকায়; অন্য মুদ্রায় দেখানো দাম শুধু ধারণার জন্য।</li>
<li>পেমেন্ট হয় EPS-এর মাধ্যমে; পেমেন্ট যাচাই হওয়ার পরেই অর্ডার নিশ্চিত হয়।</li>
<li>অফার ও কুপনের শর্ত তার পেজে লেখা থাকে এবং যেকোনো সময় শেষ হতে পারে।</li>
</ul>
<h2>অ্যাকাউন্ট</h2>
<p>অ্যাকাউন্টের পাসওয়ার্ড গোপন রাখা আপনার দায়িত্ব। অপব্যবহার, শেয়ারিং বা প্রতারণা ধরা পড়লে আমরা অ্যাকাউন্ট বা অ্যাক্সেস বন্ধ করতে পারি।</p>
<h2>দায় সীমা</h2>
<p>প্রোডাক্ট "যেমন আছে" ভিত্তিতে দেওয়া হয়। কোনো প্রোডাক্ট ব্যবহারের ফলে পরোক্ষ ক্ষতির দায় ShebaFile নেয় না; সর্বোচ্চ দায় ওই প্রোডাক্টের দামের সমান। রিফান্ডের নিয়ম <a href="/refund-policy">রিফান্ড পলিসিতে</a>।</p>
<h2>পরিবর্তন ও আইন</h2>
<p>এই শর্তাবলি সময়ে সময়ে বদলাতে পারে; নতুন সংস্করণ এই পেজে থাকবে। এই শর্তাবলি বাংলাদেশের আইন অনুযায়ী পরিচালিত।</p>
BN, <<<'EN'
<p>By using ShebaFile.com or buying from it, you agree to the terms below.</p>
<h2>Products and licence</h2>
<ul>
<li>Every product is for your own or your organisation's use only. Files, courses and licence keys may not be resold, shared or published online.</li>
<li>For software, the licence terms on the product page apply.</li>
<li>How long you have access is shown on the product page (lifetime or a set number of days).</li>
</ul>
<h2>Prices and payment</h2>
<ul>
<li>All prices are in Bangladeshi taka; prices shown in other currencies are estimates only.</li>
<li>Payment is made through EPS; an order is confirmed only after the payment is verified.</li>
<li>Offers and coupons have their own conditions and may end at any time.</li>
</ul>
<h2>Accounts</h2>
<p>You are responsible for keeping your password secret. We may close an account or remove access in case of abuse, sharing or fraud.</p>
<h2>Liability</h2>
<p>Products are provided "as is". ShebaFile is not liable for indirect loss from using a product; our total liability is limited to the price paid for that product. Refunds follow the <a href="/refund-policy">refund policy</a>.</p>
<h2>Changes and law</h2>
<p>These terms may change from time to time; the current version is always on this page. They are governed by the laws of Bangladesh.</p>
EN],
        ];
    }
};
