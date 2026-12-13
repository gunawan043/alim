<?php

namespace App\Support;

use App\Models\Dormitory;
use App\Models\GtkWorkUnit;
use App\Models\HumasSlider;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Wewenang pengelola Slider Beranda mobile.
 *
 * Slider terikat pada SATUAN KERJA, bukan pada peran. Artinya:
 * - Super Admin / Humas Personalia → global (tanpa satuan kerja).
 * - Waka, Tata Usaha Satuan Pendidikan → satuan kerja sekolah tempat ia bekerja.
 * - Staf/pengurus Asrama → satuan kerja asrama tempat ia bertugas.
 *
 * Tidak ada pewarisan lintas asrama maupun lintas satuan pendidikan: pengurus
 * asrama A tidak dapat menyentuh slide asrama B, dan TU sekolah A tidak dapat
 * menyentuh slide sekolah B. Hanya super admin yang boleh mengelola semuanya.
 */
class SliderScope
{
    /**
     * Jabatan asrama yang berhak mengelola slider asrama. Tata Usaha Asrama
     * dan Staf Perizinan dikecualikan karena bekerja untuk sekolah, bukan
     * untuk pengasuhan penghuni asrama.
     */
    private const ASRAMA_JABATAN_EXCLUDED = [
        'TATA USAHA ASRAMA',
        'STAF PERIZINAN',
    ];

    public function isGlobalManager(User $user): bool
    {
        return $user->isSystemAdmin()
            || $user->isSuperAdmin()
            || $user->hasRole('Humas Personalia');
    }

    public function canManage(User $user): bool
    {
        if ($this->isGlobalManager($user)) {
            return true;
        }

        return $this->contextFor($user) !== null;
    }

    /**
     * Satuan kerja tempat user membuat slider baru.
     *
     * @return array{work_unit_id: ?string, school_id: ?string, dormitory_id: ?string, label: string, global: bool}|null
     */
    public function contextFor(User $user): ?array
    {
        if ($this->isGlobalManager($user)) {
            return [
                'work_unit_id' => null,
                'school_id' => null,
                'dormitory_id' => null,
                'label' => 'Global (semua wali)',
                'global' => true,
            ];
        }

        if (! $this->isSchoolManager($user) && ! $this->hasAsramaPlacement($user)) {
            return null;
        }

        $dormitory = $this->authorDormitory($user);

        if ($dormitory) {
            return [
                'work_unit_id' => $dormitory->work_unit_id,
                'school_id' => $dormitory->school_id,
                'dormitory_id' => $dormitory->id,
                'label' => 'Asrama: '.$dormitory->name,
                'global' => false,
            ];
        }

        $school = $this->authorSchool($user);

        if (! $school) {
            return null;
        }

        return [
            'work_unit_id' => $school->work_unit_id,
            'school_id' => $school->id,
            'dormitory_id' => null,
            'label' => 'Sekolah: '.$school->name,
            'global' => false,
        ];
    }

    public function canManageSlider(User $user, HumasSlider $slider): bool
    {
        if ($this->isGlobalManager($user)) {
            return true;
        }

        $context = $this->contextFor($user);

        if ($context === null || $context['global']) {
            return false;
        }

        if ($context['dormitory_id']) {
            return (string) $slider->dormitory_id === (string) $context['dormitory_id'];
        }

        // Pengelola sekolah hanya memegang slide sekolahnya sendiri, bukan
        // slide asrama di sekolah tersebut (itu milik pengurus asrama).
        return $slider->dormitory_id === null
            && (string) $slider->school_id === (string) $context['school_id'];
    }

    /**
     * Waka / Tata Usaha / Satuan Pendidikan (atau pemegang tugas struktural
     * di sekolah). Dipakai sebagai syarat awal; satuan kerjanya tetap harus
     * ditemukan agar slider bisa dibuat.
     */
    public function isSchoolManager(User $user): bool
    {
        $roles = [
            'Satuan Pendidikan',
            'Kepala Sekolah',
            'Wakil Kepala Sekolah',
            'Tata Usaha',
            'Admin Tata Usaha',
        ];

        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Asrama tempat user bertugas (penugasan aktif dengan jabatan asrama).
     */
    public function authorDormitory(User $user): ?Dormitory
    {
        $workUnitIds = $this->asramaWorkUnitIds($user);

        if ($workUnitIds->isEmpty()) {
            return null;
        }

        return Dormitory::query()
            ->whereIn('work_unit_id', $workUnitIds)
            ->orderBy('name')
            ->first();
    }

    public function hasAsramaPlacement(User $user): bool
    {
        return $this->asramaWorkUnitIds($user)->isNotEmpty();
    }

    /**
     * @return Collection<int, string>
     */
    private function asramaWorkUnitIds(User $user)
    {
        return GtkWorkUnit::query()
            ->where('user_id', $user->id)
            ->get(['work_unit_id', 'jabatan'])
            ->filter(fn (GtkWorkUnit $placement) => $this->isAsramaJabatan($placement->jabatan))
            ->pluck('work_unit_id')
            ->filter()
            ->unique()
            ->values();
    }

    public function authorSchool(User $user): ?School
    {
        $schoolId = $user->employment?->school_id;

        if ($schoolId) {
            $school = School::find($schoolId);

            if ($school) {
                return $school;
            }
        }

        $workUnitIds = GtkWorkUnit::query()
            ->where('user_id', $user->id)
            ->pluck('work_unit_id')
            ->filter()
            ->unique()
            ->values();

        if ($workUnitIds->isEmpty()) {
            return null;
        }

        return School::query()
            ->whereIn('work_unit_id', $workUnitIds)
            ->orderBy('name')
            ->first();
    }

    private function isAsramaJabatan(?string $jabatan): bool
    {
        $jabatan = strtoupper(trim((string) $jabatan));

        if ($jabatan === '' || ! str_contains($jabatan, 'ASRAMA')) {
            return false;
        }

        foreach (self::ASRAMA_JABATAN_EXCLUDED as $excluded) {
            if (str_contains($jabatan, $excluded)) {
                return false;
            }
        }

        return true;
    }
}
