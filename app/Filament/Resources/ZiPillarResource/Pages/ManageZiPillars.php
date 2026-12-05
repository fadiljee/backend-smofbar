<?php

namespace App\Filament\Resources\ZiPillarResource\Pages;

use App\Filament\Resources\ZiPillarResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageZiPillars extends ManageRecords
{
    protected static string $resource = ZiPillarResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
