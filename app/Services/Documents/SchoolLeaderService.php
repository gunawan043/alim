<?php

namespace App\Services\Documents;

use App\Models\GtkEducation;
use App\Models\GtkEmployment;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Identitas kepala sekolah untuk dokumen resmi.
 *
 * Prioritas nama: schools.principal_name → user principal → kosong.
 * Prioritas NUPY: schools.principal_nupy → principal_nip → gtk_employments.nupy.
 * Gelar diambil dari gtk_educations aktif, diurutkan dari jenjang terendah.
 */
class SchoolLeaderService
{
    /**
     * @return array{name: string, display_name: string, nupy: string}
     */
    public function forSchool(?School $school): array
    {
        if (! $school) {
            return ['name' => '', 'display_name' => '', 'nupy' => '', 'is_override' => false];
        }

        $visual = is_array($school->document_visual_settings) ? $school->document_visual_settings : [];
        $override = is_array($visual['leader'] ?? null) ? $visual['leader'] : [];
        $overrideName = trim((string) ($override['name'] ?? ''));
        $overrideNupy = trim((string) ($override['nupy'] ?? ''));

        // Nama dan NUPY bisa dioverride terpisah. Jangan abaikan NUPY khusus
        // dokumen hanya karena nama kepala sekolah dibiarkan otomatis.
        if ($overrideName !== '' || $overrideNupy !== '') {
            $auto = $this->autoForSchool($school);

            return [
                'name' => $overrideName !== '' ? $overrideName : $auto['name'],
                'display_name' => $overrideName !== '' ? $overrideName : $auto['display_name'],
                'nupy' => $overrideNupy !== '' ? $overrideNupy : $auto['nupy'],
                'is_override' => true,
            ];
        }

        return $this->autoForSchool($school);
    }

    /**
     * Identitas otomatis dari GTK, tanpa override dokumen.
     *
     * @return array{name: string, display_name: string, nupy: string, is_override: bool}
     */
    public function autoForSchool(?School $school): array
    {
        if (! $school) {
            return ['name' => '', 'display_name' => '', 'nupy' => '', 'is_override' => false];
        }

        $user = $school->principalUser
            ?? ($school->principal_user_id ? User::find($school->principal_user_id) : null);
        $employment = $user ? GtkEmployment::where('user_id', $user->id)->first() : null;

        $rawName = (string) ($school->principal_name ?: $user?->name ?: '');
        // Nilai pengisi seperti "-" bukan NUPY: kalau dibiarkan, ia menang
        // sebagai string truthy dan menutupi NUPY asli dari data GTK.
        $nupy = $this->bersihkanNupy($school->principal_nupy)
            ?: $this->bersihkanNupy($school->principal_nip)
            ?: $this->bersihkanNupy($employment?->nupy);

        return $this->build($rawName, $nupy, $user?->id);
    }

    /**
     * Penandatangan baku sebuah satuan pendidikan: kepala sekolah.
     *
     * Dipakai jalur simpan SK dan impor SK, supaya `signed_by` selalu terisi
     * walau kepala sekolah tidak memegang izin `decree.signer.certifiable`.
     * Data induk `schools.principal_user_id` adalah sumber kebenarannya.
     */
    public function signerForSchool(?School $school): ?User
    {
        if (! $school) {
            return null;
        }

        if ($school->principalUser) {
            return $school->principalUser;
        }

        return $school->principal_user_id ? User::find($school->principal_user_id) : null;
    }

    /**
     * Untuk penandatangan SK yang bukan selalu kepala sekolah.
     *
     * @return array{name: string, display_name: string, nupy: string}
     */
    public function forUser(?User $user, ?School $school = null, ?string $fallbackName = null, ?string $fallbackNupy = null): array
    {
        $employment = $user ? GtkEmployment::where('user_id', $user->id)->first() : null;
        $rawName = (string) ($fallbackName ?: $user?->name ?: '');
        $nupy = (string) ($fallbackNupy ?: $employment?->nupy ?: '');

        return $this->build($rawName, $nupy, $user?->id);
    }

    /**
     * @return array{name: string, display_name: string, nupy: string}
     */
    private function build(string $rawName, string $nupy, ?string $userId): array
    {
        $name = $this->capitalize($rawName);
        $degrees = $this->degrees($userId);

        if ($name === '') {
            return ['name' => '', 'display_name' => '', 'nupy' => $nupy, 'is_override' => false];
        }

        // Jangan ulangi gelar yang sudah tertulis di nama.
        $degrees = array_values(array_filter($degrees, fn ($degree) => ! str_contains($name, $degree)));

        $display = $name.($degrees !== [] ? ', '.implode(', ', $degrees) : '');

        return [
            'name' => $name,
            'display_name' => $display,
            'nupy' => $nupy,
            'is_override' => false,
        ];
    }

    /**
     * Buang nilai yang bukan nomor induk (pengisi "-", "/", "—", spasi).
     *
     * Kolom NIP/NUPY di master sekolah sering diisi tanda strip saat datanya
     * belum ada. Tanpa penyaringan, strip itu dianggap terisi sehingga nomor
     * dari data GTK tidak pernah dipakai.
     */
    private function bersihkanNupy(?string $nilai): string
    {
        $nilai = trim((string) $nilai);

        if ($nilai === '' || preg_match('/^[-–—\/\s.]+$/u', $nilai) === 1) {
            return '';
        }

        return $nilai;
    }

    /**
     * @return array<int, string>
     */
    private function degrees(?string $userId): array
    {
        if (! $userId) {
            return [];
        }

        $educations = GtkEducation::query()
            ->where('user_id', $userId)
            ->where('is_aktif', 1)
            ->orderBy('tahun_lulus')
            ->get();

        $degrees = [];
        $prefixes = [];

        foreach ($educations as $education) {
            $level = strtoupper(trim((string) $education->jenjang_pendidikan));
            $program = Str::lower((string) $education->jurusan);
            $degree = $this->degreeFor($level, $program);

            if ($degree === null) {
                continue;
            }

            if (str_ends_with($degree, '.')) {
                $prefixes[] = $degree;
            } else {
                $degrees[] = $degree;
            }
        }

        $degrees = array_values(array_unique($degrees));
        $prefixes = array_values(array_unique($prefixes));

        return array_merge($prefixes, $degrees);
    }

    private function degreeFor(string $level, string $program): ?string
    {
        $isEducation = str_contains($program, 'pendidikan') || str_contains($program, 'keguruan');

        return match (true) {
            $level === 'S3' => 'Dr.',
            $level === 'S2' && $isEducation => 'M.Pd',
            $level === 'S2' && str_contains($program, 'manajemen') => 'M.M',
            $level === 'S2' && str_contains($program, 'hukum') => 'M.H',
            $level === 'S2' && (str_contains($program, 'komputer') || str_contains($program, 'informatika')) => 'M.Kom',
            $level === 'S2' => 'M.Si',
            $level === 'S1' && $isEducation => 'S.Pd',
            $level === 'S1' && (str_contains($program, 'komputer') || str_contains($program, 'informatika') || str_contains($program, 'sistem informasi')) => 'S.Kom',
            $level === 'S1' && str_contains($program, 'akuntansi') => 'S.Ak',
            $level === 'S1' && (str_contains($program, 'manajemen') || str_contains($program, 'ekonomi')) => 'S.E',
            $level === 'S1' && str_contains($program, 'hukum') => 'S.H',
            default => null,
        };
    }

    private function capitalize(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            return '';
        }

        return Str::title(Str::lower($name));
    }
}
