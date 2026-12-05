<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $private = ($viewer?->is_super_admin || $viewer?->isAdminOfTeam('sdm')) ?? false;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'position' => $this->position,
            'status' => $this->status,
            'teams' => $this->whenLoaded('user', fn () => $this->user?->teams->pluck('name')->values() ?? []),
            'nip' => $this->when($private, $this->nip),
            'email' => $this->when($private, $this->email),
            'phone' => $this->when($private, $this->phone),
        ];
    }
}
