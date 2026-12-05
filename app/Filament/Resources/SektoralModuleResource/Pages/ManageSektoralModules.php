<?php

namespace App\Filament\Resources\SektoralModuleResource\Pages;

use App\Filament\Resources\SektoralModuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSektoralModules extends ManageRecords
{
    protected static string $resource = SektoralModuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
