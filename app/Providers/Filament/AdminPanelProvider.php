<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\Filament\UseTenantAsCurrentTeam;
use App\Models\Team;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // /admin after the switch-over; /manage next to Nova when ADMIN_PANEL=nova
            ->path(config('admin.panel') === 'nova' ? 'manage' : 'admin')
            ->login(Login::class)
            // The site's look: its logo, blue buttons, Nunito, light pages (dark mode stays available)
            ->brandName('Danube Art Master')
            ->brandLogo(asset('images/admin/dam-logo.png'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('images/admin/favicon.ico'))
            ->colors([
                'primary' => Color::Blue,
                'info' => Color::Sky,
                'gray' => Color::Slate,
            ])
            ->font('Nunito')
            ->defaultThemeMode(ThemeMode::Light)
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('filament.auth.login-aside'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => view('filament.auth.login-badge'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => new HtmlString(
                '<a class="dam-back-to-site" href="'.e(config('app.frontend_url')).'">&larr; Back to the site</a>'
            ))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="stylesheet" href="'.asset('css/admin-theme.css').'?v='.@filemtime(public_path('css/admin-theme.css')).'">'
            ))
            ->tenant(Team::class, slugAttribute: 'link')
            ->tenantMiddleware([
                UseTenantAsCurrentTeam::class,
            ], isPersistent: true)
            ->databaseNotifications()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->sidebarCollapsibleOnDesktop()
            // Most used first: running the contest, then people, then the site's pages
            ->navigationGroups([
                NavigationGroup::make('Contest'),
                NavigationGroup::make('People'),
                NavigationGroup::make('Site content'),
                // The texts of each page of the site: a long list, folded until needed
                NavigationGroup::make('Site pages')->collapsed(),
                NavigationGroup::make('Settings'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->userMenuItems([
                // Back to the public site of the country being managed
                Action::make('site')
                    ->label('Open the site')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn () => rtrim(config('app.frontend_url'), '/').'/'.(Filament::getTenant()?->link ?? ''), shouldOpenInNewTab: true),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
