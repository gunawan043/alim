@php
    $bahasa = $bahasa ?? 'id';
    $isArabic = $bahasa === 'ar';
    $labels = $labels ?? [];
    $label = fn (string $key) => $labels[$key] ?? $key;
    $text = fn (?string $value) => $isArabic
        ? new \Illuminate\Support\HtmlString(\App\Support\ArabicText::toHtml((string) $value, false))
        : e((string) $value);
    $ket = fn (?string $value) => $isArabic
        ? ([
            'Terlampaui' => 'متجاوز',
            'Tercapai' => 'محقق',
            'Belum Tuntas' => 'غير مكتمل',
        ][$value] ?? $value)
        : $value;
    $pred = fn (?string $value) => $isArabic
        ? ([
            "Mumtaz Murtafi'" => 'ممتاز مرتفع',
            'Mumtaz' => 'ممتاز',
            'Jayyid Jiddan' => 'جيد جدًا',
            'Jayyid' => 'جيد',
            'Maqbul' => 'مقبول',
            'Roosib' => 'راسب',
        ][$value] ?? $value)
        : mb_strtoupper((string) $value);
    // Angka (nilai, KKTP, rata-rata, tanggal, dsb.) otomatis jadi angka Arab-Indik.
    $num = fn ($value) => $isArabic ? \App\Support\ArabicText::digits((string) $value) : (string) $value;
    $semesterText = fn (?string $value) => $isArabic
        ? $label(strtolower((string) $value) === 'genap' ? 'semester_genap' : 'semester_ganjil')
        : ucfirst((string) $value);
    $cityText = fn (?string $value) => $isArabic
        ? \App\Support\ArabicText::cityName((string) $value)
        : (string) $value;
    $printDate = $distributionDate ?? now();
    $printCity = $distributionCity ?: ($studyGroup->school?->city?->display_name ?? 'Mataram');
    // Tanggal diletakkan di atas nama jabatan: "Kota, <Masehi>" lalu baris
    // kedua "<Hijriah>" yang rata dengan awal baris Masehi (bukan di tengah).
    // Kota sengaja dipisah dari tanggalnya supaya baris kedua bisa menjorok.
    $printMasehiText = $isArabic
        ? \App\Support\ArabicText::formatDate($printDate)
        : \App\Support\ArabicText::formatMasehiDate($printDate);
    $printHijriText = $isArabic
        ? (\App\Support\ArabicText::formatHijriDate($printDate) ?: \App\Support\ArabicText::formatDate($printDate))
        : \App\Support\ArabicText::formatHijriDateLatin($printDate);
    $layout = array_merge(\App\Models\RaporDistributionSetting::defaultLayout(), $layout ?? []);
    // Kolom Bobot & Jumlah hanya untuk rapor SAS (nilai akhir).
    $showBobot = (($santri[array_key_first($santri)]['Jenis'] ?? 'sts') === 'sas');
    $borderWidth = (float) ($layout['table_border_width'] ?? 0.3);
    $boldHeader = (bool) ($layout['bold_table_header'] ?? true);
    $boldSubject = (bool) ($layout['bold_subject'] ?? true);
    $paperSize = $layout['paper_size'] ?? 'a4';
    $paperCss = match ($paperSize) {
        'folio' => '215mm 330mm',
        'letter' => 'letter',
        default => 'A4',
    };
    // Lebar tabel Arab dalam mm. Dompdf mengabaikan width:100% pada tabel
    // fixed-layout di dalam dokumen RTL (tabel dirender separuh halaman),
    // jadi lebarnya dihitung dari lebar kertas dikurangi margin kiri+kanan.
    $paperWidthMm = match ($paperSize) {
        'folio' => 215.0,
        'letter' => 215.9,
        default => 210.0,
    };
    // Tinggi baris body dikunci agar seragam di semua baris; header dibiarkan
    // menyesuaikan isinya sendiri.
    $tableRowPad = (float) ($layout['table_row_padding'] ?? 0.5);
    $tableLineHeight = (float) ($layout['table_line_height'] ?? 1.05);
    $rowHeight = round((float) $layout['table_font_size'] * 0.3528 * $tableLineHeight + 2 * $tableRowPad, 2);
    // Ruang & ukuran tanda tangan rapor Arab, mengikuti pengaturan kop/TTD/stempel.
    $sigAreaHeightAr = max(
        ! empty($ttdWaliBase64) ? (float) ($layout['ttd_wali_height'] ?? 0) : 0,
        ! empty($ttdKspBase64) ? (float) ($layout['ttd_ksp_height'] ?? 0) : 0,
        ! empty($stampBase64) ? (float) ($layout['stamp_height'] ?? 0) : 0,
    ) ?: 10.0;
    $sigStackWidthAr = max((float) ($layout['ttd_ksp_width'] ?? 30), (float) ($layout['stamp_width'] ?? 30));
    $sigStackHeightAr = max((float) ($layout['ttd_ksp_height'] ?? 15), (float) ($layout['stamp_height'] ?? 15));

    // Tata letak rapor Arab: memakai format padat produksi (8.5pt, margin
    // 5/10/7/10) agar 18+ mapel muat satu halaman. Bila pengguna sudah
    // mengubah nilai varian Arab di modal, nilai itu yang dipakai.
    $layoutDefaults = \App\Models\RaporDistributionSetting::defaultLayout();
    $layoutAr = [
        'font_size' => 8.5,
        'line_height' => 1.12,
        'title_font_size' => 11.0,
        'table_font_size' => 7.5,
        'info_font_size' => 8.0,
        'footer_font_size' => 6.5,
        'margin_top' => 5.0,
        'margin_right' => 10.0,
        'margin_bottom' => 7.0,
        'margin_left' => 10.0,
    ];
    foreach ($layoutAr as $arKey => $arDefault) {
        // Nilai pengguna hanya dipakai bila berbeda dari default pabrik
        // (artinya memang pernah diubah lewat modal).
        $userValue = $layout[$arKey] ?? null;
        if ($userValue !== null && (float) $userValue !== (float) ($layoutDefaults[$arKey] ?? $arDefault)) {
            $layoutAr[$arKey] = (float) $userValue;
        }
    }
    // Tinggi baris rapor Arab mengikuti font tabel format padat.
    $rowHeightAr = round($layoutAr['table_font_size'] * 0.3528 * 1.05 + 2 * 0.2646, 2);
    $tableWidthAr = round($paperWidthMm - $layoutAr['margin_left'] - $layoutAr['margin_right'], 2);
