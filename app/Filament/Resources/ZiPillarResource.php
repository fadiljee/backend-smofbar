<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ZiPillarResource\Pages;
use App\Models\ZiPillar;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class ZiPillarResource extends Resource
{
    protected static ?string $model = ZiPillar::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'RB & Zona Integritas';

    protected static ?string $navigationLabel = 'Pilar ZI';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('rb') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('type')->label('Komponen')->options([
                'pemenuhan' => 'Pemenuhan',
                'reform' => 'Reform',
            ])->required(),
            Forms\Components\TextInput::make('name')->label('Nama Pilar')->required()->maxLength(150),
            Forms\Components\TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('type')->label('Komponen')->badge(),
                Tables\Columns\TextColumn::make('name')->label('Pilar')->searchable(),
                Tables\Columns\TextColumn::make('evidences_count')->counts('evidences')->label('Bukti Dukung'),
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
            'index' => Pages\ManageZiPillars::route('/'),
        ];
    }
}
