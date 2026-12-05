<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SlideResource\Pages;
use App\Models\Slide;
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

class SlideResource extends Resource
{
    protected static ?string $model = Slide::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static string|UnitEnum|null $navigationGroup = 'Konten Tim';

    protected static ?string $navigationLabel = 'Slide';

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isAdminOfTeam('humas') || $user->isAdminOfTeam('distribusi'));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user || $user->is_super_admin) {
            return $query;
        }

        $contexts = [];
        if ($user->isAdminOfTeam('humas')) {
            $contexts[] = 'potret';
        }
        if ($user->isAdminOfTeam('distribusi')) {
            $contexts[] = 'distribusi_dokumentasi';
            $contexts[] = 'distribusi_inflasi';
        }

        return $query->whereIn('context', $contexts);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('context')
                ->options(function (): array {
                    $user = auth()->user();
                    $opts = [];
                    if ($user?->isAdminOfTeam('humas')) {
                        $opts['potret'] = 'Potret (Humas)';
                    }
                    if ($user?->isAdminOfTeam('distribusi')) {
                        $opts['distribusi_dokumentasi'] = 'Distribusi - Dokumentasi';
                        $opts['distribusi_inflasi'] = 'Distribusi - Inflasi';
                    }

                    return $opts;
                })
                ->required(),
            Forms\Components\TextInput::make('title')->required()->maxLength(200),
            Forms\Components\TextInput::make('caption')->maxLength(500),
            Forms\Components\TextInput::make('image_url')->url()->required()->maxLength(1000),
            Forms\Components\TextInput::make('sort_order')->numeric()->default(0),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('context')->badge(),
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
            'index' => Pages\ManageSlides::route('/'),
        ];
    }
}
