<?php

namespace App\Filament\Resources\ZiEvidenceResource\Pages;

use App\Filament\Resources\ZiEvidenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageZiEvidences extends ManageRecords
{
    protected static string $resource = ZiEvidenceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
