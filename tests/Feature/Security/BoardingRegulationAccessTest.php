<?php

namespace Tests\Feature\Security;

use App\Models\BoardingRegulation;
use App\Models\RegulationCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

class BoardingRegulationAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_school_staff_can_read_but_not_change_regulations(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school);
        $category = RegulationCategory::create(['name' => 'Umum']);
        $regulation = BoardingRegulation::create(['name' => 'Jam malam', 'category_id' => $category->id, 'content' => 'Isi', 'is_active' => true]);

        $this->actingAs($guru)->get("/{$guru->id}/boarding-regulations")->assertOk()->assertDontSee('Buat Baru');
        $this->actingAs($guru)->get("/{$guru->id}/boarding-regulations/{$regulation->id}")->assertOk()->assertSee('Jam malam');
        $this->actingAs($guru)->post("/{$guru->id}/boarding-regulations", [
            'name' => 'Peraturan liar', 'category_id' => $category->id, 'content' => '<script>x</script>',
        ])->assertForbidden();
        $this->actingAs($guru)->delete("/{$guru->id}/boarding-regulations/{$regulation->id}")->assertForbidden();
        $this->actingAs($guru)->post("/{$guru->id}/boarding-regulations/{$regulation->id}/archive")->assertForbidden();

        $this->assertTrue((bool) $regulation->fresh()->is_active);
        $this->assertSame(1, BoardingRegulation::count());
    }

    public function test_dormitory_role_can_create_regulation(): void
    {
        $school = $this->makeSchool('Pondok', ['boarding_type' => 'boarding']);
        $pengelola = $this->makeEmployee($school, 'Kepala Asrama Putra', 'Asrama', 4);
        $category = RegulationCategory::create(['name' => 'Umum']);

        $this->actingAs($pengelola)->post("/{$pengelola->id}/boarding-regulations", [
            'name' => 'Jam belajar', 'category_id' => $category->id, 'content' => 'Isi', 'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('boarding_regulations', ['name' => 'Jam belajar']);

        $this->actingAs($pengelola)->get("/{$pengelola->id}/boarding-regulations/create")
            ->assertOk()
            ->assertSee('<form method="POST"', false);

        $regulation = BoardingRegulation::where('name', 'Jam belajar')->firstOrFail();
        $this->actingAs($pengelola)->get("/{$pengelola->id}/boarding-regulations/{$regulation->id}/edit")
            ->assertOk()
            ->assertSee('<form method="POST"', false);
        $this->actingAs($pengelola)->put("/{$pengelola->id}/boarding-regulations/{$regulation->id}", [
            'name' => 'Jam belajar malam', 'category_id' => $category->id, 'content' => 'Isi baru',
        ])->assertRedirect();
        $this->assertSame('Jam belajar malam', $regulation->fresh()->name);
    }
}
