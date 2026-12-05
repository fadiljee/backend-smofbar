<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SektoralModuleResource\Pages;
use App\Models\SektoralModule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use UnitEnum;

class SektoralModuleResource extends Resource
{
    protected static ?string $model = SektoralModule::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'Pembinaan Sektoral (PSS)';

    protected static ?string $navigationLabel = 'Modul Sektoral';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('pss') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('title')->label('Judul Modul')->required()->maxLength(200),
            Forms\Components\Textarea::make('description')->label('Deskripsi')->rows(3),
            Forms\Components\TextInput::make('url')->url()->maxLength(1000),
            Forms\Components\TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('Judul')->searchable(),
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
            'index' => Pages\ManageSektoralModules::route('/'),
        ];
    }
}
