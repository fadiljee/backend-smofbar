<?php

namespace App\Filament\Resources\BimtekArchiveResource\Pages;

use App\Filament\Resources\BimtekArchiveResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBimtekArchives extends ManageRecords
{
    protected static string $resource = BimtekArchiveResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
