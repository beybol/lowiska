<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Lista zamówień — tylko do odczytu (zadanie 074, R123): bez akcji nagłówka i bez akcji wiersza.
 */
class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}
