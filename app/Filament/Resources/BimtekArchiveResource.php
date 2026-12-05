<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BimtekArchiveResource\Pages;
use App\Models\BimtekArchive;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class BimtekArchiveResource extends Resource
{
    protected static ?string $model = BimtekArchive::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|UnitEnum|null $navigationGroup = 'Pembinaan Sektoral (PSS)';

    protected static ?string $navigationLabel = 'Arsip Bimtek';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('pss') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\TextInput::make('title')->label('Judul')->required()->maxLength(200),
            Forms\Components\TextInput::make('url')->url()->maxLength(1000),
            Forms\Components\DatePicker::make('held_at')->label('Tanggal Pelaksanaan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('title')->label('Judul')->searchable(),
                Tables\Columns\TextColumn::make('held_at')->label('Tanggal')->date('d/m/Y'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBimtekArchives::route('/'),
        ];
    }
}
