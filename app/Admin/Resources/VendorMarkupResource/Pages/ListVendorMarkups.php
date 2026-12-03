<?php

declare(strict_types=1);

namespace App\Admin\Resources\VendorMarkupResource\Pages;

use App\Admin\Resources\VendorMarkupResource;
use Filament\Resources\Pages\ListRecords;

final class ListVendorMarkups extends ListRecords
{
    protected static string $resource = VendorMarkupResource::class;
}
