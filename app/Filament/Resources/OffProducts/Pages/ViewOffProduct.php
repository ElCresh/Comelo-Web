<?php

namespace App\Filament\Resources\OffProducts\Pages;

use App\Filament\Resources\OffProducts\OffProductResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOffProduct extends ViewRecord
{
    protected static string $resource = OffProductResource::class;

    protected function getHeaderActions(): array
    {
        return OffProductResource::recordActions(redirectAfterForget: true);
    }
}
