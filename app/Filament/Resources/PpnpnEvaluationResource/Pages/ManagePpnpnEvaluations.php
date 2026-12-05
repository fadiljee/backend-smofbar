<?php

namespace App\Filament\Resources\PpnpnEvaluationResource\Pages;

use App\Filament\Resources\PpnpnEvaluationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePpnpnEvaluations extends ManageRecords
{
    protected static string $resource = PpnpnEvaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(function (array $data): array {
                $data['evaluator_id'] = auth()->id();

                return $data;
            }),
        ];
    }
}
