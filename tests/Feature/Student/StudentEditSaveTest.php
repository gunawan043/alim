<?php

declare(strict_types=1);

namespace Tests\Feature\Student;

use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi: menyimpan form edit data santri tidak boleh gagal hanya karena
 * nilai yang sudah ada (NISN/NIK/NIS sendiri) dikirim ulang, atau karena
 * field yang tidak diubah ikut terkirim kosong.
 */
class StudentEditSaveTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'work_unit_id' => $this->makeWorkUnit(),
            'npsn' => '77665544',
            'name' => 'Sekolah Edit',
            'boarding_type' => 'boarding',
        ]);

        $this->admin = User::factory()->create([
            'is_system_admin' => true,
            'is_active' => true,
        ]);

        $this->student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'nisn' => '0099887766',
            'nis' => 'NIS-001',
            'nik' => '3301010101010001',
            'name' => 'Santri Awal',
            'gender' => 'L',
            'status' => 'active',
            'name_ar_status' => 'approved',
            'name_ar_reviewed_at' => now(),
        ]);
    }

    private function makeWorkUnit(): string
    {
        $id = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('work_units')->insert([
            'id' => $id,
            'name' => 'Unit Edit',
            'code' => 'UU-EDIT',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'school_id' => $this->school->id,
            'nisn' => '0099887766',
            'nis' => 'NIS-001',
            'nik' => '3301010101010001',
            'name' => 'Santri Diperbarui',
            'gender' => 'L',
            'status' => 'active',
        ], $overrides);
    }

    public function test_simpan_tanpa_mengubah_identitas_tidak_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->put(route('user.students.update', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]), $this->payload())
            ->assertRedirect(route('user.students.show', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]));

        $this->assertSame('Santri Diperbarui', $this->student->fresh()->name);
    }

    public function test_nisn_santri_lain_tetap_ditolak(): void
    {
        Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'nisn' => '0011223344',
            'name' => 'Santri Lain',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)
            ->put(route('user.students.update', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]), $this->payload(['nisn' => '0011223344']))
            ->assertSessionHasErrors('nisn');

        $this->assertSame('0099887766', $this->student->fresh()->nisn);
    }

    public function test_field_tidak_terkirim_tidak_menimpa_status_nama_arab(): void
    {
        $this->actingAs($this->admin)
            ->put(route('user.students.update', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]), $this->payload())
            ->assertRedirect();

        $fresh = $this->student->fresh();
        $this->assertSame('approved', $fresh->name_ar_status);
        $this->assertNotNull($fresh->name_ar_reviewed_at);
    }

    public function test_edit_dengan_error_membuka_tab_yang_bermasalah(): void
    {
        $other = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'nisn' => '0011223344',
            'name' => 'Santri Lain',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)
            ->from(route('user.students.edit', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]))
            ->put(route('user.students.update', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]), $this->payload(['nisn' => $other->nisn]));

        $this->actingAs($this->admin)
            ->get(route('user.students.edit', [
                'userId' => $this->admin->id,
                'santriUuid' => $this->student->id,
            ]))
            ->assertOk()
            ->assertSee('NISN sudah dipakai santri lain.');
    }
}
