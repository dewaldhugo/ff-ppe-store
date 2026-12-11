<?php

declare(strict_types=1);

namespace App\Admin\Resources\ProductSeoMetaResource\Pages;

use App\Admin\Resources\ProductSeoMetaResource;
use Filament\Resources\Pages\ListRecords;

final class ListProductSeoMeta extends ListRecords
{
    protected static string $resource = ProductSeoMetaResource::class;
}
