<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NewsResource\Pages;
use App\Models\News;
use App\Models\NewsCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class NewsResource extends Resource
{
    protected static ?string $model = News::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static string|UnitEnum|null $navigationGroup = 'Konten Tim';

    protected static ?string $navigationLabel = 'Berita Nerwilis';

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdminOfTeam('nerwilis') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('category');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('news_category_id')
                ->label('Kategori')
                ->options(fn () => NewsCategory::orderBy('name')->pluck('name', 'id'))
                ->searchable(),
            Forms\Components\TextInput::make('title')->required()->maxLength(300),
            Forms\Components\TextInput::make('url')->url()->required()->maxLength(1000),
            Forms\Components\TextInput::make('source')->required()->maxLength(100),
            Forms\Components\TextInput::make('region')->maxLength(60),
            Forms\Components\TextInput::make('image_url')->url()->maxLength(1000),
            Forms\Components\DateTimePicker::make('published_at')->required()->default(now()),
            Forms\Components\Textarea::make('summary')->rows(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')->limit(60)->searchable(),
                Tables\Columns\TextColumn::make('category.name')->label('Kategori')->badge(),
                Tables\Columns\TextColumn::make('source')->searchable(),
                Tables\Columns\TextColumn::make('region'),
                Tables\Columns\TextColumn::make('published_at')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function mutateHashFields(array $data): array
    {
        $data['url_hash'] = hash('sha256', (string) ($data['url'] ?? ''));
        $data['title_hash'] = hash('sha256', (string) Str::of((string) ($data['title'] ?? ''))->lower()->squish());

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageNews::route('/'),
        ];
    }
}
