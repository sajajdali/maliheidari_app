<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PanelStaffController extends Controller
{
    public function index(): JsonResponse
    {
        $clientCounts = Client::whereNotNull('assigned_staff_id')
            ->selectRaw('assigned_staff_id, COUNT(*) as cnt')
            ->groupBy('assigned_staff_id')
            ->pluck('cnt', 'assigned_staff_id');

        $staffList = Staff::with('roles', 'permissions')->orderBy('id')->get()->map(fn (Staff $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'username' => $s->username,
            'mobile' => $s->mobile,
            'is_owner' => $s->is_owner,
            'is_active' => $s->is_active,
            'last_login_at' => $s->last_login_at?->toIso8601String(),
            'clients_count' => (int) ($clientCounts[$s->id] ?? 0),
            'roles' => $s->getRoleNames()->values(),
            'permissions' => $s->getAllPermissions()->pluck('name')->values(),
        ]);

        return response()->json([
            'staff' => $staffList,
            'roles' => Role::where('guard_name', 'staff')->with('permissions')->get()->map(fn ($r) => [
                'name' => $r->name,
                'permissions' => $r->permissions->pluck('name')->values(),
            ]),
            'all_permissions' => Permission::where('guard_name', 'staff')->pluck('name')->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:80', 'unique:staff,username'],
            'mobile' => ['nullable', 'string', 'max:15'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', 'in:owner,admin,expert,reception,content'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
            'client_ids' => ['nullable', 'array'],
            'client_ids.*' => ['integer', 'exists:clients,id'],
        ]);

        $member = Staff::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'mobile' => $data['mobile'] ?? null,
            'password' => Hash::make($data['password']),
            'is_owner' => $data['role'] === 'owner',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        $member->syncRoles([$data['role']]);
        if (array_key_exists('permissions', $data) && $data['permissions'] !== null) {
            $member->syncPermissions($data['permissions']);
        }

        if (! empty($data['client_ids'])) {
            Client::whereIn('id', $data['client_ids'])->update(['assigned_staff_id' => $member->id]);
        }

        AuditLog::record($request->user(), 'staff.created', $member, null, ['role' => $data['role']], $request->ip());

        return response()->json([
            'staff' => [
                'id' => $member->id,
                'name' => $member->name,
                'username' => $member->username,
                'is_active' => $member->is_active,
                'roles' => $member->getRoleNames()->values(),
                'permissions' => $member->getAllPermissions()->pluck('name')->values(),
            ],
        ], 201);
    }

    public function update(Request $request, Staff $staffMember): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:15'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['sometimes', 'string', 'in:owner,admin,expert,reception,content'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $update = collect($data)->only(['name', 'mobile', 'is_active'])->all();
        if (! empty($data['password'])) {
            $update['password'] = Hash::make($data['password']);
            $update['must_change_password'] = true;
        }
        $staffMember->update($update);

        if (! empty($data['role'])) {
            $staffMember->syncRoles([$data['role']]);
        }
        if (array_key_exists('permissions', $data) && $data['permissions'] !== null) {
            $staffMember->syncPermissions($data['permissions']);
        }

        AuditLog::record($request->user(), 'staff.updated', $staffMember, null, null, $request->ip());

        return response()->json([
            'staff' => [
                'id' => $staffMember->id,
                'name' => $staffMember->name,
                'username' => $staffMember->username,
                'is_active' => $staffMember->is_active,
                'roles' => $staffMember->getRoleNames()->values(),
                'permissions' => $staffMember->getAllPermissions()->pluck('name')->values(),
            ],
        ]);
    }
}
