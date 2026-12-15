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
            'division' => $this->division,
            'grade' => $this->grade,
            'rank' => $this->rank,
            'status' => $this->status,
            'teams' => $this->whenLoaded('user', fn () => $this->user?->teams->pluck('name')->values() ?? []),
            'nip' => $this->when($private, $this->nip),
            'nip_bps' => $this->when($private, $this->nip_bps),
            'email' => $this->when($private, $this->email),
            'phone' => $this->when($private, $this->phone),
            'tmt_bps_babar' => $this->when($private, $this->tmt_bps_babar?->format('Y-m-d')),
        ];
    }
}
