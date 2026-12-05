<?php

namespace App\Filament\Resources\ImportBatchResource\Pages;

use App\Filament\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Services\EmployeeImporter;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageImportBatches extends ManageRecords
{
    protected static string $resource = ImportBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Unggah CSV Pegawai')
                ->mutateDataUsing(function (array $data): array {
                    $path = $data['file_path'];
                    $data['user_id'] = auth()->id();
                    $data['filename'] = basename($path);
                    $data['file_hash'] = hash_file('sha256', Storage::path($path));
                    $data['status'] = 'previewed';

                    return $data;
                })
                ->after(function (ImportBatch $record): void {
                    $summary = app(EmployeeImporter::class)->preview($record);
                    Notification::make()
                        ->title('Pratinjau CSV selesai')
                        ->body("Total: {$summary['total']} | Baru: {$summary['new']} | Update: {$summary['update']} | Error: ".count($summary['errors']).' | Hilang: '.count($summary['missing']))
                        ->status(count($summary['errors']) > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
