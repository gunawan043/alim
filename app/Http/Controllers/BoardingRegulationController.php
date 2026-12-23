<?php

namespace App\Http\Controllers;

use App\Models\BoardingRegulation;
use App\Models\RegulationCategory;
use App\Support\BoardingRegulationAccess;
use Illuminate\Http\Request;

class BoardingRegulationController extends Controller
{
    public function index(Request $request)
    {
        $regulations = BoardingRegulation::with(['category'])->orderBy('name')->paginate(20);
        $canManage = BoardingRegulationAccess::canManage($request->user());

        return view('dormitory.regulations.index', compact('regulations', 'canManage'));
    }

    public function create(Request $request)
    {
        $this->authorizeManage();

        $categories = RegulationCategory::all();
        $userId = $request->route('userId');

        return view('dormitory.regulations.create', compact('categories', 'userId'));
    }

    public function store(Request $request)
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:regulation_categories,id',
            'content' => 'required|string',
            'is_active' => 'boolean',
        ]);

        $regulation = BoardingRegulation::create($validated);

        return redirect()->route('user.boarding-regulations.index')
            ->with('success', 'Peraturan asrama berhasil dibuat.');
    }

    public function show(Request $request, string $userId, string $id)
    {
        $regulation = BoardingRegulation::with(['category'])->findOrFail($id);
        $userId = $request->route('userId');
        $canManage = BoardingRegulationAccess::canManage($request->user());

        return view('dormitory.regulations.show', compact('regulation', 'userId', 'canManage'));
    }

    public function edit(Request $request, string $userId, string $id)
    {
        $this->authorizeManage();

        $regulation = BoardingRegulation::findOrFail($id);
        $categories = RegulationCategory::all();
        $userId = $request->route('userId');

        return view('dormitory.regulations.edit', compact('regulation', 'categories', 'userId'));
    }

    public function update(Request $request, string $userId, string $id)
    {
        $this->authorizeManage();

        $regulation = BoardingRegulation::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:regulation_categories,id',
            'content' => 'required|string',
            'is_active' => 'boolean',
        ]);

        $regulation->update($validated);

        return redirect()->route('user.boarding-regulations.index')
            ->with('success', 'Peraturan asrama berhasil diperbarui.');
    }

    public function destroy(string $userId, string $id)
    {
        $this->authorizeManage();

        $regulation = BoardingRegulation::findOrFail($id);
        $regulation->delete();

        return redirect()->route('user.boarding-regulations.index')
            ->with('success', 'Peraturan asrama berhasil dihapus.');
    }

    public function publish(Request $request, string $userId, string $id)
    {
        $this->authorizeManage();

        $regulation = BoardingRegulation::findOrFail($id);
        $regulation->update(['is_active' => true]);

        return back()->with('success', 'Peraturan berhasil dipublikasikan.');
    }

    public function archive(Request $request, string $userId, string $id)
    {
        $this->authorizeManage();

        $regulation = BoardingRegulation::findOrFail($id);
        $regulation->update(['is_active' => false]);

        return back()->with('success', 'Peraturan berhasil diarsipkan.');
    }

    public function export(Request $request)
    {
        $regulations = BoardingRegulation::with('category')->get();

        return response()->view('dormitory.regulations.export', compact('regulations'))
            ->header('Content-Type', 'text/html')
            ->header('Content-Disposition', 'attachment; filename="peraturan-asrama-'.date('Y-m-d').'.html"');
    }

    public function print(Request $request, string $userId, string $id)
    {
        $regulation = BoardingRegulation::with(['category'])->findOrFail($id);

        return app(\App\Services\Pdf\DocumentPdfService::class)->fromView(
            'dormitory.regulations.print',
            compact('regulation'),
            'Peraturan-Asrama-'.$regulation->name,
        );
    }

    private function authorizeManage(): void
    {
        abort_unless(
            BoardingRegulationAccess::canManage(auth()->user()),
            403,
            'Hanya pimpinan, pengelola asrama, atau keamanan yang dapat mengubah peraturan asrama.'
        );
    }
}
