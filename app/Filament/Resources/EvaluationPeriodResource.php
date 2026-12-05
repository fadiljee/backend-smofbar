<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EvaluationPeriodResource\Pages;
use App\Models\EvaluationPeriod;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class EvaluationPeriodResource extends Resource
{
    protected static ?string $model = EvaluationPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'Evaluasi';

    protected static ?string $navigationLabel = 'Periode Evaluasi';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('evaluasi') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('name')->label('Nama Periode')->required()->maxLength(100),
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\DatePicker::make('opened_at')->label('Dibuka')->required(),
            Forms\Components\DatePicker::make('closed_at')->label('Ditutup'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Periode')->searchable(),
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('opened_at')->label('Dibuka')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('closed_at')->label('Ditutup')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('responses_count')->counts('responses')->label('Responden'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEvaluationPeriods::route('/'),
        ];
    }
}
