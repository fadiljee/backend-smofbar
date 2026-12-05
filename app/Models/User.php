<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasName
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_super_admin' => 'bool',
            'is_active' => 'bool',
            'must_change_password' => 'bool',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)
            ->withPivot(['role', 'is_primary'])
            ->withTimestamps();
    }

    public function getNameAttribute(): ?string
    {
        return $this->employee?->name;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Kode tim yang diadministrasi user ini (di-cache per request). */
    public function adminTeamCodes(): Collection
    {
        return once(function (): Collection {
            if ($this->relationLoaded('teams')) {
                return $this->teams
                    ->filter(fn (Team $team) => $team->pivot?->role === 'admin')
                    ->pluck('code')
                    ->values();
            }

            return $this->teams()->wherePivot('role', 'admin')->pluck('teams.code');
        });
    }

    public function isAdminOfTeam(string $code): bool
    {
        return $this->is_super_admin || $this->adminTeamCodes()->contains($code);
    }

    public function canManageAnything(): bool
    {
        return $this->is_super_admin || $this->adminTeamCodes()->isNotEmpty();
    }

    // Filament: hanya Super Admin dan Admin Tim yang boleh masuk panel
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && ! $this->must_change_password && $this->canManageAnything();
    }

    public function getFilamentName(): string
    {
        return $this->name ?? $this->email ?? 'User';
    }
}
