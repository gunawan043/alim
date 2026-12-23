<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

class FailedJobController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->route('userId');

        if (! config('queue.failed')) {
            return view('super-admin.failed-jobs.index', [
                'jobs' => collect([]),
                'hasTable' => false,
                'userId' => $userId,
            ]);
        }

        try {
            $query = DB::table('failed_jobs');

            if ($request->has('search') && $request->search) {
                $query->where('displayName', 'like', "%{$request->search}%");
            }

            if ($request->has('from_date') && $request->from_date) {
                $query->whereDate('failed_at', '>=', $request->from_date);
            }

            if ($request->has('to_date') && $request->to_date) {
                $query->whereDate('failed_at', '<=', $request->to_date);
            }

            $jobs = $query->orderBy('failed_at', 'desc')->paginate(20);
            $hasTable = true;

            $stats = [
                'total' => DB::table('failed_jobs')->count(),
                'today' => DB::table('failed_jobs')->whereDate('failed_at', today())->count(),
                'week' => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(7))->count(),
                'queues' => DB::table('failed_jobs')->distinct()->count('queue'),
            ];

            return view('super-admin.failed-jobs.index', compact('jobs', 'hasTable', 'userId', 'stats'));
        } catch (\Exception $e) {
            return view('super-admin.failed-jobs.index', [
                'jobs' => collect([]),
                'hasTable' => false,
                'error' => 'Tabel failed_jobs tidak ditemukan.',
                'userId' => $userId,
            ]);
        }
    }

    public function retry(Request $request, string $userId, string $id)
    {
        if (! config('queue.failed')) {
            return $this->toIndex($request)->with('error', 'Tabel failed job tidak dikonfigurasi.');
        }

        $job = DB::table('failed_jobs')->where('id', $id)->first();

        if (! $job) {
            return $this->toIndex($request)->with('error', 'Job tidak ditemukan.');
        }

        try {
            Queue::connection($job->connection ?? config('queue.default'))
                ->pushRaw($job->payload, $job->queue ?? 'default');
            DB::table('failed_jobs')->where('id', $id)->delete();
        } catch (Throwable $e) {
            Log::warning('Retry failed job gagal', ['id' => $id, 'error' => $e->getMessage()]);

            return $this->toIndex($request)->with('error', 'Job gagal dimasukkan kembali ke antrean. Lihat log sistem.');
        }

        AuditTrail::record('failed_jobs.retried', 'failed_jobs', ['job_id' => $id, 'queue' => $job->queue]);

        return $this->toIndex($request)->with('success', 'Job dimasukkan kembali ke antrean.');
    }

    public function retryAll(Request $request)
    {
        if (! config('queue.failed')) {
            return $this->toIndex($request)->with('error', 'Tabel failed job tidak dikonfigurasi.');
        }

        try {
            $count = DB::table('failed_jobs')->count();
            Artisan::call('queue:retry', ['id' => ['all']]);
        } catch (Throwable $e) {
            Log::warning('Retry semua failed job gagal', ['error' => $e->getMessage()]);

            return $this->toIndex($request)->with('error', 'Gagal memasukkan ulang job. Lihat log sistem.');
        }

        AuditTrail::record('failed_jobs.retried_all', 'failed_jobs', ['count' => $count]);

        return $this->toIndex($request)->with('success', "{$count} job dimasukkan kembali ke antrean.");
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        if (! config('queue.failed')) {
            return $this->toIndex($request)->with('error', 'Tabel failed job tidak dikonfigurasi.');
        }

        $deleted = DB::table('failed_jobs')->where('id', $id)->delete();

        if ($deleted > 0) {
            AuditTrail::record('failed_jobs.deleted', 'failed_jobs', ['job_id' => $id]);
        }

        return $this->toIndex($request)->with(
            $deleted > 0 ? 'success' : 'error',
            $deleted > 0 ? 'Failed job dihapus.' : 'Job tidak ditemukan.'
        );
    }

    public function flush(Request $request)
    {
        if (! config('queue.failed')) {
            return $this->toIndex($request)->with('error', 'Tabel failed job tidak dikonfigurasi.');
        }

        $count = DB::table('failed_jobs')->count();
        DB::table('failed_jobs')->delete();

        AuditTrail::record('failed_jobs.flushed', 'failed_jobs', ['count' => $count]);

        return $this->toIndex($request)->with('success', "{$count} failed job dihapus.");
    }

    private function toIndex(Request $request): RedirectResponse
    {
        return redirect()->route('user.sa.failed-jobs.index', ['userId' => $request->route('userId')]);
    }
}
