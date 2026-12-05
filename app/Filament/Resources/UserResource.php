<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static ?string $navigationLabel = 'Pengguna';

    public static function canViewAny(): bool
    {
        return auth()->user()?->is_super_admin ?? false;
    }

    public static function canCreate(): bool
    {
        return false; // Akun hanya dibuat lewat Impor CSV atau CLI smofbar:make-super-admin
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employee', 'teams']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('email')->email()->maxLength(150),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->disabled(),
            Forms\Components\Toggle::make('is_super_admin')->label('Super Admin')->disabled(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('employee.nip')->label('NIP')->searchable(),
                Tables\Columns\TextColumn::make('employee.name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\IconColumn::make('is_super_admin')->label('Super Admin')->boolean(),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
                Tables\Columns\TextColumn::make('teams.code')->label('Tim')->badge(),
                Tables\Columns\TextColumn::make('last_login_at')->label('Login Terakhir')->dateTime('d/m/Y H:i'),
            ])
            ->recordActions([
                Action::make('resetPassword')
                    ->label('Reset Password')
                    ->icon('heroicon-o-key')
                    ->requiresConfirmation()
                    ->action(function (User $record, AccountService $accounts): void {
                        $plain = $accounts->resetPassword($record);
                        Notification::make()
                            ->title('Password berhasil direset')
                            ->body("Password sementara untuk {$record->name}: {$plain} (hanya ditampilkan sekali).")
                            ->warning()
                            ->persistent()
                            ->send();
                    }),
                Action::make('unlock')
                    ->label('Buka Kunci')
                    ->icon('heroicon-o-lock-open')
                    ->visible(fn (User $record): bool => $record->isLocked())
                    ->action(function (User $record, AccountService $accounts): void {
                        $accounts->unlock($record);
                        Notification::make()->title('Kunci akun dibuka')->success()->send();
                    }),
                Action::make('teamAdmin')
                    ->label('Admin Tim')
                    ->icon('heroicon-o-shield-check')
                    ->form([
                        Forms\Components\Select::make('team_id')
                            ->label('Tim')
                            ->options(fn () => Team::orderBy('sort_order')->pluck('name', 'id'))
                            ->required(),
                        Forms\Components\Toggle::make('is_admin')
                            ->label('Jadikan Admin Tim')
                            ->default(true),
                    ])
                    ->action(function (User $record, array $data, AccountService $accounts): void {
                        $team = Team::findOrFail($data['team_id']);
                        $accounts->setTeamAdmin($record, $team, (bool) $data['is_admin']);
                        Notification::make()->title('Peran tim diperbarui')->success()->send();
                    }),
                Action::make('toggleSuperAdmin')
                    ->label(fn (User $record): string => $record->is_super_admin ? 'Cabut Super Admin' : 'Jadikan Super Admin')
                    ->icon('heroicon-o-star')
                    ->requiresConfirmation()
                    ->action(function (User $record, AccountService $accounts): void {
                        $accounts->setSuperAdmin($record, ! $record->is_super_admin);
                        Notification::make()->title('Status Super Admin diperbarui')->success()->send();
                    }),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->action(function (User $record, AccountService $accounts): void {
                        if ($record->is_active) {
                            $accounts->deactivate($record);
                        } else {
                            $accounts->activate($record);
                        }
                        Notification::make()->title('Status akun diperbarui')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUsers::route('/'),
        ];
    }
}
