<?php

namespace App\Filament\Widgets;

use App\Models\Announcement;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

class ActiveAnnouncementsWidget extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.active-announcements-widget';

    protected int | string | array $columnSpan = 'full';

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return Announcement::active()->exists();
    }

    /**
     * @return Collection<int, Announcement>
     */
    public function getAnnouncements(): Collection
    {
        return Announcement::active()->latest()->get();
    }
}
