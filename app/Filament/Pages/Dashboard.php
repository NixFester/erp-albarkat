<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ActiveAnnouncementsWidget;
use App\Filament\Widgets\DailyOverviewStatsWidget;
use App\Filament\Widgets\SuperAdminOversightWidget;
use App\Filament\Widgets\WelcomeBannerWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Beranda';

    protected static ?string $navigationLabel = 'Beranda';

    public function getWidgets(): array
    {
        return [
            WelcomeBannerWidget::class,
            ActiveAnnouncementsWidget::class,
            DailyOverviewStatsWidget::class,
            SuperAdminOversightWidget::class,
        ];
    }
}
