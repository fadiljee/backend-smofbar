<?php

namespace App\Filament\Resources\DisciplineRecordResource\Pages;

use App\Filament\Resources\DisciplineRecordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDisciplineRecords extends ManageRecords
{
    protected static string $resource = DisciplineRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(function (array $data): array {
                $data['recorded_by'] = auth()->id();

                return $data;
            }),
        ];
    }
}
