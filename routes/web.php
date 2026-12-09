<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\Content\BlogController;
use App\Http\Controllers\Content\HelpController;
use App\Http\Controllers\Content\PageController;
use App\Http\Controllers\Content\SupportController;
use App\Http\Controllers\Engagement\PopupController;
use App\Http\Controllers\Engagement\SocialProofController;
use App\Http\Controllers\Engagement\WaitlistController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Learn\CourseController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Shop\AffiliateController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CartRecoveryController;
use App\Http\Controllers\Shop\CatalogController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\DownloadController;
use App\Http\Controllers\Shop\ExpressCheckoutController;
use App\Http\Controllers\Shop\GiftCardController;
use App\Http\Controllers\Shop\InvoiceController;
use App\Http\Controllers\Shop\PaymentController;
use App\Http\Controllers\Shop\ProductController;
use App\Http\Controllers\Shop\ReviewController;
use App\Http\Controllers\Shop\WishlistController;
use App\Http\Controllers\ThumbnailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::get('/', HomeController::class)->name('home');
Route::get('/shop', [CatalogController::class, 'index'])->name('shop');
Route::get('/category/{slug}', [CatalogController::class, 'category'])->name('category.show');
Route::get('/tag/{slug}', [CatalogController::class, 'tag'])->name('tag.show');
Route::get('/search', [CatalogController::class, 'search'])->middleware('throttle:60,1')->name('search');
Route::get('/search/suggest', [CatalogController::class, 'suggest'])->middleware('throttle:120,1')->name('search.suggest');
// Old product addresses (/product/{slug}) move to shebafile.com/{slug} for good.
Route::get('/product/{slug}', fn (string $slug) => redirect('/'.rawurlencode($slug).(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301))->name('product.legacy');
// WebP thumbnails of uploaded images, made on first request (then served as static files).
Route::get('/thumb/{width}/{path}', ThumbnailController::class)->whereNumber('width')->where('path', '.*')
    ->middleware('throttle:300,1')->name('thumbnail');

// Language & currency switch (?lang=bn|en and ?currency=USD on any URL also work)
Route::get('/lang/{locale}', [PreferenceController::class, 'locale'])->name('preferences.locale');
Route::get('/currency/{code}', [PreferenceController::class, 'currency'])->name('preferences.currency');

// Search engines. (public/robots.txt must not exist, or the web server serves that file instead.)
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

// Product catalogue feeds for Facebook Commerce Manager and Google Merchant Center.
Route::get('/feeds/{channel}.xml', [FeedController::class, 'products'])->whereIn('channel', ['facebook', 'google'])
    ->middleware('throttle:30,1')->name('feeds.products');

/*
| Cart, checkout and payment. One-time purchases only; EPS is the payment gateway.
*/
Route::get('/cart', [CartController::class, 'show'])->name('cart');
Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:10,1')->name('cart.coupon');
Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::post('/cart/gift-card', [CartController::class, 'applyGiftCard'])->middleware('throttle:10,1')->name('cart.gift-card');
Route::delete('/cart/gift-card', [CartController::class, 'removeGiftCard'])->name('cart.gift-card.remove');
Route::get('/gift-card/balance', [GiftCardController::class, 'balance'])->middleware('throttle:10,1')->name('gift-card.balance');
Route::post('/cart/{product}', [CartController::class, 'add'])->name('cart.add');
Route::delete('/cart/{product}', [CartController::class, 'remove'])->whereNumber('product')->name('cart.remove');
// "Buy now" links for landing pages and ads: add to cart and go straight to checkout.
Route::get('/buy/{product}', [CartController::class, 'buy'])->name('buy');

Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
// Abandoned checkout: e-mail/phone saved while typing; reminder links refill the cart.
Route::post('/checkout/capture', [CartRecoveryController::class, 'capture'])->middleware('throttle:20,1')->name('checkout.capture');
Route::get('/cart/recover/{token}', [CartRecoveryController::class, 'recover'])->middleware('throttle:20,1')->name('cart.recover');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
// Inline checkout form on the product page.
Route::post('/checkout/express/{product}', ExpressCheckoutController::class)->middleware('throttle:10,1')->name('checkout.express');
Route::get('/order/{order:number}/received', [CheckoutController::class, 'received'])->name('order.received');
Route::get('/order/{order:number}/invoice', [InvoiceController::class, 'show'])->middleware('throttle:20,1')->name('order.invoice');
Route::post('/order/{order:number}/pay', [CheckoutController::class, 'pay'])->middleware('throttle:10,1')->name('order.pay');

// Delivery: the e-mail links to the order's download page; each file is a short-lived signed link.
Route::get('/order/{order:number}/downloads', [DownloadController::class, 'order'])->middleware('throttle:30,1')->name('order.downloads');
Route::post('/order/{order:number}/downloads/resend', [DownloadController::class, 'resend'])->middleware('throttle:5,1')->name('order.downloads.resend');
Route::get('/download/{entitlement}/{file}', [DownloadController::class, 'file'])
    ->whereNumber(['entitlement', 'file'])->middleware(['signed', 'throttle:30,1'])->name('download.file');

Route::match(['get', 'post'], '/payment/{gateway}/return/{outcome}', [PaymentController::class, 'return'])
    ->whereIn('outcome', ['success', 'fail', 'cancel'])->middleware('throttle:30,1')->name('payment.return');
Route::post('/payment/{gateway}/ipn', [PaymentController::class, 'ipn'])->middleware('throttle:60,1')->name('payment.ipn');
Route::get('/payment/test/{transaction}', [PaymentController::class, 'test'])->name('payment.test');
Route::post('/payment/test/{transaction}', [PaymentController::class, 'testSettle'])->name('payment.test.settle');

/*
| Reviews (buyers only by default, moderated) and questions on product pages.
*/
Route::get('/product/{product:slug}/reviews', [ReviewController::class, 'index'])->middleware('throttle:60,1')->name('reviews.index');
Route::get('/product/{product:slug}/questions', [ReviewController::class, 'questions'])->middleware('throttle:60,1')->name('questions.index');
Route::post('/product/{product:slug}/questions', [ReviewController::class, 'ask'])->middleware('throttle:5,1')->name('questions.store');

/*
| Content: blog, help center, support tickets. Static pages are the fallback route at the very end.
*/
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/category/{category:slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/{post:slug}', [BlogController::class, 'show'])->name('blog.show');

Route::get('/help', [HelpController::class, 'index'])->name('help.index');
Route::get('/help/search', [HelpController::class, 'search'])->middleware('throttle:60,1')->name('help.search');
Route::post('/help/article/{article}/feedback', [HelpController::class, 'feedback'])->whereNumber('article')->middleware('throttle:20,1')->name('help.feedback');
Route::get('/help/{category:slug}', [HelpController::class, 'category'])->name('help.category');
Route::get('/help/{category:slug}/{slug}', [HelpController::class, 'article'])->name('help.article');

Route::post('/waitlist/{product}', [WaitlistController::class, 'store'])->middleware('throttle:10,1')->name('waitlist.store');
Route::get('/social-proof', [SocialProofController::class, 'index'])->middleware('throttle:60,1')->name('social-proof');
Route::post('/popups/{popup}/{event}', [PopupController::class, 'track'])->whereNumber('popup')->whereIn('event', ['view', 'click', 'signup'])
    ->middleware('throttle:60,1')->name('popups.track');

Route::get('/support', [SupportController::class, 'create'])->name('support.create');
Route::post('/support', [SupportController::class, 'store'])->middleware('throttle:5,10')->name('support.store');
Route::get('/support/tickets/{ticket}', [SupportController::class, 'show'])->middleware('throttle:60,1')->name('support.show');
Route::post('/support/tickets/{ticket}/reply', [SupportController::class, 'reply'])->middleware('throttle:10,1')->name('support.reply');
Route::get('/support/tickets/{ticket}/files/{message}/{index}', [SupportController::class, 'attachment'])
    ->whereNumber(['message', 'index'])->middleware('throttle:30,1')->name('support.attachment');

/*
| Marketing: e-mail open pixel, tracked clicks, unsubscribe (signed links), newsletter double opt-in.
*/
Route::get('/m/o/{token}', [MarketingController::class, 'open'])->middleware('throttle:120,1')->name('marketing.open');
Route::get('/m/c/{token}', [MarketingController::class, 'click'])->middleware('throttle:120,1')->name('marketing.click');
Route::get('/m/l/{token}/{n}', [MarketingController::class, 'link'])->whereNumber('n')->middleware('throttle:120,1')->name('marketing.link');
Route::get('/m/unsubscribe/{user}/{channel}', [MarketingController::class, 'unsubscribeForm'])
    ->whereIn('channel', ['email', 'sms', 'whatsapp'])->middleware(['signed', 'throttle:30,1'])->name('marketing.unsubscribe');
Route::post('/m/unsubscribe/{user}/{channel}', [MarketingController::class, 'unsubscribe'])
    ->whereIn('channel', ['email', 'sms', 'whatsapp'])->middleware(['signed', 'throttle:30,1']);
Route::post('/subscribe', [MarketingController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.subscribe');
Route::get('/subscribe/confirm', [MarketingController::class, 'confirm'])->middleware(['signed', 'throttle:10,1'])->name('newsletter.confirm');

/*
| Courses. Free-preview lessons are open to everyone; the rest need an active purchase.
*/
Route::get('/learn/{product:slug}/{lesson}', [CourseController::class, 'lesson'])->whereNumber('lesson')->name('learn.lesson');
Route::get('/learn/{product:slug}/{lesson}/video', [CourseController::class, 'video'])
    ->whereNumber('lesson')->middleware(['signed', 'throttle:120,1'])->name('learn.video');
Route::get('/certificate/{certificate}', [CourseController::class, 'certificate'])->name('certificate.show');

/*
| Customer authentication: e-mail + password, Google, Facebook. No phone/OTP login.
*/
Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.store');
});

// Social login also works for signed-in customers (links another provider to the account).
Route::get('/auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])->whereIn('provider', ['google', 'facebook'])->name('social.redirect');
Route::get('/auth/{provider}/callback', [SocialLoginController::class, 'callback'])->whereIn('provider', ['google', 'facebook'])->name('social.callback');

Route::middleware('auth:web')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');

    Route::middleware('verified.when_required')->group(function () {
        Route::get('/learn/{product:slug}', [CourseController::class, 'start'])->name('learn.start');
        Route::post('/learn/{product:slug}/{lesson}/complete', [CourseController::class, 'complete'])->whereNumber('lesson')->name('learn.complete');
        Route::post('/product/{product:slug}/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1')->name('reviews.store');
        Route::post('/wishlist/{product}', [WishlistController::class, 'toggle'])->whereNumber('product')->middleware('throttle:60,1')->name('wishlist.toggle');

        // Affiliate program (customer side).
        Route::get('/affiliate', [AffiliateController::class, 'dashboard'])->name('affiliate.dashboard');
        Route::post('/affiliate/apply', [AffiliateController::class, 'apply'])->middleware('throttle:5,1')->name('affiliate.apply');
        Route::put('/affiliate/payout-details', [AffiliateController::class, 'payoutDetails'])->name('affiliate.payout-details');
        Route::post('/affiliate/payouts', [AffiliateController::class, 'requestPayout'])->middleware('throttle:5,1')->name('affiliate.payout');
    });

    /*
    | Customer dashboard
    */
    Route::prefix('account')->name('account.')->middleware('verified.when_required')->group(function () {
        Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
        Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
        Route::get('/orders/{order:number}', [AccountController::class, 'order'])->name('orders.show');
        Route::get('/downloads', [AccountController::class, 'downloads'])->name('downloads');
        Route::get('/licenses', [AccountController::class, 'licenses'])->name('licenses');
        Route::get('/courses', [CourseController::class, 'index'])->name('courses');
        Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist');
        Route::get('/tickets', [SupportController::class, 'index'])->name('tickets');
        Route::get('/gift-cards', [GiftCardController::class, 'index'])->name('gift-cards');
        Route::post('/gift-cards/{card}/send', [GiftCardController::class, 'send'])->whereNumber('card')->middleware('throttle:10,1')->name('gift-cards.send');
        Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
        Route::put('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::put('/password', [AccountController::class, 'updatePassword'])->name('password.update');
    });
});

/*
| Static pages (/about, /privacy-policy, ...). Fallback = only when no other route matched,
| so pages never hide a real route; unknown slugs go to the 404 handler (redirects + 404 log).
*/
// Products live at shebafile.com/{slug}. Registered after every other route, so it never hides one;
// a slug that is not a product is handed to the static page (or the 404 handler).
Route::get('/{slug}', [ProductController::class, 'show'])->where('slug', '[^/]+')->name('product.show');

Route::fallback([PageController::class, 'show']);
