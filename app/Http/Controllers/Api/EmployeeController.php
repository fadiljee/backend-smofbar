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
            ->select(['id', 'nip', 'nip_bps', 'name', 'email', 'position', 'division', 'grade', 'rank', 'status', 'phone', 'tmt_bps_babar'])
            ->where('is_active', true)
            ->with(['user:id,employee_id', 'user.teams:id,code,name'])
            ->when($request->filled('team'), fn ($q) => $q->whereHas('user.teams', fn ($t) => $t->where('code', $request->string('team'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderBy('name');

        return EmployeeResource::collection($query->paginate($perPage));
    }
}
