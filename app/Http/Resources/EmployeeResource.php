<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rankGrade = trim(collect([$this->rank, $this->grade])
            ->filter(fn ($v) => $v !== null && trim((string) $v) !== '')
            ->implode(' / '));

        return [
            'id' => $this->id,
            'name' => $this->name,
            'position' => $this->position,
            'division' => $this->division,
            'nip' => $this->nip,
            'nip_bps' => $this->nip_bps,
            'grade' => $this->grade,
            'rank' => $this->rank,
            'rank_grade' => $rankGrade !== '' ? $rankGrade : null,
            'status' => $this->status,
            'phone' => $this->phone,
            'email' => $this->email,
            'personal_email' => $this->personal_email,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'official_vehicle' => $this->official_vehicle,
            'vehicle_plate' => $this->vehicle_plate,
            'npwp' => $this->npwp,
            'nik' => $this->nik,
            'tmt_bps_babar' => $this->tmt_bps_babar?->format('Y-m-d'),
            'avatar_url' => $this->whenLoaded('user', fn () => $this->user?->avatar_path
                ? url('/storage/'.ltrim($this->user->avatar_path, '/'))
                : null),
            'teams' => $this->whenLoaded('user', fn () => $this->user?->teams->pluck('name')->values() ?? []),
        ];
    }
}
