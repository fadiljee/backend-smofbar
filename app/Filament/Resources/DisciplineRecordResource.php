<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DisciplineRecordResource\Pages;
use App\Models\DisciplineRecord;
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

class DisciplineRecordResource extends Resource
{
    protected static ?string $model = DisciplineRecord::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?string $navigationLabel = 'Catatan KJK';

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
            Forms\Components\DatePicker::make('period')->label('Tanggal / Periode')->required(),
            Forms\Components\Select::make('type')->label('Jenis')->options([
                'terlambat' => 'Terlambat',
                'tidak_hadir' => 'Tidak Hadir',
                'pulang_cepat' => 'Pulang Cepat',
                'lainnya' => 'Lainnya',
            ])->required(),
            Forms\Components\TextInput::make('minutes')->label('Menit')->numeric()->default(0),
            Forms\Components\Textarea::make('notes')->label('Catatan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('period', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')->label('Pegawai')->searchable(),
                Tables\Columns\TextColumn::make('period')->label('Periode')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('type')->label('Jenis')->badge(),
                Tables\Columns\TextColumn::make('minutes')->label('Menit'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDisciplineRecords::route('/'),
        ];
    }
}
