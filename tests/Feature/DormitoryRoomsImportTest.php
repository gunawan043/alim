<?php

namespace Tests\Feature;

use App\Exports\DormitoryRoomsTemplateExport;
use App\Imports\DormitoryRoomsImport;
use App\Models\AssetBuilding;
use App\Models\Dormitory;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Import kamar & gedung asrama dari template yang diunduh halaman import:
 * header dibaca dari baris 3, gedung wajib dari master Sarpras, blok dibuat
 * otomatis per gedung + lantai, dan kode kamar kosong dibuat otomatis
 * KM-PA/PI-XXXX.
 */
class DormitoryRoomsImportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Dormitory $dormitory;

    private User $admin;

    private AssetBuilding $building;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function ($table) {
                $table->uuid('id')->primary();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Asrama', 'code' => 'UU-ASR',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '91000111',
            'name' => 'Sekolah Asrama', 'boarding_type' => 'boarding',
        ]);

        $this->dormitory = Dormitory::create([
            'work_unit_id' => $workUnitId, 'school_id' => $this->school->id,
            'code' => 'ASR-PA', 'name' => 'Asrama Putra', 'gender' => 'putra',
        ]);

        $this->admin = User::create([
            'id' => (string) Str::uuid(), 'name' => 'Admin Asrama', 'email' => 'admin@example.test',
            'password' => bcrypt('x'), 'is_system_admin' => true,
        ]);

        $this->building = $this->building('GD-PA-01', 'Abu Bakar As Siddiq');
    }

    private function building(string $code, string $name, array $overrides = []): AssetBuilding
    {
        return AssetBuilding::forceCreate(array_merge([
            'id' => (string) Str::uuid(),
            'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id,
            'building_code' => $code,
            'building_name' => $name,
            'building_type' => 'asrama',
            'is_active' => true,
            'created_by' => $this->admin->id,
        ], $overrides));
    }

    private function room(string $code, string $name, int $capacity, array $overrides = []): DormitoryRoom
    {
        $wing = DormitoryWing::create([
            'id' => (string) Str::uuid(),
            'dormitory_id' => $this->dormitory->id,
            'asset_building_id' => $this->building->id,
            'code' => 'GD-PA-01',
            'name' => 'Abu Bakar As Siddiq — Lantai 1',
            'floor' => 1,
            'gender' => 'putra',
        ]);

        return DormitoryRoom::create(array_merge([
            'id' => (string) Str::uuid(),
            'dormitory_id' => $this->dormitory->id,
            'wing_id' => $wing->id,
            'code' => $code,
            'name' => $name,
            'floor' => 1,
            'gender' => 'putra',
            'capacity' => $capacity,
        ], $overrides));
    }

    /**
     * @param array<int, array<int, mixed>> $rows
     */
    private function importRows(array $rows): DormitoryRoomsImport
    {
        $import = new DormitoryRoomsImport($this->dormitory->id, $this->dormitory->gender, $this->admin->id);

        Excel::import($import, $this->xlsxFromRows($rows));

        return $import;
    }

    private function xlsxFromRows(array $rows): UploadedFile
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');

        $path = sys_get_temp_dir().'/import_kamar_'.uniqid().'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return new UploadedFile($path, basename($path), null, null, true);
    }

    private function templateHeader(): array
    {
        return ['kode_gedung', 'nama_gedung', 'kode_kamar', 'nama_kamar', 'kapasitas', 'lantai', 'tipe_kamar', 'gender', 'aktif', 'catatan'];
    }

    private function templatePreamble(): array
    {
        return [
            ['TEMPLATE IMPORT KAMAR & GEDUNG ASRAMA'],
            ['Asrama: Asrama Putra | Kolom kode_kamar, nama_kamar, dan kapasitas wajib diisi.'],
            $this->templateHeader(),
        ];
    }

    public function test_template_bawaan_terbaca_dan_kamar_dibuat_dengan_blok_dari_gedung_sarpras(): void
    {
        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar 101', 6, 1, 'Reguler', 'putra', 'ya', 'AC'],
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar 201', 4, 2, 'Tahfidz', 'putra', 'ya', ''],
        ]));

        $this->assertSame([], $import->errors, implode(' | ', $import->errors));
        $this->assertSame(2, $import->created);
        $this->assertSame(0, $import->updated);
        $this->assertSame(0, $import->skipped);

        $rooms = DormitoryRoom::where('dormitory_id', $this->dormitory->id)->orderBy('code')->get();
        $this->assertSame(['KM-PA-0001', 'KM-PA-0002'], $rooms->pluck('code')->all(), 'Kode kosong dibuat otomatis KM-PA-XXXX.');
        $this->assertSame('Kamar 101', $rooms[0]->name);
        $this->assertSame(6, (int) $rooms[0]->capacity);
        $this->assertSame('AC', $rooms[0]->facility_notes);
        $this->assertSame('khusus', $rooms[1]->room_type, 'Tipe di luar enum dipetakan ke khusus.');

        $wings = DormitoryWing::where('dormitory_id', $this->dormitory->id)->orderBy('floor')->get();
        $this->assertCount(2, $wings, 'Blok dibuat per gedung + lantai.');
        $this->assertSame('Abu Bakar As Siddiq — Lantai 1', $wings[0]->name);
        $this->assertSame('Abu Bakar As Siddiq — Lantai 2', $wings[1]->name);
        $this->assertSame($this->building->id, $wings[0]->asset_building_id);
        $this->assertSame($wings[0]->id, $rooms[0]->wing_id);
        $this->assertSame($wings[1]->id, $rooms[1]->wing_id);
        $this->assertSame(1, (int) $rooms[0]->floor);
        $this->assertSame(2, (int) $rooms[1]->floor);
    }

    public function test_gedung_di_luar_master_sarpras_ditolak_per_baris(): void
    {
        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['GD-XX-99', 'Gedung Fiktif', '', 'Kamar Fiktif', 4, 1, 'Reguler', 'putra', 'ya', ''],
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar 101', 4, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->assertSame(1, $import->created);
        $this->assertSame(1, $import->skipped);
        $this->assertCount(1, $import->errors);
        $this->assertStringContainsString('tidak ada di master Sarpras', $import->errors[0]);
        $this->assertSame(1, DormitoryRoom::where('dormitory_id', $this->dormitory->id)->count(), 'Baris gedung fiktif tidak boleh membuat kamar.');
    }

    public function test_baris_gedung_kosong_ditolak(): void
    {
        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['', '', '', 'Kamar Tanpa Gedung', 4, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->assertSame(0, $import->created);
        $this->assertSame(1, $import->skipped);
        $this->assertStringContainsString('Kode atau nama gedung wajib diisi', $import->errors[0]);
    }

    public function test_kamar_dengan_kode_sudah_ada_di_asrama_sendiri_diperbarui(): void
    {
        $this->room('KM-PA-0001', 'Kamar Lama', 4);

        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', 'KM-PA-0001', 'Kamar Baru', 8, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->assertSame(0, $import->created);
        $this->assertSame(1, $import->updated);
        $this->assertSame(0, $import->skipped);

        $room = DormitoryRoom::where('code', 'KM-PA-0001')->firstOrFail();
        $this->assertSame('Kamar Baru', $room->name);
        $this->assertSame(8, (int) $room->capacity);
    }

    public function test_kode_kamar_yang_dipakai_asrama_lain_ditolak(): void
    {
        $other = Dormitory::create([
            'work_unit_id' => $this->dormitory->work_unit_id, 'school_id' => $this->school->id,
            'code' => 'ASR-PI', 'name' => 'Asrama Putri', 'gender' => 'putri',
        ]);

        $wing = DormitoryWing::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $other->id,
            'code' => 'A', 'name' => 'Blok A', 'floor' => 1, 'gender' => 'putri',
        ]);

        DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $other->id, 'wing_id' => $wing->id,
            'code' => 'A-101', 'name' => 'Kamar Asrama Lain', 'floor' => 1, 'gender' => 'putri', 'capacity' => 4,
        ]);

        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', 'A-101', 'Kamar Bentrok', 4, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->assertSame(0, $import->created);
        $this->assertSame(1, $import->skipped);
        $this->assertStringContainsString('sudah dipakai di asrama lain', $import->errors[0]);
        $this->assertSame('Kamar Asrama Lain', DormitoryRoom::where('code', 'A-101')->value('name'), 'Kamar asrama lain tidak boleh tertimpa.');
    }

    public function test_kode_otomatis_melanjutkan_nomor_terakhir_asrama(): void
    {
        $this->room('KM-PA-0007', 'Kamar Lama', 4);

        $import = $this->importRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar Baru 1', 4, 1, 'Reguler', 'putra', 'ya', ''],
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar Baru 2', 4, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->assertSame([], $import->errors);
        $this->assertSame(['KM-PA-0008', 'KM-PA-0009'], DormitoryRoom::where('dormitory_id', $this->dormitory->id)->orderBy('code')->pluck('code')->slice(1)->values()->all());
    }

    public function test_kode_otomatis_putri_memakai_km_pi(): void
    {
        $putri = Dormitory::create([
            'work_unit_id' => $this->dormitory->work_unit_id, 'school_id' => $this->school->id,
            'code' => 'ASR-PI', 'name' => 'Asrama Putri', 'gender' => 'putri',
        ]);

        $import = new DormitoryRoomsImport($putri->id, 'putri', $this->admin->id);
        Excel::import($import, $this->xlsxFromRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar Putri 1', 4, 1, 'Reguler', 'putri', 'ya', ''],
        ])));

        $this->assertSame([], $import->errors, implode(' | ', $import->errors));
        $this->assertSame('KM-PI-0001', DormitoryRoom::where('dormitory_id', $putri->id)->value('code'));
    }

    public function test_tanpa_baris_judul_tetap_terbaca(): void
    {
        $import = $this->importRows([
            $this->templateHeader(),
            ['GD-PA-01', 'Abu Bakar As Siddiq', 'KMR-01', 'Kamar Tanpa Judul', 4, 1, 'Reguler', 'putra', 'ya', ''],
        ]);

        $this->assertSame([], $import->errors, implode(' | ', $import->errors));
        $this->assertSame(1, $import->created);
        $this->assertSame('KMR-01', DormitoryRoom::where('dormitory_id', $this->dormitory->id)->value('code'));
    }

    public function test_template_unduhan_memiliki_kolom_yang_dibaca_importer(): void
    {
        $response = (new DormitoryRoomsTemplateExport($this->dormitory))->download('template_uji.xlsx');
        $path = $response->getFile()->getPathname();
        $book = IOFactory::load($path);

        $headers = [];
        foreach (range(1, 10) as $col) {
            $headers[] = (string) $book->getActiveSheet()->getCell(chr(64 + $col).'3')->getValue();
        }

        $this->assertSame($this->templateHeader(), $headers, 'Header template harus sama dengan kolom yang dibaca importer.');

        // Baris contoh template (mulai baris 4) harus terbaca sebagai baris data;
        // gedungnya belum terdaftar di master Sarpras sehingga dilaporkan.
        $import = new DormitoryRoomsImport($this->dormitory->id, 'putra', $this->admin->id);
        Excel::import($import, $path);

        $this->assertSame(3, $import->skipped, 'Baris contoh template harus terbaca, bukan dianggap judul.');
        $this->assertCount(3, $import->errors);
        $this->assertStringContainsString('Baris 4:', $import->errors[0], 'Baris data pertama adalah baris 4.');
        $this->assertStringContainsString('tidak ada di master Sarpras', $import->errors[0]);
    }

    public function test_halaman_import_menyediakan_form_kamar_dan_proses_impor_lewat_http(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('user.asrama.imports.index', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]))
            ->assertOk()
            ->assertSee('Import Gedung &amp; Kamar', false);

        $file = $this->xlsxFromRows(array_merge($this->templatePreamble(), [
            ['GD-PA-01', 'Abu Bakar As Siddiq', '', 'Kamar 101', 6, 1, 'Reguler', 'putra', 'ya', ''],
        ]));

        $this->post(route('user.asrama.imports.rooms.store', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]), [
            'file' => $file,
        ])
            ->assertRedirect(route('user.asrama.imports.index', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, DormitoryRoom::where('dormitory_id', $this->dormitory->id)->count());
    }
}
