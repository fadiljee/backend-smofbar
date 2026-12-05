<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BestEmployeeAwardResource\Pages;
use App\Models\BestEmployeeAward;
use App\Models\Employee;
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

class BestEmployeeAwardResource extends Resource
{
    protected static ?string $model = BestEmployeeAward::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-trophy';

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?string $navigationLabel = 'Pegawai Teladan';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('sdm') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('employee_id')
                ->label('Pegawai')
                ->options(fn () => Employee::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required(),
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\Select::make('quarter')->label('Triwulan')->options([
                1 => 'Triwulan I',
                2 => 'Triwulan II',
                3 => 'Triwulan III',
                4 => 'Triwulan IV',
            ])->required(),
            Forms\Components\TextInput::make('score')->label('Nilai')->numeric(),
            Forms\Components\TextInput::make('rank')->label('Peringkat')->numeric(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')->label('Pegawai')->searchable(),
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('quarter')->label('TW'),
                Tables\Columns\TextColumn::make('score')->label('Nilai'),
                Tables\Columns\TextColumn::make('rank')->label('Peringkat'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBestEmployeeAwards::route('/'),
        ];
    }
}
