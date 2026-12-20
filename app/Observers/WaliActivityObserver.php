<?php

namespace App\Observers;

use App\Models\AdminPresensiHarian;
use App\Models\TahfidzSetoran;
use App\Services\Wali\WaliActivityNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Setoran tahfidz & kehadiran harian → notifikasi wali (setelah transaksi
 * tersimpan, agar simpan massal yang dibatalkan tidak mengirim apa pun).
 */
class WaliActivityObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly WaliActivityNotifier $notifier) {}

    public function created(TahfidzSetoran|AdminPresensiHarian $model): void
    {
        $model instanceof TahfidzSetoran
            ? $this->notifier->setoranRecorded($model)
            : $this->notifier->attendanceRecorded($model);
    }

    /** Kehadiran: hanya bila status berubah (simpan ulang lembar kelas tidak mengirim lagi). */
    public function updated(TahfidzSetoran|AdminPresensiHarian $model): void
    {
        if ($model instanceof AdminPresensiHarian && $model->wasChanged('status')) {
            $this->notifier->attendanceRecorded($model);
        }
    }
}
