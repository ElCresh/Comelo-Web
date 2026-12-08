<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OffProducts\OffProductResource;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The panel has no overview of its own: its entry address leads to the Open Food Facts products.
 */
class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        $this->redirect(OffProductResource::getUrl(), navigate: false);
    }
}
