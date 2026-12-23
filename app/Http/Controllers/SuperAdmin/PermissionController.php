<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->route('userId');
        $query = Permission::query();

        if ($request->has('search') && $request->search) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->has('group') && $request->group) {
            $query->where('group', $request->group);
        }

        $permissions = $query->orderBy('group')->orderBy('name')->paginate(30);
        $groups = Permission::whereNotNull('group')->distinct()->pluck('group');

        return view('super-admin.permissions.index', compact('permissions', 'groups', 'userId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:permissions,name',
            'description' => 'nullable|string|max:500',
            'group' => 'nullable|string|max:100',
        ]);

        $permission = Permission::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'group' => $validated['group'] ?? null,
            'guard_name' => 'web',
        ]);

        AuditTrail::record('permission.created', $permission, ['name' => $permission->name]);

        return $this->toIndex($request)
            ->with('success', 'Permission berhasil dibuat.');
    }

    public function update(Request $request, string $userId, string $id)
    {
        $permission = Permission::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:permissions,name,'.$id,
            'description' => 'nullable|string|max:500',
            'group' => 'nullable|string|max:100',
        ]);

        $oldName = $permission->name;

        $permission->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'group' => $validated['group'] ?? null,
        ]);

        AuditTrail::record('permission.updated', $permission, array_filter([
            'name' => $permission->name,
            'old_name' => $oldName !== $permission->name ? $oldName : null,
        ]));

        return $this->toIndex($request)
            ->with('success', 'Permission berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $permission = Permission::findOrFail($id);

        // Cek apakah ada role yang pakai permission ini
        if ($permission->roles()->count() > 0) {
            return back()->with('error', 'Permission digunakan oleh '.$permission->roles()->count().' role. Lepaskan terlebih dahulu.');
        }

        $name = $permission->name;
        $permission->delete();

        AuditTrail::record('permission.deleted', 'permissions', ['name' => $name, 'permission_id' => $id]);

        return $this->toIndex($request)
            ->with('success', 'Permission berhasil dihapus.');
    }

    private function toIndex(Request $request): RedirectResponse
    {
        return redirect()->route('user.sa.permissions.index', ['userId' => $request->route('userId')]);
    }
}
