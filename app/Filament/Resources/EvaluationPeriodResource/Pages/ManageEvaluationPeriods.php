<?php

namespace App\Filament\Resources\EvaluationPeriodResource\Pages;

use App\Filament\Resources\EvaluationPeriodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEvaluationPeriods extends ManageRecords
{
    protected static string $resource = EvaluationPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
