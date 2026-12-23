<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Support\AuditTrail;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->route('userId');
        $query = Role::with('permissions');

        if ($request->has('search') && $request->search) {
            $query->where('name', 'like', "%{$request->search}%")
                ->orWhere('description', 'like', "%{$request->search}%");
        }

        $roles = $query->orderBy('level', 'desc')->paginate(20);
        $permissions = Permission::orderBy('group')->orderBy('name')->get();

        // Group permissions by group field
        $groupedPermissions = $permissions->groupBy(fn ($p) => $p->group ?? 'Lainnya');

        return view('super-admin.roles.index', compact('roles', 'permissions', 'groupedPermissions', 'userId'));
    }

    public function show(Request $request, string $userId, string $id)
    {
        $role = Role::with('permissions')->findOrFail($id);
        $userId = $request->route('userId');

        return redirect()->route('user.sa.roles.index', ['userId' => $userId])
            ->with('info', "Role [{$role->name}] — gunakan fitur Edit atau filter pencarian dari halaman index.");
    }

    public function store(Request $request)
    {
        $userId = $request->route('userId');
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
            'description' => 'nullable|string|max:500',
            'level' => 'required|integer|min:0|max:100',
            'permissions' => 'array',
            'permissions.*' => 'uuid|exists:permissions,id',
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'level' => $validated['level'],
        ]);

        if (! empty($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }

        AuditTrail::record('role.created', $role, [
            'name' => $role->name,
            'level' => $role->level,
            'permissions' => $role->permissions()->pluck('name')->values()->all(),
        ]);

        return redirect()->route('user.sa.roles.index', ['userId' => $userId])
            ->with('success', 'Role berhasil dibuat.');
    }

    public function update(Request $request, string $userId, string $id)
    {
        $userId = $request->route('userId');
        $role = Role::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,'.$id,
            'description' => 'nullable|string|max:500',
            'level' => 'required|integer|min:0|max:100',
            'permissions' => 'array',
            'permissions.*' => 'uuid|exists:permissions,id',
        ]);

        $before = [
            'name' => $role->name,
            'level' => $role->level,
            'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
        ];

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'level' => $validated['level'],
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);

        $afterPermissions = $role->permissions()->pluck('name')->sort()->values()->all();
        AuditTrail::record('role.updated', $role, array_filter([
            'name' => $role->name,
            'old_name' => $before['name'] !== $role->name ? $before['name'] : null,
            'old_level' => (int) $before['level'] !== (int) $role->level ? $before['level'] : null,
            'level' => $role->level,
            'permissions_added' => array_values(array_diff($afterPermissions, $before['permissions'])),
            'permissions_removed' => array_values(array_diff($before['permissions'], $afterPermissions)),
        ], fn ($value) => $value !== null && $value !== []));

        return redirect()->route('user.sa.roles.index', ['userId' => $userId])
            ->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $userId = $request->route('userId');
        $role = Role::findOrFail($id);

        // Jangan hapus Super Admin role
        if (strtolower($role->name) === 'super admin') {
            return redirect()->route('user.sa.roles.index', ['userId' => $userId])
                ->with('error', 'Role Super Admin tidak dapat dihapus.');
        }

        // Cek apakah ada user dengan role ini
        if ($role->users()->count() > 0) {
            return redirect()->route('user.sa.roles.index', ['userId' => $userId])
                ->with('error', "Role digunakan oleh {$role->users()->count()} user. Lepaskan terlebih dahulu.");
        }

        $roleName = $role->name;
        $role->delete();

        AuditTrail::record('role.deleted', 'roles', ['name' => $roleName, 'role_id' => $id]);

        return redirect()->route('user.sa.roles.index', ['userId' => $userId])
            ->with('success', 'Role berhasil dihapus.');
    }
}
