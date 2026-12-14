<?php

namespace App\Providers;

use App\Http\Responses\BaruLoginResponse;
use App\Policies\RolePolicy;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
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
