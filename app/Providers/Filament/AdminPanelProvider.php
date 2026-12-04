<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\Admin\SetAdminLocale;
use App\Notifications\Auth\AdminSignInCode;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Admin panel (Filament 5) at /admin (ADMIN_PATH).
 *
 * - Own auth guard (`admin`): signing in on the storefront never opens the panel.
 * - Two-factor authentication is required for every staff account: an
 *   authenticator app (with recovery codes) or a code by e-mail. Staff without
 *   2FA are sent to set it up right after their first sign-in.
 * - Who sees what is decided by roles & permissions (Users → Roles).
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path(config('shebafile.admin_path', 'admin'))
            ->authGuard('admin')
            ->login()
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->brandName('ShebaFile'),
                EmailAuthentication::make()->codeNotification(AdminSignInCode::class),
            ], isRequired: true)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->brandName('ShebaFile')
            ->brandLogo(asset('brand/shebafile-logo.webp'))
            ->brandLogoHeight('2.1rem')
            ->favicon(asset('favicon.ico'))
            ->colors([
                'primary' => Color::hex(config('shebafile.brand.royal_purple')),
                'info' => Color::hex(config('shebafile.brand.deep_violet')),
                'gray' => Color::Slate,
            ])
            ->font(config('shebafile.fonts.admin', 'Inter'), provider: GoogleFontProvider::class)
            // Narrow, deep-coloured sidebar so the content area gets the width.
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin.theme'))
            ->maxContentWidth('full')
            ->unsavedChangesAlerts()
            ->databaseTransactions()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups([
                'catalog' => NavigationGroup::make(fn () => __('admin.nav.catalog')),
                'sales' => NavigationGroup::make(fn () => __('admin.nav.sales')),
                'support' => NavigationGroup::make(fn () => __('admin.nav.support')),
                'marketing' => NavigationGroup::make(fn () => __('admin.nav.marketing')),
                'content' => NavigationGroup::make(fn () => __('admin.nav.content')),
                'people' => NavigationGroup::make(fn () => __('admin.nav.people')),
                'settings' => NavigationGroup::make(fn () => __('admin.nav.settings'))->collapsed(),
                'system' => NavigationGroup::make(fn () => __('admin.nav.system'))->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('view_site')
                    ->label(fn () => __('admin.nav.view_site'))
                    ->url('/', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-globe-alt')
                    ->sort(100),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([AccountWidget::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent: also runs on Livewire updates, so the language never flips mid-page.
            ->middleware([SetAdminLocale::class], isPersistent: true)
            ->authMiddleware([Authenticate::class]);
    }
}
