<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $emp = $this->relationLoaded('employee') ? $this->employee : null;
        $rankGrade = $emp
            ? trim(collect([$emp->rank, $emp->grade])->filter(fn ($v) => $v !== null && trim((string) $v) !== '')->implode(' / '))
            : '';

        return [
            'id' => $this->id,
            'name' => $this->whenLoaded('employee', fn () => $this->employee?->name),
            'nip' => $this->whenLoaded('employee', fn () => $this->employee?->nip),
            'nip_bps' => $this->whenLoaded('employee', fn () => $this->employee?->nip_bps),
            'position' => $this->whenLoaded('employee', fn () => $this->employee?->position),
            'division' => $this->whenLoaded('employee', fn () => $this->employee?->division),
            'grade' => $this->whenLoaded('employee', fn () => $this->employee?->grade),
            'rank' => $this->whenLoaded('employee', fn () => $this->employee?->rank),
            'rank_grade' => $this->whenLoaded('employee', fn () => $rankGrade !== '' ? $rankGrade : null),
            'status' => $this->whenLoaded('employee', fn () => $this->employee?->status),
            'phone' => $this->whenLoaded('employee', fn () => $this->employee?->phone),
            'email' => $this->email,
            'personal_email' => $this->whenLoaded('employee', fn () => $this->employee?->personal_email),
            'bank_name' => $this->whenLoaded('employee', fn () => $this->employee?->bank_name),
            'bank_account_number' => $this->whenLoaded('employee', fn () => $this->employee?->bank_account_number),
            'official_vehicle' => $this->whenLoaded('employee', fn () => $this->employee?->official_vehicle),
            'vehicle_plate' => $this->whenLoaded('employee', fn () => $this->employee?->vehicle_plate),
            'npwp' => $this->whenLoaded('employee', fn () => $this->employee?->npwp),
            'nik' => $this->whenLoaded('employee', fn () => $this->employee?->nik),
            'tmt_bps_babar' => $this->whenLoaded('employee', fn () => $this->employee?->tmt_bps_babar?->format('Y-m-d')),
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
