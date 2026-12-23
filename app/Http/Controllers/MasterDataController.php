<?php

namespace App\Http\Controllers;

use App\Models\AdditionalTaskType;
use App\Models\Divisi;
use App\Models\GtkAdditionalTask;
use App\Models\JenisGtk;
use App\Models\OtherTeacherTask;
use App\Models\StructuralPosition;
use App\Models\WorkUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MasterDataController extends Controller
{
    // ============================================================
    // JENIS GTK
    // ============================================================
    public function jenisGtkIndex(Request $request)
    {
        $query = JenisGtk::query()->orderBy('urutan')->orderBy('nama');

        if ($request->filled('search')) {
            $query->where('nama', 'like', "%{$request->search}%");
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        $jenisGtkList = $query->withCount('jabatans')->paginate(20);

        return view('master-data.jenis-gtk-index', compact('jenisGtkList'));
    }

    public function jenisGtkStore(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:100|unique:jenis_gtk,nama',
            'deskripsi' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'urutan' => 'nullable|integer|min:0',
        ]);

        $data['id'] = Str::uuid();
        JenisGtk::create($data);

        return redirect()->route('user.master-data.jenis-gtk.index')
            ->with('success', 'Jenis GTK berhasil ditambahkan.');
    }

    public function jenisGtkUpdate(Request $request, string $userId, string $id)
    {
        $jenis = JenisGtk::findOrFail($id);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('jenis_gtk', 'nama')->ignore($id)],
            'deskripsi' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'urutan' => 'nullable|integer|min:0',
        ]);

        $jenis->update($data);

        return redirect()->route('user.master-data.jenis-gtk.index')
            ->with('success', 'Jenis GTK berhasil diperbarui.');
    }

    public function jenisGtkDestroy(string $userId, string $id)
    {
        JenisGtk::findOrFail($id)->delete();

        return redirect()->route('user.master-data.jenis-gtk.index')
            ->with('success', 'Jenis GTK berhasil dihapus.');
    }

    // ============================================================
    // JABATAN
    // ============================================================
    public function jabatanIndex(Request $request, string $userId)
    {
        $query = StructuralPosition::with('jenisGtk')
            ->orderBy('jenis_gtk_id')
            ->orderBy('urutan')
            ->orderBy('name');

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->filled('jenis_gtk_id')) {
            $query->where('jenis_gtk_id', $request->jenis_gtk_id);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        $jabatanList = $query->paginate(20);
        $jenisGtkList = JenisGtk::active()->orderBy('nama')->get();

        return view('master-data.jabatan-index', compact('jabatanList', 'jenisGtkList', 'userId'));
    }

    public function jabatanStore(Request $request, string $userId)
    {
        $data = $request->validate([
            'jenis_gtk_id' => 'required|exists:jenis_gtk,id',
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('structural_positions')->where(fn ($q) => $q->where('jenis_gtk_id', $request->jenis_gtk_id)
                ),
            ],
            'kategori' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'urutan' => 'nullable|integer|min:0',
        ]);

        $data['id'] = Str::uuid();
        $data['code'] = Str::slug($data['name'], '_');

        StructuralPosition::create($data);

        return redirect()->route('user.master-data.jabatan.index', ['userId' => $userId])
            ->with('success', 'Jabatan berhasil ditambahkan.');
    }

    public function jabatanUpdate(Request $request, string $userId, string $id)
    {
        $jabatan = StructuralPosition::findOrFail($id);

        $data = $request->validate([
            'jenis_gtk_id' => 'required|exists:jenis_gtk,id',
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('structural_positions')->where(fn ($q) => $q->where('jenis_gtk_id', $request->jenis_gtk_id)
                )->ignore($id),
            ],
            'kategori' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'urutan' => 'nullable|integer|min:0',
        ]);

        $data['code'] = Str::slug($data['name'], '_');

        $jabatan->update($data);

        return redirect()->route('user.master-data.jabatan.index', ['userId' => $userId])
            ->with('success', 'Jabatan berhasil diperbarui.');
    }

    public function jabatanDestroy(string $userId, string $id)
    {
        StructuralPosition::findOrFail($id)->delete();

        return redirect()->route('user.master-data.jabatan.index', ['userId' => $userId])
            ->with('success', 'Jabatan berhasil dihapus.');
    }

    // ============================================================
    // JENIS TUGAS TAMBAHAN
    // ============================================================
    public function tugasTambahanIndex(Request $request, string $userId)
    {
        $query = AdditionalTaskType::with('jenisGtk')
            ->orderBy('jenis_gtk_id')
            ->orderBy('urutan')
            ->orderBy('nama');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('kode', 'like', "%{$search}%");
            });
        }

        if ($request->filled('jenis_gtk_id')) {
            $query->where('jenis_gtk_id', $request->jenis_gtk_id);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $taskTypes = $query->paginate(20)->withQueryString();
        $jenisGtkList = JenisGtk::orderBy('urutan')->orderBy('nama')->get();

        return view('master-data.tugas-tambahan-index', compact(
            'taskTypes', 'jenisGtkList', 'userId'
        ));
    }

    public function tugasTambahanStore(Request $request, string $userId)
    {
        $data = $request->validate([
            'jenis_gtk_id' => 'required|exists:jenis_gtk,id',
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('additional_task_types', 'nama')
                    ->where(fn ($q) => $q->where('jenis_gtk_id', $request->jenis_gtk_id)),
            ],
            'deskripsi' => 'nullable|string|max:1000',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $data['kode'] = $this->uniqueTaskTypeCode((string) $data['nama']);
        $data['is_active'] = $request->boolean('is_active', true);

        AdditionalTaskType::create($data);

        return redirect()
            ->route('user.master-data.tugas-tambahan.index', ['userId' => $userId])
            ->with('success', 'Jenis tugas tambahan berhasil ditambahkan.');
    }

    public function tugasTambahanUpdate(Request $request, string $userId, string $id)
    {
        $taskType = AdditionalTaskType::findOrFail($id);

        $data = $request->validate([
            'jenis_gtk_id' => 'required|exists:jenis_gtk,id',
            'nama' => [
                'required', 'string', 'max:100',
                Rule::unique('additional_task_types', 'nama')
                    ->where(fn ($q) => $q->where('jenis_gtk_id', $request->jenis_gtk_id))
                    ->ignore($id),
            ],
            'deskripsi' => 'nullable|string|max:1000',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        // Kode lama dipertahankan agar referensi tugas yang sudah ada tidak berubah.
        $taskType->update($data);

        return redirect()
            ->route('user.master-data.tugas-tambahan.index', ['userId' => $userId])
            ->with('success', 'Jenis tugas tambahan berhasil diperbarui.');
    }

    public function tugasTambahanDestroy(string $userId, string $id)
    {
        $taskType = AdditionalTaskType::findOrFail($id);

        $used = GtkAdditionalTask::where('additional_task_type_id', $id)->exists()
            || OtherTeacherTask::where('additional_task_type_id', $id)->exists();

        if ($used) {
            return redirect()
                ->route('user.master-data.tugas-tambahan.index', ['userId' => $userId])
                ->with('error', 'Jenis tugas ini sudah dipakai. Nonaktifkan saja agar riwayat penugasan tetap aman.');
        }

        $taskType->delete();

        return redirect()
            ->route('user.master-data.tugas-tambahan.index', ['userId' => $userId])
            ->with('success', 'Jenis tugas tambahan berhasil dihapus.');
    }

    private function uniqueTaskTypeCode(string $name): string
    {
        $base = Str::slug($name) ?: 'tugas-tambahan';
        $code = $base;
        $counter = 2;

        while (AdditionalTaskType::where('kode', $code)->exists()) {
            $code = $base.'-'.$counter++;
        }

        return $code;
    }

    // ============================================================
    // API: Get jabatan by jenis_gtk (for dropdown)
    // ============================================================
    public function getJabatanByJenis(Request $request)
    {
        $jabatan = StructuralPosition::active()
            ->where('jenis_gtk_id', $request->jenis_gtk_id)
            ->orderBy('urutan')
            ->orderBy('name')
            ->get(['id', 'name', 'kategori']);

        return response()->json(['success' => true, 'data' => $jabatan]);
    }

    // ============================================================
    // SATUAN KERJA
    // ============================================================
    public function satuanKerjaIndex(Request $request, string $userId)
    {
        $query = WorkUnit::with('divisi')->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        if ($request->filled('divisi_id')) {
            $query->where('divisi_id', $request->divisi_id);
        }

        $workUnits = $query->withCount(['gtkWorkUnits'])->paginate(20);

        $divisiOptions = Divisi::active()->orderBy('nama')->pluck('nama', 'id')->toArray();
        $parentOptions = WorkUnit::getParentOptions();

        $totalWorkUnits = WorkUnit::count();
        $activeWorkUnits = WorkUnit::active()->count();
        $inactiveWorkUnits = WorkUnit::inactive()->count();
        $totalDivisi = Divisi::count();

        return view('master-data.satuan-kerja-index', compact(
            'workUnits', 'divisiOptions', 'parentOptions',
            'totalWorkUnits', 'activeWorkUnits', 'inactiveWorkUnits', 'totalDivisi'
        ));
    }

    public function satuanKerjaStore(Request $request, string $userId)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'divisi_id' => 'nullable|exists:divisis,id',
            'induk' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        $parentId = $request->induk === '' ? null : $request->induk;
        $code = WorkUnit::generateUniqueCode($request->divisi_id, $parentId);

        WorkUnit::create([
            'name' => $request->name,
            'code' => $code,
            'divisi_id' => $request->divisi_id ?: null,
            'induk' => $request->induk ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Satuan kerja berhasil ditambahkan.',
        ]);
    }

    public function satuanKerjaShow(Request $request, string $userId, string $id)
    {
        $wu = WorkUnit::with('divisi')->findOrFail($id);

        return response()->json(['success' => true, 'data' => $wu]);
    }

    public function satuanKerjaUpdate(Request $request, string $userId, string $id)
    {
        $satuanKerja = WorkUnit::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'divisi_id' => 'nullable|exists:divisis,id',
            'induk' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        $satuanKerja->update([
            'name' => $request->name,
            'divisi_id' => $request->divisi_id ?: null,
            'induk' => $request->induk ?: null,
            'is_active' => $request->boolean('is_active', $satuanKerja->is_active),
        ]);

        return redirect()->route('user.master-data.satuan-kerja.index', ['userId' => $userId])
            ->with('success', 'Satuan kerja berhasil diperbarui.');
    }

    public function satuanKerjaDestroy(Request $request, string $userId, string $id)
    {
        $satuanKerja = WorkUnit::findOrFail($id);

        $hasGtk = DB::table('gtk_work_unit')->where('work_unit_id', $id)->exists();
        if ($hasGtk) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus satuan kerja yang memiliki GTK.',
            ], 400);
        }

        $satuanKerja->delete();

        return response()->json([
            'success' => true,
            'message' => 'Satuan kerja berhasil dihapus.',
        ]);
    }

    // ============================================================
    // SATUAN KERJA API (for JS fetch from master-data view)
    // ============================================================
    public function satuanKerjaGenerateCode(Request $request, string $userId)
    {
        $request->validate([
            'divisi_id' => 'nullable|exists:divisis,id',
            'induk' => 'nullable|string|max:50',
        ]);

        $parentId = $request->induk === '' ? null : $request->induk;
        $code = WorkUnit::generateUniqueCode($request->divisi_id, $parentId);

        return response()->json(['success' => true, 'code' => $code]);
    }

    public function satuanKerjaBulkDestroy(Request $request, string $userId)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'required|exists:work_units,id',
        ]);

        foreach ($request->ids as $id) {
            $wu = WorkUnit::find($id);
            if (! $wu) {
                continue;
            }
            if (DB::table('gtk_work_unit')->where('work_unit_id', $id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak dapat menghapus '{$wu->name}' — masih memiliki GTK",
                ], 400);
            }
        }

        $deleted = WorkUnit::whereIn('id', $request->ids)->delete();

        return response()->json(['success' => true, 'message' => "$deleted satuan kerja dihapus."]);
    }

    public function satuanKerjaToggleStatus(Request $request, string $userId, string $id)
    {
        $wu = WorkUnit::findOrFail($id);
        $wu->update(['is_active' => ! $wu->is_active]);
        $status = $wu->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json(['success' => true, 'message' => "Satuan kerja berhasil $status"]);
    }
}
