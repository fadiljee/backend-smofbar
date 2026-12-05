<?php

namespace App\Filament\Resources\ProductionSurveyResource\Pages;

use App\Filament\Resources\ProductionSurveyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageProductionSurveys extends ManageRecords
{
    protected static string $resource = ProductionSurveyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
