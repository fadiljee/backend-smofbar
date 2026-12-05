<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\ScopedToAdminTeams;
use App\Filament\Resources\LinkResource\Pages;
use App\Models\Link;
use App\Models\Team;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class LinkResource extends Resource
{
    use ScopedToAdminTeams;

    protected static ?string $model = Link::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-link';

    protected static string|UnitEnum|null $navigationGroup = 'Konten Tim';

    protected static ?string $navigationLabel = 'Tautan';

    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageAnything() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('team_id')
                ->label('Tim')
                ->options(fn () => auth()->user()->is_super_admin
                    ? Team::orderBy('sort_order')->pluck('name', 'id')
                    : Team::whereIn('code', auth()->user()->adminTeamCodes())->orderBy('sort_order')->pluck('name', 'id'))
                ->disabled(fn (?Link $record) => $record !== null && ! auth()->user()->is_super_admin)
                ->required(),
            Forms\Components\TextInput::make('section')->required()->maxLength(60),
            Forms\Components\TextInput::make('title')->required()->maxLength(150),
            Forms\Components\TextInput::make('description')->maxLength(255),
            Forms\Components\TextInput::make('url')->url()->required()->maxLength(1000),
            Forms\Components\TextInput::make('icon')->maxLength(40),
            Forms\Components\TextInput::make('badge')->maxLength(30),
            Forms\Components\TextInput::make('sort_order')->numeric()->default(0),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('team.name')->label('Tim')->sortable(),
                Tables\Columns\TextColumn::make('section')->searchable(),
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('sort_order')->sortable(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLinks::route('/'),
        ];
    }
}
