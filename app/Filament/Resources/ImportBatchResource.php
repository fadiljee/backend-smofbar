<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ImportBatchResource\Pages;
use App\Models\ImportBatch;
use App\Services\EmployeeImporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ImportBatchResource extends Resource
{
    protected static ?string $model = ImportBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Impor Pegawai (CSV)';

    public static function canViewAny(): bool
    {
        return auth()->user()?->is_super_admin ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\FileUpload::make('file_path')
                ->label('File CSV Pegawai')
                ->disk('local')
                ->directory('private/imports')
                ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('filename')->label('File')->searchable(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('total_rows')->label('Total'),
                Tables\Columns\TextColumn::make('new_count')->label('Baru'),
                Tables\Columns\TextColumn::make('updated_count')->label('Diperbarui'),
                Tables\Columns\TextColumn::make('error_count')->label('Error')->color(fn (int $state) => $state > 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('missing_count')->label('Hilang'),
                Tables\Columns\TextColumn::make('applied_at')->label('Diterapkan')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('apply')
                    ->label('Setujui & Terapkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (ImportBatch $record): bool => $record->status === 'previewed' && $record->error_count === 0)
                    ->action(function (ImportBatch $record, EmployeeImporter $importer): void {
                        $importer->apply($record);
                        Notification::make()->title('Impor pegawai berhasil diterapkan')->success()->send();
                    }),
                Action::make('downloadCredentials')
                    ->label('Unduh Kredensial (1x)')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('warning')
                    ->visible(fn (ImportBatch $record): bool => (bool) $record->credentials_path && ! $record->credentials_downloaded_at)
                    ->action(fn (ImportBatch $record, EmployeeImporter $importer) => $importer->downloadCredentials($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageImportBatches::route('/'),
        ];
    }
}
