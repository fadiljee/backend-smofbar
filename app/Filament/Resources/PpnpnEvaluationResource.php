<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PpnpnEvaluationResource\Pages;
use App\Models\Employee;
use App\Models\PpnpnEvaluation;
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

class PpnpnEvaluationResource extends Resource
{
    protected static ?string $model = PpnpnEvaluation::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?string $navigationLabel = 'Evaluasi PPNPN';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('sdm') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee', 'evaluator.employee']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('employee_id')
                ->label('Pegawai PPNPN')
                ->options(fn () => Employee::where('is_active', true)->where('status', 'ppnpn')->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required(),
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\Select::make('semester')->options([
                1 => 'Semester 1',
                2 => 'Semester 2',
            ])->required(),
            Forms\Components\KeyValue::make('scores')->label('Rincian Nilai')->required(),
            Forms\Components\TextInput::make('final_score')->label('Nilai Akhir')->numeric(),
            Forms\Components\Textarea::make('notes')->label('Catatan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')->label('Pegawai')->searchable(),
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('semester')->label('Semester'),
                Tables\Columns\TextColumn::make('final_score')->label('Nilai Akhir'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePpnpnEvaluations::route('/'),
        ];
    }
}
