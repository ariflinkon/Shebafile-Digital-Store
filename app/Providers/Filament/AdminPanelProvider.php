<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Support\AdminNavigation;
use App\Http\Middleware\Admin\SetAdminLocale;
use App\Notifications\Auth\AdminSignInCode;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Enums\DatabaseNotificationsPosition;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\FontProviders\LocalFontProvider;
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
            ->brandName('ShebaFile Admin')
            // White logo + "ShebaFile Admin" on the dark sidebar; the normal logo on the sign-in pages.
            ->brandLogo(fn () => view('filament.admin.logo'))
            ->brandLogoHeight('auto')
            ->favicon(asset('favicon.ico'))
            ->colors([
                // Exact brand shades (Color::hex would re-scale them): 600 = Royal Purple #771095, the storefront button colour.
                'primary' => [
                    50 => 'oklch(0.975 0.012 314)', 100 => 'oklch(0.931 0.028 313)', 200 => 'oklch(0.861 0.071 315)',
                    300 => 'oklch(0.775 0.137 315)', 400 => 'oklch(0.636 0.237 317)', 500 => 'oklch(0.517 0.237 316)',
                    600 => 'oklch(0.428 0.198 316)', 700 => 'oklch(0.364 0.167 316)', 800 => 'oklch(0.310 0.139 316)',
                    900 => 'oklch(0.251 0.109 316)', 950 => 'oklch(0.190 0.080 316)',
                ],
                // 600 = Deep Violet #402B99.
                'info' => [
                    50 => 'oklch(0.970 0.015 284)', 100 => 'oklch(0.935 0.033 284)', 200 => 'oklch(0.870 0.070 284)',
                    300 => 'oklch(0.780 0.110 284)', 400 => 'oklch(0.640 0.160 284)', 500 => 'oklch(0.520 0.180 284)',
                    600 => 'oklch(0.389 0.169 284)', 700 => 'oklch(0.330 0.145 284)', 800 => 'oklch(0.280 0.120 284)',
                    900 => 'oklch(0.235 0.100 284)', 950 => 'oklch(0.180 0.075 284)',
                ],
                // Neutral greys with the storefront's faint violet tint (ink #1B1356, text #3E3863, muted #6E6893, lines #E3DFEE).
                'gray' => [
                    50 => 'oklch(0.975 0.006 295)',
                    100 => 'oklch(0.952 0.010 295)',
                    200 => 'oklch(0.912 0.016 295)',
                    300 => 'oklch(0.850 0.022 295)',
                    400 => 'oklch(0.700 0.035 292)',
                    500 => 'oklch(0.545 0.050 290)',
                    600 => 'oklch(0.455 0.058 288)',
                    700 => 'oklch(0.370 0.065 286)',
                    800 => 'oklch(0.290 0.075 284)',
                    900 => 'oklch(0.225 0.085 282)',
                    950 => 'oklch(0.160 0.065 282)',
                ],
                'success' => Color::hex('#13804A'),
                'danger' => Color::hex('#D3263F'),
            ])
            // Same type as the storefront (Plus Jakarta Sans + Anek Bangla), served from our own server: no Google request.
            ->font('Plus Jakarta Sans', url: '/store/fonts/fonts.css', provider: LocalFontProvider::class,
                preload: ['/store/fonts/plus-jakarta-sans-latin.woff2'])
            // Narrow, deep-coloured sidebar from the top of the page down, so the content area gets the width.
            // Search stays in the sidebar; a slim top bar on the right holds the notifications bell and the profile menu.
            ->topbar()
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->userMenu(position: UserMenuPosition::Topbar)
            ->sidebarWidth('15.5rem')
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications(position: DatabaseNotificationsPosition::Topbar)
            ->databaseNotificationsPolling('60s')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin.theme'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin.sidebar-width'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.admin.sidebar-resizer'))
            // Moving between admin pages swaps only the content (no full reload).
            ->spa()
            ->maxContentWidth('full')
            ->unsavedChangesAlerts()
            ->databaseTransactions()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups(collect(AdminNavigation::GROUPS)
                ->mapWithKeys(fn (string $group) => [$group => NavigationGroup::make(fn () => __('admin.nav.'.$group))
                    ->collapsed(in_array($group, ['settings', 'system', 'seo'], true))])
                ->all())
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
