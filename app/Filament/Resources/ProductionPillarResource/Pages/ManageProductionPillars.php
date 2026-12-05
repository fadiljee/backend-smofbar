<?php

namespace App\Filament\Resources\ProductionPillarResource\Pages;

use App\Filament\Resources\ProductionPillarResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProductionPillars extends ManageRecords
{
    protected static string $resource = ProductionPillarResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
