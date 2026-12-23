<?php

namespace App\Models;

use App\Services\SecurityPolicy;
use App\Services\TotpService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'name',
        'name_ar',
        'name_ar_status',
        'name_ar_reviewed_at',
        'name_ar_reviewed_by',
        'username',
        'email',
        'password',
        'avatar',
        'ttd_path',
        'is_active',
        'must_change_password',
        'is_system_admin',
        'is_permanent',
        'last_login_at',
        'google_id',
        'no_kk',
        'nik_wali',
        'no_hp',
        'hubungan',
        'is_wali',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'google_token',
        'two_factor_secret',
    ];

    protected $casts = [
        'id' => 'string',
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'name_ar_reviewed_at' => 'datetime',
        'two_factor_confirmed_at' => 'datetime',
        'locked_at' => 'datetime',
        'locked_until' => 'datetime',
        'is_active' => 'boolean',
        'must_change_password' => 'boolean',
        'is_system_admin' => 'boolean',
        'is_permanent' => 'boolean',
        'is_wali' => 'boolean',
        'failed_login_attempts' => 'integer',
        'google_id' => 'string',
        'no_kk' => 'string',
        'nik_wali' => 'string',
        'no_hp' => 'string',
        'hubungan' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ── Wali Relations ───────────────────────────────────────────────────────

    public function students()
    {
        return $this->hasManyThrough(
            Student::class,
            WaliSantri::class,
            'user_id',
            'id',
            'id',
            'student_id'
        )->where('wali_santri.status', WaliSantri::STATUS_ACTIVE);
    }

    /**
     * Perangkat mobile yang terdaftar untuk push notification.
     */
    public function userDevices()
    {
        return $this->hasMany(UserDevice::class);
    }

    /**
     * Subscription Web Push untuk browser user.
     */
    public function webPushSubscriptions()
    {
        return $this->hasMany(WebPushSubscription::class);
    }

    // ── Relations ─────────────────────────────────────────────────────────────
    public function gtkProfile()
    {
        return $this->hasOne(GtkProfile::class);
    }

    public function studentProfile()
    {
        return $this->hasOne(Student::class, 'user_id');
    }

    public function studentOperatorAssignments()
    {
        return $this->hasMany(StudentOperatorAssignment::class);
    }

    public function isStudentOperator(): bool
    {
        return $this->hasRole('Operator Perpustakaan Santri')
            || $this->hasRole('Operator Asrama Santri');
    }

    public function gtkWorkUnits()
    {
        return $this->hasMany(GtkWorkUnit::class);
    }

    public function primaryWorkUnit()
    {
        return $this->hasOne(GtkWorkUnit::class)->where('is_primary', true);
    }

    /**
     * Satuan kerja yang dipimpin user.
     * Sumber: kepala sekolah, kepala asrama, jabatan KEPALA... pada GTK Work Unit,
     * atau metadata work unit (head_user_id).
     *
     * @return array<int, string>
     */
    public function headedWorkUnitIds(): array
    {
        $ids = collect();

        $ids = $ids->merge(
            School::query()->where('principal_user_id', $this->id)->pluck('work_unit_id')
        );

        $ids = $ids->merge(
            Dormitory::query()->where('head_id', $this->id)->pluck('work_unit_id')
        );

        $ids = $ids->merge(
            GtkWorkUnit::query()
                ->where('user_id', $this->id)
                ->current()
                ->where('jabatan', 'like', 'KEPALA%')
                ->where('jabatan', 'not like', 'KEPALA TATA USAHA%')
                ->pluck('work_unit_id')
        );

        $ids = $ids->merge(
            WorkUnit::query()
                ->where('metadata->head_user_id', $this->id)
                ->pluck('id')
        );

        return $ids->filter()->unique()->values()->all();
    }

    public function isWorkUnitHead(?string $workUnitId = null): bool
    {
        $headedIds = $this->headedWorkUnitIds();

        return $workUnitId
            ? in_array($workUnitId, $headedIds, true)
            : $headedIds !== [];
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    public function divisiSubscriptions()
    {
        return $this->belongsToMany(Divisi::class, 'user_divisi_subscriptions')
            ->withTimestamps();
    }

    public function subscribedDivisis(): BelongsToMany
    {
        return $this->divisiSubscriptions();
    }

    public function workUnitHistories()
    {
        return $this->hasMany(GtkWorkUnitHistory::class);
    }

    public function transferRequests()
    {
        return $this->hasMany(GtkTransferRequest::class, 'user_id');
    }

    public function performedTransfers()
    {
        return $this->hasMany(GtkTransferRequest::class, 'performed_by');
    }

    public function approvalRequests()
    {
        return $this->hasMany(ApprovalRequest::class, 'requested_by');
    }

    public function approvalActions()
    {
        return $this->hasMany(ApprovalAction::class, 'approved_by');
    }

    public function sessions()
    {
        return $this->hasMany(Session::class);
    }

    public function secureAccessTokens()
    {
        return $this->hasMany(SecureAccessToken::class);
    }

    public function passwordOtps()
    {
        return $this->hasMany(PasswordOtp::class);
    }

    public function employment()
    {
        return $this->hasOne(GtkEmployment::class);
    }

    public function employments()
    {
        return $this->hasMany(GtkEmployment::class, 'user_id');
    }

    public function competencies()
    {
        return $this->hasMany(GtkCompetency::class);
    }

    public function trainings()
    {
        return $this->hasMany(GtkTraining::class);
    }

    public function additionalTasks()
    {
        return $this->hasMany(GtkAdditionalTask::class);
    }

    /**
     * Alias "tugas tambahan" yang dipakai sidebar — hanya tugas aktif
     * (tst kosong atau belum berakhir).
     */
    public function tugasTambahan()
    {
        return $this->hasMany(GtkAdditionalTask::class, 'user_id')
            ->where(function ($q) {
                $q->whereNull('tst')->orWhereDate('tst', '>=', today());
            });
    }

    public function careerPaths()
    {
        return $this->hasMany(GtkCareerPath::class);
    }

    public function pension()
    {
        return $this->hasOne(GtkPension::class, 'user_id');
    }

    public function educations()
    {
        return $this->hasMany(GtkEducation::class);
    }

    public function contact()
    {
        return $this->hasOne(GtkContact::class);
    }

    public function roomSupervisors()
    {
        return $this->hasMany(RoomSupervisor::class, 'user_id');
    }

    public function activeRoomSupervisions()
    {
        return $this->hasMany(RoomSupervisor::class, 'user_id')
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', today());
            })
            ->whereDate('start_date', '<=', today());
    }

    // NOTE: 'password' is already hashed via the 'password' => 'hashed' cast.
    // Do NOT use Hash::make() in seeders — pass the plain password.

    public function getMaskedEmailAttribute()
    {
        $email = $this->email;
        $parts = explode('@', $email);
        if (count($parts) == 2) {
            $username = $parts[0];
            $domain = $parts[1];

            if (strlen($username) > 2) {
                $maskedUsername = substr($username, 0, 2).str_repeat('*', strlen($username) - 2);

                return $maskedUsername.'@'.$domain;
            }
        }

        return $email;
    }

    public function hasTotpEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->getTotpSecret() !== null;
    }

    public function getTotpSecret(): ?string
    {
        if (empty($this->two_factor_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString($this->two_factor_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    public function setTotpSecret(string $secret, bool $confirmed = false): void
    {
        $this->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => $confirmed ? now() : null,
        ])->save();
    }

    public function clearTotp(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    public function getTotpUriAttribute(): ?string
    {
        $secret = $this->getTotpSecret();

        return $secret ? TotpService::otpauthUri($secret, (string) $this->email) : null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeLocked($query)
    {
        return $query->whereNotNull('locked_until')
            ->where('locked_until', '>', now());
    }

    public function incrementFailedLoginAttempts(): void
    {
        $this->failed_login_attempts += 1;

        if ($this->failed_login_attempts >= SecurityPolicy::maxLoginAttempts()) {
            $this->locked_until = now()->addMinutes(SecurityPolicy::lockoutMinutes());
            $this->locked_at = now();
        }

        $this->save();
    }

    public function resetFailedLoginAttempts(): void
    {
        $this->failed_login_attempts = 0;
        $this->locked_until = null;
        $this->locked_at = null;
        $this->save();
    }

    public function isLocked()
    {
        return $this->locked_until && $this->locked_until > now();
    }

    // AUDIT LOGGING
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });

        static::created(function ($user) {
            static::writeAuditLog($user, 'USER_CREATED');
        });

        static::updated(function ($user) {
            static::writeAuditLog($user, 'USER_UPDATED');
        });

        static::deleted(function ($user) {
            static::writeAuditLog($user, 'USER_DELETED');
        });
    }

    /**
     * Write a USER_* audit log entry. If the authenticated user referenced by
     * the request no longer exists (e.g. after migrate:fresh with a stale
     * session), null is stored in user_id rather than crashing the FK.
     */
    private static function writeAuditLog(self $user, string $action): void
    {
        $actorId = auth()->id();

        if ($actorId !== null && ! DB::table('users')->where('id', $actorId)->exists()) {
            $actorId = null;
        }

        AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'table_name' => 'users',
            'record_id' => $user->id,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    public function gtkEmployment()
    {
        return $this->employment(); // Alias ke employment
    }

    public function gtkContact()
    {
        return $this->hasOne(GtkContact::class);
    }

    public function gtkHealthData()
    {
        return $this->hasOne(GtkHealthData::class);
    }

    public function workUnits()
    {
        return $this->gtkWorkUnits();
    }

    public function gtkEducations()
    {
        return $this->hasMany(GtkEducation::class, 'user_id');
    }

    public function getMaskedNikAttribute()
    {
        $nik = $this->nik;
        if ($nik && strlen($nik) >= 16) {
            return substr($nik, 0, 6).'••••••••'.substr($nik, -2);
        }

        return str_repeat('•', 16);
    }

    public function getMaskedNoKkAttribute()
    {
        $no_kk = $this->no_kk;
        if ($no_kk && strlen($no_kk) >= 16) {
            return substr($no_kk, 0, 4).'••••••••'.substr($no_kk, -4);
        }

        return str_repeat('•', 16);
    }

    // ── Wali-Santri relationships ──────────────────────────────────────────

    public function waliSantri()
    {
        return $this->hasMany(WaliSantri::class, 'user_id');
    }

    public function activeWaliSantri()
    {
        return $this->hasMany(WaliSantri::class, 'user_id')->where('status', 'active');
    }

    public function linkedStudents()
    {
        return $this->belongsToMany(
            Student::class,
            'wali_santri',
            'user_id',
            'student_id'
        )->withPivot(['role', 'is_primary', 'status', 'created_at'])
            ->wherePivot('status', 'active')
            ->withTimestamps();
    }

    public function verifiedWaliLinks()
    {
        return $this->hasMany(WaliSantri::class, 'verified_by');
    }

    public function recruitmentProfile()
    {
        return $this->hasOne(RecruitmentProfile::class);
    }

    public function verifiedEducations()
    {
        return $this->hasMany(RecruitmentEducation::class, 'verified_by');
    }

    public function verifiedTrainings()
    {
        return $this->hasMany(RecruitmentTraining::class, 'verified_by');
    }

    public function verifiedDocuments()
    {
        return $this->hasMany(RecruitmentDocument::class, 'verified_by');
    }

    public function createdJobs()
    {
        return $this->hasMany(RecruitmentJob::class, 'created_by');
    }

    public function approvedJobs()
    {
        return $this->hasMany(RecruitmentJob::class, 'approved_by');
    }

    public function processedApplications()
    {
        return $this->hasMany(RecruitmentApplication::class, 'processed_by');
    }

    // ── AUTH CONTRACT (Sprint 1, ADR-018) ────────────────────────────────────
    //
    // Callers MUST go through effectiveRoles() rather than calling
    // Spatie's ->roles / ->getRoleNames directly. This keeps the role
    // abstraction centralised and lets us swap the source-of-truth later
    // (e.g. merge legacy DB roles with Spatie-cached roles) without
    // scattering that knowledge across controllers.

    public function isSystemAdmin(): bool
    {
        return (bool) ($this->is_system_admin ?? false);
    }

    public function isSuperAdmin(): bool
    {
        if ($this->isSystemAdmin()) {
            return true;
        }

        try {
            return $this->hasRole('Super Admin');
        } catch (\Throwable) {
            return false;
        }
    }

    public function isPermanent(): bool
    {
        return (bool) ($this->is_permanent ?? false);
    }

    /**
     * Active structural assignments for this user.
     */
    public function activeAssignments()
    {
        return StructuralAssignment::active()->where('user_id', $this->id)->with(['position.domain'])->get();
    }

    /**
     * @return list<string> Sorted, unique role identifiers.
     */
    public function effectiveRoles(): array
    {
        try {
            $roles = $this->getRoleNames();
        } catch (\Throwable) {
            $roles = collect();
        }

        $names = $roles
            ->map(static fn ($name) => strtolower(trim((string) $name)))
            ->filter(static fn ($name) => $name !== '')
            ->unique()
            ->values()
            ->all();

        sort($names);

        return $names;
    }

    /**
     * Daftar role yang termasuk dalam kategori "user asrama"
     * (termasuk admin asrama, kepala asrama, wali asrama, dsb.).
     * Role-role ini tidak boleh CRUD data Santri tapi tetap bisa CRUD Mahrom
     * dan hanya melihat Santri yang mondok (active DormitoryResident).
     *
     * @var string[]
     */
    public const DORMITORY_ROLES = [
        'kepala asrama',
        'admin asrama',
        'admin pendidikan',
        'kepala uks',
        'admin uks putra',
        'admin uks putri',
        'admin kesehatan',
        'wali asrama',
        'asrama',
    ];

    /**
     * Tentukan apakah user saat ini termasuk kategori user asrama.
     */
    public function isDormitoryUser(): bool
    {
        $roles = $this->effectiveRoles();

        if (empty($roles)) {
            return false;
        }

        return (bool) array_intersect($roles, self::DORMITORY_ROLES);
    }

    /**
     * ID rombel yang diwalikan (wali kelas) pada tahun ajaran aktif.
     * Sumber: kolom homeroom_teacher_id dan/atau HomeroomAssignment aktif.
     *
     * @return array<int, string>
     */
    public function homeroomStudyGroupIds(?string $academicYearId = null): array
    {
        $yearId = $academicYearId ?? AcademicYear::where('is_active', true)->value('id');

        $fromGroups = StudyGroup::withoutGlobalScope('school_context')
            ->where('homeroom_teacher_id', $this->id)
            ->where('is_active', true)
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->pluck('id');

        $fromAssignments = HomeroomAssignment::query()
            ->where('teacher_id', $this->id)
            ->where('status', 'active')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->pluck('study_group_id');

        return $fromGroups->merge($fromAssignments)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function isHomeroomTeacher(?string $academicYearId = null): bool
    {
        return $this->homeroomStudyGroupIds($academicYearId) !== [];
    }

    /**
     * Apakah santri terdaftar pada rombel yang diwalikan user (TA aktif)?
     */
    public function isHomeroomTeacherOf(Student $student, ?string $academicYearId = null): bool
    {
        $groupIds = $this->homeroomStudyGroupIds($academicYearId);

        if ($groupIds === []) {
            return false;
        }

        $yearId = $academicYearId ?? AcademicYear::where('is_active', true)->value('id');

        return StudentClassHistory::query()
            ->where('student_id', $student->id)
            ->whereIn('study_group_id', $groupIds)
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->exists();
    }

    /**
     * UUIDs of domains active for this user, derived from their
     * StructuralAssignment rows (not from Spatie roles).
     *
     * @return list<string>
     */
    public function activeDomainIds(): array
    {
        return StructuralAssignment::active()
            ->where('user_id', $this->id)
            ->with(['position.domain'])
            ->get()
            ->pluck('position.domain.id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Active Domain models for this user.
     *
     * @return Collection<int, Domain>
     */
    public function activeDomains()
    {
        return Domain::whereIn('id', $this->activeDomainIds())->get();
    }

    /**
     * Effective permission names = direct Spatie permissions ∪ union of
     * all active assignment domain permissions.
     *
     * @return list<string>
     */
    public function effectivePermissionNames(): array
    {
        $directPerms = [];
        try {
            $directPerms = $this->getAllPermissions()->pluck('name')->toArray();
        } catch (\Throwable) {
            $directPerms = [];
        }

        $domainPerms = [];
        foreach ($this->activeDomains() as $domain) {
            foreach ($domain->permissions as $perm) {
                $domainPerms[] = $perm->name;
            }
        }

        $union = array_unique(array_merge($directPerms, $domainPerms));
        sort($union);

        return $union;
    }

    /**
     * Check if user has a specific permission, considering both direct Spatie
     * grants AND the union of active assignment domain permissions.
     */
    public function hasDomainPermission(string $permission): bool
    {
        if ($this->can($permission)) {
            return true;
        }

        return in_array($permission, $this->effectivePermissionNames(), true);
    }

    /**
     * Check if user has access to a specific dormitory based on their
     * Staf Perizinan assignment scope or Kepala Asrama role.
     */
    public function canAccessDormitory(string $dormitoryId): bool
    {
        if ($this->isSystemAdmin() || (method_exists($this, 'isSuperAdmin') && $this->isSuperAdmin())) {
            return true;
        }

        $dormitory = Dormitory::withTrashed()->find($dormitoryId);
        if ($dormitory && $this->id === $dormitory->head_id) {
            return true;
        }

        if (DormitoryStaffAssignment::active()
            ->where('user_id', $this->id)
            ->where('dormitory_id', $dormitoryId)
            ->exists()) {
            return true;
        }

        if (StudentOperatorAssignment::query()
            ->where('user_id', $this->id)
            ->where('operator_type', 'asrama')
            ->where('dormitory_id', $dormitoryId)
            ->where('is_active', true)
            ->exists()) {
            return true;
        }

        // Wali kamar aktif juga berhak mengakses asrama tempat kamarnya.
        if (RoomSupervisor::active()
            ->where('user_id', $this->id)
            ->where('dormitory_id', $dormitoryId)
            ->exists()) {
            return true;
        }

        // Wali Asrama ditetapkan sebagai supervisor gedung (wing), bukan
        // selalu tercatat sebagai staf asrama. Akses mengikuti gedungnya.
        if (\App\Models\DormitoryWing::query()
            ->where('supervisor_id', $this->id)
            ->where('dormitory_id', $dormitoryId)
            ->exists()) {
            return true;
        }

        // Role Asrama (Kepala/Admin/Staf/Wali/Operator) mengakses asrama pada
        // satuan kerja atau satuan pendidikan yang sama. Sebelumnya sidebar
        // asrama tampil tetapi halaman izin menolak dengan 403.
        if (method_exists($this, 'hasAnyRole')
            && $this->hasAnyRole(['Asrama', 'Kepala Asrama', 'Admin Asrama', 'Wali Asrama', 'Operator Asrama Santri'])) {
            if ($dormitory) {
                $workUnitIds = \App\Models\GtkWorkUnit::query()
                    ->where('user_id', $this->id)
                    ->current()
                    ->pluck('work_unit_id')
                    ->filter()
                    ->all();

                if ($dormitory->work_unit_id && in_array((string) $dormitory->work_unit_id, array_map('strval', $workUnitIds), true)) {
                    return true;
                }

                // Satuan kerja PPS Diniyah dan unit Asrama PPS berbeda,
                // tetapi still satu satuan pendidikan. Cocokkan lewat sekolah
                // dari satuan kerja user.
                $workUnitSchoolIds = \App\Models\GtkWorkUnit::query()
                    ->where('user_id', $this->id)
                    ->current()
                    ->with('workUnit.school')
                    ->get()
                    ->map(fn ($placement) => (string) ($placement->workUnit?->school?->id ?? ''))
                    ->filter()
                    ->all();

                if ($dormitory->school_id && in_array((string) $dormitory->school_id, $workUnitSchoolIds, true)) {
                    return true;
                }

                if ($dormitory->school_id
                    && $this->employment?->school_id
                    && (string) $dormitory->school_id === (string) $this->employment->school_id) {
                    return true;
                }
            }
        }

        // Tugas tambahan Staf Asrama (SK/penugasan operasional) memberi akses
        // ke asrama pada satuan pendidikan yang sama. Tanpa ini, sidebar
        // Staf Asrama tampil tetapi seluruh tautannya 403.
        $duties = collect();
        if (method_exists($this, 'tugasTambahan')) {
            $duties = $duties->merge($this->tugasTambahan()->pluck('nama_tugas'));
        }
        if (class_exists(\App\Models\OtherTeacherTask::class)) {
            $duties = $duties->merge(
                \App\Models\OtherTeacherTask::query()
                    ->where('teacher_id', $this->id)
                    ->where('is_active', 1)
                    ->pluck('task_name')
            );
        }
        $isStafAsrama = $duties->filter()->contains(
            fn ($duty) => str_contains(mb_strtolower((string) $duty), 'staf asrama')
        );

        if ($isStafAsrama && $dormitory !== null) {
            $schoolId = request()->attributes->get('schoolContextId') ?: $this->employment?->school_id;
            if ($schoolId && (string) $dormitory->school_id === (string) $schoolId) {
                return true;
            }
        }

        // Staf Perizinan: akses lintas asrama SESUAI GENDER (saling backup).
        $scope = $this->perizinanGenderScope();

        return $scope !== null
            && $dormitory !== null
            && in_array($dormitory->gender, [$scope, 'campuran'], true);
    }

    /**
     * Gender scope Staf Perizinan (putra/putri) dari role/jabatan;
     * fallback dari asrama yang sudah ditugaskan. Null = bukan staf perizinan.
     */
    public function perizinanGenderScope(): ?string
    {
        $haystack = mb_strtolower(implode(' ', $this->effectiveRoles()).' '.($this->employment?->jabatan ?? ''));

        if (! str_contains($haystack, 'perizinan')) {
            return null;
        }

        if (str_contains($haystack, 'putri')) {
            return 'putri';
        }

        if (str_contains($haystack, 'putra')) {
            return 'putra';
        }

        return Dormitory::query()
            ->whereIn('id', DormitoryStaffAssignment::active()->where('user_id', $this->id)->pluck('dormitory_id'))
            ->whereIn('gender', ['putra', 'putri'])
            ->value('gender');
    }

    /**
     * Get list of dormitory IDs this user has access to as Staf Perizinan.
     *
     * @return array<int, string>
     */
    public function accessibleDormitoryIds(): array
    {
        $assigned = DormitoryStaffAssignment::active()
            ->where('user_id', $this->id)
            ->pluck('dormitory_id');

        $scope = $this->perizinanGenderScope();

        if ($scope) {
            $assigned = $assigned->merge(
                Dormitory::query()
                    ->whereIn('gender', [$scope, 'campuran'])
                    ->where('is_active', true)
                    ->pluck('id')
            );
        }

        return $assigned->unique()->values()->toArray();
    }

    /**
     * Batas asrama untuk data mahrom.
     *
     * Mengikuti menu Data Santri: user asrama melihat seluruh santri yang
     * mondok, bukan hanya asrama yang ditugaskan padanya. Sebelumnya cakupan
     * diambil dari penugasan asrama, sehingga user yang belum punya
     * penugasan tidak melihat satu data pun dan tidak dapat mengedit mahrom.
     *
     * UKS tetap dibatasi sektor: Staf/Admin UKS Putra hanya asrama putra,
     * Putri hanya asrama putri, Kepala UKS semua.
     *
     * null berarti tanpa batas asrama.
     *
     * @return array<int, string>|null
     */
    public function mahromDormitoryScope(): ?array
    {
        if (! $this->isDormitoryUser() && ! $this->hasRole('UKS')) {
            return null;
        }

        $query = Dormitory::query()->where('is_active', true);

        // Role UKS tidak membawa sektor; sektornya dibaca dari jabatan & tugas.
        if ($this->hasRole('UKS') && ! $this->isDormitoryUser()) {
            $sektor = $this->uksSector();

            if ($sektor !== null) {
                $query->whereIn('gender', [$sektor, 'campuran']);
            }
        }

        return $query->pluck('id')->all();
    }

    /**
     * Sektor UKS user: 'putra', 'putri', atau null (Kepala/tanpa sektor).
     */
    public function uksSector(): ?string
    {
        $sumber = mb_strtolower(
            implode(' ', $this->effectiveRoles()).' '.($this->employment?->jabatan ?? '')
        );

        foreach (GtkAdditionalTask::query()
            ->where('user_id', $this->id)
            ->where(function ($q) {
                $q->whereNull('tst')->orWhereDate('tst', '>=', today());
            })
            ->pluck('nama_tugas') as $tugas) {
            $sumber .= ' '.mb_strtolower((string) $tugas);
        }

        if (str_contains($sumber, 'putri')) {
            return 'putri';
        }

        if (str_contains($sumber, 'putra')) {
            return 'putra';
        }

        return null;
    }
}
