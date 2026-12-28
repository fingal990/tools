<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class AdminQuickActions extends Widget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.admin-quick-actions';
}
