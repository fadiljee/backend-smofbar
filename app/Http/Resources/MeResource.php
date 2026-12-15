<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->whenLoaded('employee', fn () => $this->employee?->name),
            'nip' => $this->whenLoaded('employee', fn () => $this->employee?->nip),
            'position' => $this->whenLoaded('employee', fn () => $this->employee?->position),
            'status' => $this->whenLoaded('employee', fn () => $this->employee?->status),
            'email' => $this->email,
            'avatar_url' => $this->avatar_path ? url('/storage/' . ltrim($this->avatar_path, '/')) : null,
            'is_active' => (bool) $this->is_active,
            'is_super_admin' => $this->is_super_admin,
            'is_head' => (bool) $this->is_head,
            'must_change_password' => $this->must_change_password,
            'can_access_admin' => $this->canManageAnything(),
            'teams' => $this->whenLoaded('teams', fn () => $this->teams->map(fn ($t) => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'role' => $t->pivot->role,
                'is_primary' => (bool) $t->pivot->is_primary,
            ])->values()),
        ];
    }
}
