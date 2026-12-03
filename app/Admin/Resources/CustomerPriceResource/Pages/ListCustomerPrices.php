<?php

declare(strict_types=1);

namespace App\Admin\Resources\CustomerPriceResource\Pages;

use App\Admin\Resources\CustomerPriceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListCustomerPrices extends ListRecords
{
    protected static string $resource = CustomerPriceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add a client price')];
    }
}
