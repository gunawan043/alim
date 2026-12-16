<?php

namespace Tests\Feature;

use App\Exports\DormitorySantriPlacementTemplateExport;
use App\Models\AcademicYear;
use App\Models\AssetBuilding;
use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryRoomMove;
use App\Models\DormitoryWing;
use App\Models\RoomSupervisor;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Dormitory\DormitoryPlacementImportService;
use App\Services\Dormitory\DormitoryPlacementSpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/**
 * Import penempatan santri asrama: template yang sudah terisi, pratinjau
 * (tanpa menulis), dan penerapan (menempatkan, memindah + riwayat, keluar).
 */
class DormitoryPlacementImportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private Dormitory $dormitory;

    private DormitoryWing $wing;

    private DormitoryRoom $roomA;

    private DormitoryRoom $roomB;

    private DormitoryRoom $roomKecil;

    private Student $santriBaru;

    private Student $santriLama;

    private Student $santriPindah;

    private User $admin;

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

        $this->school = School::create(['work_unit_id' => $workUnitId, 'npsn' => '90000111', 'name' => 'Sekolah Asrama', 'boarding_type' => 'boarding']);
        $this->otherSchool = School::create(['work_unit_id' => $workUnitId, 'npsn' => '90000222', 'name' => 'Sekolah Lain', 'boarding_type' => 'boarding']);

        $this->dormitory = Dormitory::create([
            'work_unit_id' => $workUnitId, 'school_id' => $this->school->id,
            'code' => 'ASR-PA', 'name' => 'Asrama Putra', 'gender' => 'putra',
        ]);

        AcademicYear::create([
            'id' => (string) Str::uuid(), 'name' => '2026/2027', 'semester' => 'ganjil',
            'is_active' => true, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->wing = DormitoryWing::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'code' => 'GD-PA-01', 'name' => 'Thalhah Bin Ubaidillah — Lantai 1', 'floor' => 1, 'gender' => 'putra',
        ]);

        $this->roomA = $this->room('GD-PA-0101', 'Ruang 101', 6);
        $this->roomB = $this->room('GD-PA-0102', 'Ruang 102', 6);
        $this->roomKecil = $this->room('GD-PA-0199', 'Ruang Isolasi', 1);

        $wali = User::create(['id' => (string) Str::uuid(), 'name' => 'Ust. Hamzah', 'email' => 'wali@example.test', 'password' => bcrypt('x')]);

        RoomSupervisor::create([
            'user_id' => $wali->id, 'room_id' => $this->roomA->id, 'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => $this->activeYearId(),
            'start_date' => '2026-07-01', 'end_date' => null, 'status' => 'active',
        ]);

        $this->admin = User::create([
            'id' => (string) Str::uuid(), 'name' => 'Admin Asrama', 'email' => 'admin@example.test',
            'password' => bcrypt('x'), 'is_system_admin' => true,
        ]);

        $this->santriBaru = $this->student('1110000001', 'Ahmad Fauzi');
        $this->santriLama = $this->student('1110000002', 'Bilal Rahman');
        $this->santriPindah = $this->student('1110000003', 'Cahya Hidayat');

        DormitoryResident::create([
            'student_id' => $this->santriLama->id, 'room_id' => $this->roomA->id,
            'dormitory_id' => $this->dormitory->id, 'academic_year_id' => $this->activeYearId(),
            'is_active' => true, 'check_in_date' => '2026-07-01',
        ]);

        DormitoryResident::create([
            'student_id' => $this->santriPindah->id, 'room_id' => $this->roomA->id,
            'dormitory_id' => $this->dormitory->id, 'academic_year_id' => $this->activeYearId(),
            'is_active' => true, 'check_in_date' => '2026-07-01',
        ]);
    }

    private function room(string $code, string $name, int $capacity): DormitoryRoom
    {
        return DormitoryRoom::create([
            'id' => (string) Str::uuid(), 'dormitory_id' => $this->dormitory->id,
            'wing_id' => $this->wing->id, 'code' => $code, 'name' => $name,
            'gender' => 'putra', 'capacity' => $capacity,
        ]);
    }

    private function student(string $nisn, string $name, ?School $school = null): Student
    {
        return Student::create([
            'id' => (string) Str::uuid(), 'school_id' => ($school ?? $this->school)->id,
            'nisn' => $nisn, 'name' => $name, 'gender' => 'L', 'status' => 'active',
            'boarding_status' => 'boarding',
        ]);
    }

    private function activeYearId(): string
    {
        return AcademicYear::where('is_active', true)->value('id');
    }

    private function service(): DormitoryPlacementImportService
    {
        return new DormitoryPlacementImportService($this->dormitory);
    }

    public function test_template_terisi_penempatan_lama_dan_santri_belum_berkamar_ikut(): void
    {
        $path = $this->downloadTemplatePath();

        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('PENEMPATAN');
        $firstDataRow = DormitorySantriPlacementTemplateExport::FIRST_DATA_ROW;

        $byNisn = [];
        for ($row = $firstDataRow; $row <= $firstDataRow + 4; $row++) {
            $nisn = (string) $sheet->getCell('B'.$row)->getValue();
            if ($nisn !== '') {
                $byNisn[$nisn] = $row;
            }
        }

        $this->assertArrayHasKey('1110000001', $byNisn, 'Santri belum berkamar tetap ikut di template.');
        $this->assertSame('', (string) $sheet->getCell('H'.$byNisn['1110000001'])->getValue(), 'Kolom KM santri belum berkamar harus kosong.');
        $this->assertSame($firstDataRow, $byNisn['1110000001'], 'Santri belum berkamar diletakkan paling atas agar mudah diisi.');

        $this->assertArrayHasKey('1110000002', $byNisn);
        $this->assertSame('GD-PA-0101', (string) $sheet->getCell('H'.$byNisn['1110000002'])->getValue());

        $reference = $book->getSheetByName('PILIHAN_KAMAR');
        $this->assertSame('GD-PA-0101', (string) $reference->getCell('A2')->getValue());
        $this->assertSame('Thalhah Bin Ubaidillah', (string) $reference->getCell('D2')->getValue(), 'BLOK tanpa sufiks lantai.');
        $this->assertSame('Ust. Hamzah', (string) $reference->getCell('E2')->getValue(), 'Wali kamar aktif ikut terisi.');
        $this->assertSame(2, (int) $reference->getCell('H2')->getValue(), 'TERISI menunjukkan penghuni aktif kamar.');

        @unlink($path);
    }

    public function test_template_memuat_daftar_gedung_dan_staf_lengkap_dari_satuan_kerja(): void
    {
        // Gedung terdaftar di master satuan kerja asrama (belum tentu punya kamar).
        // Model AssetBuilding hanya mengizinkan created_by di $fillable, jadi
        // kolom lain diisi lewat forceFill seperti data hasil seeder Sarpras.
        AssetBuilding::forceCreate([
            'id' => (string) Str::uuid(), 'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id, 'building_code' => 'GD-PA-09',
            'building_name' => 'Bilal bin Rabah', 'building_type' => 'asrama',
            'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        // GTK terdata di satuan kerja asrama, belum memegang kamar.
        $gtk = User::create([
            'id' => (string) Str::uuid(), 'name' => 'Ust. Fulan', 'email' => 'fulan@example.test',
            'password' => bcrypt('x'),
        ]);
        DB::table('gtk_work_unit')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $gtk->id,
            'work_unit_id' => $this->dormitory->fresh()->work_unit_id, 'jabatan' => 'Staf Asrama',
            'is_primary' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $path = $this->downloadTemplatePath();
        $book = IOFactory::load($path);

        $this->assertSame(
            ['PENEMPATAN', 'PILIHAN_KAMAR', 'GEDUNG & STAF', 'STAF ASRAMA'],
            $book->getSheetNames(),
            'Lembar penempatan tetap pertama; lembar referensi menyusul.'
        );

        $buildings = $book->getSheetByName('GEDUNG & STAF');
        $this->assertSame('KODE GEDUNG', (string) $buildings->getCell('A4')->getValue());

        $gedung = [];
        for ($row = 5; $row <= $buildings->getHighestRow(); $row++) {
            $name = (string) $buildings->getCell('B'.$row)->getValue();
            if ($name !== '') {
                $gedung[$name] = $row;
            }
        }

        // Observer Sarpras merapikan penulisan nama gedung (Title Case).
        $this->assertArrayHasKey('Bilal Bin Rabah', $gedung, 'Gedung yang belum punya kamar tetap masuk daftar referensi.');
        $this->assertSame('GD-PA-09', (string) $buildings->getCell('A'.$gedung['Bilal Bin Rabah'])->getValue());
        $this->assertSame(0, (int) $buildings->getCell('E'.$gedung['Bilal Bin Rabah'])->getValue(), 'Belum ada kamar.');

        $this->assertArrayHasKey('Thalhah Bin Ubaidillah', $gedung);
        $this->assertSame(3, (int) $buildings->getCell('E'.$gedung['Thalhah Bin Ubaidillah'])->getValue(), 'Jumlah kamar terdaftar.');
        $this->assertStringContainsString('Ust. Hamzah', (string) $buildings->getCell('J'.$gedung['Thalhah Bin Ubaidillah'])->getValue());

        // Staf: GTK satuan kerja ikut, walinya juga, tanpa duplikasi.
        $staff = $book->getSheetByName('STAF ASRAMA');
        $this->assertSame('NAMA', (string) $staff->getCell('A1')->getValue());

        $nama = [];
        for ($row = 2; $row <= $staff->getHighestRow(); $row++) {
            $nama[] = (string) $staff->getCell('A'.$row)->getValue();
        }

        $this->assertContains('Ust. Fulan', $nama, 'GTK satuan kerja yang belum memegang kamar tetap terdaftar.');
        $this->assertContains('Ust. Hamzah', $nama);
        $this->assertSame(count($nama), count(array_unique($nama)), 'Tidak ada nama ganda.');

        @unlink($path);
    }

    public function test_pratinjau_tidak_menulis_dan_menjelaskan_setiap_tindakan(): void
    {
        $preview = $this->service()->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => 'GD-PA-0102'],
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => 'GD-PA-0101'],
            ['row' => 7, 'nisn' => '1110000003', 'nama' => 'Cahya Hidayat', 'km' => 'GD-PA-0102'],
            ['row' => 8, 'nisn' => '9999999999', 'nama' => 'Tidak Ada', 'km' => 'GD-PA-0101'],
        ]);

        $status = collect($preview['items'])->pluck('status', 'nisn')->all();

        $this->assertSame('placed', $status['1110000001']);
        $this->assertSame('unchanged', $status['1110000002']);
        $this->assertSame('moved', $status['1110000003']);
        $this->assertSame('invalid', $status['9999999999']);

        $this->assertSame(2, DormitoryResident::where('is_active', true)->count(), 'Pratinjau tidak boleh menulis.');
        $this->assertSame(0, DormitoryRoomMove::count());
        $this->assertSame(0, DormitoryResident::where('student_id', $this->santriBaru->id)->count());
    }

    public function test_terapkan_menempatkan_memindah_dan_mencatat_riwayat(): void
    {
        $preview = $this->service()->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => 'GD-PA-0102'],
            ['row' => 7, 'nisn' => '1110000003', 'nama' => 'Cahya Hidayat', 'km' => 'GD-PA-0102'],
        ]);

        $result = $this->service()->apply($preview['items']);

        $this->assertSame(1, $result['placed'], implode(' | ', $result['failed']));
        $this->assertSame(1, $result['moved'], implode(' | ', $result['failed']));
        $this->assertSame([], $result['failed']);

        $baru = DormitoryResident::where('student_id', $this->santriBaru->id)->where('is_active', true)->first();
        $this->assertNotNull($baru);
        $this->assertSame($this->roomB->id, $baru->room_id);
        $this->assertSame(1, (int) $baru->bed_number, 'Nomor ranjang mengikuti isi kamar tujuan.');

        $this->assertSame(1, DormitoryRoomMove::where('student_id', $this->santriPindah->id)->count());
        $move = DormitoryRoomMove::where('student_id', $this->santriPindah->id)->first();
        $this->assertSame($this->roomA->id, $move->from_room_id);
        $this->assertSame($this->roomB->id, $move->to_room_id);
        $this->assertSame('approved', $move->approval_status);

        $lama = DormitoryResident::where('student_id', $this->santriPindah->id)->where('is_active', false)->first();
        $this->assertSame('pindah_kamar', $lama->check_out_reason);
    }

    public function test_kapasitas_kamar_dihormati_termasuk_baris_kembar_dalam_satu_berkas(): void
    {
        $preview = $this->service()->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => 'GD-PA-0199'],
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => 'GD-PA-0199'],
        ]);

        $status = collect($preview['items'])->pluck('message')->all();
        $this->assertSame(['placed', 'invalid'], collect($preview['items'])->pluck('status')->all(), implode(' | ', $status));

        $preview = $this->service()->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => 'GD-PA-0199'],
        ]);
        $this->service()->apply($preview['items']);

        // Santri teladan pindah ke kamar penuh ditolak.
        $preview = $this->service()->preview([
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => 'GD-PA-0199'],
        ]);
        $this->assertSame('invalid', $preview['items'][0]['status']);
    }

    public function test_santri_di_luar_satuan_pendidikan_atau_kamar_asing_ditolak(): void
    {
        $this->student('1110000009', 'Santri Sekolah Lain', $this->otherSchool);

        $preview = $this->service()->preview([
            ['row' => 5, 'nisn' => '1110000009', 'nama' => 'Santri Sekolah Lain', 'km' => 'GD-PA-0102'],
            ['row' => 6, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => 'TIDAK-ADA'],
            ['row' => 7, 'nisn' => '', 'nama' => '', 'km' => 'GD-PA-0102'],
        ]);

        $messages = collect($preview['items'])->pluck('message')->all();
        $status = collect($preview['items'])->pluck('status')->all();

        $this->assertSame(['invalid', 'invalid', 'invalid'], $status);
        $this->assertStringContainsString('tidak ditemukan di satuan pendidikan', $messages[0]);
        $this->assertStringContainsString("Kode kamar 'TIDAK-ADA'", $messages[1]);
        $this->assertStringContainsString('NISN kosong', $messages[2]);
    }

    public function test_kolom_km_berisi_nama_kamar_dan_kamar_baru_dibuat_dari_sheet_pilihan_kamar(): void
    {
        $building = AssetBuilding::forceCreate([
            'id' => (string) Str::uuid(), 'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id, 'building_code' => 'GD-PA-02',
            'building_name' => 'Umar bin Khattab', 'building_type' => 'asrama',
            'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        $plans = [[
            'nama' => '28', 'kode' => '', 'gedung' => 'Umar bin Khattab',
            'lantai' => 2, 'blok' => 'Umar bin Khattab', 'kapasitas' => 4, 'tipe' => 'reguler',
        ]];

        $service = $this->service()->withRoomPlans($plans);

        // KM berisi NAMA kamar (bukan kode) yang belum ada di asrama → direncanakan sebagai kamar baru.
        $preview = $service->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => '28'],
            // Nama kamar yang sudah ada tetap dikenali.
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => 'Ruang 102'],
            // Tanpa baris di PILIHAN_KAMAR tetap ditolak.
            ['row' => 7, 'nisn' => '1110000003', 'nama' => 'Cahya Hidayat', 'km' => 'TIDAK-ADA'],
        ]);

        $items = collect($preview['items'])->keyBy('nisn');
        $this->assertSame('placed', $items['1110000001']['status'], $items['1110000001']['message']);
        $this->assertStringContainsString('kamar baru KM-PA-0028', $items['1110000001']['message']);
        $this->assertSame('moved', $items['1110000002']['status'], $items['1110000002']['message']);
        $this->assertSame('invalid', $items['1110000003']['status']);

        // Pratinjau tidak membuat kamar/blok apa pun.
        $this->assertSame(3, DormitoryRoom::count());
        $this->assertSame(1, DormitoryWing::count());

        $result = $service->apply($preview['items']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(1, $result['placed']);
        $this->assertSame(1, $result['moved']);

        $room = DormitoryRoom::where('name', '28')->first();
        $this->assertNotNull($room, 'Kamar baru dibuat dari sheet PILIHAN_KAMAR.');
        $this->assertSame('KM-PA-0028', $room->code, 'Kode kamar baru merujuk nomor kamar (28 → KM-PA-0028).');
        $this->assertSame(4, (int) $room->capacity);
        $this->assertSame(2, (int) $room->floor);

        $wing = DormitoryWing::find($room->wing_id);
        $this->assertNotNull($wing);
        $this->assertSame($building->id, $wing->asset_building_id);
        $this->assertSame(2, (int) $wing->floor);
        $this->assertSame($building->building_name.' — Lantai 2', $wing->name);

        $resident = DormitoryResident::where('student_id', $this->santriBaru->id)->where('is_active', true)->first();
        $this->assertSame($room->id, $resident->room_id);
    }

    public function test_pilihan_kamar_kolom_km_berisi_nama_kamar_dibaca_sebagai_rencana_kamar_baru(): void
    {
        AssetBuilding::forceCreate([
            'id' => (string) Str::uuid(), 'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id, 'building_code' => 'GD-PA-02',
            'building_name' => 'Umar bin Khattab', 'building_type' => 'asrama',
            'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        // Berkas meniru template bawaan: sheet PILIHAN_KAMAR hanya punya kolom
        // KM (berisi NAMA kamar "11"), GEDUNG, LANTAI, BLOK, KAPASITAS, TERISI.
        $path = $this->uploadPath(function (Spreadsheet $book) {
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('PENEMPATAN');
            $sheet->fromArray(['NO', 'NISN', 'NAMA', 'ROMBEL', 'GEDUNG', 'LANTAI', 'BLOK', 'KM', 'WALI KAMAR', 'KOORDINATOR'], null, 'A4');
            $sheet->fromArray([1, '1110000001', 'Ahmad Fauzi', '-', '', '', '', '11', '', ''], null, 'A5');

            $ref = $book->createSheet();
            $ref->setTitle('PILIHAN_KAMAR');
            $ref->fromArray(['KM', 'GEDUNG', 'LANTAI', 'BLOK', 'WALI KAMAR', 'KOORDINATOR', 'KAPASITAS', 'TERISI'], null, 'A1');
            $ref->fromArray(['11', 'Umar bin Khattab', 1, 'Umar bin Khattab', '', '', 4, 0], null, 'A2');
        });

        $reader = new DormitoryPlacementSpreadsheetReader;
        $plans = $reader->readRoomPlans($path);

        $this->assertCount(1, $plans);
        $this->assertSame('11', $plans[0]['nama']);
        $this->assertSame('Umar bin Khattab', $plans[0]['gedung']);
        $this->assertSame(4, $plans[0]['kapasitas']);

        $preview = $this->service()->withRoomPlans($plans)->preview($reader->read($path));

        $this->assertSame('placed', $preview['items'][0]['status'], $preview['items'][0]['message']);
        $this->assertStringContainsString('kamar baru KM-PA-0011', $preview['items'][0]['message']);
    }

    public function test_kamar_baru_dengan_nama_sama_hanya_dibuat_sekali_untuk_beberapa_santri(): void
    {
        AssetBuilding::forceCreate([
            'id' => (string) Str::uuid(), 'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id, 'building_code' => 'GD-PA-02',
            'building_name' => 'Umar bin Khattab', 'building_type' => 'asrama',
            'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        $plans = [[
            'nama' => '28', 'kode' => '', 'gedung' => 'Umar bin Khattab',
            'lantai' => 1, 'blok' => '', 'kapasitas' => 4, 'tipe' => 'reguler',
        ]];

        $service = $this->service()->withRoomPlans($plans);
        $preview = $service->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => '28'],
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => '28'],
        ]);

        $this->assertSame(['placed', 'moved'], collect($preview['items'])->pluck('status')->all());

        $result = $service->apply($preview['items']);
        $this->assertSame([], $result['failed']);

        $this->assertSame(1, DormitoryRoom::where('name', '28')->count());
        $room = DormitoryRoom::where('name', '28')->first();
        $this->assertSame(2, DormitoryResident::where('room_id', $room->id)->where('is_active', true)->count());
    }

    public function test_kapasitas_kosong_di_pilihan_kamar_memakai_default_24_dan_kode_ikut_nomor_kamar(): void
    {
        AssetBuilding::forceCreate([
            'id' => (string) Str::uuid(), 'work_unit_id' => $this->dormitory->fresh()->work_unit_id,
            'school_id' => $this->school->id, 'building_code' => 'GD-PA-02',
            'building_name' => 'Umar bin Khattab', 'building_type' => 'asrama',
            'is_active' => true, 'created_by' => $this->admin->id,
        ]);

        // KAPASITAS kosong (0) → kamar baru memakai default 24, bukan 1.
        $plans = [[
            'nama' => '30', 'kode' => '', 'gedung' => 'Umar bin Khattab',
            'lantai' => 1, 'blok' => '', 'kapasitas' => 0, 'tipe' => 'reguler',
        ]];

        $service = $this->service()->withRoomPlans($plans);
        $preview = $service->preview([
            ['row' => 5, 'nisn' => '1110000001', 'nama' => 'Ahmad Fauzi', 'km' => '30'],
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => '30'],
        ]);

        $this->assertSame(['placed', 'moved'], collect($preview['items'])->pluck('status')->all(), implode(' | ', collect($preview['items'])->pluck('message')->all()));

        $result = $service->apply($preview['items']);
        $this->assertSame([], $result['failed']);

        $room = DormitoryRoom::where('name', '30')->first();
        $this->assertNotNull($room);
        $this->assertSame(24, (int) $room->capacity, 'Kapasitas default kamar baru = 24.');
        $this->assertSame('KM-PA-0030', $room->code, 'Kode kamar merujuk nomor kamar (30 → KM-PA-0030).');
        $this->assertSame(2, DormitoryResident::where('room_id', $room->id)->where('is_active', true)->count());
    }

    public function test_kolom_km_dikosongkan_mengeluarkan_santri_dari_kamar(): void
    {
        $preview = $this->service()->preview([
            ['row' => 6, 'nisn' => '1110000002', 'nama' => 'Bilal Rahman', 'km' => ''],
        ]);

        $this->assertSame('unchecked', $preview['items'][0]['status']);

        $this->service()->apply($preview['items']);

        $resident = DormitoryResident::where('student_id', $this->santriLama->id)->first();
        $this->assertFalse((bool) $resident->is_active);
        $this->assertSame('keluar', $resident->check_out_reason);
        $this->assertSame(0, DormitoryRoomMove::count(), 'Mengeluarkan bukan pindah kamar.');
    }

    public function test_halaman_import_menyediakan_unduhan_dan_pratinjau_lewat_http(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('user.asrama.imports.index', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]))
            ->assertOk()
            ->assertSee('Penempatan Santri')
            ->assertSee('Klik atau seret berkas template yang sudah diisi')
            ->assertSee('Pratinjau Penempatan');

        $this->get(route('user.asrama.imports.placement.template', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->post(route('user.asrama.imports.placement.preview', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]), [
            'file' => UploadedFile::fake()->createWithContent('penempatan.csv', $this->csvContent()),
        ])
            ->assertOk()
            ->assertSee('Ahmad Fauzi')
            ->assertSee('Ditempatkan')
            // Panel rujukan: gedung/lantai/blok dan staf asrama.
            ->assertSee('Daftar Gedung Terdaftar')
            ->assertSee('Staf Asrama Lengkap')
            ->assertSee('Thalhah Bin Ubaidillah')
            ->assertSee('Ust. Hamzah');

        // Pratinjau belum menyimpan apa pun.
        $this->assertSame(0, DormitoryResident::where('student_id', $this->santriBaru->id)->count());

        $this->post(route('user.asrama.imports.placement.apply', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]))
            ->assertRedirect(route('user.asrama.imports.index', ['userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id]));

        $this->assertSame(1, DormitoryResident::where('student_id', $this->santriBaru->id)->where('is_active', true)->count());
    }

    private function csvContent(): string
    {
        return implode("\n", [
            'TEMPLATE,,,,,,,,,',
            'Asrama,,,,,,,,,',
            'Petunjuk,,,,,,,,,',
            'NO,NISN,NAMA,ROMBEL,GEDUNG,LANTAI,BLOK,KM,WALI KAMAR,KOORDINATOR',
            '1,1110000001,Ahmad Fauzi,,,,,GD-PA-0102,,',
            '2,1110000002,Bilal Rahman,,,,,GD-PA-0101,,',
        ]);
    }

    /**
     * Buat berkas .xlsx sementara dari callback yang mengisi Spreadsheet.
     */
    private function uploadPath(callable $fill): UploadedFile
    {
        $book = new Spreadsheet;
        $fill($book);

        $path = sys_get_temp_dir().'/penempatan_uji_'.uniqid().'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return new UploadedFile($path, basename($path), null, null, true);
    }

    private function downloadTemplatePath(): string
    {
        $this->actingAs($this->admin);

        $response = $this->get(route('user.asrama.imports.placement.template', [
            'userId' => $this->admin->id, 'asramaUuid' => $this->dormitory->id,
        ]));

        $response->assertOk();

        $path = sys_get_temp_dir().'/template_penempatan_'.uniqid().'.xlsx';
        file_put_contents($path, $response->streamedContent() ?: $response->getFile()?->getContent());

        return $path;
    }
}
