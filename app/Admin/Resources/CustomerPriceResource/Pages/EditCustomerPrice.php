<?php

declare(strict_types=1);

namespace App\Admin\Resources\CustomerPriceResource\Pages;

use App\Admin\Resources\CustomerPriceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

final class EditCustomerPrice extends EditRecord
{
    protected static string $resource = CustomerPriceResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
