<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SektoralAgendaResource\Pages;
use App\Models\SektoralAgenda;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class SektoralAgendaResource extends Resource
{
    protected static ?string $model = SektoralAgenda::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = 'Pembinaan Sektoral (PSS)';

    protected static ?string $navigationLabel = 'Agenda Sektoral';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('pss') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('year')->label('Tahun')->numeric()->required()->default((int) date('Y')),
            Forms\Components\TextInput::make('series')->label('Seri')->numeric()->required(),
            Forms\Components\TextInput::make('title')->label('Judul')->required()->maxLength(200),
            Forms\Components\DateTimePicker::make('scheduled_at')->label('Jadwal'),
            Forms\Components\TextInput::make('zoom_url')->label('Link Zoom')->url()->maxLength(1000),
            Forms\Components\TextInput::make('attendance_url')->label('Link Daftar Hadir')->url()->maxLength(1000),
            Forms\Components\TextInput::make('certificate_url')->label('Link Sertifikat')->url()->maxLength(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('year')->label('Tahun')->sortable(),
                Tables\Columns\TextColumn::make('series')->label('Seri')->sortable(),
                Tables\Columns\TextColumn::make('title')->label('Judul')->searchable(),
                Tables\Columns\TextColumn::make('scheduled_at')->label('Jadwal')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSektoralAgendas::route('/'),
        ];
    }
}
