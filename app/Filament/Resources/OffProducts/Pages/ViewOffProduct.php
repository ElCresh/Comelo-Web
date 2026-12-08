<?php

namespace App\Filament\Resources\OffProducts\Pages;

use App\Domain\OpenFoodFacts\Lookup;
use App\Filament\Resources\OffProducts\OffProductResource;
use App\Models\OffProduct;
use Filament\Resources\Pages\ViewRecord;

class ViewOffProduct extends ViewRecord
{
    protected static string $resource = OffProductResource::class;

    /**
     * The product's name, as the lookups give it; the code when it has none.
     */
    public function getTitle(): string
    {
        /** @var OffProduct $product */
        $product = $this->getRecord();

        return Lookup::fields($product)['name'] ?? $product->barcode;
    }

    public function getSubheading(): ?string
    {
        /** @var OffProduct $product */
        $product = $this->getRecord();

        return $this->getTitle() === $product->barcode ? null : $product->barcode;
    }

    protected function getHeaderActions(): array
    {
        return OffProductResource::pageActions();
    }
}
