<?php

namespace App\Filament\Support;

use App\Filament\Pages\Reports;
use App\Filament\Pages\Settings;
use App\Filament\Pages\System\SystemTools;
use App\Filament\Resources as R;

/**
 * Where every admin screen sits in the sidebar, in one place: group, order, and the parent it is nested under
 * (a sub-menu). Screens read it through the PlacedInNavigation trait.
 */
class AdminNavigation
{
    /** Sidebar groups, in order. */
    public const GROUPS = ['sales', 'catalog', 'customers', 'marketing', 'channels', 'affiliates', 'content', 'reports', 'seo', 'settings', 'system'];

    /** @return array<class-string, array{0: string, 1: int, 2?: class-string|null}> class => [group, sort, parent] */
    public static function map(): array
    {
        return [
            // Sales: everything about orders and what was sold.
            R\Orders\OrderResource::class => ['sales', 1],
            R\AbandonedCarts\AbandonedCartResource::class => ['sales', 2],
            R\Licenses\LicenseResource::class => ['sales', 3],
            R\GiftCards\GiftCardResource::class => ['sales', 4],

            // Catalog: products and what hangs off them.
            R\Products\ProductResource::class => ['catalog', 1],
            R\Categories\CategoryResource::class => ['catalog', 2, R\Products\ProductResource::class],
            R\Tags\TagResource::class => ['catalog', 3, R\Products\ProductResource::class],
            R\WaitlistEntries\WaitlistEntryResource::class => ['catalog', 4, R\Products\ProductResource::class],
            R\Reviews\ReviewResource::class => ['catalog', 10],
            R\ProductQuestions\ProductQuestionResource::class => ['catalog', 11, R\Reviews\ReviewResource::class],

            // Customers: accounts and support.
            R\Users\UserResource::class => ['customers', 1],
            R\Tickets\TicketResource::class => ['customers', 2],
            R\BlocklistEntries\BlocklistEntryResource::class => ['customers', 3],

            // Marketing: what to send, to whom, and offers.
            R\Campaigns\CampaignResource::class => ['marketing', 1],
            R\Automations\AutomationResource::class => ['marketing', 2],
            R\Segments\SegmentResource::class => ['marketing', 3],
            R\MessageTemplates\MessageTemplateResource::class => ['marketing', 4],
            R\Coupons\CouponResource::class => ['marketing', 5],
            R\Popups\PopupResource::class => ['marketing', 6],
            Settings\MarketingSettings::class => ['marketing', 9],

            // Channels: e-mail, SMS and WhatsApp together.
            Reports\ChannelReportsPage::class => ['channels', 0],
            R\MarketingMessages\MarketingMessageResource::class => ['channels', 1],
            Settings\MailSettings::class => ['channels', 2],
            R\EmailTemplates\EmailTemplateResource::class => ['channels', 2, Settings\MailSettings::class],
            R\EmailLogs\EmailLogResource::class => ['channels', 2, Settings\MailSettings::class],
            R\SmsMessages\SmsMessageResource::class => ['channels', 10],
            R\SmsDevices\SmsDeviceResource::class => ['channels', 11, R\SmsMessages\SmsMessageResource::class],
            R\SmsInbox\SmsInboxResource::class => ['channels', 12, R\SmsMessages\SmsMessageResource::class],
            R\SmsOptouts\SmsOptoutResource::class => ['channels', 13, R\SmsMessages\SmsMessageResource::class],
            Settings\OutreachSettings::class => ['channels', 14, R\SmsMessages\SmsMessageResource::class],

            // Affiliates.
            R\Affiliates\AffiliateResource::class => ['affiliates', 1],
            R\AffiliateCommissions\AffiliateCommissionResource::class => ['affiliates', 2],
            R\AffiliatePayouts\AffiliatePayoutResource::class => ['affiliates', 3],
            Settings\AffiliateSettings::class => ['affiliates', 4],

            // Content: pages, menus, blog and help center.
            R\Pages\PageResource::class => ['content', 1],
            R\Menus\MenuResource::class => ['content', 2],
            R\Posts\PostResource::class => ['content', 3],
            R\PostCategories\PostCategoryResource::class => ['content', 4, R\Posts\PostResource::class],
            R\HelpArticles\HelpArticleResource::class => ['content', 5],
            R\HelpCategories\HelpCategoryResource::class => ['content', 6, R\HelpArticles\HelpArticleResource::class],

            // Reports.
            Reports\SalesReportPage::class => ['reports', 1],
            Reports\AnalyticsPage::class => ['reports', 2],

            // SEO and tracking.
            Settings\SeoSettings::class => ['seo', 1],
            R\Redirects\RedirectResource::class => ['seo', 2],
            R\NotFoundLogs\NotFoundLogResource::class => ['seo', 3],
            Settings\TrackingSettings::class => ['seo', 4],
            R\TrackingEvents\TrackingEventResource::class => ['seo', 5],

            // Settings: store-wide options.
            Settings\GeneralSettings::class => ['settings', 1],
            Settings\LocaleSettings::class => ['settings', 2],
            Settings\AppearanceSettings::class => ['settings', 2],
            R\Currencies\CurrencyResource::class => ['settings', 3, Settings\LocaleSettings::class],
            Settings\FeatureSettings::class => ['settings', 4],
            Settings\PaymentSettings::class => ['settings', 5],
            Settings\CheckoutSettings::class => ['settings', 6],
            Settings\InvoiceSettings::class => ['settings', 7, Settings\CheckoutSettings::class],
            Settings\DeliverySettings::class => ['settings', 8],
            Settings\CourseSettings::class => ['settings', 9],
            Settings\AuthSettings::class => ['settings', 10],
            Settings\ReviewSettings::class => ['settings', 11],
            Settings\SupportSettings::class => ['settings', 12],
            Settings\GiftCardSettings::class => ['settings', 13],
            Settings\SocialProofSettings::class => ['settings', 14],
            Settings\SecuritySettings::class => ['settings', 15],

            // System: staff, security, integrations, maintenance.
            R\Roles\RoleResource::class => ['system', 1],
            R\Activities\ActivityResource::class => ['system', 2],
            R\ApiTokens\ApiTokenResource::class => ['system', 3],
            R\Webhooks\WebhookResource::class => ['system', 4],
            SystemTools::class => ['system', 5],
        ];
    }

    /** @return array{0: string, 1: int, 2?: class-string|null}|null */
    public static function for(string $class): ?array
    {
        return static::map()[$class] ?? null;
    }
}
