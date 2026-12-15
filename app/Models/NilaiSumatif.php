<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class NilaiSumatif extends Model
{
    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($model) => $model->id = $model->id ?: (string) Str::uuid());
    }

    protected $table = 'admin_nilai_sumatif';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'admin_book_id',
        'student_id',
        'academic_year_id',
        'semester',
        's1', 's2', 's3', 's4', 's5', 's6',
        'sumatif_harian',
        'rs',
        'sts',
        'sts_components',
        'sts_murni',
        'raport_sts',
        'sas',
        'sas_components',
        'sas_murni',
        'rsa',
        'rsa_manual',
        'nr_murni',
        'nr_murni_manual',
        'nr_final',
        'nr_final_manual',
        'ket',
        'jumlah_hafalan',
        'paket_soal_id',
        'ljk_exam_id',
    ];

    protected $casts = [
        's1' => 'decimal:2',
        's2' => 'decimal:2',
        's3' => 'decimal:2',
        's4' => 'decimal:2',
        's5' => 'decimal:2',
        's6' => 'decimal:2',
        'sumatif_harian' => 'array',
        'rs' => 'decimal:2',
        'sts' => 'decimal:2',
        'sts_components' => 'array',
        'raport_sts' => 'decimal:2',
        'sas' => 'decimal:2',
        'sas_components' => 'array',
        'rsa' => 'decimal:2',
        'rsa_manual' => 'bool',
        'nr_murni' => 'decimal:2',
        'nr_murni_manual' => 'bool',
        'nr_final' => 'decimal:2',
        'nr_final_manual' => 'bool',
        // Jumlah Hafalan berupa teks bebas ("Juz 1–5", "30 surat"), bukan angka.
    ];

    public function adminBook(): BelongsTo
    {
        return $this->belongsTo(TeacherAdminBook::class, 'admin_book_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    // Auto-calculate: RS = rata-rata semua kolom Sumatif Harian yang terisi.
    // Aturan tunggal ada di SumatifHarianService (legacy S1–S6 + kolom dinamis).
    public static function calcRs(array $values): ?float
    {
        return app(\App\Services\SumatifHarianService::class)->calcRs($values);
    }

    /**
     * RSA = rata-rata STS & SAS (Nilai STS/SAS yang tersimpan, bukan Raport STS).
     */
    public static function calcRsa(?float $sts, ?float $sas): ?float
    {
        if ($sts === null || $sas === null) {
            return null;
        }

        return round(($sts + $sas) / 2, 2);
    }

    /**
     * Raport STS = rata-rata NR Murni & STS (nilai STS yang dilaporkan).
     */
    public static function calcRaportSts(?float $nrMurni, ?float $sts): ?float
    {
        if ($nrMurni === null || $sts === null) {
            return null;
        }

        return round(($nrMurni + $sts) / 2, 2);
    }

    // Auto-calculate: NR Murni = (RS + RSA) / 2
    public static function calcNrMurni(?float $rs, ?float $rsa, ?string $rounding = null): ?float
    {
        if ($rs === null || $rsa === null) {
            return null;
        }

        // RS yang dipakai adalah RS yang sudah dibulatkan sesuai aturan
        // sekolah (mis. 90,75 → 91), bukan angka desimal mentahnya.
        if ($rounding !== null) {
            $rs = \App\Support\NilaiRounding::round($rs, $rounding);
        }

        return round(($rs + $rsa) / 2, 2);
    }

    /**
     * NR Final = (RS × wRs + STS × wSts + SAS × wSas) / 100.
     *
     * Memakai Nilai STS apa adanya — Raport STS hanya untuk laporan dan
     * tidak boleh menggantikan STS di rumus ini.
     */
    public static function calcNrFinal(?float $rs, ?float $sts, ?float $sas, float $wRs, float $wSts, float $wSas): ?float
    {
        if ($rs === null || $sts === null || $sas === null) {
            return null;
        }

        return round(($rs * $wRs + $sts * $wSts + $sas * $wSas) / 100, 2);
    }

    /**
     * Lantai NR Final: bila aktif, NR Final tidak boleh lebih kecil dari
     * NR Murni (hasil rumus berbobot di bawah NR Murni diganti NR Murni).
     *
     * DINONAKTIFKAN sejak 2026-12-12 atas permintaan pemilik: guru bebas
     * mengisi NR Final, baik lebih besar maupun lebih kecil dari NR Murni.
     * Aktifkan lagi dengan mengembalikan nilainya menjadi true.
     */
    public const NR_FINAL_MIN_NR_MURNI = false;

    /**
     * NR Final dari NR Murni: (NR Murni × wRs + STS × wSts + SAS × wSas) / 100.
     *
     * NR Murni sendiri sudah memuat RS, jadi bobot RS di sini diterapkan pada
     * NR Murni. Bila STS/SAS belum lengkap, dipakai rumus RS seperti biasa
     * supaya nilai tidak mendadak kosong.
     *
     * Lantai NR Murni (lihat NR_FINAL_MIN_NR_MURNI) dinonaktifkan: hasil
     * rumus dipakai apa adanya, boleh di bawah NR Murni.
     */
    public static function calcNrFinalDariMurni(?float $nrMurni, ?float $rs, ?float $sts, ?float $sas, float $wRs, float $wSts, float $wSas): ?float
    {
        // Bila turunan lengkap tidak bisa dihitung (mis. STS/SAS belum ada),
        // NR Final kembali ke NR Murni — tidak ada lagi rumus RS berbobot.
        if ($rs === null || $sts === null || $sas === null) {
            return $nrMurni !== null ? round($nrMurni, 2) : null;
        }

        $hasil = round(($nrMurni * $wRs + $sts * $wSts + $sas * $wSas) / 100, 2);

        // ── Lantai NR Murni (dimatikan 2026-12-12) ──
        // Ketetapan lama: NR Final otomatis tidak boleh lebih kecil dari
        // NR Murni. Untuk mengaktifkan lagi, ubah konstanta
        // NR_FINAL_MIN_NR_MURNI menjadi true — blok di bawah langsung
        // berlaku kembali tanpa perubahan lain.
        if (self::NR_FINAL_MIN_NR_MURNI && $hasil < $nrMurni) {
            return round($nrMurni, 2);
        }

        return $hasil;
    }

    // Batch-recalculate seluruh nilai turunan satu buku (aturan tunggal dari service).
    public static function recalcNrFinalByBook(string $adminBookId, float $wRs, float $wSts, float $wSas): int
    {
        $book = TeacherAdminBook::find($adminBookId);

        if (! $book) {
            return 0;
        }

        // Bobot sudah disimpan oleh pemanggil — hitung ulang semua nilai turunan.
        return app(\App\Services\SumatifHarianService::class)->recalcByBook($book);
    }
}
