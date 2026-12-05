<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductionSurveyResource\Pages;
use App\Models\ProductionPillar;
use App\Models\ProductionSurvey;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductionSurveyResource extends Resource
{
    protected static ?string $model = ProductionSurvey::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'Produksi';

    protected static ?string $navigationLabel = 'Survei Produksi';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('produksi') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('pillar');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('production_pillar_id')
                ->label('Pilar')
                ->options(fn () => ProductionPillar::orderBy('sort_order')->pluck('name', 'id'))
                ->required(),
            Forms\Components\TextInput::make('code')->label('Kode')->maxLength(30),
            Forms\Components\TextInput::make('name')->label('Nama Survei')->required()->maxLength(200),
            Forms\Components\TextInput::make('url')->url()->maxLength(1000),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('pillar.name')->label('Pilar')->sortable(),
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Nama Survei')->searchable(),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageProductionSurveys::route('/'),
        ];
    }
}
