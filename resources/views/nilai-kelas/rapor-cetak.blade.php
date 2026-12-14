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
            'Jayyid Jiddan' => 'جيد جدا',
            'Jayyid' => 'جيد',
            'Maqbul' => 'مقبول',
            'Roosib' => 'راسب',
        ][$value] ?? $value)
        : mb_strtoupper((string) $value);
    // Angka (nilai, KKTP, rata-rata, tanggal, dsb.) otomatis jadi angka Arab-Indik.
    // Nol desimal yang tidak perlu dibuang: 98,0 → 98. Pemisah desimal tidak
    // memakai koma maupun pemisah desimal Arab ("٫") yang tampak seperti koma.
    // $keepDecimals = true dipakai angka rata-rata saat pengaturan rapor memilih
    // dua desimal, agar 88,40 tetap tercetak "88,40" bukan "88,4".
    $num = function ($value, bool $keepDecimals = false) use ($isArabic) {
        $text = (string) $value;

        // Pemisah ribuan ("1.234") atau desimal berkoma ("98,5") dulu jadi
        // titik, baru nol desimal yang tidak perlu dibuang.
        $text = str_replace(',', '.', $text);

        if (! $keepDecimals && preg_match('/^\d+\.0+$/', $text) === 1) {
            $text = substr($text, 0, (int) strpos($text, '.'));
        }

        // Titik biasa (".") di antara angka Arab-Indik mudah terbaca sebagai
        // nol Arab ("٠") karena sama-sama titik di garis dasar. Titik tengah
        // ("·") tetap terbaca sebagai titik desimal, tetapi tidak seperti nol.
        return $isArabic
            ? str_replace('٫', '·', \App\Support\ArabicText::digits($text))
            : $text;
    };
    $semesterText = fn (?string $value) => $isArabic
        ? $label(strtolower((string) $value) === 'genap' ? 'semester_genap' : 'semester_ganjil')
        : ucfirst((string) $value);
    // Nama rombel pada rapor Arab: Latin ("10A") atau Arab ("الصف العاشر أ"),
    // mengikuti pengaturan rapor (class_name_arabic).
    $kelasText = fn (array $data) => ($isArabic && (bool) ($layout['class_name_arabic'] ?? false))
        ? ($data['KelasAr'] ?? $data['Kelas'] ?? '-')
        : ($data['Kelas'] ?? '-');
    // Dipanggil setelah $layout di-merge dengan default (lihat bawah), jadi
    // nilai true/false dari pengaturan dibaca saat dipakai, bukan saat definisi.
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

    // ── Tata letak varian Arab ──
    // Dihitung PALING AWAL (sebelum lebar tabel) supaya semua turunan lebar
    // kolom, ringkasan, dan catatan Arab memakai margin Arab, bukan margin
    // varian Indonesia.
    // Memakai format padat produksi (8.5pt, margin 5/10/7/10) agar 18+ mapel
    // muat satu halaman. Bila pengguna sudah mengubah nilai varian Arab di
    // modal, nilai itu yang dipakai.
    $layoutDefaults = \App\Models\RaporDistributionSetting::defaultLayout();
    $layoutVariantCustomized = (bool) ($layoutVariantCustomized ?? false);
    $layoutAr = [
        'font_size' => 8.5,
        'line_height' => 1.12,
        'title_font_size' => 11.0,
        'info_font_size' => 8.0,
        'footer_font_size' => 6.5,
        'table_line_height' => 1.05,
        'table_row_padding' => 0.2646,
        'title_line_height' => 1.1,
        'title_margin_top' => 2.0,
        'title_margin_bottom' => 2.5,
        'title_gap' => 0.5,
        'ident_line_height' => 1.1,
        'ident_row_padding' => 0.15,
        'ident_name_width' => 52.0,
        'ident_to_table_gap' => 3.0,
        'table_to_attendance_gap' => 4.0,
        'attendance_to_bottom_gap' => 5.0,
        'date_line_gap' => -2.0,
        'date_to_title_gap' => 1.0,
        'margin_top' => 5.0,
        'margin_right' => 10.0,
        'margin_bottom' => 7.0,
        'margin_left' => 10.0,
    ];
    // Margin kiri/kanan & ukuran kertas berlaku untuk seluruh varian bahasa:
    // varian Arab tidak memakai margin sendiri supaya lebar tabel Arab sama
    // dengan lebar isi halaman yang diatur pengguna.
    foreach (['margin_right', 'margin_left'] as $marginKey) {
        if (isset($layout[$marginKey])) {
            $layoutAr[$marginKey] = (float) $layout[$marginKey];
        }
    }
    $layoutAr['paper_size'] = $layout['paper_size'] ?? $layoutAr['paper_size'] ?? 'a4';

    foreach ($layoutAr as $arKey => $arDefault) {
        $userValue = $layout[$arKey] ?? null;

        if ($userValue === null) {
            continue;
        }

        // Varian Arab yang sudah disimpan eksplisit dipakai apa adanya.
        // Heuristik "berbeda dari default pabrik" hanya untuk varian lama
        // yang belum pernah punya baris tersendiri, agar format padat Arab
        // tetap menjadi bawaan.
        if ($layoutVariantCustomized
            || (float) $userValue !== (float) ($layoutDefaults[$arKey] ?? $arDefault)) {
            $layoutAr[$arKey] = (float) $userValue;
        }
    }
    // Tinggi baris rapor Arab dihitung dari line-height & padding yang
    // benar-benar dipilih pengguna.
    $rowHeightAr = round(
        $layoutAr['font_size'] * 0.3528 * $layoutAr['table_line_height']
        + 2 * $layoutAr['table_row_padding'],
        2
    );

    // Kolom Bobot & Jumlah hanya untuk rapor SAS (nilai akhir).
    $showBobot = (($santri[array_key_first($santri)]['Jenis'] ?? 'sts') === 'sas');
    // Lebar kolom tabel nilai, semuanya dari pengaturan "Lebar Kolom" (%).
    // STS tidak menampilkan kolom Bobot & Jumlah, jadi lebar keduanya
    // ditambahkan ke Mata Pelajaran dan Keterangan. Tabel predikat,
    // catatan, dan kehadiran memakai batas kolom yang sama agar sejajar.
    $colsSas = \App\Support\RaporColumnWidths::resolve($layout);
    $colsSts = $colsSas;
    $colsSts['mapel'] = round($colsSas['mapel'] + $colsSas['bobot'], 2);
    $colsSts['ket'] = round($colsSas['ket'] + $colsSas['jumlah'], 2);
    unset($colsSts['bobot'], $colsSts['jumlah']);
    $cols = $showBobot ? $colsSas : $colsSts;

    // Lebar kertas dan lebar isi tabel (kertas - margin).
    // Rapor Arab memakai margin varian Arab; rapor Indonesia memakai margin
    // varian Indonesia. Dompdf mengabaikan width:100% pada tabel fixed-layout
    // di dokumen RTL, jadi lebar selalu dihitung eksplisit dalam mm.
    // A4 = 210mm, folio = 215×330mm, letter = 215,9×279,4mm.
    $paperSize = $layoutAr['paper_size'] ?? ($layout['paper_size'] ?? 'a4');
    $paperWidthMm = match ($paperSize) {
        'folio' => 215.0,
        'letter' => 215.9,
        default => 210.0,
    };
    // Tabel nilai SAS/STS (Indonesia) memakai margin varian Indonesia;
    // tabel Arab memakai margin & ukuran kertas varian Arab ($tableWidthAr).
    $paperWidthIdMm = match ($layout['paper_size'] ?? 'a4') {
        'folio' => 215.0,
        'letter' => 215.9,
        default => 210.0,
    };
    $tableWidthId = round($paperWidthIdMm - (float) $layout['margin_left'] - (float) $layout['margin_right'], 2);
    $tableWidthAr = round($paperWidthMm - $layoutAr['margin_left'] - $layoutAr['margin_right'], 2);
    $tableWidthMm = $isArabic ? $tableWidthAr : $tableWidthId;

    // Grid ringkasan & catatan (berlaku Indonesia dan Arab):
    //  JUMLAH NILAI      = NO + MATA PELAJARAN
    //  ":"               = KKTP
    //  angka jumlah nilai= BOBOT
    //  PREDIKAT          = NILAI + JUMLAH + KETERANGAN
    //  CATATAN KEHADIRAN = NO + MATA PELAJARAN + KKTP
    //  CATATAN WALI      = BOBOT + NILAI + JUMLAH + KETERANGAN
    // Semua lebar ditulis dalam PERSEN dari pengaturan "Lebar Kolom" pada
    // modal tata letak. Dompdf mengabaikan lebar mm pada table-layout: fixed
    // (kolom dibagi rata), sedangkan persen dipakai apa adanya — jadi
    // pengaturan lebar kolom hanya berpengaruh bila ditulis dalam persen.

    // SAS: Catatan Wali = BOBOT + NILAI + JUMLAH + KETERANGAN. Garis
    // pemisah jatuh tepat setelah KKTP (awal kolom Bobot).

    // Jumlah kolom tabel nilai: SAS 7 kolom, STS 5 kolom. Dipakai baris
    // pemisah antar bagian agar colspan menutup seluruh tabel. Tidak ada
    // kolom penutup tambahan di rapor Arab (kolom hantu membuat border
    // kanan bergeser/hilang).
    $kolomTabel = $showBobot ? 7 : 5;
    // Tinggi baris pemisah antar bagian tabel (Tabel Nilai → Tabel Jumlah
    // Nilai → Tabel Catatan). Satu tabel, tiga bagian; baris ini yang
    // membuatnya tampak terpisah. Diatur dari modal "Tabel & Footer".
    $jarakAntarBagianMm = (float) ($layout['section_gap'] ?? 2.0);

    // Jarak seragam antar blok setelah tabel nilai: tabel nilai → ringkasan
    // → catatan/kehadiran → tanda tangan. Satu pengaturan (mm) dipakai untuk
    // semua blok, sehingga pengguna cukup mengubah satu nilai.
    // Rapor yang diatur sebelum pengaturan ini ada hanya punya nilai lama
    // (table_to_attendance_gap). Nilai itu tetap dipakai agar tampilan tidak
    // berubah; begitu pengguna menyimpan Jarak Antar Tabel, nilai baru menang.
    $gapDefaults = \App\Models\RaporDistributionSetting::defaultLayout();
    $blokGap = (float) ($layout['table_gap'] ?? 0);
    $legacyGap = (float) ($layout['table_to_attendance_gap'] ?? 0);

    if ($blokGap <= 0 || $blokGap === (float) $gapDefaults['table_gap']) {
        if ($legacyGap > 0 && $legacyGap !== (float) $gapDefaults['table_to_attendance_gap']) {
            $blokGap = $legacyGap;
        }
    }

    if ($blokGap <= 0) {
        $blokGap = (float) $gapDefaults['table_gap'];
    }
    $borderWidth = (float) ($layout['table_border_width'] ?? 0.3);
    $boldHeader = (bool) ($layout['bold_table_header'] ?? true);
    $boldSubject = (bool) ($layout['bold_subject'] ?? true);
    $paperCss = match ($paperSize) {
        'folio' => '215mm 330mm',
        'letter' => 'letter',
        default => 'A4',
    };
    // Tinggi baris body dikunci agar seragam di semua baris; header dibiarkan
    // menyesuaikan isinya sendiri.
    $tableRowPad = (float) ($layout['table_row_padding'] ?? 0.5);
    $tableLineHeight = (float) ($layout['table_line_height'] ?? 1.05);
    $rowHeight = round((float) $layout['font_size'] * 0.3528 * $tableLineHeight + 2 * $tableRowPad, 2);
    // Ruang & ukuran tanda tangan rapor Arab, mengikuti pengaturan kop/TTD/stempel.
    $sigAreaHeightAr = max(
        ! empty($ttdWaliBase64) ? (float) ($layout['ttd_wali_height'] ?? 0) : 0,
        ! empty($ttdKspBase64) ? (float) ($layout['ttd_ksp_height'] ?? 0) : 0,
        ! empty($stampBase64) ? (float) ($layout['stamp_height'] ?? 0) : 0,
    ) ?: 10.0;
    $sigStackWidthAr = max((float) ($layout['ttd_ksp_width'] ?? 30), (float) ($layout['stamp_width'] ?? 30));
    $sigStackHeightAr = max((float) ($layout['ttd_ksp_height'] ?? 15), (float) ($layout['stamp_height'] ?? 15));

    // Ukuran font blok predikat: pengaturan tersendiri (mm/tt), bawaan +2pt
    // dari ukuran font tabel seperti naskah lama.
    $predFontSize = (float) ($layout['predikat_font_size'] ?? ((float) $layout['font_size'] + 2));
    $predFontSizeAr = $predFontSize + 1;
    // Lebar sel blok predikat STS (kolom Keterangan versi STS). Harus cukup
    // untuk satu baris "PREDIKAT : MUMTAZ MURTAFI'" pada ukuran font
    // predikat; sel yang lebih sempit membuat Dompdf memecah teksnya.
    // Perkiraan lebar rata-rata huruf kapital Times Bold ≈ 0,68 em.
    $predTextMm = $isArabic
        ? 45.0
        : round(26 * $predFontSize * 0.68 * 0.352778, 2);
    $predBlokWidthMm = round(max(52.0, $predTextMm + 6.0), 2);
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
            /* Tanpa direction: rtl. Urutan visual Arab sudah disusun di PHP
               (ArabicText / LjkArabicText); bidi Dompdf akan membaliknya
               sekali lagi sehingga kata dan baris tertukar. */
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['line_height'] }};
        }

        /* Rapor Arab: lebar halaman = lebar isi (kertas - margin Arab) dan
           padding ditambahkan di luarnya (content-box). Dengan begitu isi
           halaman SELALU persis sama dengan $tableWidthAr, baik Dompdf
           menghitung border-box maupun tidak; tabel tidak meluap ke kanan
           dan border kanan tidak terpotong. */
        body.ar .page {
            box-sizing: content-box;
            width: {{ $tableWidthAr }}mm;
            padding: {{ $layoutAr['margin_top'] }}mm {{ $layoutAr['margin_right'] }}mm {{ $layoutAr['margin_bottom'] }}mm {{ $layoutAr['margin_left'] }}mm;
        }

        body.ar .kop-surat {
            /* Ikuti pengaturan Tinggi Kop (mm) — jangan dikunci 18mm. */
            height: {{ $layout['kop_height'] ?? 25 }}mm !important;
        }

        body.ar .judul {
            font-size: {{ $layoutAr['title_font_size'] }}pt;
            line-height: {{ $layoutAr['title_line_height'] }};
            /* Judul tunggal Arab: "Jarak Antar Judul" dipakai sebagai
               tambahan jarak bawah (pada bilingual ia menjadi jarak antara
               judul Arab dan Latin). */
            margin: {{ $layoutAr['title_margin_top'] }}mm 0 {{ $layoutAr['title_margin_bottom'] + $layoutAr['title_gap'] }}mm;
        }

        body.ar .info-grid td {
            padding: {{ $layoutAr['ident_row_padding'] }}mm 2px;
            font-size: {{ $layoutAr['info_font_size'] }}pt;
            line-height: {{ $layoutAr['ident_line_height'] }};
        }

        body.ar table.nilai {
            margin-top: {{ $layoutAr['ident_to_table_gap'] }}mm;
        }
        /* Tabel Arab (SAS maupun STS) memakai lebar isi halaman Arab. */
        body.ar table.nilai,
        body.ar table.nilai.sas-layout {
            direction: ltr;
            width: {{ $tableWidthAr }}mm;
        }

        body.ar table.nilai th,
        body.ar table.nilai td {
            padding: {{ $layoutAr['table_row_padding'] }}mm 3px;
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['table_line_height'] }};
        }

        /* Tinggi baris hanya di tr. Bila height juga dipasang di td, Dompdf
           menggambar tabel dalam dua lintasan dan border vertikal tepi kanan
           baris data tidak ikut tergambar. */
        body.ar table.nilai tr.row-data {
            height: {{ $rowHeightAr }}mm;
        }

        body.ar table.nilai tbody.ringkasan-sts td {
            padding: 1px 4px;
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['line_height'] }};
        }

        body.ar table.nilai tbody.ringkasan-sts td.pred-val {
            font-size: {{ $layoutAr['font_size'] + 2 }}pt;
        }

        body.ar table.nilai tbody.catatan-box td {
            padding: 2px 4px;
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['line_height'] }};
        }

        body.ar .ttd-grid {
            margin-top: {{ $blokGap }}mm;
        }

        body.ar .ttd-grid td {
            padding: 1px 3px;
            font-size: {{ $layoutAr['footer_font_size'] + 1 }}pt;
            line-height: 1.1;
        }

        /* Jarak baris tanggal ke judul jabatan di bawahnya. */
        body.ar .ttd-grid td.ttd-date {
            padding-bottom: {{ $layoutAr['date_to_title_gap'] }}mm;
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

        /* Label "NUPY." dua poin lebih kecil dari angka NUPY-nya. */
        body.ar .ttd-nip .ttd-nip-label {
            font-size: {{ max(4, $layoutAr['footer_font_size'] - 1) }}pt;
        }

        /* Rapor Arab: judul jabatan, nama, dan NUPY ditengahkan di kolomnya
           (rapor Indonesia tetap rata kiri). */
        body.ar .ttd-grid td.ttd-col,
        body.ar .ttd-grid td.ttd-col-head {
            text-align: center;
        }
        body.ar .ttd-grid td .ttd-title,
        body.ar .ttd-grid td .ttd-name,
        body.ar .ttd-grid td .ttd-nip {
            text-align: center;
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
        body.ar table.nilai tbody.ringkasan-sts td {
            text-align: right;
        }
        body.ar table.nilai tbody.ringkasan-sts td.colon,
        body.ar table.nilai tbody.ringkasan-sts td.val {
            text-align: center;
        }
        body.ar .info-grid td.colon {
            text-align: center;
        }
        /* Lebar kolom identitas rapor Arab. Kolom kiri (Semester & Tahun
           Ajaran) diberi lebar yang sama dengan kolom isi kanan (nama) agar
           ketiga label berdiri di satu garis vertikal, dan kedua tanda ":"
           sejajar. */
        body.ar .info-grid td.lbl {
            width: 15%;
            white-space: nowrap;
        }
        body.ar .info-grid td.colon {
            width: 1.5%;
        }
        body.ar .info-grid td.val {
            width: {{ $layoutAr['ident_name_width'] }}%;
            white-space: nowrap;
        }
        body.ar .info-grid td.val-name {
            width: {{ $layoutAr['ident_name_width'] }}%;
            /* Nama Arab dipenggal per baris di PHP (ArabicParagraph), jadi
               sel ini tidak boleh membungkus ulang di posisi karakter. */
            white-space: nowrap;
            text-align: right;
        }
        body.ar .info-grid td.val-wide {
            width: {{ $layoutAr['ident_name_width'] }}%;
        }
        body.ar .info-grid td.val-empty {
            width: {{ $layoutAr['ident_name_width'] }}%;
        }

        /* Rapor Arab: tabel identitas dan TTD dikunci selebar isi halaman
           dalam mm. width:100% pada tabel di dokumen RTL tidak andal di
           Dompdf (tabel bergeser/menyempit), sehingga baris NIS/NISN dan
           tanda tangan ikut bergeser. */
        body.ar .info-grid,
        body.ar .ttd-grid {
            width: {{ $tableWidthAr }}mm;
        }

        /* Font ringkasan SAS Arab mengikuti pengaturan varian Arab (selector
           ini lebih spesifik daripada aturan umum ringkasan-sas). */
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-val,
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-colon,
        body.table.nilai.sas-layout tbody.ringkasan-sas td.r-label {
            border-left: none;
            border-right: none;
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['table_line_height'] }};
        }


        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-colon,
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-label {
            font-size: {{ $layoutAr['font_size'] }}pt;
            line-height: {{ $layoutAr['table_line_height'] }};
            border-left: none;
            border-right: none;
        }

        /* Label "jumlah nilai" & "rata-rata" di rapor Arab membentang 2 kolom
           (colspan) dan berada di sel TERAKHIR baris — jadi tepi kanannya
           adalah tepi kanan tabel. Tanpa border kanan di sini, garis tepi
           kanan tabel terputus tepat di baris Jumlah & Rata-rata. */
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-label,
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.r-label {
            border-right: {{ $borderWidth }}mm solid #000;
        }

        /* Teks Arab: bentuk sambung + urutan visual sudah disusun di PHP
           (ArabicText), persis seperti naskah soal Arab. JANGAN memakai
           direction: rtl / unicode-bidi di sini — Dompdf akan membalik
           urutan sekali lagi sehingga kata dan baris tertukar. */
        .ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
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
           tetap memakai lebar 15/1.5/15 di atas. */
        /* Label tidak boleh terpotong ke baris kedua ("NIS / NISN"); lebar
           kolom label cukup untuk teks terpanjangnya. */
        /* Lebar kolom identitas Indonesia. Di Dompdf lebar td diambil dari
           sel PERTAMA yang ditemukan di tiap kolom, dan persentasenya
           dinormalisasi terhadap jumlah semua kolom — karena itu keenam
           kolom harus diberi nilai yang konsisten. Kolom isi kiri
           (Nama/Kelas/NIS) sengaja lebar agar nama santri panjang tetap
           satu baris. */
        body.page-id .info-grid td.lbl {
            width: 10%;
            white-space: nowrap;
        }
        body.page-id .info-grid td.colon {
            width: 1.5%;
        }
        /* val, val-name, dan val-wide semuanya berada di kolom isi kiri
           (Nama/Kelas/NIS), jadi ketiganya diberi lebar yang sama. */
        body.page-id .info-grid td.val,
        body.page-id .info-grid td.val-name,
        body.page-id .info-grid td.val-wide {
            width: 65%;
            padding-left: 1px;
            padding-right: 1px;
        }

        body.page-id .info-grid td.val-sms {
            width: 15%;
            padding-left: 1px;
            padding-right: 1px;
        }
        /* Kolom isi kanan (Semester / Tahun Ajaran) cukup 25%: isinya
           pendek, sisa lebar diberikan ke kolom nama. Kolom label
           "Tahun Ajaran" yang terpanjang memakai 10%. */
        body.page-id .info-grid td.val-ganjil {
            width: 25%;
        }
        /* Sel pengisi baris ketiga (tanpa label) memakai lebar kolom isi
           kanan yang sama (25%) supaya "Semester : Ganjil" tetap sejajar
           antar baris. */
        body.page-id .info-grid td.val-empty {
            width: 25%;
        }

        /* ── Tabel Nilai ── */
        /* Tabel nilai (STS & SAS) dikunci selebar isi halaman dalam mm agar
           kolom (dan tabel ringkasan/catatan di bawahnya) sejajar.
           table-layout ditulis di sini untuk KEDUA jenis: bila hanya ditulis
           pada .with-bobot, tabel STS memakai auto layout sehingga
           pengaturan lebar kolom diabaikan. */
        table.nilai {
            width: {{ $tableWidthId }}mm;
            table-layout: fixed;
            border-collapse: collapse;
            margin-top: {{ $layout['ident_to_table_gap'] ?? 3 }}mm;
        }
        table.nilai th,
        table.nilai td {
            border: {{ $borderWidth }}mm solid #000;
            padding: {{ $layout['table_row_padding'] ?? 0.5 }}mm 6px;
            /* Font Isi: ukuran teks di dalam tabel nilai (nilai, ringkasan,
               catatan). */
            font-size: {{ $layout['font_size'] }}pt;
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
        }
        table.nilai th {
            /* Header tabel kapital seperti naskah. */
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
            background: #ffffffff;
            font-weight: {{ $boldHeader ? 'bold' : 'normal' }};
            text-align: center;
            vertical-align: middle;
        }
        table.nilai td.mapel {
            text-align: left;
            width: {{ $cols['mapel'] }}%;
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
            width: {{ $cols['no'] }}%;
        }
        table.nilai td.kkm {
            text-align: center;
            width: {{ $cols['kktp'] }}%;
        }
        table.nilai td.nilai-col {
            text-align: center;
            width: {{ $cols['nilai'] }}%;
        }
        table.nilai td.bobot-col {
            text-align: center;
            width: {{ $colsSas['bobot'] }}%;
        }
        table.nilai td.jumlah-col {
            text-align: center;
            width: {{ $colsSas['jumlah'] }}%;
        }
        /* Lebar kolom ditulis di th juga agar header tetap sejajar bila
           penggaris kolom tidak terbaca. */
        table.nilai.sts-layout th.no { width: {{ $cols['no'] }}%; }
        table.nilai.sts-layout th.mapel { width: {{ $cols['mapel'] }}%; }
        table.nilai.sts-layout th.kkm { width: {{ $cols['kktp'] }}%; }
        table.nilai.sts-layout th.nilai-col { width: {{ $cols['nilai'] }}%; }
        table.nilai.sts-layout th.ket-col { width: {{ $cols['ket'] }}%; }
        table.nilai.sts-layout td.ket-col { width: {{ $cols['ket'] }}%; }

        /* Lebar kolom rapor SAS mengikuti pengaturan "Lebar Kolom" pada modal
           tata letak. Lebarnya ditulis dalam mm (persen × lebar tabel) agar
           kolom tidak boleh melebar/tertahan isi sel — tabel ringkasan dan
           catatan memakai lebar mm yang sama sehingga garisnya sejajar. */
        /* table-layout & width sudah ditulis pada `table.nilai` di atas;
           aturan .with-bobot tidak boleh mengulanginya. Bila ditulis ulang,
           Dompdf menghitung lebar kolom dari aturan yang menang dan
           pengaturan lebar kolom SAS diabaikan. */
        /* Lebar tiap kolom ditulis di SEL-nya sendiri. Dompdf memakai baris
           pertama tabel sebagai penentu lebar kolom; aturan th di bawah
           berlaku untuk header, sedangkan baris penggaris dihapus dari
           pohon render (display:none) sehingga tidak menimpa lebar ini.
           Catatan Dompdf: bila table-layout: fixed dengan width tabel
           eksplisit, min-width sel (dari isi) menjadi batas bawah kolom,
           sehingga kolom berisi teks panjang menyerap ruang. Aturan
           `min-width: 0` di sel menetralkan batas itu. */

        /* Lebar tiap kolom SAS mengikuti pengaturan "Lebar Kolom" (%) dari
           modal tata letak. Ditulis dalam PERSEN: pada table-layout: fixed,
           Dompdf hanya menghormati lebar persen dari sel baris pertama;
           lebar mm diabaikan sehingga semua kolom dibagi rata. */
        table.nilai.sas-layout th.no,
        table.nilai.sas-layout td.no {
            width: {{ $colsSas['no'] }}%;
        }
        table.nilai.sas-layout th.mapel,
        table.nilai.sas-layout td.mapel {
            width: {{ $colsSas['mapel'] }}%;
        }
        table.nilai.sas-layout th.kkm,
        table.nilai.sas-layout td.kkm {
            width: {{ $colsSas['kktp'] }}%;
        }
        table.nilai.sas-layout th.bobot-col,
        table.nilai.sas-layout td.bobot-col {
            width: {{ $colsSas['bobot'] }}%;
        }
        table.nilai.sas-layout th.nilai-col,
        table.nilai.sas-layout td.nilai-col {
            width: {{ $colsSas['nilai'] }}%;
        }
        table.nilai.sas-layout th.jumlah-col,
        table.nilai.sas-layout td.jumlah-col {
            width: {{ $colsSas['jumlah'] }}%;
        }
        table.nilai.sas-layout th.ket-col,
        table.nilai.sas-layout td.ket-col {
            width: {{ $colsSas['ket'] }}%;
            text-align: center;
        }
        /* Tabel Arab dipaksa LTR. Urutan kolom sudah dibalik manual di DOM
           (kolom No paling kanan), jadi dir="rtl" warisan <html> hanya membuat
           Dompdf menghitung lebar tabel jadi separuh halaman.
           Lebar & arah ditulis sekali di blok body.ar table.nilai di atas. */
        /* Tabel Arab: tepi kanan ditutup oleh border tabel + border sel
           terakhir (kolom No). Tidak perlu kolom penutup tambahan karena
           seluruh baris memakai jumlah kolom yang sama. */
        body.ar table.nilai.sas-layout th.no,
        body.ar table.nilai.sas-layout td.no {
            border: {{ $borderWidth }}mm solid #000;
        }
        /* Kolom No adalah kolom TERAKHIR tabel Arab (DOM LTR). Bila lebar
           kolom-kolom sebelumnya melebihi lebar tabel, kolom ini mengecil dan
           Dompdf memotong tepi kanan tabel. Beri lebar minimum supaya angka
           nomor muat satu baris dan tepi kanan tetap tergambar. */
        body.ar table.nilai.sas-layout th.no,
        body.ar table.nilai.sas-layout td.no {
            min-width: 6mm;
        }
        table.nilai.sts-layout td.ket-col {
            text-align: center;
            width: {{ $cols['ket'] }}%;
        }

        /* ── Baris pemisah antar bagian ──
           Karena ringkasan dan catatan berada di dalam tabel nilai, batas
           antar bagian dibuat dengan baris kosong yang hanya menyisakan
           garis tepi kiri & kanan (garis vertikal tabel tetap utuh) dan
           tanpa garis atas/bawah, sehingga tiap bagian tampak sebagai tabel
           tersendiri.

           Tinggi baris = tinggi celah. Ubah angka di variabel
           $jarakAntarBagianMm (PHP, dekat perhitungan lebar) untuk mengatur
           jarak antar bagian; 0 = ketiga bagian menempel tanpa celah. */
        table.nilai tbody.blok-separator tr {
            height: {{ $jarakAntarBagianMm }}mm;
        }
        table.nilai tbody.blok-separator td {
            height: {{ $jarakAntarBagianMm }}mm;
            padding: 0;
            border-top: none;
            border-bottom: none;
            border-left: none;
            border-right: none;
            font-size: 0;
            line-height: 0;
            background: #fff;
        }
        table.nilai tbody.blok-separator td.sep-edge {
            border-left: none;
            border-right: none;
        }
        /* Tepi kanan tabel Arab (kolom No) tidak boleh hilang pada baris
           pemisah: baris ini tidak punya sel ber-border, sehingga garis tepi
           kanan tabel terputus di antara bagian. Kolom No juga tidak boleh
           membungkus isinya — Dompdf menjatuhkan border kanan tabel bila
           lebar kolom terakhir meluber dari lebar tabel. */
        body.ar table.nilai tbody.blok-separator td.sep-edge {
            border-right: none;
        }
        body.ar table.nilai td.no,
        body.ar table.nilai th.no {
            white-space: nowrap;
        }

        /* ── Ringkasan SAS (tbody di dalam tabel nilai) ──
           Baris jumlah nilai & rata-rata berada di tbody tersendiri di dalam
           tabel nilai. Garis vertikal otomatis sejajar karena satu tabel;
           pemisah ke tabel nilai dibuat dengan menghapus border atas pada
           baris pertama ringkasan. Lebar kolom = batas kolom tabel nilai. */
        table.nilai.sas-layout tbody.ringkasan-sas tr {
            height: auto;
        }
        table.nilai.sas-layout tbody.ringkasan-sas td {
            font-weight: bold;
            text-align: center;
            padding: 2px 4px;
            font-size: {{ $layout['font_size'] }}pt;
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
            white-space: nowrap;
            vertical-align: middle;
        }
        /* Lebar sel: mengikuti batas kolom tabel nilai. */
        table.nilai.sas-layout tbody.ringkasan-sas td.r-label {
            width: {{ $colsSas['no'] + $colsSas['mapel'] }}%;
            text-align: left;
            padding-left: 4px;
            /* Label boleh turun baris hanya bila memang panjang (Indonesia);
               label Arab satu baris karena kolomnya sudah digabung. */
            white-space: {{ $isArabic ? 'nowrap' : 'normal' }};
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        table.nilai.sas-layout tbody.ringkasan-sas td.r-colon {
            width: {{ $colsSas['kktp'] }}%;
            border-left: none;
            border-right: none;
        }
        table.nilai.sas-layout tbody.ringkasan-sas td.r-val {
            width: {{ $colsSas['bobot'] }}%;
        }
        /* SAS: blok PREDIKAT mulai di kolom Nilai. Geseran 8mm dihitung dari
           garis kolom NILAI, dan ruang sisa hingga border kanan tabel diambil
           dari kolom Jumlah + Keterangan; pada lebar bawaan ruang sisa itu
           hanya ~3mm sehingga predikat "MUMTAZ MURTAFI'" menempel ke border.
           padding diganti 3mm agar tetap berjarak di semua lebar kolom. */
        table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok {
            width: {{ $colsSas['nilai'] + $colsSas['jumlah'] + $colsSas['ket'] }}%;
            text-align: left;
            padding-left: 3mm;
            font-size: {{ $predFontSize }}pt;
            /* Satu baris saja: "PREDIKAT : MUMTAZ MURTAFI'" tidak boleh
               terpecah menjadi dua baris berapa pun panjang predikatnya. */
            white-space: nowrap;
            /* Sel predikat membentang dua baris (rowspan): teksnya dipusatkan
               vertikal agar "PREDIKAT : ..." duduk di tengah tinggi blok dan
               tidak menempel ke baris atas/bawah. */
            vertical-align: middle;
        }
        table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-label {
            text-align: left;
            font-size: {{ $predFontSize }}pt;
            /* Label dan predikat berukuran SAMA: keduanya tebal. */
            font-weight: bold;
            white-space: nowrap;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-value {
            text-align: left;
            font-size: {{ $predFontSize }}pt;
            font-weight: bold;
            line-height: 1.2;
            white-space: nowrap;
        }
        /* Indonesia: label dan predikat berada pada SATU baris
           ("PREDIKAT : MUMTAZ MURTAFI'"). Lebar label dibuat tetap (inline-block)
           agar tanda ":" selalu di posisi yang sama untuk semua predikat;
           predikat diberi jarak setelah ":" supaya tidak menempel. */
        /* SAS & STS sama-sama satu kolom (KETERANGAN), jadi lebarnya harus
           identik: lebar label dalam mm dihitung dari kolom Keterangan itu,
           bukan persen sel — persen membuat SAS & STS berbeda. */
        body.page-id table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-label,
        body.page-id table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-label {
            display: inline-block;
            width: {{ round($colsSas['ket'] * 0.01 * $tableWidthId - 3 - 2, 2) }}mm;
            text-align: right;
        }
        body.page-id table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-value,
        body.page-id table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-value {
            display: inline;
            text-align: left;
            /* Jarak antara ":" dan predikat. */
            padding-left: 2mm;
        }
        /* Predikat panjang (dua kata) tidak boleh turun baris: bila turun,
           kata kedua masuk ke baris baru dan jaraknya ke titik dua hilang. */
        body.page-id table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-value {
            white-space: nowrap;
        }
        /* Arab: urutan sel sudah dibalik di DOM. Tanpa direction: rtl —
           urutan kata sudah disusun visual oleh PHP. */
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td {
            text-align: center;
        }
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.r-label {
            text-align: right;
            padding-right: 4px;
            padding-left: 4px;
            white-space: nowrap;
            /* Aturan font di atas selector sama tapi tanpa `body.ar`; lebar
               harus ditulis ulang di sini agar tidak hilang. */
            width: {{ $colsSas['no'] + $colsSas['mapel'] }}%;
        }
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok {
            text-align: right;
            padding-right: 6px;
            padding-left: 6px;
        }
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-label,
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-value {
            text-align: right;
            white-space: normal;
        }
        /* Arab SAS: predikat diberi jarak dari ":" dan ":" diberi jarak dari
           label "predikat". Jarak ditulis sebagai lebar tetap pada span
           (Dompdf tidak menerapkan margin pada inline-block teks Arab).
           Baris predikat TIDAK boleh membungkus: predikat dua kata
           ("ممتاز مرتفع") akan turun baris dan jaraknya hilang. */
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-value {
            display: inline-block;
            min-width: 1em;
            padding-left: 2.5mm;
            white-space: nowrap;
        }
        /* Arab: jarak nyata antara predikat dan ":" (SAS & STS). Dompdf
           mengabaikan padding pada span Arab, jadi jarak ditulis sebagai
           karakter &nbsp; dengan ukuran font — pasti ikut tercetak. */
        body.ar table.nilai tbody.ringkasan-sas td.pred-blok .pred-gap,
        body.ar table.nilai tbody.ringkasan-sts td.pred-blok .pred-gap {
            display: inline-block;
            min-width: 2mm;
        }
        /* Arab SAS: tanda ":" dipisahkan dari label "predikat" di kanannya.
           Label predikat memakai lebar tetap & rata tengah agar jarak ke ":"
           dan ke border kanan sel selalu sama, berapa pun panjang
           predikatnya (ممتاز vs ممتاز مرتفع). */
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-sep {
            display: inline-block;
            min-width: 1.5mm;
            text-align: center;
        }
        body.ar table.nilai.sas-layout tbody.ringkasan-sas td.pred-blok .pred-label {
            display: inline-block;
            min-width: 12mm;
            text-align: center;
            /* Jarak ke tepi kanan sel (border) — class Bootstrap ms-1 tidak
               berlaku di PDF Dompdf. */
            padding-right: 3mm;
        }

        /* Tinggi baris data dikunci agar seragam; header, ringkasan, dan
           catatan menyesuaikan isinya. Nilai height adalah minimum, jadi
           baris dengan nama mapel panjang tetap bisa memanjang.
           HANYA untuk Indonesia: rapor Arab memakai tinggi baris sendiri
           (hanya di tr) di blok body.ar di atas. */
        body.page-id table.nilai tr.row-data,
        body.page-id table.nilai tr.row-data td {
            height: {{ $rowHeight }}mm;
        }
        table.nilai tr.row-data td {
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

        /* Lebar kolom tabel nilai (termasuk baris ringkasan & catatan di
           dalamnya) ditulis dalam mm dan harus dihormati persis. Padding sel
           dihitung KE DALAM lebar itu (border-box); tanpa ini browser/Dompdf
           menambahkan padding di atas lebar kolom sehingga tepi sel bergeser
           kumulatif.
           Border kiri tetap dipasang agar baris yang tidak punya tetangga
           (baris pemisah/tanpa border) tidak kehilangan garis samping.
           Border-collapse menyatukan garis dalam sehingga tidak menebal. */
        /* Lebar sel dihitung border-box (padding & border masuk ke dalam
           lebar). Dengan content-box, Dompdf menambahkan padding 2×6px pada
           tiap sel sehingga tujuh kolom menambah ±22mm dan lebar tabel jadi
           ±202mm — pengaturan lebar kolom tampak tidak berpengaruh. */
        table.nilai th,
        table.nilai td {
            box-sizing: border-box;
        }

        /* ── Ringkasan STS (tbody di dalam tabel nilai) ── */
        /* Lebar sel dikunci dari grid tabel nilai: label + ":" + nilai =
           batas kolom Nilai, predikat mulai di kolom Keterangan. Karena satu
           tabel, semua garis vertikal otomatis sejajar. */
        table.nilai.sts-layout tbody.ringkasan-sts tr {
            height: auto;
        }
        table.nilai.sts-layout tbody.ringkasan-sts td {
            padding: 3px 8px;
            font-size: {{ $layout['font_size'] }}pt;
            font-weight: bold;
            white-space: normal;
        }
        table.nilai.sts-layout tbody.ringkasan-sts td.r-label {
            width: {{ $cols['no'] + $cols['mapel'] }}%;
            text-align: left;
            padding-left: 8px;
            white-space: {{ $isArabic ? 'nowrap' : 'normal' }};
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.r-label {
            text-align: right;
            padding-right: 8px;
            padding-left: 4px;
        }
        table.nilai.sts-layout tbody.ringkasan-sts td.r-colon {
            width: {{ $cols['kktp'] }}%;
            text-align: center;
        }
        table.nilai.sts-layout tbody.ringkasan-sts td.r-val {
            width: {{ $cols['nilai'] }}%;
            text-align: center;
        }
        /* Kolom KETERANGAN STS memuat kolom Keterangan + Jumlah SAS. Bila
           lebarnya kurang dari lebar teks predikat, Dompdf memecah baris di
           spasi dan menyusunnya sebagai blok — label dan nilai lalu turun
           baris. Karena itu selnya dikunci selebar teks predikat (dihitung
           dari ukuran font pengaturan) dan sisanya diambil kolom Mapel. */
        table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok {
            width: {{ $predBlokWidthMm }}mm;
            text-align: left;
            /* Sama seperti SAS: blok digeser dari garis kolom di kirinya. */
            padding-left: 3mm;
            font-size: {{ $predFontSize }}pt;
            /* Indonesia: satu baris saja ("PREDIKAT : MUMTAZ MURTAFI'"). */
            white-space: {{ $isArabic ? 'normal' : 'nowrap' }};
            /* Sama seperti SAS: sel rowspan, teks dipusatkan vertikal. */
            vertical-align: middle;
        }
        table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-label,
        table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-value {
            font-size: {{ $predFontSize }}pt;
            /* Label dan predikat berukuran SAMA: keduanya tebal. */
            font-weight: bold;
            white-space: {{ $isArabic ? 'normal' : 'nowrap' }};
        }
        /* Indonesia STS: label & nilai predikat memakai lebar/posisi yang
           SAMA dengan SAS (lihat aturan gabungan di blok SAS) karena
           keduanya berada di satu kolom KETERANGAN. */
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok {
            text-align: right;
            padding-right: 6px;
            padding-left: 6px;
        }
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-label,
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-value {
            text-align: right;
        }
        /* Arab STS: sama seperti SAS, predikat diberi jarak dari ":" agar
           tidak tampak menumpuk. */
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-value {
            display: inline-block;
            min-width: 1em;
            padding-left: 2.5mm;
            white-space: nowrap;
        }
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-sep {
            display: inline-block;
            min-width: 1.5mm;
            text-align: center;
        }
        /* Arab STS: label predikat berlebar tetap & rata tengah, sama seperti
           SAS, agar jarak ke ":" dan border seragam. */
        body.ar table.nilai.sts-layout tbody.ringkasan-sts td.pred-blok .pred-label {
            display: inline-block;
            min-width: 12mm;
            text-align: center;
            padding-right: 3mm;
        }

        /* ── Catatan (tbody di dalam tabel nilai) ── */
        /* Catatan Kehadiran dan Catatan Wali menyatu: keduanya baris tbody di
           dalam tabel nilai, sehingga semua garis vertikal (dan tepi tabel)
           satu kesatuan. Kolom SAS: kehadiran (NO+MAPEL+KKTP) | pengisi
           (BOBOT) | wali (NILAI+JUMLAH+KETERANGAN). */
        table.nilai tbody.catatan-box tr {
            height: auto;
        }
        table.nilai tbody.catatan-box td {
            border: {{ $borderWidth }}mm solid #000;
            padding: 0;
            font-size: {{ $layout['font_size'] }}pt;
            /* Judul catatan menempel di atas sel; tinggi sel tidak ikut
               berubah karena perataan isi. */
            vertical-align: top;
            text-align: center;
        }
        /* Hanya ISI catatan yang ditengahkan vertikal di ruang di bawah
           judulnya. Judul tidak ikut turun dan tinggi header tetap. */
        table.nilai tbody.catatan-box td .catatan-body {
            vertical-align: middle;
        }
        /* Judul dan isi menyatu dalam satu sel: judul bergaris bawah di
           dalam sel, isi di bawahnya. Tidak ada baris terpisah yang bisa
           terpotong ke halaman lain. */
        .catatan-title {
            display: block;
            padding: 3px 6px;
            font-weight: bold;
            text-align: center;
            background: #ffffffff;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        .catatan-body {
            display: block;
            padding: 4px 8px;
            text-align: center;
        }
        table.nilai tbody.catatan-box td.wali-col .catatan-body {
            text-align: center;
        }
        /* Catatan wali Arab: isi dipenggal di PHP (ArabicParagraph), lalu
           blok barisnya ditengahkan horizontal di sel. Tanpa direction: rtl —
           teks sudah disusun visual oleh ArabicText; bidi akan membaliknya
           lagi dan memecah baris di tempat yang salah. */
        body.ar table.nilai tbody.catatan-box td.wali-col .catatan-body {
            text-align: center;
        }
        body.ar table.nilai tbody.catatan-box td.wali-col .ar-paragraph {
            margin: 0 auto;
    text-align: center !important;
        }
        table.nilai tbody.catatan-box td.hdr {
            font-weight: bold;
            background: #ffffffff;
            text-align: center;
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        table.nilai tbody.catatan-box td.lbl-col {
            width: {{ $cols['no'] + $cols['mapel'] + $cols['kktp'] }}%;
            /* Isi catatan kehadiran rata kiri, tidak ikut rata tengah sel. */
            text-align: left;
            vertical-align: top;
        }
        /* SAS: kolom Catatan Wali diberi lebar eksplisit (sisa lebar tabel)
           agar tidak melewati tepi kanan saat lebar kolom nilai diubah. */
        table.nilai.sas-layout tbody.catatan-box td.wali-col {
            width: {{ $colsSas['bobot'] + $colsSas['nilai'] + $colsSas['jumlah'] + $colsSas['ket'] }}%;
        }
        /* STS: catatan wali mengisi sisa lebar (100% - kolom No+Mapel). */
        table.nilai.sts-layout tbody.catatan-box td.wali-col {
            width: {{ $cols['nilai'] + $cols['ket'] }}%;
        }
        /* Arab: urutan sel sudah dibalik di DOM; tanpa direction: rtl. */
        table.nilai.sas-layout tbody.catatan-box td {
            text-align: right;
        }
        table.nilai.sas-layout tbody.catatan-box td.lbl-col {
            text-align: center;
        }
        table.nilai.sas-layout tbody.catatan-box td.lbl-col table.kehadiran {
            width: 100%;
            margin: 0 auto;
        }
        /* Tabel kehadiran mengikuti lebar sel (width: 0 membuat Dompdf
           menghitungnya 0 sehingga baris 2-3 hilang); kolom ":" dan nilai
           memakai lebar kecil agar ":" semua baris sejajar. Lebar dibuat
           penuh agar angka & "Hari" terdorong ke kanan sel yang lebar. */
        /* Dua kolom saja: label (lebar tetap) dan nilai. Tabel bersarang
           di Dompdf mengabaikan table-layout fixed, jadi lebar label
           dikunci eksplisit; kolom nilai memenuhi sisa lebar sel sehingga
           ": 0 Hari" terdorong ke kanan. */
        table.nilai table.kehadiran {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        /* Tabel kehadiran bersarang TIDAK boleh mewarisi garis sel tabel
           nilai. Selector harus lebih spesifik dari `table.nilai td`. */
        table.nilai table.kehadiran td {
            border: none;
            padding: 0;
            text-align: left;
            font-size: {{ $layout['font_size'] }}pt;
            line-height: 1.45;
            white-space: nowrap;
            vertical-align: top;
        }
        table.nilai table.kehadiran td.k-lbl {
            width: 34mm;
            text-align: left;
            padding: 0;
        }
        table.nilai table.kehadiran td.k-val {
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
            font-size: {{ max(6.5, (float) $layout['font_size'] - 1.5) }}pt;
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
            margin-top: {{ $blokGap }}mm;
            /* Jangan pisahkan judul jabatan dari nama/NUPY di bawahnya. */
            page-break-inside: avoid;
        }
        .ttd-grid tr {
            page-break-inside: avoid;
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
            padding: 0px;
            margin-lefft:-5px;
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
            line-height: 1;
        }
        /* Rapor Arab: blok tanggal dibungkus inline-block dan ditengahkan
           di kolom Kepala Sekolah (bukan ditempel ke sisi kanan). */
        body.ar .date-lines {
            width: auto;
            margin: 0;
        }
        .date-lines td {
            border: none;
            padding: 0;
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: {{ $isArabic ? $layoutAr['line_height'] : $layout['line_height'] }};
            white-space: nowrap;
            vertical-align: top;
            text-align: {{ $isArabic ? 'left' : 'right' }};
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
        /* Teks kota pada baris Hijriah Arab hanya pengunci lebar agar angka
           hari sejajar dengan baris Masehi; tidak boleh terlihat. */
        .date-city-ghost {
            visibility: hidden;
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
            text-align: left;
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
            text-align: left;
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
            font-size: {{ $layout['footer_font_size'] }}pt;
        }
        .footer-bar table {
            width: 100%;
            border-collapse: collapse;
        }
        .footer-bar td {
            border: none;
            font-size: {{ $layout['footer_font_size'] }}pt;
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
<body class="{{ $isArabic ? 'ar' : 'page-id' }}">

@foreach($santri as $key => $data)
<div class="page{{ !$loop->last ? ' page-break' : '' }}">

    {{-- Kop Surat --}}
    @if(($layout['show_kop'] ?? true) && $kopBase64)
    <img src="{{ $kopBase64 }}" class="kop-surat" style="height: {{ $layout['kop_height'] }}mm;" alt="Kop Surat">
    @endif

    {{-- Judul (teks dapat diatur per varian). Satu judul per bahasa:
         rapor Arab memakai Judul Arab, rapor Indonesia memakai Judul
         Indonesia. Kolom teks disimpan per varian, jadi bila varian ini
         belum pernah diisi dipakai teks dari varian lain; bila keduanya
         kosong, judul bawaan bahasa tersebut. --}}
    @php
        $titleKey = ($data['Jenis'] ?? 'sts') === 'sas' ? 'title_sas' : 'title_sts';
        $judulText = filled($layout[$isArabic ? 'title_ar_text' : 'title_id_text'] ?? null)
            ? $layout[$isArabic ? 'title_ar_text' : 'title_id_text']
            : ($isArabic
                ? ($layout['title_ar_text'] ?? $layout['title_id_text'] ?? $label($titleKey))
                : ($layout['title_id_text'] ?? $layout['title_ar_text'] ?? $label($titleKey)));
    @endphp
    <div class="judul">{!! $text($judulText) !!}</div>

    {{-- Info Santri --}}
    @if($isArabic)
    <table class="info-grid">
            {{-- Identitas rapor Arab: 4 kolom (label 15% / isi 55% / label 15% /
                 isi 15%). Kolom Arab di kanan karena naskah dibaca kanan→kiri.
                 Label ditulis tanpa harakat: shaping PHP memecah huruf berharakat
                 menjadi potongan tak tersambung. --}}
            <tr style="font-weight: bold;">
                <td class="val val-sms">{!! $text($semesterText($data['Semester'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('المستوى') !!}</td>
                <td class="val val-name">{!! \App\Support\ArabicParagraph::html(
                    ($isArabic && ! empty($data['NamaAr'])) ? $data['NamaAr'] : ($data['Nama'] ?? '-'),
                    $layoutAr['ident_name_width'] * 0.01 * $tableWidthAr - 4,
                    $layoutAr['info_font_size']
                ) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('اسم الطالبة') !!}</td>
            </tr>
            <tr style="font-weight: bold;">
                <td class="val val-sms">{{ $num($data['TahunAjaran'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('العام الدراسي') !!}</td>
                <td class="val">{!! $text($kelasText($data)) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('الفصل') !!}</td>
            </tr>
            <tr style="font-weight: bold;">
                <td class="val val-empty"></td>
                <td class="colon"></td>
                <td class="lbl"></td>
                <td class="val val-wide">{{ $num($data['NIS'] ?? '-') }} / {{ $num($data['NISN'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text('رقم السجل العام') !!}</td>
            </tr>
        </table>
        @else
        <table class="info-grid">
            <tr>
                <td class="lbl">{!! $text($label('nama')) !!}</td>
                <td class="colon">:</td>
                <td class="val val-name">{!! $text($data['Nama'] ?? '-') !!}</td>
                <td class="lbl">{!! $text($label('semester')) !!}</td>
                <td class="colon">:</td>
                <td class="">{{ ucfirst((string) ($data['Semester'] ?? '-')) }}</td>
            </tr>
            <tr>
                <td class="lbl">{!! $text($label('kelas')) !!}</td>
                <td class="colon">:</td>
                <td class="val">{!! $text($data['Kelas'] ?? '-') !!}</td>
                <td class="lbl">{!! $text($label('tahun_ajaran')) !!}</td>
                <td class="colon">:</td>
                <td class="">{{ $data['TahunAjaran'] ?? '-' }}</td>
            </tr>
            <tr>
                <td class="lbl">{!! $text($label('nis_nisn')) !!}</td>
                <td class="colon">:</td>
                <td class="">{!! $data['NIS'] ?? '-' !!} / {{ $data['NISN'] ?? '-' }}</td>
            </tr>
        </table>
        @endif

    {{-- ══════════════════════════════════════════════════════════════════
         SATU TABEL, TIGA BAGIAN.
         Secara fisik ini SATU <table class="nilai"> dengan grid 7 kolom
         (SAS) / 5 kolom (STS) yang sama. Agar tampak seperti tiga tabel
         terpisah, di antara bagian disisipkan SATU baris tanpa border
         (tbody.blok-separator) yang hanya menyisakan garis tepi kiri-kanan.
         Garis vertikal kolom tetap menyambung di ketiga bagian.

           1) Tabel Nilai          : header + baris mata pelajaran
           2) Tabel Jumlah Nilai   : jumlah nilai, rata-rata, predikat
           3) Tabel Catatan        : catatan kehadiran + catatan wali kelas
         ══════════════════════════════════════════════════════════════════ --}}
    <table class="nilai {{ $showBobot ? 'sas-layout' : 'sts-layout' }}">
        {{-- ── BAGIAN 1: TABEL NILAI (header + baris mata pelajaran) ── --}}
        <thead>
            <tr>
                @if($isArabic)
                    {{-- Judul kolom mengikuti naskah rapor Arab. Urutan DOM
                         dibalik karena Dompdf menggambar kiri→kanan. Ditulis
                         tanpa harakat agar huruf tetap tersambung. --}}
                    <th class="ket-col">{!! $text('تحديد الغاية') !!}</th>
                    @if($showBobot)
                        <th class="jumlah-col">{!! $text('مجموع') !!} <br> ({!! $text('مجموع الحصص × الدرجات') !!})</th>
                    @endif
                    <th class="nilai-col">{!! $text('الدرجات') !!}</th>
                    @if($showBobot)
                        <th class="bobot-col">{!! $text('الحصص') !!}</th>
                    @endif
                    <th class="kkm">
                        {{-- Dua baris tetap, seperti naskah:
                               تحديد المواصفات
                               للنجاح
                             Dipenggal dari PHP (bukan diserahkan ke Dompdf,
                             yang membungkus teks Arab di POSISI KARAKTER
                             sehingga kata terpotong dan urutannya berubah).
                             Lebar kolom KKTP (bawaan 15,5%) disesuaikan agar
                             baris pertama muat satu baris. --}}
                        <span>{!! $text('تحديد المواصفات') !!}</span><br>
                        <span>{!! $text('للنجاح') !!}</span>
                    </th>
                    <th class="mapel">{!! $text('المواد الدراسية') !!}</th>
                    <th class="no">{!! $text('الرقم') !!}</th>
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
            <tr class="row-data">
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
        </tbody>

        {{-- Ringkasan & catatan memakai SATU tabel dengan tabel nilai: hanya
             cara ini yang membuat semua garis vertikal (termasuk tepi kiri,
             kanan, atas, bawah) menyatu. Pemisah antar bagian dibuat dengan
             baris kosong tanpa border, bukan dengan tabel terpisah.

             Indonesia: label di NO + MAPEL, ":" di KKTP, angka di BOBOT,
             blok PREDIKAT mulai di kolom NILAI.
             Arab (RTL): urutan sel dibalik di DOM — label paling kanan,
             angka di kiri, blok PREDIKAT di sisi kiri tabel. --}}
        {{-- ── BAGIAN 2: TABEL JUMLAH NILAI (jumlah, rata-rata, predikat) ── --}}
        @if($showBobot)
        {{-- Baris tanpa border: pemisah bagian 1 ↔ bagian 2. --}}
        <tbody class="blok-separator">
            <tr>
                <td class="sep-edge" colspan="{{ $kolomTabel }}"></td>
            </tr>
        </tbody>
        <tbody class="ringkasan-sas">
            @if($isArabic)
                <tr>
                    <td class="pred-blok" rowspan="2" colspan="3">
                        <span class="pred-value" style="font-size: {{ $predFontSizeAr }}pt;">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span><span class="pred-gap">&nbsp;</span><span class="pred-sep">:</span>
                        <span class="pred-label ms-1" style="font-size: {{ $predFontSizeAr }}pt;">{!! $text($label('predikat')) !!}</span>
                    </td>
                    <td class="r-val">{{ $num($data['JumlahTertimbang'] ?? '-') }}</td>
                    <td class="r-colon">:</td>
                    <td class="r-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                </tr>
                <tr>
                    <td class="r-val">{{ $num($data['Rata'] ?? '-', (int) ($layout['rata_decimals'] ?? 0) === 2) }}</td>
                    <td class="r-colon">:</td>
                    <td class="r-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                </tr>
            @else
                <tr>
                    <td class="r-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                    <td class="r-colon">:</td>
                    <td class="r-val">{{ $num($data['JumlahTertimbang'] ?? '-') }}</td>
                    <td class="pred-blok" rowspan="2" colspan="3">
                        {{-- Label dan predikat satu baris utuh. Label dibungkus
                             span ber-uppercase: teksnya berasal dari data
                             ("Predikat"), sedangkan CSS text-transform tidak
                             berlaku pada teks polos tanpa elemen. --}}
                        <span style="text-transform: uppercase;">{!! $text($label('predikat')) !!}</span>&nbsp;:&nbsp;{!! $text($pred($data['Predikat'] ?? '-')) !!}
                    </td>
                </tr>
                <tr>
                    <td class="r-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                    <td class="r-colon1" style="border-left:none; border-right:none;">:</td>
                    <td class="r-val">{{ $num($data['Rata'] ?? '-', (int) ($layout['rata_decimals'] ?? 0) === 2) }}</td>
                </tr>
            @endif
        </tbody>
        @else
        {{-- Ringkasan STS: label No+Mapel, ":" di KKTP, angka di Nilai, blok
             PREDIKAT di kolom Keterangan — garis sejajar dengan tabel nilai. --}}
        {{-- Baris tanpa border: pemisah bagian 1 ↔ bagian 2. --}}
        <tbody class="blok-separator">
            <tr>
                <td class="sep-edge" colspan="{{ $kolomTabel }}"></td>
            </tr>
        </tbody>
        <tbody class="ringkasan-sts">
            @if($isArabic)
                <tr>
                    <td class="pred-blok" rowspan="2">
                        <span class="pred-value">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span><span class="pred-gap">&nbsp;</span><span class="pred-sep">:</span>
                        <span class="pred-label">{!! $text($label('predikat')) !!}</span>
                    </td>
                    <td class="r-val">{{ $num($data['Jumlah'] ?? '-') }}</td>
                    <td class="r-colon">:</td>
                    <td class="r-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                </tr>
                <tr>
                    <td class="r-val">{{ $num($data['Rata'] ?? '-', (int) ($layout['rata_decimals'] ?? 0) === 2) }}</td>
                    <td class="r-colon">:</td>
                    <td class="r-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                </tr>
            @else
                <tr>
                    <td class="r-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                    <td class="r-colon">:</td>
                    <td class="r-val">{{ $num($data['Jumlah'] ?? '-') }}</td>
                    <td class="pred-blok" rowspan="2">
                        <span class="pred-label" style="text-transform: uppercase;">{!! $text($label('predikat')) !!}</span>&nbsp;:&nbsp;{!! $text($pred($data['Predikat'] ?? '-')) !!}
                    </td>
                </tr>
                <tr>
                    <td class="r-label" colspan="2">{!! $text($label('rata_rata')) !!}</td>
                    <td class="r-colon">:</td>
                    <td class="r-val">{{ $num($data['Rata'] ?? '-', (int) ($layout['rata_decimals'] ?? 0) === 2) }}</td>
                </tr>
            @endif
        </tbody>
        @endif

    {{-- Catatan --}}
    @php
        // Satu catatan saja: catatan wali/predikat dan catatan umum digabung
        // dalam satu blok, tanpa label "Catatan Umum" terpisah.
        $catatanWali = $isArabic
            ? (filled($data['CatatanWaliAr'] ?? null) ? $data['CatatanWaliAr'] : ($data['CatatanWali'] ?? null))
            : ($data['CatatanWali'] ?? null);
        $catatanPredikat = $isArabic
            ? (filled($data['CatatanPredikatAr'] ?? null) ? $data['CatatanPredikatAr'] : ($data['CatatanPredikat'] ?? null))
            : ($data['CatatanPredikat'] ?? null);
        $catatanUtama = filled($catatanWali) ? $catatanWali : $catatanPredikat;
        $catatanSatu = trim(implode("\n", array_filter(
            [$catatanUtama, $distributionNote ?? null],
            fn ($value) => filled($value)
        )));
        // Catatan memakai SATU tabel dengan tabel nilai. Colspan harus
        // menjumlah tepat ke jumlah kolom tabel agar garis vertikal tidak
        // meleset: SAS 7 kolom (3 kehadiran + 4 wali), STS 5 kolom
        // (3 kehadiran + 2 wali).
        $catatanKehadiranColspan = 3;
        // SAS: Catatan Wali = BOBOT+NILAI+JUMLAH+KETERANGAN (4 kolom).
        // STS: Catatan Wali = NILAI+KETERANGAN (2 kolom).
        $catatanWaliColspan = $showBobot ? 4 : 2;
    @endphp
        {{-- ── BAGIAN 3: TABEL CATATAN (kehadiran + wali kelas) ── --}}
        {{-- Baris tanpa border: pemisah bagian 2 ↔ bagian 3. --}}
        <tbody class="blok-separator">
            <tr>
                <td class="sep-edge" colspan="{{ $kolomTabel }}"></td>
            </tr>
        </tbody>
    <tbody class="catatan-box">
        @if($isArabic)
        <tr>
            <td class="wali-col" colspan="{{ $catatanWaliColspan }}"><div class="catatan-title">{!! $text($label('catatan_wali')) !!}</div></td>
            <td class="wali-col" colspan="{{ $catatanKehadiranColspan }}"><div class="catatan-title">{!! $text($label('catatan_kehadiran')) !!}</div></td>
        </tr>
        @else
        <tr>
            <td class="wali-col" colspan="{{ $catatanKehadiranColspan }}"><div class="catatan-title">{!! $text($label('catatan_kehadiran')) !!}</div></td>
            <td class="wali-col" colspan="{{ $catatanWaliColspan }}"><div class="catatan-title">{!! $text($label('catatan_wali')) !!}</div></td>
        </tr>
        @endif
        <tr>
            @if($isArabic)
                {{-- Arab: urutan sel dibalik mengikuti tabel nilai (LTR di Dompdf):
                     Catatan Wali di kiri (BOBOT+NILAI+JUMLAH+KETERANGAN),
                     lalu Catatan Kehadiran di kanan (NO+MAPEL+KKTP). Judul
                     dan isi berada dalam SATU sel agar tidak terpisah saat
                     halaman berganti. --}}
                <td class="wali-col" colspan="{{ $catatanWaliColspan }}">
                    
                    <div class="catatan-body" style="text-align: center;">
                        @if(filled($catatanSatu))
                            {{-- Arab: baris dipenggal di PHP dari lebar kolom
                                 sebenarnya, karena Dompdf membungkus teks Arab
                                 di tengah kata dan mengabaikan RTL. --}}
                            @php
                                // Arab: Catatan Wali memakai 4 kolom tabel nilai
                                // (BOBOT+NILAI+JUMLAH+KETERANGAN) — lebar yang
                                // sama dengan Catatan Kehadiran Arab (NO+MAPEL+
                                // KKTP). Diukur dari kolom yang benar-benar
                                // dipakai sel itu, dikurangi padding sel.
                                $catatanWaliPersenAr = $colsSas['bobot'] + $colsSas['nilai']
                                    + $colsSas['jumlah'] + $colsSas['ket'];
                                $catatanWaliMmAr = $catatanWaliPersenAr * 0.01 * $tableWidthMm
                                    - (float) ($layout['table_row_padding'] ?? 0.5) * 2 - 3;
                            @endphp
                            {!! \App\Support\ArabicParagraph::html(
                                $catatanSatu,
                                $catatanWaliMmAr,
                                $layout['font_size']
                            ) !!}
                        @else
                            <span style="color:#94a3b8;">—</span>
                        @endif
                    </div>
                </td>
                <td class="lbl-col" colspan="{{ $catatanKehadiranColspan }}">
                    <div class="catatan-body">
                        <table class="kehadiran" dir="rtl">
                            <tr>
                                <td class="k-val1">{!! $text($label('hari')) !!} <span style="margin-left:15px"></span> {{ $num($data['Sakit'] ?? '0') }}<span class="k-colon">:</span></td>
                                <td class="k-lbl1"> {!! $text($label('sakit')) !!}</td>
                                <td>.{!! $num(1) !!}</td>
                            </tr>
                            <tr>
                                <td class="k-val1">{!! $text($label('hari')) !!} <span style="margin-left:15px"></span> {{ $num($data['Izin'] ?? '0') }}<span class="k-colon">:</span></td>
                                <td class="k-lbl1">{!! $text($label('izin')) !!}</td>
                                <td>.{!! $num(2) !!}</td>
                            </tr>
                            <tr>
                                <td class="k-val1">{!! $text($label('hari')) !!} <span style="margin-left:15px"></span> {{ $num($data['Alpa'] ?? '0') }}<span class="k-colon">:</span></td>
                                <td class="k-lbl1">{!! $text($label('alpa')) !!}</td>
                                <td>.{!! $num(3) !!}</td>
                            </tr>
                        </table>
                    </div>
                </td>
            @else
                <td class="lbl-col" colspan="{{ $catatanKehadiranColspan }}">
                    <div class="catatan-body">
                        <table class="kehadiran" dir="ltr">
                            <tr>
                                <td class="k-lbl">1. {!! $text($label('sakit')) !!}</td>
                                <td class="k-val"><span class="k-colon">:</span><span style="margin-right:10px">{{ $num($data['Sakit'] ?? '0') }}</span> {!! $text($label('hari')) !!}</td>
                            </tr>
                            <tr>
                                <td class="k-lbl">2. {!! $text($label('izin')) !!}</td>
                                <td class="k-val"><span class="k-colon">:</span><span style="margin-right:10px">{{ $num($data['Izin'] ?? '0') }}</span> {!! $text($label('hari')) !!}</td>
                            </tr>
                            <tr>
                                <td class="k-lbl">3. {!! $text($label('alpa')) !!}</td>
                                <td class="k-val"><span class="k-colon">:</span><span style="margin-right:10px">{{ $num($data['Alpa'] ?? '0') }}</span> {!! $text($label('hari')) !!}</td>
                            </tr>
                        </table>
                    </div>
                </td>
                <td class="wali-col" colspan="{{ $catatanWaliColspan }}">
                    <div class="catatan-body">
                        @if(filled($catatanSatu))
                            {!! nl2br(e($catatanSatu)) !!}
                        @else
                            <span style="color:#94a3b8;">—</span>
                        @endif
                    </div>
                </td>
            @endif
        </tr>
    </tbody>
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
    <table class="ttd-grid" style="font-weight: bold;" dir="{{ $isArabic ? 'rtl' : 'ltr' }}">
        @php
            // Tanggal: "Kota, <Masehi>" lalu "<Hijriah>" di baris berikutnya.
            // Angka hari kedua baris dibuat sejajar seperti rapor Indonesia:
            // baris Hijriah diberi pengunci lebar selebar kota + koma.
            $masehiDate = $printMasehiText.($isArabic ? ' م' : ' M');
            $hijriLine = $printHijriText;
            // Rapor Arab: tanggal dipecah per potongan. Bila satu baris campuran
            // ("١٩ ديسمبر ٢٠٢٦ مـ") di-shape utuh, toHtml membalik semua segmen
            // dan urutan angka jadi terpencar.
            $datePartsAr = $isArabic ? \App\Support\ArabicText::dateParts($printDate) : null;
            $hijriPartsAr = $isArabic ? \App\Support\ArabicText::hijriDateParts($printDate) : null;
            // Ruang TTD kanan mengikuti tinggi gambar; tanggal sudah di baris
            // tersendiri sehingga garis ketiga kolom tetap sejajar.
            $sigAreaRightMm = $sigAreaHeight;
        @endphp
        {{-- Baris 1: lokasi & tanggal di ATAS judul jabatan (urutan dokumen
             resmi), di kolom Kepala Sekolah. --}}
        <tr class="ttd-date-row">
            <td colspan="2" class="ttd-date-empty"></td>
            <td class="ttd-date">
                @if($isArabic)
                    {{-- Arab: penanda tahun ditulis paling awal di DOM karena
                         tabel ber-dir="rtl" membalik urutan saat dicetak.
                         Baris Hijriah diberi teks kota tersembunyi selebar
                         baris Masehi, sehingga angka hari kedua baris jatuh
                         di titik yang sama seperti rapor Indonesia.
                         Kedua tabel dibungkus inline-block supaya blok
                         tanggal terpusat di kolom Kepala Sekolah (tidak
                         menempel ke sisi kanan). --}}
                    <div style="display: inline-block; text-align: right;">
                        <table class="date-lines" dir="rtl">
                            <tr>
                                <td style="padding-bottom: {{ max(0, (float) ($layout['date_line_gap'] ?? -2)) }}mm; text-align: right;"><span style="text-decoration: underline; text-underline-offset: 4px;">{!! $text($masehiDate) !!}</span></td>
                                <td class="date-city" style="padding-bottom: {{ max(0, (float) ($layout['date_line_gap'] ?? -2)) }}mm;">،{!! $text($cityText($printCity)) !!}</td>
                            </tr>
                            <tr>
                                <td style="text-align: right;">ه {!! $text($hijriLine) !!}</td>
                                <td class="date-city">&nbsp;</td>
                            </tr>
                        </table>
                    </div>
                @else
                    {{-- Indonesia: kolom kota dan tanggal dipisah tabel agar
                         angka 24 dan 14 otomatis sejajar. --}}
                    <div style="display: inline-block; text-align: left; margin-left: -25px;">
                        <table class="date-lines date-lines-auto" dir="ltr">
                            <tr>
                                <td class="date-city" style="padding-bottom: {{ max(0, (float) ($layout['date_line_gap'] ?? -2)) }}mm;">{!! $text($cityText($printCity)) !!},</td>
                                <td style="padding-bottom: {{ max(0, (float) ($layout['date_line_gap'] ?? -2)) }}mm;"><span style="text-decoration: underline; text-underline-offset: 4px;">{!! $text($masehiDate) !!}</span></td>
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
        @if($isArabic)
        @else
        {{-- Baris 2: judul jabatan ketiga kolom, selalu sejajar. --}}
        <tr class="ttd-head-row">
            <td class="ttd-col"></td>
            <td class="ttd-col"></td>
            <td class="ttd-col ttd-col-head"><div class="ttd-title">Mengetahui,</div></td>
        </tr>
        @endif
        <tr class="ttd-head-row">
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('orang_tua')) !!}</div></td>
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('wali_kelas')) !!}</div></td>
            <td class="ttd-col ttd-col-head"><div class="ttd-title">{!! $text($label('mengetahui_kepala')) !!}</div></td>
        </tr>
        {{-- Baris 3: ruang tanda tangan, garis, dan nama. --}}
        <tr>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;"></div>
                <div class="ttd-name">...........................</div>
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
                <div class="ttd-nip"><span class="ttd-nip-label">{!! $text($label('nip')) !!}</span> {{ $num($waliNupy ?? '...................') }}</div>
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
                <div class="ttd-nip"><span class="ttd-nip-label">{!! $text($label('nip')) !!}</span> {{ $num($principal['nupy'] ?? $studyGroup->school?->principal_nupy_display ?? '...................') }}</div>
            </td>
        </tr>
    </table>

    @if($layout['show_qr'] ?? false)
        @include('documents._qr-footer', ['verification' => $verificationByStudent[$key] ?? null])
    @endif

</div>
@endforeach

{{-- Footer bar (di luar page agar muncul di semua halaman) --}}
@if($layout['show_footer'] ?? true)
<div class="footer-bar">
    <table style="width:100%; border-collapse:collapse;">
    <tr>
        <td class="left">{{ ($layout['footer_left'] ?? null) ?: 'PAH-KSP-FORM-14-02' }}</td>
        <td class="center">{{ ($layout['footer_center'] ?? null) ?: 'REV.01 / 10 September 2025' }}</td>
        <td class="right">Hal. 1 dari 1</td>
    </tr>
    </table>
</div>
@endif

</body>
</html>