<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetIndonesianLocale;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class BaruPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('baru')
            ->path('baru')
            ->login(Login::class)
            ->brandName('Al-Barkat ERP')
            ->brandLogo(fn () => view('filament.brand-logo'))
            ->brandLogoHeight('2.25rem')
            ->font('Plus Jakarta Sans')
            ->darkMode(false)
            ->defaultThemeMode(ThemeMode::Light)
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): HtmlString => new HtmlString(
                    '<script>document.documentElement.classList.remove("dark");</script>' .
                    '<link rel="preconnect" href="https://fonts.googleapis.com">' .
                    '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' .
                    '<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">'
                )
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn () => view('filament.sidebar-logout')
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.print-helper')
            )
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->colors([
                'primary' => [
                    50 => '#ecfdf5',
                    100 => '#d1fae5',
                    200 => '#a7f3d0',
                    300 => '#6ee7b7',
                    400 => '#34d399',
                    500 => '#14634a',
                    600 => '#0f513c',
                    700 => '#0b3d2d',
                    800 => '#082f23',
                    900 => '#06241b',
                    950 => '#031610',
                ],
                'warning' => [
                    50 => '#fdf8ec',
                    100 => '#f9ecc9',
                    200 => '#f2d68d',
                    300 => '#e7bb53',
                    400 => '#d8a02c',
                    500 => '#b87d14',
                    600 => '#925e0a',
                    700 => '#724607',
                    800 => '#5a3609',
                    900 => '#492c0a',
                    950 => '#2b1704',
                ],
                'danger' => Color::Rose,
                'info' => Color::Teal,
                'gray' => Color::Stone,
            ])
            ->navigationGroups([
                NavigationGroup::make('Penjualan'),
                NavigationGroup::make('Pembelian'),
                NavigationGroup::make('Gudang'),
                NavigationGroup::make('Keuangan'),
                NavigationGroup::make('Administrasi'),
                NavigationGroup::make('Pengaturan'),
            ])
            ->databaseNotifications()
            ->databaseNotificationsPollingInterval('30s')
            ->viteTheme('resources/css/filament/baru/theme.css')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup('Pengaturan')
                    ->navigationLabel('Hak Akses')
                    ->navigationSort(99),
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                SetIndonesianLocale::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
