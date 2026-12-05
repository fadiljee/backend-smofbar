<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EvaluationResponseResource\Pages;
use App\Models\EvaluationResponse;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class EvaluationResponseResource extends Resource
{
    protected static ?string $model = EvaluationResponse::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'Evaluasi';

    protected static ?string $navigationLabel = 'Responden Evaluasi';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('evaluasi') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['period', 'user.employee']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('period.name')->label('Periode')->sortable(),
                Tables\Columns\TextColumn::make('user.employee.name')->label('Pegawai')->default('Anonim')->searchable(),
                Tables\Columns\TextColumn::make('access')->label('Akses'),
                Tables\Columns\TextColumn::make('display')->label('Tampilan'),
                Tables\Columns\TextColumn::make('ease')->label('Kemudahan'),
                Tables\Columns\TextColumn::make('editing')->label('Editing'),
                Tables\Columns\TextColumn::make('features')->label('Fitur'),
                Tables\Columns\TextColumn::make('comment')->label('Komentar')->limit(40),
                Tables\Columns\TextColumn::make('created_at')->label('Waktu')->dateTime('d/m/Y H:i'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEvaluationResponses::route('/'),
        ];
    }
}
