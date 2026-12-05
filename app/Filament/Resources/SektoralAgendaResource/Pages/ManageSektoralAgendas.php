<?php

namespace App\Filament\Resources\SektoralAgendaResource\Pages;

use App\Filament\Resources\SektoralAgendaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSektoralAgendas extends ManageRecords
{
    protected static string $resource = SektoralAgendaResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