@endphp
<!DOCTYPE html>
<html lang="{{ $isArabic ? 'ar' : 'id' }}" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>Rapor — {{ $santri[array_key_first($santri)]['NamaAr'] ?? $santri[array_key_first($santri)]['Nama'] ?? '' }}</title>
    <style>
        {!! \App\Services\Ljk\LjkPdfFonts::arabicFaceCss() !!}

        @page {
            size: {{ $paperCss }};
            margin: 0;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: {{ $layout['font_size'] }}pt;
            line-height: {{ $layout['line_height'] }};
            color: #000;
        }

        /* Rapor Arab dibuat padat agar STS/SAS (18+ mapel) muat satu halaman,
           seperti format produksi. Angka di bawah adalah bawaan varian Arab;
           bila pengguna mengubahnya di modal, nilai $layout yang dipakai. */
        body.ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['line_height'] }};
        }

        body.ar .page {
            padding: {{ $layoutAr['margin_top'] }}mm {{ $layoutAr['margin_right'] }}mm {{ $layoutAr['margin_bottom'] }}mm {{ $layoutAr['margin_left'] }}mm;
        }

        body.ar .kop-surat {
            height: 18mm !important;
        }

        body.ar .judul {
            font-size: {{ $layoutAr['title_font_size'] }}pt;
            line-height: 1.1;
            margin: 2px 0 4px;
        }

        body.ar .info-grid td {
            padding: 0.5px 2px;
            font-size: {{ $layoutAr['info_font_size'] }}pt;
            line-height: 1.1;
        }

        body.ar table.nilai {
            margin-top: 3px;
        }

        body.ar table.nilai th,
        body.ar table.nilai td {
            padding: 1px 3px;
            font-size: {{ $layoutAr['table_font_size'] }}pt;
            line-height: 1.05;
        }

        /* Tinggi baris hanya di tr. Bila height juga dipasang di td, Dompdf
           menggambar tabel dalam dua lintasan dan border vertikal tepi kanan
           baris data tidak ikut tergambar. */
        body.ar table.nilai tbody tr {
            height: {{ $rowHeightAr }}mm;
        }

        body.ar .ringkasan-box {
            margin-top: 3px;
        }

        body.ar .ringkasan-box td {
            padding: 1px 4px;
            font-size: {{ $layoutAr['table_font_size'] }}pt;
            line-height: 1.1;
        }

        body.ar .ringkasan-box td.pred-val {
            font-size: {{ $layoutAr['table_font_size'] + 2 }}pt;
        }

        body.ar .catatan-box {
            margin-top: 3px;
        }

        body.ar .catatan-box td {
            padding: 2px 4px;
            font-size: {{ $layoutAr['table_font_size'] }}pt;
            line-height: 1.1;
        }

        body.ar .ttd-grid {
            margin-top: 4px;
        }

        body.ar .ttd-grid td {
            padding: 1px 3px;
            font-size: {{ $layoutAr['footer_font_size'] + 1 }}pt;
            line-height: 1.1;
        }

        /* Ruang tanda tangan & ukuran gambar mengikuti pengaturan kop/TTD/stempel. */
        body.ar .ttd-sig-area {
            height: {{ $sigAreaHeightAr }}mm !important;
        }

        body.ar .signature-stack {
            width: {{ $sigStackWidthAr }}mm !important;
            height: {{ $sigStackHeightAr }}mm !important;
        }

        body.ar .signature-stack .stamp-image,
        body.ar .signature-stack .ttd-image,
        body.ar .signature-image {
            max-width: {{ $sigStackWidthAr }}mm;
            max-height: {{ $sigStackHeightAr }}mm;
        }

        body.ar .ttd-title,
        body.ar .ttd-name,
        body.ar .ttd-nip {
            font-size: {{ $layoutAr['footer_font_size'] + 1 }}pt;
            line-height: 1.1;
        }

        body.ar .footer-bar {
            padding-top: 1px;
            padding-bottom: 1px;
        }

        /* RTL: tabel, urutan kolom, dan perataan teks mengikuti arah Arab. */
        body.ar .ringkasan-box,
        body.ar .catatan-box,
        body.ar .ttd-grid,
        body.ar .footer-bar {
            direction: rtl;
        }
        body.ar table.nilai th,
        body.ar table.nilai td {
            /* Kolom angka (No, KKTP, Bobot, Nilai, Jumlah) dan Keterangan
               rata tengah; hanya kolom mata pelajaran yang rata kanan. */
            text-align: center;
        }
        body.ar table.nilai th.mapel,
        body.ar table.nilai td.mapel {
            text-align: right;
        }
        body.ar .info-grid td,
        body.ar .ringkasan-box td {
            text-align: right;
        }
        body.ar .ringkasan-box td.colon,
        body.ar .ringkasan-box td.val {
            text-align: center;
        }
        body.ar .info-grid td.colon {
            text-align: center;
        }
        /* Lebar kolom identitas rapor Arab: label 15% / isi 55% / label 15% /
           isi 15%, mengikuti naskah rapor Arab. */
        body.ar .info-grid td.lbl {
            width: 15%;
            white-space: nowrap;
        }
        body.ar .info-grid td.colon {
            width: 1.5%;
        }
        body.ar .info-grid td.val {
            width: 15%;
            white-space: nowrap;
        }
        body.ar .info-grid td.val-name {
            width: 55%;
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        body.ar .info-grid td.val-wide {
            width: 15%;
        }
        body.ar .info-grid td.val-empty {
            width: 55%;
        }

        .ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            unicode-bidi: embed;
            font-style: normal;
        }

        /* ── Kop Surat ── */
        .kop-surat {
            width: 100%;
            display: block;
            object-fit: contain;
        }

        .signature-block {
            display: inline-flex;
            align-items: flex-end;
            justify-content: center;
            vertical-align: bottom;
        }
        .signature-stack {
            position: relative;
            display: block;
            margin: 0 auto;
            vertical-align: bottom;
        }
        /* Dompdf tidak mendukung absolut/transform: gambar TTD & stempel
           dijadikan blok biasa yang ditumpuk, bukan diposisikan absolut. */
        .signature-stack .stamp-image,
        .signature-stack .ttd-image {
            display: block;
            margin: 0 auto -100%;
            object-fit: contain;
        }
        .signature-stack .ttd-image {
            margin-top: 0;
        }
        /* Garis tanda tangan adalah UNDERLINE nama, bukan elemen terpisah di
           atasnya: nama yang ada bergaris selebar namanya, sedangkan kolom
           tanpa nama (Orang Tua/Wali) tetap mendapat garis pengisi selebar
           kolom sebagai tempat tanda tangan. */
        .ttd-grid td .signature-line {
            display: none;
        }
        .ttd-name-underline {
            display: inline-block;
            border-bottom: 1px solid #000;
            padding: 0 0.6mm 0.6mm 0.6mm;
            white-space: nowrap;
        }
        /* Kolom tanpa nama: garis pengisi di posisi yang sama dengan garis
           nama, sehingga ketiga garis tetap sejajar. Lebarnya 40mm — sama
           dengan garis nama sebelumnya — agar tidak lebih panjang dari
           garis kolom yang berisi nama. */
        .ttd-name-underline.ttd-name-kosong {
            width: 40mm;
            padding: 0;
            height: 1.15em;
        }
        .ttd-grid td .ttd-name {
            margin-top: 0;
            margin-bottom: 0.5mm;
        }

        /* ── Page wrapper per siswa ── */
        .page {
            padding: {{ $layout['margin_top'] }}mm {{ $layout['margin_right'] }}mm {{ $layout['margin_bottom'] }}mm {{ $layout['margin_left'] }}mm;
            position: relative;
        }

        /* ── Judul ── */
        .judul {
            text-align: center;
            font-size: {{ $layout['title_font_size'] }}pt;
            font-weight: bold;
            margin: {{ $layout['title_margin_top'] ?? 0.8 }}mm 0 {{ $layout['title_margin_bottom'] ?? 1.2 }}mm 0;
            line-height: {{ $layout['title_line_height'] ?? 1.2 }};
            text-transform: uppercase;
            text-decoration: underline;
        }

        /* ── Info grid ── */
        .info-grid {
            width: 100%;
            border: none;
            border-collapse: collapse;
        }
        .info-grid td {
            border: none;
            padding: {{ $layout['ident_row_padding'] ?? 0.15 }}mm 4px;
            font-size: {{ $layout['info_font_size'] }}pt;
            line-height: {{ $layout['ident_line_height'] ?? 1.05 }};
            vertical-align: middle;
        }
        /* Identitas santri (naskah Indonesia): nama memakai 2/3 lebar kertas
           karena nama santri bisa panjang, sedangkan nilai Semester/TA/Kelas
           hanya butuh sepertiga. Rombel kolomnya:
             Nama : <nama 2/3 lebar> | Semester : Ganjil
             Kelas : <kelas>          | Tahun Ajaran : ...
             NIS / NISN : <nis>       | (kosong)
           Lebar di bawah hanya berlaku untuk versi Indonesia; versi Arab
           tetap memakai lebar 13/2/35 di atas. */
        body:not(.ar) .info-grid td.lbl {
            width: 12%;
        }
        body:not(.ar) .info-grid td.colon {
            width: 1.5%;
        }
        body:not(.ar) .info-grid td.val {
            width: 36.5%;
        }
        body:not(.ar) .info-grid td.val-name {
            width: 66.5%;
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        /* Sel pengisi baris ketiga (tanpa label) mengikuti lebar kolomnya
           supaya "Semester : Ganjil" tetap sejajar antar baris. */
        body:not(.ar) .info-grid td.val-empty {
            width: 36.5%;
        }

        /* ── Tabel Nilai ── */
        table.nilai {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        table.nilai th,
        table.nilai td {
            border: {{ $borderWidth }}mm solid #000;
            padding: {{ $layout['table_row_padding'] ?? 0.5 }}mm 6px;
            font-size: {{ $layout['table_font_size'] }}pt;
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
        }
        table.nilai th {
            /* Header tabel kapital seperti naskah. */
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
            background: #f0f0f0;
            font-weight: {{ $boldHeader ? 'bold' : 'normal' }};
            text-align: center;
            vertical-align: middle;
        }
        table.nilai td.mapel {
            text-align: left;
            width: 40%;
            /* Nama mapel kapital seperti naskah rapor. */
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
            font-weight: {{ $boldSubject ? 'bold' : 'normal' }};
            /* Nama mapel panjang turun ke baris baru, bukan memotong kolom
               lain. word-wrap/overflow-wrap dibutuhkan Dompdf. */
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.nilai td.no {
            text-align: center;
            width: 5%;
        }
        table.nilai td.kkm {
            text-align: center;
            width: 8%;
        }
        table.nilai td.nilai-col {
            text-align: center;
            width: 8%;
        }
        table.nilai td.bobot-col {
            text-align: center;
            width: 8%;
        }
        table.nilai td.jumlah-col {
            text-align: center;
            width: 12%;
        }
        /* Lebar kolom rapor SAS disamakan dengan separuh tabel bilingual
           agar format SAS Indonesia/Arab identik dengan versi bilingual. */
        table.nilai.with-bobot {
            table-layout: fixed;
        }
        table.nilai.with-bobot th.no,
        table.nilai.with-bobot td.no {
            width: 5.1%;
        }
        table.nilai.with-bobot th.mapel,
        table.nilai.with-bobot td.mapel {
            width: 31.6%;
        }
        table.nilai.with-bobot th.kkm,
        table.nilai.with-bobot td.kkm {
            width: 8.2%;
        }
        table.nilai.with-bobot th.bobot-col,
        table.nilai.with-bobot td.bobot-col {
            width: 8.2%;
        }
        table.nilai.with-bobot th.nilai-col,
        table.nilai.with-bobot td.nilai-col {
            width: 8.2%;
        }
        table.nilai.with-bobot th.jumlah-col,
        table.nilai.with-bobot td.jumlah-col {
            width: 13.3%;
        }
        table.nilai.with-bobot th.ket-col,
        table.nilai.with-bobot td.ket-col {
            width: 25.4%;
        }
        /* Lebar kolom rapor Arab (total 100%). Kolom No diberi 7% agar angka
           tidak menempel ke border; sisa 2% diambil dari kolom keterangan.
           Ditaruh terpisah agar lebar SAS Indonesia di atas tidak berubah. */
        /* Tabel Arab dipaksa LTR. Urutan kolom sudah dibalik manual di DOM
           (kolom No paling kanan), jadi dir="rtl" warisan <html> hanya membuat
           Dompdf menghitung lebar tabel jadi separuh halaman. */
        body.ar table.nilai.with-bobot {
            direction: ltr;
            width: {{ $tableWidthAr }}mm;
            table-layout: fixed;
            /* Dompdf tidak menggambar border vertikal tepi kanan tabel pada
               baris data (hanya sampai baris kedua). Border luar ditulis di
               tabel agar sisi kanan tertutup penuh. */
            border: {{ $borderWidth }}mm solid #000;
        }
        body.ar table.nilai.with-bobot th.no,
        body.ar table.nilai.with-bobot td.no {
            width: 7%;
        }
        body.ar table.nilai.with-bobot th.mapel,
        body.ar table.nilai.with-bobot td.mapel {
            width: 18%;
        }
        body.ar table.nilai.with-bobot th.kkm,
        body.ar table.nilai.with-bobot td.kkm {
            width: 13%;
        }
        body.ar table.nilai.with-bobot th.bobot-col,
        body.ar table.nilai.with-bobot td.bobot-col {
            width: 8%;
        }
        body.ar table.nilai.with-bobot th.nilai-col,
        body.ar table.nilai.with-bobot td.nilai-col {
            width: 8%;
        }
        body.ar table.nilai.with-bobot th.jumlah-col,
        body.ar table.nilai.with-bobot td.jumlah-col {
            width: 22%;
        }
        body.ar table.nilai.with-bobot th.ket-col,
        body.ar table.nilai.with-bobot td.ket-col {
            width: 24%;
        }
        /* Kolom penutup tipis di tepi kanan. Dompdf tidak menggambar border
           vertikal tepi tabel, jadi tepi itu dibuat sebagai border antar-sel. */
        body.ar table.nilai.with-bobot th.edge-col,
        body.ar table.nilai.with-bobot td.edge-col {
            width: 0.1mm;
            padding: 0;
            border-left: none;
        }
        /* Dompdf tidak menggambar border kanan tepi tabel pada baris data
           (border hanya muncul di baris ringkasan). Border ditulis ulang
           penuh pada kolom terakhir, yaitu kolom No, agar tepi kanan tertutup
           di setiap baris. */
        body.ar table.nilai.with-bobot th.no,
        body.ar table.nilai.with-bobot td.no {
            border: {{ $borderWidth }}mm solid #000;
        }
        table.nilai td.ket-col {
            text-align: center;
            width: 20%;
        }

        /* Ringkasan SAS: menempel pada tabel nilai, meniru naskah —
           "JUMLAH NILAI : …" lalu "RATA-RATA : …", dengan blok PREDIKAT di
           kolom NILAI..KETERANGAN (label kiri, nilai di tengah). */
        table.nilai tr.summary td {
            font-weight: bold;
            text-align: center;
            padding: 2px 4px;
        }
        /* Label naskah rapor memakai huruf kapital (JUMLAH NILAI, NILAI
           RATA-RATA, PREDIKAT). Diterapkan per label, bukan pada td.summary,
           supaya tidak menimpa ukuran font blok predikat; tidak untuk
           aksara Arab. */
        table.nilai tr.summary td.summary-label {
            text-align: left;
            padding-left: 4px;
            /* Label boleh turun baris bila terlalu panjang — dengan begitu
               ":" dan nilainya tidak tertimpa. */
            white-space: normal;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        /* ":" rata tengah di kolom KKTP, angka rata tengah di kolom BOBOT —
           begitu posisi ":" dan angka konsisten untuk kedua baris. Teks
           label tetap rata kiri. */
        table.nilai tr.summary td.summary-colon {
            text-align: center;
            padding-left: 0;
            white-space: nowrap;
        }
        table.nilai tr.summary td.summary-val {
            text-align: center;
            padding-left: 0;
            white-space: nowrap;
        }
        /* Blok PREDIKAT: label "PREDIKAT :" rata kiri, nilai predikat di
           tengah sisa sel. Kedua bagian diberi lebar eksplisit (di luar
           versi Arab) agar posisi ":" dan nilai konsisten antar baris.
           SELURUH blok memakai ukuran +2pt dari ukuran font tabel. */
        table.nilai tr.summary td.summary-pred {
            text-align: left;
            vertical-align: middle;
            padding-left: 6px;
            font-size: {{ (float) $layout['table_font_size'] + 2 }}pt;
        }
        body:not(.ar) table.nilai tr.summary td.summary-pred .pred-label {
            display: inline-block;
            width: 26%;
            text-align: left;
        }
        body:not(.ar) table.nilai tr.summary td.summary-pred .pred-value {
            display: inline-block;
            width: 62%;
            text-align: center;
        }
        table.nilai tr.summary td.summary-pred .pred-label {
            text-align: left;
            font-size: {{ (float) $layout['table_font_size'] + 2 }}pt;
            white-space: nowrap;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        table.nilai tr.summary td.summary-pred .pred-value {
            /* Nilai predikat menyusul label, ukuran sama dengan labelnya. */
            text-align: left;
            font-size: {{ (float) $layout['table_font_size'] + 2 }}pt;
            line-height: 1.2;
            white-space: nowrap;
        }

        /* Tinggi baris body dikunci agar seragam; header tetap menyesuaikan.
           Nilai height adalah minimum, jadi baris dengan nama mapel panjang
           tetap bisa memanjang. */
        table.nilai tbody td,
        table.nilai tbody tr {
            height: {{ $rowHeight }}mm;
        }
        table.nilai tbody td {
            vertical-align: middle;
            white-space: nowrap;
        }
        /* Hanya kolom mapel dan keterangan yang boleh membungkus; kolom angka
           tetap satu baris agar sejajar. */
        table.nilai tbody td.mapel,
        table.nilai tbody td.ket-col {
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        /* ── Ringkasan ── */
        .ringkasan-box {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
            margin-top: 5px;
        }
        .ringkasan-box td {
            border: {{ $borderWidth }}mm solid #000;
            padding: 3px 8px;
            font-size: {{ $layout['table_font_size'] }}pt;
            font-weight: bold;
        }
        .ringkasan-box td.lbl {
            text-align: left;
            width: 28%;
        }
        .ringkasan-box td.colon {
            text-align: center;
            width: 3%;
        }
        .ringkasan-box td.val {
            text-align: center;
            width: 10%;
        }
        .ringkasan-box td.pred-label {
            text-align: center;
            width: 20%;
        }
        .ringkasan-box td.empty {
            border: none;
            width: 5%;
        }
        .ringkasan-box td.pred-val {
            border: none;
            font-size: 16pt;
            font-weight: bold;
        }

        /* ── Catatan ── */
        .catatan-box {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        .catatan-box td {
            border: {{ $borderWidth }}mm solid #000;
            padding: 4px 8px;
            font-size: {{ $layout['table_font_size'] }}pt;
            vertical-align: top;
            /* Header dan isi tabel catatan rata tengah, sejajar dengan
               header tabel nilai di atasnya. */
            text-align: center;
        }
        .catatan-box td.hdr {
            font-weight: bold;
            background: #f0f0f0;
            text-align: center;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        .catatan-box td.lbl-col {
            width: 40%;
            /* Isi catatan kehadiran rata kiri, tidak ikut rata tengah sel. */
            text-align: left;
            vertical-align: top;
        }
        /* Judul "CATATAN KEHADIRAN" tetap rata TENGAH selebar kolomnya. */
        .catatan-box td.hdr.lbl-col {
            text-align: center;
        }
        /* Tabel kehadiran mengikuti lebar sel (width: 0 membuat Dompdf
           menghitungnya 0 sehingga baris 2-3 hilang); kolom ":" dan nilai
           memakai lebar kecil agar ":" semua baris sejajar. Lebar dibuat
           penuh agar angka & "Hari" terdorong ke kanan sel yang lebar. */
        /* Dua kolom saja: label (lebar tetap) dan nilai. Tabel bersarang
           di Dompdf mengabaikan table-layout fixed, jadi lebar label
           dikunci eksplisit; kolom nilai memenuhi sisa lebar sel sehingga
           ": 0 Hari" terdorong ke kanan. */
        .kehadiran {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        .kehadiran td {
            border: none;
            padding: 0;
            text-align: left;
            font-size: {{ $layout['table_font_size'] }}pt;
            line-height: 1.45;
            white-space: nowrap;
            vertical-align: top;
        }
        .kehadiran td.k-lbl {
            width: 34mm;
            text-align: left;
            padding: 0;
        }
        .kehadiran td.k-val {
            text-align: left;
            padding: 0;
        }
        /* Tanda ":" ditempatkan sebagai kotak berlebar tetap di kiri nilai
           supaya posisinya sama di ketiga baris. */
        .kehadiran .k-colon {
            display: inline-block;
            width: 20mm;
            text-align: center;
        }
        .catatan-box .catatan-umum {
            margin-top: 3px;
            padding-top: 2px;
            border-top: 1px dotted #94a3b8;
            font-size: {{ max(6.5, (float) $layout['table_font_size'] - 1.5) }}pt;
            line-height: 1.15;
        }

        /* ── TTD ── */
        /* Lebar kolom mengikuti isi, bukan dibagi rata 1/3: nama guru dan
           kepala sekolah yang panjang tidak boleh turun ke baris kedua.
           Tanpa table-layout: fixed, Dompdf melebarkan kolom sesuai nama
           terpanjang dan menyusutkan kolom lain. */
        .ttd-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 3mm;
        }
        .ttd-grid td {
            border: none;
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            text-align: center;
            vertical-align: top;
            padding: 0 8px;
        }
        /* Tanggal berada di baris tersendiri DI ATAS judul jabatan, pada
           kolom kanan. Blok tanggal ditengahkan di kolomnya — sejajar
           dengan judul "Kepala Sekolah" di bawahnya — bukan menempel ke
           tepi kiri sel. */
        .ttd-grid td.ttd-date-empty {
            border: none;
            padding: 0;
        }
        .ttd-grid td.ttd-date {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0 8px;
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.2;
        }
        /* Blok tanggal memenuhi lebar isi kolom Kepala Sekolah (Dompdf
           memberi sel ber-width:0 selebar sel induk). Kedua baris rata
           KANAN, lalu angka tanggal diturunkan ke garis yang sama dengan
           padding kanan sepanjang sisa teks setelah angka (" Desember
           2026 M" / " Rajab 1448 H") dihitung per baris. */
        .date-lines {
            width: 99%;
            border-collapse: collapse;
            margin: 0.4mm auto 0 auto;
            line-height: 1.2;
        }
        /* Rapor Arab: tanggal menempel ke sisi kanan, tidak disebar selebar sel. */
        body.ar .date-lines {
            width: auto;
            margin: 0.4mm 0 0 auto;
        }
        .date-lines td {
            border: none;
            padding: 0;
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.2;
            white-space: nowrap;
            vertical-align: top;
            text-align: {{ $isArabic ? 'left' : 'right' }};
        }
        /* Pengganjal: lebar digeser lewat padding span karena padding pada
           td bersarang diabaikan Dompdf. */
        .date-lines .date-gap {
            display: inline;
            white-space: nowrap;
        }
        /* Format Indonesia: tabel dua kolom (kota | tanggal). Kolom kota
           selebar teks kota, sehingga angka 24 dan 14 mulai di titik yang
           sama tanpa hitungan padding piksel. `auto` pada margin
           menengahkan blok di dalam kolom Kepala Sekolah. */
        .date-lines.date-lines-auto {
            width: auto;
            margin: 0 auto;
        }
        .date-lines-auto td {
            text-align: left;
            padding: 0;
            white-space: nowrap;
            vertical-align: top;
        }
        .date-lines-auto td.date-city {
            padding-right: 1mm;
        }
        /* Jarak dari tanggal ke garis tanda tangan dirapatkan setinggi blok
           tanggal, supaya garis ketiga kolom tetap sejajar. */

        /* Kolom tanda tangan: kanan (tanggal + Kepala Sekolah) diberi porsi
           lebih lebar agar dua baris tanggal tidak terpecah, dua kolom lain
           dibagi sisa lebar secara merata. */
        /* Lebar kolom ditentukan isinya. Ketiga kolom tetap berbagi lebar
           halaman secara merata selama nama-namanya muat; nama panjang
           mengambil ruang lebih agar tidak terpotong. */
        .ttd-grid td.ttd-col,
        .ttd-grid td.ttd-col-head {
            text-align: center;
            vertical-align: top;
        }
        .ttd-title {
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.3;
            min-height: 1.3em;
        }
        .ttd-sig-area {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            /* Ruang kosong tanda tangan (tinggi dikunci dari PHP) harus tetap
               terhitung di Dompdf, jadi ditulis sebagai tinggi eksplisit. */
            overflow: hidden;
        }
        /* Perataan tengah di dalam sel: Dompdf mengabaikan margin/justify pada
           flex, jadi gambar dan garis ditengahkan dengan text-align induk. */
        .ttd-grid td .signature-stack {
            margin-left: auto;
            margin-right: auto;
        }
        .ttd-grid td .signature-image,
        .ttd-grid td .ttd-name,
        .ttd-grid td .ttd-nip {
            text-align: center;
        }
        .ttd-name {
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.15;
        }
        .ttd-nip {
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.15;
            margin-top: 0;
            white-space: nowrap;
        }
        .ttd-name + .ttd-nip {
            margin-top: -0.5mm;
        }

        /* ── Footer bar ── */
        .footer-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            border-top: {{ ($layout['footer_border'] ?? false) ? '1px solid #000' : 'none' }};
            padding: {{ $layout['footer_padding'] ?? 2 }}mm {{ $layout['margin_right'] }}mm {{ $layout['footer_padding'] ?? 2 }}mm {{ $layout['margin_left'] }}mm;
            display: table;
            width: 100%;
        }
        .footer-bar td {
            border: none;
            font-size: {{ $layout['footer_font_size'] }}pt;
            display: table-cell;
        }
        .footer-bar td.left { text-align: left; width: 30%; }
        .footer-bar td.center { text-align: center; width: 40%; }
        .footer-bar td.right { text-align: right; width: 30%; }

        /* ── Page break ── */
        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body class="{{ $isArabic ? 'ar' : '' }}">

@foreach($santri as $key => $data)
<div class="page{{ !$loop->last ? ' page-break' : '' }}">

    {{-- Kop Surat --}}
    @if(($layout['show_kop'] ?? true) && $kopBase64)
    <img src="{{ $kopBase64 }}" class="kop-surat" style="height: {{ $layout['kop_height'] }}mm;" alt="Kop Surat">
    @endif

    {{-- Judul (teks dapat diatur per varian) --}}
    <div class="judul">{!! $text(filled($layout['title_text'] ?? null) ? $layout['title_text'] : $label(($data['Jenis'] ?? 'sts') === 'sas' ? 'title_sas' : 'title_sts')) !!}</div>

    {{-- Info Santri --}}
    <table class="info-grid">
        @if($isArabic)
            {{-- Identitas rapor Arab: 4 kolom (label 15% / isi 55% / label 15% /
                 isi 15%). Kolom Arab di kanan karena naskah dibaca kanan→kiri.
                 Label ditulis tanpa harakat: shaping PHP memecah huruf berharakat
                 menjadi potongan tak tersambung. --}}
            <tr>
                <td class="val val-name">{!! $text(($isArabic && ! empty($data['NamaAr'])) ? $data['NamaAr'] : ($data['Nama'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('اسم الطالبة') !!}</td>
                <td class="val">{!! $text($semesterText($data['Semester'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('المستوى') !!}</td>
            </tr>
            <tr>
                <td class="val">{!! $text($data['KelasAr'] ?? $data['Kelas'] ?? '-') !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('الفصل') !!}</td>
                <td class="val">{{ $num($data['TahunAjaran'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('العام الدراسي') !!}</td>
            </tr>
            <tr>
                <td class="val val-empty"></td>
                <td class="colon"></td>
                <td class="lbl"></td>
                <td class="val val-wide">{{ $num($data['NIS'] ?? '-') }} / {{ $num($data['NISN'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('رقم السجل العام') !!}</td>
            </tr>
        @else
            <tr>
                <td class="lbl">{!! $text($label('nama')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{!! $text($data['Nama'] ?? '-') !!}</td>
                <td class="lbl">{!! $text($label('semester')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{{ ucfirst((string) ($data['Semester'] ?? '-')) }}</td>
            </tr>
            <tr>
                <td class="lbl">{!! $text($label('kelas')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{!! $text($data['Kelas'] ?? '-') !!}</td>
                <td class="lbl">{!! $text($label('tahun_ajaran')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{{ $data['TahunAjaran'] ?? '-' }}</td>
            </tr>
            <tr>
                <td class="lbl">{!! $text($label('nis_nisn')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{!! $data['NIS'] ?? '-' !!} / {{ $data['NISN'] ?? '-' }}</td>
                <td class="val-empty"></td>
                <td class="val-empty"></td>
                <td class="val-empty"></td>
            </tr>
        @endif
    </table>

    {{-- Tabel Nilai: urutan kolom dibalik eksplisit untuk RTL. --}}
    <table class="{{ $showBobot ? 'nilai with-bobot' : 'nilai' }}">
        <thead>
            <tr>
                @if($isArabic)
                    {{-- Judul kolom mengikuti naskah rapor Arab. Urutan DOM
                         dibalik karena Dompdf menggambar kiri→kanan. Ditulis
                         tanpa harakat agar huruf tetap tersambung. --}}
                    <th class="ket-col">{!! $text('تحديد الغاية') !!}</th>
                    @if($showBobot)
                        <th class="jumlah-col">({!! $text('مجموع الحصص × الدرجات') !!}) {!! $text('مجموع') !!}</th>
                    @endif
                    <th class="nilai-col">{!! $text('الدرجات') !!}</th>
                    @if($showBobot)
                        <th class="bobot-col">{!! $text('الحصص') !!}</th>
                    @endif
                    <th class="kkm">{!! $text('تحديد المواصفات للنجاح') !!}</th>
                    <th class="mapel">{!! $text('المواد الدراسية') !!}</th>
                    <th class="no">{!! $text('الرقم') !!}</th>
                    {{-- Dompdf tidak menggambar border vertikal tepi kanan
                         tabel; kolom penutup tipis memaksa tepi itu tergambar
                         sebagai border antar-sel. --}}
                    <th class="edge-col"></th>
                @else
                    <th class="no">{!! $text($label('no')) !!}</th>
                    <th class="mapel">{!! $text($label('mapel')) !!}</th>
                    <th class="kkm">{!! $text($label('kktp')) !!}</th>
                    @if($showBobot)
                        <th class="bobot-col">{!! $text($label('bobot')) !!}</th>
                    @endif
                    <th class="nilai-col">{!! $text($label('nilai')) !!}</th>
                    @if($showBobot)
                        <th class="jumlah-col">{!! $text($label('jumlah_bobot_nilai')) !!}</th>
                    @endif
                    <th class="ket-col">{!! $text($label('keterangan')) !!}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($data['Mapel'] as $row)
            <tr>
                @if($isArabic)
                    <td class="ket-col">{!! $text($ket($row['keterangan'])) !!}</td>
                    @if($showBobot)
                        <td class="jumlah-col">{{ $num($row['jumlah'] ?? '') }}</td>
                    @endif
                    <td class="nilai-col">{{ $num($row['nilai']) }}</td>
                    @if($showBobot)
                        <td class="bobot-col">{{ $num($row['bobot'] ?? '') }}</td>
                    @endif
                    <td class="kkm">{{ $num($row['kkm']) }}</td>
                    <td class="mapel">{!! $text(($isArabic && ! empty($row['mapel_ar'])) ? $row['mapel_ar'] : $row['mapel']) !!}</td>
                    <td class="no">{{ $num($row['no']) }}</td>
                    <td class="edge-col"></td>
                @else
                    <td class="no">{{ $num($row['no']) }}</td>
                    <td class="mapel">{!! $text(($isArabic && ! empty($row['mapel_ar'])) ? $row['mapel_ar'] : $row['mapel']) !!}</td>
                    <td class="kkm">{{ $num($row['kkm']) }}</td>
                    @if($showBobot)
                        <td class="bobot-col">{{ $num($row['bobot'] ?? '') }}</td>
                    @endif
                    <td class="nilai-col">{{ $num($row['nilai']) }}</td>
                    @if($showBobot)
                        <td class="jumlah-col">{{ $num($row['jumlah'] ?? '') }}</td>
                    @endif
                    <td class="ket-col">{!! $text($ket($row['keterangan'])) !!}</td>
                @endif
            </tr>
            @endforeach

            @if($showBobot)
                {{-- Ringkasan SAS seperti naskah:
                     baris 1 "JUMLAH NILAI : nilai … | PREDIKAT:   <predikat>"
                     baris 2 "RATA-RATA : nilai".
                     Label memakai kolom NO..MATA PELAJARAN, ":" dan nilai
                     memakai kolom KKTP+BOBOT (rata kiri). Blok PREDIKAT memakai
                     kolom NILAI..KETERANGAN: label rata kiri, nilai predikat
                     di tengah-tengah sel. Urutan sel mengikuti arah kolom. --}}
                @if($isArabic)
                    <tr class="summary">
                        <td class="summary-pred" rowspan="2" colspan="4">
                            <span class="pred-value">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span>
                            <span class="pred-label">{!! $text($label('predikat')) !!}:</span>
                        </td>
                        <td class="summary-val">{{ $num($data['JumlahTertimbang'] ?? '-') }}</td>
                        <td class="summary-colon">:</td>
                        <td class="summary-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                    </tr>
                    <tr class="summary">
                        <td class="summary-val">{{ $num($data['Rata'] ?? '-') }}</td>
                        <td class="summary-colon">:</td>
                        <td class="summary-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                    </tr>
                @else
                    {{-- Naskah Indonesia: jumlah nilai dan rata-rata memakai
                         kolom NO + MATA PELAJARAN (lebar 36.7%) untuk label,
                         ":" di kolom KKTP, dan angka di kolom BOBOT. Label
                         rata kiri, ":" + angka rata tengah. --}}
                    <tr class="summary">
                        <td class="summary-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                        <td class="summary-colon">:</td>
                        <td class="summary-val">{{ $num($data['JumlahTertimbang'] ?? '-') }}</td>
                        <td class="summary-pred" rowspan="2" colspan="3">
                            <span class="pred-label">{!! $text($label('predikat')) !!} :</span>
                            <span class="pred-value">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span>
                        </td>
                    </tr>
                    <tr class="summary">
                        <td class="summary-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                        <td class="summary-colon">:</td>
                        <td class="summary-val">{{ $num($data['Rata'] ?? '-') }}</td>
                    </tr>
                @endif
            @endif
        </tbody>
    </table>

    {{-- Ringkasan STS (rapor SAS memakai baris ringkasan di dalam tabel). --}}
    @if(! $showBobot)
    <table class="ringkasan-box" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
        <tr>
            <td class="lbl" style="text-align:left; padding-left:16px;">{!! $text($label('jumlah_nilai')) !!}</td>
            <td class="colon">:</td>
            <td class="val">{{ $num($data['Jumlah'] ?? '-') }}</td>
            <td class="empty"></td>
            <td class="empty"></td>
            <td class="empty"></td>
            <td class="pred-label" style="text-align:center;">{!! $text($label('predikat')) !!}</td>
            <td class="colon">:</td>
            <td class="pred-val">{!! $text($pred($data['Predikat'] ?? '-')) !!}</td>
        </tr>
        <tr>
            <td class="lbl" style="text-align:left; padding-left:16px;">{!! $text($label('rata_rata')) !!}</td>
            <td class="colon">:</td>
            <td class="val">{{ $num($data['Rata'] ?? '-') }}</td>
            <td class="empty" colspan="6"></td>
        </tr>
    </table>
    @endif

    {{-- Catatan --}}
    <table class="catatan-box" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
        @if($isArabic)
            <tr>
                <td class="hdr">{!! $text($label('catatan_wali')) !!}</td>
                <td class="hdr lbl-col">{!! $text($label('catatan_kehadiran')) !!}</td>
            </tr>
            <tr>
                <td>
                    @if(filled($data['CatatanWaliAr'] ?? null) || filled($data['CatatanWali'] ?? null))
                        {!! \App\Support\ArabicText::toHtml($data['CatatanWaliAr'] ?? $data['CatatanWali']) !!}
                    @elseif(filled($data['CatatanPredikatAr'] ?? null) || ! empty($data['CatatanPredikat']))
                        {!! \App\Support\ArabicText::toHtml($data['CatatanPredikatAr'] ?? $data['CatatanPredikat']) !!}
                    @else
                        <span style="color:#94a3b8;">—</span>
                    @endif
                    @if(filled($distributionNote ?? null))
                        <div class="catatan-umum">
                            <strong>{!! $text($label('catatan_umum')) !!}:</strong> {!! $text($distributionNote) !!}
                        </div>
                    @endif
                </td>
                <td class="lbl-col">
                    {{-- Tabel dalam sel: kolom nomor+label, kolom ":", dan
                         kolom nilai — sehingga tanda ":" semua baris sejajar. --}}
                    <table class="kehadiran" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
                        <tr>
                            <td class="k-lbl">{!! $num(1) !!}. {!! $text($label('sakit')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Sakit'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">{!! $num(2) !!}. {!! $text($label('izin')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Izin'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">{!! $num(3) !!}. {!! $text($label('alpa')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Alpa'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        @else
            <tr>
                <td class="hdr lbl-col">{!! $text($label('catatan_kehadiran')) !!}</td>
                <td class="hdr">{!! $text($label('catatan_wali')) !!}</td>
            </tr>
            <tr>
                <td class="lbl-col">
                    {{-- Tabel dalam sel: kolom nomor+label, kolom ":", dan
                         kolom nilai — sehingga tanda ":" semua baris sejajar. --}}
                    <table class="kehadiran" dir="ltr">
                        <tr>
                            <td class="k-lbl">1. {!! $text($label('sakit')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Sakit'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">2. {!! $text($label('izin')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Izin'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">3. {!! $text($label('alpa')) !!}</td>
                            <td class="k-val"><span class="k-colon">:</span>{{ $num($data['Alpa'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    @if(! empty($data['CatatanWali']))
                        {!! nl2br(e($data['CatatanWali'])) !!}
                    @elseif(! empty($data['CatatanPredikat']))
                        {!! nl2br(e($data['CatatanPredikat'])) !!}
                    @else
                        <span style="color:#94a3b8;">—</span>
                    @endif
                    @if(filled($distributionNote ?? null))
                        <div class="catatan-umum">
                            <strong>{!! $text($label('catatan_umum')) !!}:</strong> {!! $text($distributionNote) !!}
                        </div>
                    @endif
                </td>
            </tr>
        @endif
    </table>

    {{-- TTD: Orang Tua/Wali, Wali Kelas, Kepala Sekolah sejajar dalam satu baris --}}
    @php
        // Ruang tanda tangan mengikuti gambar yang benar-benar ada; bila belum
        // ada TTD/stempel, cukup 10mm agar tidak menyisakan ruang kosong.
        $footerPt = (float) ($layout['footer_font_size'] ?? 9) + 1;
        $sigAreaHeight = max(
            ! empty($ttdWaliBase64) ? (float) ($layout['ttd_wali_height'] ?? 0) : 0,
            ! empty($ttdKspBase64) ? (float) ($layout['ttd_ksp_height'] ?? 0) : 0,
            ! empty($stampBase64) ? (float) ($layout['stamp_height'] ?? 0) : 0,
        ) ?: 10.0;
        $waliNupy = $studyGroup->homeroomTeacher?->employment?->nupy
            ?? $studyGroup->homeroomTeacher?->gtkProfile?->nupy;
    @endphp
    <table class="ttd-grid" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
        @php
            // Tanggal: "Kota, <Masehi>" lalu "<Hijriah>" di baris berikutnya,
            // keduanya rata KANAN. Angka tanggal (24 dan 14) dibuat sejajar
            // dengan padding kanan = lebar teks setelah angka pada baris itu.
            $masehiDate = $printMasehiText.($isArabic ? ' مـ' : ' M');
            $hijriLine = $printHijriText;
            // Rapor Arab: tanggal dipecah per potongan. Bila satu baris campuran
            // ("١٩ ديسمبر ٢٠٢٦ مـ") di-shape utuh, toHtml membalik semua segmen
            // dan urutan angka jadi terpencar.
            $datePartsAr = $isArabic ? \App\Support\ArabicText::dateParts($printDate) : null;
            $hijriPartsAr = $isArabic ? \App\Support\ArabicText::hijriDateParts($printDate) : null;
            // Lebar nyata teks sesudah angka diukur dari metrik Times New
            // Roman (font body rapor): 1pt = 1.333px pada render Dompdf.
            $fontPt = (float) $layout['footer_font_size'] + 1;
            $fontFile = '/System/Library/Fonts/Supplemental/Times New Roman.ttf';
            // Skala 1.045 menyamakan lebar metrik dengan lebar tercetak Dompdf
            // (9pt: metrik 157pt, tercetak ±164pt pada kolom 168pt).
            $measure = static function (string $line) use ($fontPt, $fontFile): int {
                $metric = mb_strlen($line) * $fontPt * 0.48;
                if (function_exists('imagettfbbox') && is_file($fontFile)) {
                    $box = imagettfbbox($fontPt, 0, $fontFile, $line);
                    $metric = abs($box[2] - $box[0]);
                }
                return (int) round($metric * 1.045 * 1.333);
            };
            // Baris 1: angka "24" diimbangi sisa teks setelahnya.
            $padMasehi = $measure(preg_replace('/^\s*\d+/u', '', $masehiDate) ?? '');
            // Baris 2: angka "14" didorong selebar kota + spasi + angka
            // baris 1 ("Mataram, 24").
            // Ruang TTD kanan mengikuti tinggi gambar; tanggal sudah di baris
            // tersendiri sehingga garis ketiga kolom tetap sejajar.
            $sigAreaRightMm = $sigAreaHeight;
        @endphp
        {{-- Baris 1: lokasi & tanggal di ATAS judul jabatan (urutan dokumen
             resmi), di kolom Kepala Sekolah. Padding penjorok dipasang pada
             span: padding pada td tabel bersarang diabaikan Dompdf. --}}
        <tr class="ttd-date-row">
            <td colspan="2" class="ttd-date-empty"></td>
            <td class="ttd-date">
                @if($isArabic)
                    @php
                        // Dua baris tanggal diletakkan di sel tabel satu baris,
                        // dibatasi lebar eksplisit agar dihitung Dompdf seperti
                        // tabel biasa.
                        $dashW = $measure('24 Rajab 1448 H');
                        $dashGap = max(2, (int) round(($measure($masehiDate) - $dashW) / 2));
                    @endphp
                    <table class="date-lines" dir="rtl">
                        <tr>
                            {{-- Tabel tanggal ber-dir="rtl", jadi urutan DOM
                                 adalah kebalikan urutan baca: "مـ" ditulis paling
                                 awal agar tampil paling kanan. Jarak diatur
                                 padding-right karena arah teks RTL. --}}
                            <td class="date-line">{!! $text('مـ') !!} {{ $datePartsAr['year'] }} {!! $text($datePartsAr['month']) !!} {{ $datePartsAr['day'] }}{{ '،' }} {!! $text($cityText($printCity)) !!}</td>
                        </tr>
                    </table>
                    <table class="date-lines" dir="rtl">
                        <tr>
                            <td class="date-line">{!! $text('هـ') !!} {{ $hijriPartsAr['year'] }} {!! $text($hijriPartsAr['month']) !!} {{ $hijriPartsAr['day'] }}</td>
                        </tr>
                    </table>
                @else
                    {{-- Indonesia: kolom kota dan tanggal dipisah tabel agar
                         angka 24 dan 14 otomatis sejajar. --}}
                    <div style="display: inline-block; text-align: left; margin: 0 auto;">
                        <table class="date-lines date-lines-auto" dir="ltr">
                            <tr>
                                <td class="date-city">{!! $text($cityText($printCity)) !!},</td>
                                <td>{!! $text($masehiDate) !!}</td>
                            </tr>
                            <tr>
                                <td class="date-city">&nbsp;</td>
                                <td>{!! $text($hijriLine) !!}</td>
                            </tr>
                        </table>
                    </div>
                @endif
            </td>
        </tr>
        {{-- Baris 2: judul jabatan ketiga kolom, selalu sejajar. --}}
        <tr class="ttd-head-row">
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('orang_tua')) !!}</div></td>
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('wali_kelas')) !!}</div></td>
            <td class="ttd-col ttd-col-head"><div class="ttd-title">{!! $text($label('mengetahui_kepala')) !!}</div></td>
        </tr>
        {{-- Baris 3: ruang tanda tangan, garis, dan nama. --}}
        <tr>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;"></div>
                <div class="ttd-name"><span class="ttd-name-underline ttd-name-kosong">&nbsp;</span></div>
                <div class="ttd-nip">&nbsp;</div>
            </td>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;">
                    @if(! ($hideTtdStamp ?? false) && ($layout['show_ttd_wali'] ?? false) && ! empty($ttdWaliBase64))
                        <img src="{{ $ttdWaliBase64 }}" class="signature-image"
                             style="width: {{ $layout['ttd_wali_width'] }}mm; height: {{ $layout['ttd_wali_height'] }}mm;"
                             alt="TTD Wali Kelas">
                    @endif
                </div>
                <div class="ttd-name"><strong class="ttd-name-underline">{!! $text(($isArabic && ! empty($waliNameAr)) ? $waliNameAr : ($waliName ?? '................................')) !!}</strong></div>
                <div class="ttd-nip">{!! $text($label('nip')) !!} {{ $num($waliNupy ?? '...................') }}</div>
            </td>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaRightMm }}mm;">
                    <div class="signature-stack"
                         style="width: {{ max((float) $layout['ttd_ksp_width'], (float) $layout['stamp_width']) }}mm; height: {{ max((float) $layout['ttd_ksp_height'], (float) $layout['stamp_height']) }}mm;">
                        @if(! ($hideTtdStamp ?? false) && ($layout['show_stamp'] ?? false) && ! empty($stampBase64))
                            <img src="{{ $stampBase64 }}" class="stamp-image"
                                 style="width: {{ $layout['stamp_width'] }}mm; height: {{ $layout['stamp_height'] }}mm;"
                                 alt="Stempel Sekolah">
                        @endif
                        @if(! ($hideTtdStamp ?? false) && ($layout['show_ttd_ksp'] ?? false) && ! empty($ttdKspBase64))
                            <img src="{{ $ttdKspBase64 }}" class="ttd-image"
                                 style="width: {{ $layout['ttd_ksp_width'] }}mm; height: {{ $layout['ttd_ksp_height'] }}mm;"
                                 alt="TTD Kepala Sekolah">
                        @endif
                    </div>
                </div>
                <div class="ttd-name"><strong class="ttd-name-underline">{!! $text(($isArabic && ! empty($kspNameAr)) ? $kspNameAr : ($principal['display_name'] ?? $studyGroup->school?->principal_full_name ?? '................................')) !!}</strong></div>
                <div class="ttd-nip">{!! $text($label('nip')) !!} {{ $num($principal['nupy'] ?? $studyGroup->school?->principal_nupy_display ?? '...................') }}</div>
            </td>
        </tr>
    </table>

    @if($layout['show_qr'] ?? false)
        @include('documents._qr-footer', ['verification' => $verificationByStudent[$key] ?? null])
    @endif

</div>
@endforeach

{{-- Footer bar (di luar page agar muncul di semua halaman) --}}
<div class="footer-bar">
    <table style="width:100%; border-collapse:collapse;">
    <tr>
        <td class="left">{{ ($layout['footer_left'] ?? null) ?: 'PAH-KSP-FORM-14-02' }}</td>
        <td class="center">{{ ($layout['footer_center'] ?? null) ?: 'REV.01 / 10 September 2025' }}</td>
        <td class="right">
            @if($isArabic)
                {!! $text($label('halaman')) !!} {{ $num(1) }} {!! $text($label('dari')) !!} {{ $num(1) }}
            @else
                Halaman 1 dari 1
            @endif
        </td>
    </tr>
    </table>
</div>

</body>
</html>
