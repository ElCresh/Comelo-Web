<?php

namespace App\Providers\Filament;

use App\Http\Middleware\HideAdminPanel;
use App\Http\Middleware\SetWebLocale;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->colors([
                'primary' => Color::Amber,
            ])
            // The theme maps Filament's colours, fonts and surfaces to the Comelo tokens; the fonts ship with it.
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->font('Inter', provider: LocalFontProvider::class)
            ->serifFont('Lora', provider: LocalFontProvider::class)
            // Evening follows the person's appearance, like the site: "dark" is printed on <html>,
            // "system" follows the device with the site's script, "light" stays in daylight.
            ->darkMode(fn (): bool => self::appearance() === 'dark', isForced: true)
            // The wood bar and the binder tabs replace Filament's top bar and sidebar.
            ->topbar(false)
            ->navigation(false)
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): View => view('partials.appearance'))
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('filament.admin.bar'))
            ->renderHook(PanelsRenderHook::CONTENT_BEFORE, fn (): View => view('filament.admin.tabs'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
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
                DispatchServingFilamentEvent::class,
                SetWebLocale::class,
                HideAdminPanel::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private static function appearance(): string
    {
        return auth()->user()?->appearance ?? 'system';
    }
}
