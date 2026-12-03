<?php

declare(strict_types=1);

namespace App\Admin\Resources\CustomerPriceResource\Pages;

use App\Admin\Resources\CustomerPriceResource;
use Filament\Resources\Pages\CreateRecord;

final class CreateCustomerPrice extends CreateRecord
{
    protected static string $resource = CustomerPriceResource::class;
}
