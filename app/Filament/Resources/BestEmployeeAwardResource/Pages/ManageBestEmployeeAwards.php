<?php

namespace App\Filament\Resources\BestEmployeeAwardResource\Pages;

use App\Filament\Resources\BestEmployeeAwardResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBestEmployeeAwards extends ManageRecords
{
    protected static string $resource = BestEmployeeAwardResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
