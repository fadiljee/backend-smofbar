<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ZiEvidenceResource\Pages;
use App\Models\ZiEvidence;
use App\Models\ZiPillar;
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

class ZiEvidenceResource extends Resource
{
    protected static ?string $model = ZiEvidence::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'RB & Zona Integritas';

    protected static ?string $navigationLabel = 'Bukti Dukung ZI';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('rb') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('pillar');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('zi_pillar_id')
                ->label('Pilar ZI')
                ->options(fn () => ZiPillar::orderBy('sort_order')->pluck('name', 'id'))
                ->required(),
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\TextInput::make('title')->label('Judul Bukti')->required()->maxLength(200),
            Forms\Components\TextInput::make('url')->url()->maxLength(1000),
            Forms\Components\Select::make('status')->options([
                'draft' => 'Draft',
                'review' => 'Review',
                'final' => 'Final',
            ])->required()->default('draft'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('pillar.name')->label('Pilar')->sortable(),
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('title')->label('Judul')->searchable(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageZiEvidences::route('/'),
        ];
    }
}
