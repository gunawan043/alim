<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Cadangan isi satu buku nilai pada satu waktu simpan.
 *
 * `payload` berisi konfigurasi buku (bobot, definisi kolom) beserta seluruh
 * baris nilai sumatif, formatif, dan tahfidz — cukup untuk mengembalikan
 * buku persis seperti saat cadangan dibuat.
 *
 * Tidak dipasangi foreign key ke teacher_admin_books: cadangan harus tetap
 * hidup walaupun bukunya terhapus.
 */
class NilaiBookBackup extends Model
{
    protected $table = 'nilai_book_backups';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'admin_book_id',
        'school_id',
        'academic_year_id',
        'source',
        'students',
        'sumatif_rows',
        'formatif_rows',
        'tahfidz_rows',
        'context_key',
        'payload',
        'metadata',
        'created_by',
    ];

    protected $casts = [
        'students' => 'integer',
        'sumatif_rows' => 'integer',
        'formatif_rows' => 'integer',
        'tahfidz_rows' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Isi cadangan dalam bentuk payload service.
     *
     * @return array{version:int, config:array, sumatif:array, formatif:array, tahfidz:?array}
     */
    public function payloadArray(): array
    {
        $payload = json_decode((string) $this->payload, true);
        $payload = is_array($payload) ? $payload : [];

        return [
            'version' => (int) ($payload['version'] ?? 1),
            'config' => is_array($payload['config'] ?? null) ? $payload['config'] : [],
            'sumatif' => is_array($payload['sumatif'] ?? null) ? $payload['sumatif'] : [],
            'formatif' => is_array($payload['formatif'] ?? null) ? $payload['formatif'] : [],
            'tahfidz' => is_array($payload['tahfidz'] ?? null) ? $payload['tahfidz'] : null,
        ];
    }

    /**
     * Metadata buku saat cadangan dibuat (label untuk tabel tanpa buka relasi).
     */
    public function metadataArray(): array
    {
        $meta = json_decode((string) $this->metadata, true);

        return is_array($meta) ? $meta : [];
    }

    /** Label jenis cadangan untuk ditampilkan. */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            'sebelum-perubahan' => 'Sebelum perubahan',
            'setelah-perubahan' => 'Setelah perubahan',
            'sebelum-pulihkan' => 'Sebelum pulihkan',
            'setelah-pulihkan' => 'Setelah pulihkan',
            'manual' => 'Manual',
            default => $this->source,
        };
    }
}
