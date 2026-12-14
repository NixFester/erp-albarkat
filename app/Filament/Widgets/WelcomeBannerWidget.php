<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Support\BranchScope;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class WelcomeBannerWidget extends Widget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 0;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.welcome-banner-widget';

    /**
     * @return array<string, string>
     */
    public function getBannerData(): array
    {
        $user = Auth::user();
        $role = $user?->role;

        [$ctaLabel, $ctaUrl] = match ($role) {
            'admin_gudang' => ['Buka Master Karpet', ProductResource::getUrl()],
            'admin_acc' => ['Buka Uang Masuk', InvoicePaymentResource::getUrl()],
            default => ['+ Buat Invoice Baru', InvoiceResource::getUrl('create')],
        };

        return [
            'user_name' => $user?->name ?? 'Pengguna',
            'role_label' => BranchScope::roleLabel($role),
            'store_name' => $user?->store?->name ?? 'Kantor Pusat',
            'today_date' => now()->translatedFormat('l, d F Y'),
            'cta_label' => $ctaLabel,
            'cta_url' => $ctaUrl,
        ];
    }
}
