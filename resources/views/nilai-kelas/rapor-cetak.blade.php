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
        : $value;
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
    // Lebar penjorok baris Hijriah selebar teks "Kota, ". Untuk Arab, kota
    // ditulis dalam aksara Arab yang lebih ringkas tetapi font lebih besar,
    // jadi lebar diukur dari jumlah huruf visual (bukan karakter Latin).
    $printCityPrefix = (string) ($distributionCity ?: ($studyGroup->school?->city?->display_name ?? 'Mataram'));
    $dateIndentPx = $isArabic
        ? max(1, (int) round(mb_strlen(\App\Support\ArabicText::cityName($printCityPrefix)) * 4.6))
        : max(1, (int) round(mb_strlen($printCityPrefix.', ') * 3.1));
    // Lebar baris tanggal Masehi. Cukup longgar untuk "ماتارام، ١٩ ديسمبر ٢٠٢٦"
    // pada ukuran font footer pengaturan, supaya Dompdf tidak memotong baris.
    $dateMainWidthPx = $isArabic ? 300 : 150;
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
    // Tinggi baris body dikunci agar seragam di semua baris; header dibiarkan
    // menyesuaikan isinya sendiri.
    $tableRowPad = (float) ($layout['table_row_padding'] ?? 0.5);
    $tableLineHeight = (float) ($layout['table_line_height'] ?? 1.05);
    $rowHeight = round((float) $layout['table_font_size'] * 0.3528 * $tableLineHeight + 2 * $tableRowPad, 2);
    // Tinggi baris Arab mengikuti ukuran font tabel dari pengaturan.
    $rowHeightAr = round((float) $layout['table_font_size'] * 0.3528 * $tableLineHeight + 2 * 0.2646, 2);
    // Ruang & ukuran tanda tangan untuk rapor Arab. Dihitung di sini (bukan di
    // dalam loop) karena dipakai aturan CSS body.ar.
    $sigAreaHeightAr = max(
        ! empty($ttdWaliBase64) ? (float) ($layout['ttd_wali_height'] ?? 0) : 0,
        ! empty($ttdKspBase64) ? (float) ($layout['ttd_ksp_height'] ?? 0) : 0,
        ! empty($stampBase64) ? (float) ($layout['stamp_height'] ?? 0) : 0,
    ) ?: 10.0;
    $sigStackWidthAr = max((float) ($layout['ttd_ksp_width'] ?? 30), (float) ($layout['stamp_width'] ?? 30));
    $sigStackHeightAr = max((float) ($layout['ttd_ksp_height'] ?? 15), (float) ($layout['stamp_height'] ?? 15));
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

        /* Nilai margin/font/baris mengikuti pengaturan tata letak per varian
           (modal "Margin, Font & Kertas"). Jangan hardcode di sini, karena
           akan menimpa pilihan pengguna. */
        body.ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            font-size: {{ $layout['font_size'] }}pt;
            line-height: {{ $layout['line_height'] }};
        }

        body.ar .page {
            padding: {{ $layout['margin_top'] }}mm {{ $layout['margin_right'] }}mm {{ $layout['margin_bottom'] }}mm {{ $layout['margin_left'] }}mm;
        }

        body.ar .kop-surat {
            height: 18mm !important;
        }

        body.ar .judul {
            /* Ukuran judul tetap mengikuti pengaturan (title_font_size),
               hanya tinggi baris dan jaraknya yang dirapatkan. */
            line-height: {{ $layout['title_line_height'] ?? 1.2 }};
            margin: {{ $layout['title_margin_top'] ?? 0.8 }}mm 0 {{ $layout['title_margin_bottom'] ?? 1.2 }}mm 0;
        }

        body.ar .info-grid td {
            padding: {{ $layout['ident_row_padding'] ?? 0.15 }}mm 2px;
            font-size: {{ $layout['info_font_size'] }}pt;
            line-height: {{ $layout['ident_line_height'] ?? 1.05 }};
        }

        body.ar table.nilai {
            margin-top: 3px;
        }

        body.ar table.nilai th,
        body.ar table.nilai td {
            padding: {{ $tableRowPad }}mm 3px;
            font-size: {{ $layout['table_font_size'] }}pt;
            line-height: {{ $tableLineHeight }};
        }

        body.ar table.nilai tbody td,
        body.ar table.nilai tbody tr {
            height: {{ $rowHeightAr }}mm;
        }

        body.ar .ringkasan-box {
            margin-top: 3px;
        }

        body.ar .ringkasan-box td {
            padding: 1px 4px;
            font-size: {{ $layout['table_font_size'] }}pt;
            line-height: 1.1;
        }

        body.ar .ringkasan-box td.pred-val {
            font-size: {{ (float) $layout['table_font_size'] + 2 }}pt;
        }

        body.ar .catatan-box {
            margin-top: 3px;
        }

        body.ar .catatan-box td {
            padding: 2px 4px;
            font-size: {{ $layout['table_font_size'] }}pt;
            line-height: 1.1;
        }

        body.ar .ttd-grid {
            margin-top: 4px;
        }

        body.ar .ttd-grid td {
            padding: 1px 3px;
            font-size: {{ (float) $layout['footer_font_size'] + 1 }}pt;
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
            font-size: {{ (float) $layout['footer_font_size'] + 1 }}pt;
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
        .signature-line {
            letter-spacing: 1px;
            white-space: nowrap;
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
        .info-grid td.lbl {
            font-weight: bold;
            width: 13%;
            white-space: nowrap;
        }
        .info-grid td.colon {
            width: 2%;
            font-weight: bold;
            text-align: center;
        }
        .info-grid td.val {
            width: 35%;
            font-weight: bold;
            white-space: nowrap;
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
            background: #f0f0f0;
            font-weight: {{ $boldHeader ? 'bold' : 'normal' }};
            text-align: center;
            vertical-align: middle;
        }
        table.nilai td.mapel {
            text-align: left;
            width: 40%;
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
            /* Label naskah rapor memakai huruf kapital (JUMLAH NILAI,
               RATA-RATA, PREDIKAT); tidak berlaku untuk aksara Arab. */
            text-transform: {{ $isArabic ? 'none' : 'uppercase' }};
        }
        table.nilai tr.summary td.summary-label {
            text-align: left;
            padding-left: 6px;
            white-space: nowrap;
        }
        /* ":" dan angkanya satu sel merge kolom KKTP+BOBOT, rata kiri. */
        table.nilai tr.summary td.summary-colon {
            text-align: left;
            padding-left: 6px;
            white-space: nowrap;
        }
        table.nilai tr.summary td.summary-val {
            text-align: left;
            padding-left: 2px;
            white-space: nowrap;
        }
        /* Blok predikat: di-merge kolom NILAI..KETERANGAN. Teks di kiri
           secara horizontal, dan centre secara vertikal — "PREDIKAT" lebih
           kecil di atas, nilai predikat +2pt dari teks tabel.
           vertical-align: middle plus tinggi baris diatur agar benar-benar
           di tengah dua baris ringkasan (Dompdf menghormati vertical-align). */
        table.nilai tr.summary td.summary-pred {
            text-align: center;
            vertical-align: middle;
            padding-left: 6px;
        }
        table.nilai tr.summary td.summary-pred .pred-line {
            text-align: center;
            line-height: 1.25;
        }
        table.nilai tr.summary td.summary-pred .pred-label {
            text-align: center;
            font-size: {{ (float) $layout['table_font_size'] }}pt;
        }
        /* Aturan font pada elemen anak perlu ditegaskan agar text-transform
           uppercase milik td.summary tidak menyamakan kedua ukuran. */
        table.nilai tr.summary td.summary-pred .pred-value {
            text-align: center;
            /* Predikat +2pt dari ukuran font tabel. */
            font-size: {{ (float) $layout['table_font_size'] + 2 }}pt !important;
            line-height: 1.1;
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
        }
        .catatan-box td.lbl-col {
            width: 40%;
            /* Isi catatan kehadiran rata kiri, tidak ikut rata tengah sel. */
            text-align: left;
            vertical-align: top;
        }
        /* Tabel kehadiran: lebar 0 agar mengikuti isi; kolom ":" dan nilai
           diberi lebar minimum sehingga ":" semua baris sejajar. */
        .kehadiran {
            width: 0;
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
        .kehadiran td.k-colon {
            padding: 0 4px;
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
        .ttd-grid {
            width: 100%;
            table-layout: fixed;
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
        /* Kolom kanan memuat judul Kepala Sekolah dan tanggal di atas nama
           jabatan. Baris kedua tanggal (Hijriah) dijorokkan selebar "Kota, "
           agar awal kedua baris sejajar. Jangan memakai float: Dompdf
           mengabaikan tinggi float di dalam sel sehingga tanggal menimpa
           baris tanda tangan di bawahnya. */
        .ttd-grid td.ttd-date {
            width: 40%;
            text-align: center;
            vertical-align: top;
            padding: 0 8px;
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.25;
            position: relative;
        }
        /* Blok tanggal di atas label jabatan kolom kanan. Baris Hijriah
           dijorokkan selebar "Kota, " agar awal kedua baris sejajar; HANYA
           baris kedua yang menjorok, bukan rata tengah. */
        /* Baris lokasi+tanggal: berdiri sendiri di atas ketiga judul jabatan. */
        .ttd-grid td.ttd-date-cell {
            border: none;
            padding: 0;
            text-align: {{ $isArabic ? 'left' : 'center' }};
            vertical-align: top;
            padding-left: {{ $isArabic ? '2mm' : '0' }};
        }
        /* Lebar tabel mengikuti isi (bukan 100%) agar sel penjorok tetap
           dihormati Dompdf; tabel dikembalikan rata kanan lewat margin. */
        .date-lines {
            width: auto;
            border-collapse: collapse;
            margin: 0 0 0.8mm 0;
            line-height: 1.2;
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
        /* Penjorok baris Hijriah selebar teks "Kota, ". Spasi biasa
           dirapatkan Dompdf, jadi dipakai blok kosong berlebar pasti. */
        /* Sel penjorok: lebar eksplisit (Dompdf menghormati width pada td). */
        .date-lines td.date-indent-cell {
            border: none;
            padding: 0;
            width: {{ $dateIndentPx }}px;
        }
        /* Baris tanggal Masehi harus muat satu baris. Dompdf membatasi lebar
           sel berdasarkan tabel induk, jadi lebarnya dipatok eksplisit. */
        .date-lines td.date-main {
            width: {{ $dateMainWidthPx }}px;
        }

        /* Kolom tanda tangan: kanan (tanggal + Kepala Sekolah) diberi porsi
           lebih lebar agar dua baris tanggal tidak terpecah, dua kolom lain
           dibagi sisa lebar secara merata. */
        .ttd-grid td.ttd-col {
            width: 30%;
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
        }
        .ttd-name {
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.15;
        }
        .ttd-nip {
            font-size: {{ $layout['footer_font_size'] + 1 }}pt;
            line-height: 1.15;
            margin-top: 0;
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
            <tr>
                <td class="val">{!! $text($semesterText($data['Semester'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text($label('semester')) !!}</td>
                <td class="val">{!! $text(($isArabic && ! empty($data['NamaAr'])) ? $data['NamaAr'] : ($data['Nama'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text($label('nama')) !!}</td>
            </tr>
            <tr>
                <td class="val">{{ $num($data['TahunAjaran'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text($label('tahun_ajaran')) !!}</td>
                <td class="val">{!! $text(($isArabic && ! empty($data['KelasAr'])) ? $data['KelasAr'] : ($data['Kelas'] ?? '-')) !!}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text($label('kelas')) !!}</td>
            </tr>
            <tr>
                <td class="val" colspan="4">{{ $num($data['NIS'] ?? '-') }} / {{ $num($data['NISN'] ?? '-') }}</td>
                <td class="colon">:</td>
                <td class="lbl">{!! $text($label('nis_nisn')) !!}</td>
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
                <td class="val" colspan="4">{{ $data['NIS'] ?? '-' }} / {{ $data['NISN'] ?? '-' }}</td>
            </tr>
        @endif
    </table>

    {{-- Tabel Nilai: urutan kolom dibalik eksplisit untuk RTL. --}}
    <table class="nilai {{ $showBobot ? 'with-bobot' : '' }}">
        <thead>
            <tr>
                @if($isArabic)
                    <th class="ket-col">{!! $text($label('keterangan')) !!}</th>
                    @if($showBobot)
                        <th class="jumlah-col">{!! $text($label('jumlah_bobot_nilai')) !!}</th>
                    @endif
                    <th class="nilai-col">{!! $text($label('nilai')) !!}</th>
                    @if($showBobot)
                        <th class="bobot-col">{!! $text($label('bobot')) !!}</th>
                    @endif
                    <th class="kkm">{!! $text($label('kktp')) !!}</th>
                    <th class="mapel">{!! $text($label('mapel')) !!}</th>
                    <th class="no">{!! $text($label('no')) !!}</th>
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
                {{-- Ringkasan SAS seperti naskah. Label memakai kolom NO..MATA
                     PELAJARAN; ":" dan nilainya memakai kolom KKTP+BOBOT yang
                     di-merge, rata kiri. Blok PREDIKAT memakai kolom
                     NILAI..KETERANGAN yang di-merge: "PREDIKAT" di kiri atas,
                     nilai predikat rata kiri-tengah secara vertikal dengan
                     ukuran +2pt dari teks tabel. Urutan sel mengikuti arah
                     kolom (RTL dibalik). --}}
                @if($isArabic)
                    <tr class="summary">
                        <td class="summary-pred" rowspan="2" colspan="3">
                            <div class="pred-line"><span class="pred-label">{!! $text($label('predikat')) !!}</span> <span class="pred-value">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span></div>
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
                    <tr class="summary">
                        <td class="summary-label" colspan="2">{!! $text($label('jumlah_nilai')) !!}</td>
                        <td class="summary-colon">:</td>
                        <td class="summary-val">{{ $num($data['JumlahTertimbang'] ?? '-') }}</td>
                        <td class="summary-pred" rowspan="2" colspan="3">
                            <div class="pred-line"><span class="pred-label">{!! $text($label('predikat')) !!}</span> <span class="pred-value">{!! $text($pred($data['Predikat'] ?? '-')) !!}</span></div>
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
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Sakit'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">{!! $num(2) !!}. {!! $text($label('izin')) !!}</td>
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Izin'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">{!! $num(3) !!}. {!! $text($label('alpa')) !!}</td>
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Alpa'] ?? '-') }} {!! $text($label('hari')) !!}</td>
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
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Sakit'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">2. {!! $text($label('izin')) !!}</td>
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Izin'] ?? '-') }} {!! $text($label('hari')) !!}</td>
                        </tr>
                        <tr>
                            <td class="k-lbl">3. {!! $text($label('alpa')) !!}</td>
                            <td class="k-colon">:</td>
                            <td class="k-val">{{ $num($data['Alpa'] ?? '-') }} {!! $text($label('hari')) !!}</td>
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
        // Spasi tak terlihat (NBSP) untuk menjorokkan baris tanggal Hijriah.
        $NBSP = "\u{00A0}";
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
            // Tanggal: "Kota, <Masehi>" lalu "<Hijriah>" yang dijorokkan
            // selebar "Kota, " agar awal kedua baris sejajar. Tabel dua sel
            // dipakai karena Dompdf mengabaikan padding/spasi pada div.
            //
            // Untuk Arab, tiap potongan dikirim terpisah ke $text(). Bila satu
            // baris campuran ("ماتارام، ٧ ديسمبر ٢٠٢٦ مـ") di-shape sekaligus,
            // toHtml membalik SEMUA segmen dan angka tanggal jadi terpencar.
            $cityPrefix = $cityText($printCity).($isArabic ? '، ' : ', ');
            $cityIndentChars = max(0, mb_strlen($cityPrefix));
            $masehiDate = $printMasehiText.($isArabic ? ' مـ' : ' M');
            $hijriLine = $printHijriText;
            // Tanggal Arab dipecah per potongan: angka (hari/tahun) dirender
            // apa adanya, nama bulan dan kata Arab di-shape sendiri. Bila satu
            // baris campuran di-shape utuh, urutan angka terpencar.
            $datePartsAr = \App\Support\ArabicText::dateParts($printDate);
            $hijriPartsAr = \App\Support\ArabicText::hijriDateParts($printDate);
        @endphp
        {{-- Baris 1: lokasi dan tanggal (Masehi + Hijriah), rata kanan dan
             baris kedua sejajar dengan awal baris pertama. --}}
        <tr class="ttd-date-row">
            <td colspan="3" class="ttd-date-cell">
                {{-- Tanpa dir="rtl": urutan tanggal sudah dibalik manual di PHP
                     ($text / dateParts). dir="rtl" membuat Dompdf menyusun ulang
                     sel sehingga tahun terlempar ke baris baru. --}}
                <table class="date-lines" dir="ltr">
                    <tr>
                        {{-- Tanpa colspan: Dompdf menghitung lebar sel colspan
                             bersama sel penjorok dan memotong baris tanggal. --}}
                        <td class="date-main">
                            @if($isArabic)
                                {{-- Baris Masehi: tanpa "مـ" di ujung. Huruf mim
                                     tunggal terpisah dari angka tahun dan membuat
                                     Dompdf memotong baris; keterangan Masehi
                                     dipindah ke baris Hijriah yang sudah ada. --}}
                                {!! $text($cityText($printCity)) !!}{{ '،' }} {{ $datePartsAr['day'] }} {!! $text($datePartsAr['month']) !!} {{ $datePartsAr['year'] }}
                            @else
                                <span class="date-city">{!! $text($printCity) !!},</span> {!! $text($masehiDate) !!}
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="date-indent-cell">&nbsp;</td>
                        <td class="date-hijri">
                            @if($isArabic && filled($hijriPartsAr['month']))
                                {{ $hijriPartsAr['day'] }} {!! $text($hijriPartsAr['month']) !!} {{ $hijriPartsAr['year'] }} {!! $text('هـ') !!}
                            @else
                                {!! $text($hijriLine) !!}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        {{-- Baris 2: judul jabatan ketiga kolom, selalu sejajar. --}}
        <tr class="ttd-head-row">
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('orang_tua')) !!}</div></td>
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('wali_kelas')) !!}</div></td>
            <td class="ttd-col"><div class="ttd-title">{!! $text($label('mengetahui_kepala')) !!}</div></td>
        </tr>
        {{-- Baris 3: ruang tanda tangan, garis, dan nama. --}}
        <tr>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;"></div>
                <div class="signature-line">____________________</div>
                <div class="ttd-name">&nbsp;</div>
            </td>
            <td class="ttd-col">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;">
                    @if(! ($hideTtdStamp ?? false) && ($layout['show_ttd_wali'] ?? false) && ! empty($ttdWaliBase64))
                        <img src="{{ $ttdWaliBase64 }}" class="signature-image"
                             style="width: {{ $layout['ttd_wali_width'] }}mm; height: {{ $layout['ttd_wali_height'] }}mm;"
                             alt="TTD Wali Kelas">
                    @endif
                </div>
                <div class="signature-line">____________________</div>
                <div class="ttd-name"><strong>{!! $text(($isArabic && ! empty($waliNameAr)) ? $waliNameAr : ($waliName ?? '................................')) !!}</strong></div>
                <div class="ttd-nip">{!! $text($label('nip')) !!} {{ $num($waliNupy ?? '...................') }}</div>
            </td>
            <td class="ttd-date">
                <div class="ttd-sig-area" style="height: {{ $sigAreaHeight }}mm;">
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
                <div class="signature-line">____________________</div>
                <div class="ttd-name"><strong>{!! $text(($isArabic && ! empty($kspNameAr)) ? $kspNameAr : ($principal['display_name'] ?? $studyGroup->school?->principal_full_name ?? '................................')) !!}</strong></div>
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
