<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActiveAndRememberSession;
use App\Http\Middleware\SetIndonesianLocale;
use App\Http\Responses\BaruLoginResponse;
use App\Policies\RolePolicy;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LoginResponse::class, BaruLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Role::class, RolePolicy::class);

        Password::defaults(fn () => Password::min(1));

        $kernel = app(HttpKernel::class);
        if (method_exists($kernel, 'addToMiddlewarePriorityBefore')) {
            $kernel->addToMiddlewarePriorityBefore(
                AuthenticatesRequests::class,
                EnsureActiveAndRememberSession::class,
            );
        }

        // Filament v5 has no panel-level `->locale()`; its built-in UI strings follow
        // `app()->getLocale()`. The `/baru` panel middleware already forces `id`, but
        // Livewire update requests (modals, pagination, filters) hit the global
        // `/livewire/update` route, so the locale has to be re-applied there as well.
        Livewire::addPersistentMiddleware(SetIndonesianLocale::class);

        DatePicker::configureUsing(function (DatePicker $picker): void {
            $picker
                ->native(false)
                ->displayFormat('d/m/Y')
                ->locale('id')
                ->timezone('Asia/Jakarta')
                ->closeOnDateSelection();
        });

        Table::configureUsing(function (Table $table): void {
            $table
                ->filtersLayout(FiltersLayout::AboveContent)
                ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->deferFilters(false)
                ->searchPlaceholder('Cari data...')
                ->searchDebounce('350ms');
        });
    }
}
