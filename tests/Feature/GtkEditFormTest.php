<?php

namespace Tests\Feature;

use App\Http\Controllers\GtkWizardController;
use App\Models\Domain;
use App\Models\GtkEmployment;
use App\Models\GtkProfile;
use App\Models\GtkWorkUnit;
use App\Models\JenisGtk;
use App\Models\Province;
use App\Models\Role;
use App\Models\StructuralPosition;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class GtkEditFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $target;

    private StructuralPosition $jabatan;

    private JenisGtk $jenisGtk;

    private WorkUnit $workUnit;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web'], ['level' => 1]);

        $this->admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin.edit@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);

        $this->jenisGtk = JenisGtk::create([
            'nama' => 'Tenaga Kependidikan Satuan Pendidikan',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->jabatan = StructuralPosition::create([
            'code' => 'guru-umum-'.Str::lower(Str::random(5)),
            'name' => 'Guru Umum',
            'level' => 'pondok',
            'hierarchy_level' => 5,
            'is_active' => true,
            'jenis_gtk_id' => $this->jenisGtk->id,
        ]);

        $this->workUnit = WorkUnit::create([
            'name' => 'Unit Test '.Str::random(5),
            'code' => 'WU-'.Str::upper(Str::random(5)),
            'type' => 'Unit Akademik',
            'is_active' => true,
        ]);

        $this->target = User::create([
            'name' => 'Guru Target',
            'email' => 'guru.target@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $profile = GtkProfile::create([
            'user_id' => $this->target->id,
            'nik' => '1234567890123456',
            'tempat_lahir' => 'Mataram',
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
        ]);
        $this->target->setRelation('gtkProfile', $profile);

        GtkEmployment::create([
            'user_id' => $this->target->id,
            'nupy' => '90000001',
            'status_kepegawaian' => 'GTY',
            'jenis_gtk_id' => $this->jenisGtk->id,
            'jabatan_id' => $this->jabatan->id,
            'jabatan' => $this->jabatan->name,
            'tmt' => '2020-01-01',
            'nomor_sk' => 'SK-001',
            'tanggal_sk' => '2020-01-01',
        ]);

        GtkWorkUnit::create([
            'user_id' => $this->target->id,
            'work_unit_id' => $this->workUnit->id,
            'is_primary' => true,
        ]);
    }

    private function requestPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Guru Target',
            'email' => 'guru.target@test.local',
            'nik' => '1234567890123456',
            'tempat_lahir' => 'Mataram',
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
            'kontak' => ['no_hp' => '081234567890'],
            'kepegawaian' => [
                'nupy' => '90000001',
                'jenis_gtk' => $this->jenisGtk->id,
                'jabatan' => $this->jabatan->id,
                'status_kepegawaian' => 'GTY',
                'tmt' => '2020-01-01',
                'nomor_sk' => 'SK-001',
                'tanggal_sk' => '2020-01-01',
            ],
            'work_unit_id' => $this->workUnit->id,
            'alamat_domisili' => [
                'province_code' => $this->provinceCode(),
                'city_code' => $this->cityCode(),
                'district_code' => $this->districtCode(),
                'village_code' => $this->villageCode(),
                'jalan' => 'Jl. Mawar',
                'rt_rw' => '001/002',
            ],
        ], $overrides);
    }

    private function provinceCode(): string
    {
        $row = Province::first();
        if (! $row) {
            $row = Province::create(['code' => '51', 'name' => 'Nusa Tenggara Barat']);
        }

        return $row->code;
    }

    private function cityCode(): string
    {
        $p = $this->provinceCode();
        $row = \App\Models\City::where('province_code', $p)->first();
        if (! $row) {
            $row = \App\Models\City::create(['code' => '51.71', 'name' => 'Mataram', 'province_code' => $p]);
        }

        return $row->code;
    }

    private function districtCode(): string
    {
        $c = $this->cityCode();
        $row = \App\Models\District::where('city_code', $c)->first();
        if (! $row) {
            $row = \App\Models\District::create(['code' => '51.71.01', 'name' => 'Ampenan', 'city_code' => $c]);
        }

        return $row->code;
    }

    private function villageCode(): string
    {
        $d = $this->districtCode();
        $row = \App\Models\Village::where('district_code', $d)->first();
        if (! $row) {
            $row = \App\Models\Village::create(['code' => '51.71.01.1001', 'name' => 'Ampenan', 'district_code' => $d]);
        }

        return $row->code;
    }

    private function request(array $payload): Request
    {
        $request = Request::create('/', 'PUT', $payload);
        $request->setUserResolver(fn () => $this->admin);
        $request->attributes->set('schoolContextId', null);

        return $request;
    }

    public function test_edit_view_sends_jabatan_payload_for_every_active_position(): void
    {
        $this->actingAs($this->admin);

        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => $this->admin);

        $view = app(GtkWizardController::class)->edit($request, (string) $this->admin->id, (string) $this->target->id);
        $data = $view->getData();

        $this->assertArrayHasKey('jabatanPayload', $data);
        $payload = collect($data['jabatanPayload']);
        $this->assertTrue($payload->contains('id', $this->jabatan->id));
        $entry = $payload->firstWhere('id', $this->jabatan->id);
        $this->assertSame($this->jenisGtk->id, $entry['jenis_gtk_id']);
        $this->assertSame('Guru Umum', $entry['nama']);
    }

    public function test_update_accepts_jabatan_uuid_and_saves_master_name_and_id(): void
    {
        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());

        $employment = GtkEmployment::where('user_id', $this->target->id)->firstOrFail();
        $this->assertSame($this->jabatan->id, $employment->jabatan_id);
        $this->assertSame('Guru Umum', $employment->jabatan);
        $this->assertSame($this->jenisGtk->id, $employment->jenis_gtk_id);
    }

    public function test_update_keeps_existing_password_when_form_does_not_send_one(): void
    {
        $before = $this->target->password;

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($before, $this->target->fresh()->password);
    }

    public function test_update_without_pendidikan_key_does_not_wipe_education_rows(): void
    {
        $edu = \App\Models\GtkEducation::create([
            'user_id' => $this->target->id,
            'jenjang_pendidikan' => 'S1',
            'nama_satuan_pendidikan' => 'Universitas Test',
            'tahun_lulus' => 2015,
        ]);

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('gtk_educations', ['id' => $edu->id]);
    }

    public function test_update_without_anggota_keluarga_key_does_not_wipe_family_members(): void
    {
        app(\App\Services\GtkFamilyService::class)->sync(
            $this->target->gtkProfile,
            [[
                'relationship' => 'istri',
                'nama' => 'Istri Target',
                'jenis_kelamin' => 'P',
            ]]
        );

        $countBefore = \App\Models\GtkFamilyMember::count();
        $this->assertGreaterThan(0, $countBefore);

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($countBefore, \App\Models\GtkFamilyMember::count());
    }

    private function domain(string $code): Domain
    {
        return Domain::firstOrCreate(
            ['code' => $code],
            ['name' => ucfirst(str_replace('_', ' ', $code)), 'is_active' => true]
        );
    }

    public function test_update_rejects_jabatan_from_another_work_unit_domain(): void
    {
        $unitDomain = $this->domain('unit_test_a');
        $otherDomain = $this->domain('unit_test_b');

        $unit = WorkUnit::findOrFail($this->workUnit->id);
        $unit->update(['domain_id' => $unitDomain->id]);

        // Jabatan ada di domain lain -> harus ditolak.
        $this->jabatan->update(['domain_id' => $otherDomain->id]);

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(422, $response->getStatusCode(), $response->getContent());
        $json = json_decode($response->getContent(), true);
        $this->assertFalse($json['success']);
        $this->assertArrayHasKey('kepegawaian.jabatan', $json['errors']);
        $this->assertSame(
            'Jabatan yang dipilih tidak sesuai dengan satuan kerja.',
            $json['errors']['kepegawaian.jabatan'][0]
        );
    }

    public function test_update_accepts_jabatan_in_same_work_unit_domain(): void
    {
        $domain = $this->domain('unit_test_same');

        WorkUnit::findOrFail($this->workUnit->id)->update(['domain_id' => $domain->id]);
        $this->jabatan->update(['domain_id' => $domain->id]);

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    public function test_update_allows_jabatan_when_work_unit_has_no_domain(): void
    {
        // Unit tanpa domain (data lama) tidak diblokir aturan domain.
        WorkUnit::findOrFail($this->workUnit->id)->update(['domain_id' => null]);
        $this->jabatan->update(['domain_id' => $this->domain('unit_test_legacy')->id]);

        $response = app(GtkWizardController::class)->update(
            $this->request($this->requestPayload()),
            (string) $this->admin->id,
            (string) $this->target->id
        );

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    public function test_edit_view_sends_domain_for_work_unit_and_jabatan(): void
    {
        $domain = $this->domain('unit_test_view');
        WorkUnit::findOrFail($this->workUnit->id)->update(['domain_id' => $domain->id]);
        $this->jabatan->update(['domain_id' => $domain->id]);

        $this->actingAs($this->admin);

        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => $this->admin);

        $view = app(GtkWizardController::class)->edit($request, (string) $this->admin->id, (string) $this->target->id);
        $data = $view->getData();

        $this->assertSame($domain->id, $data['workUnitDomains'][$this->workUnit->id]);

        $entry = collect($data['jabatanPayload'])->firstWhere('id', $this->jabatan->id);
        $this->assertSame($domain->id, $entry['domain_id']);
    }
}
