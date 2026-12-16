<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 50), 100));

        $query = Employee::query()
            ->select([
                'id', 'nip', 'nip_bps', 'name', 'email', 'personal_email',
                'position', 'division', 'grade', 'rank', 'status', 'phone',
                'bank_name', 'bank_account_number', 'official_vehicle', 'vehicle_plate',
                'npwp', 'nik', 'tmt_bps_babar',
            ])
            ->where('is_active', true)
            ->whereDoesntHave('user', fn ($u) => $u->where('is_super_admin', true))
            ->with(['user:id,employee_id,avatar_path', 'user.teams:id,code,name'])
            ->when($request->filled('team'), fn ($q) => $q->whereHas('user.teams', fn ($t) => $t->where('code', $request->string('team'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $s = '%'.$request->string('q').'%';
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $s)
                    ->orWhere('nip', 'like', $s)
                    ->orWhere('nip_bps', 'like', $s)
                    ->orWhere('position', 'like', $s)
                    ->orWhere('division', 'like', $s));
            })
            ->orderBy('name');

        return EmployeeResource::collection($query->paginate($perPage));
    }
}
