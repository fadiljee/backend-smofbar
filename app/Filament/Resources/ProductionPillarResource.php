<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductionPillarResource\Pages;
use App\Models\ProductionPillar;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class ProductionPillarResource extends Resource
{
    protected static ?string $model = ProductionPillar::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = 'Produksi';

    protected static ?string $navigationLabel = 'Pilar Produksi';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('produksi') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('name')->label('Nama Pilar')->required()->maxLength(100),
            Forms\Components\TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Pilar')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('surveys_count')->counts('surveys')->label('Survei'),
                Tables\Columns\TextColumn::make('sort_order')->label('Urutan')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageProductionPillars::route('/'),
        ];
    }
}
