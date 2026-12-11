@php
    /*
     * Rapor bilingual — satu lembar berisi dua bahasa.
     * Kolom kiri: Indonesia (LTR). Kolom kanan: Arab (RTL).
     *
     * Data berasal dari RaporPdfService::buildSantriData(), sehingga angka,
     * nama mapel, dan catatan tetap satu sumber dengan rapor satu bahasa.
     */
    $labelsId = $labelsId ?? [];
    $labelsAr = $labelsAr ?? [];
    $li = fn (string $key) => $labelsId[$key] ?? $key;
    $la = fn (string $key) => $labelsAr[$key] ?? $key;
    // Header Arab versi pendek agar tabel separuh halaman tidak melebar.
    $laShort = [
        'mapel' => 'المادة',
        'kktp' => 'الأدنى',
        'jumlah_bobot_nilai' => 'الجملة',
        'keterangan' => 'الحكم',
    ];

    $ar = fn (?string $value) => new \Illuminate\Support\HtmlString(
        \App\Support\ArabicText::toHtml((string) $value, false)
    );
    $arNum = fn ($value) => \App\Support\ArabicText::digits((string) $value);
    // Nomor induk tetap angka Latin di kedua bahasa (lihat acuan dokumen).
    $num = fn ($value) => (string) ($value ?? '');
    $ketAr = fn (?string $value) => [
        'Terlampaui' => 'متجاوز',
        'Tercapai' => 'محقق',
        'Belum Tuntas' => 'غير مكتمل',
    ][$value] ?? $value;
    $predAr = fn (?string $value) => [
        "Mumtaz Murtafi'" => 'ممتاز مرتفع',
        'Mumtaz' => 'ممتاز',
        'Jayyid Jiddan' => 'جيد جدًا',
        'Jayyid' => 'جيد',
        'Maqbul' => 'مقبول',
        'Roosib' => 'راسب',
    ][$value] ?? $value;
    $semesterAr = fn (?string $value) => strtolower((string) $value) === 'genap'
        ? $la('semester_genap')
        : $la('semester_ganjil');
    // Nama rombel pada rapor Arab: Latin ("10A") atau Arab ("الصف العاشر أ"),
    // mengikuti pengaturan rapor (class_name_arabic).
    $kelasAr = fn (array $data) => ($layout['class_name_arabic'] ?? false)
        ? ($data['KelasAr'] ?? $data['Kelas'] ?? '—')
        : ($data['Kelas'] ?? '—');

    $layout = array_merge(\App\Models\RaporDistributionSetting::defaultLayout(), $layout ?? []);
    $layoutDefaults = \App\Models\RaporDistributionSetting::defaultLayout();
    // Satu jarak untuk semua blok setelah tabel nilai (sama dengan rapor satu
    // bahasa). Rapor yang diatur sebelum pengaturan ini ada hanya punya nilai
    // lama, jadi nilai lama tetap dipakai agar tampilannya tidak berubah.
    $blokGap = (float) ($layout['table_gap'] ?? 0);
    $legacyGap = (float) ($layout['table_to_attendance_gap'] ?? 0);
    if ($blokGap <= 0 || $blokGap === (float) $layoutDefaults['table_gap']) {
        if ($legacyGap > 0 && $legacyGap !== (float) $layoutDefaults['table_to_attendance_gap']) {
            $blokGap = $legacyGap;
        }
    }
    if ($blokGap <= 0) {
        $blokGap = (float) $layoutDefaults['table_gap'];
    }
    // Bilingual memakai format padat dua kolom. Nilai pabriknya berbeda dari
    // rapor satu bahasa, tetapi begitu varian disimpan pengaturan pengguna
    // dipakai apa adanya.
    $layoutBi = [
        'info_font_size' => 6.4,
        'title_font_size' => 11.0,
        'footer_font_size' => 6.0,
    ];
    foreach ($layoutBi as $biKey => $biDefault) {
        $userValue = $layout[$biKey] ?? null;
        if ($userValue === null) {
            continue;
        }
        // Bilingual selalu butuh font lebih kecil karena dua kolom. Nilai
        // pabrik (10/14/8) diabaikan; pengguna cukup mengubah nilainya bila
        // ingin berbeda dari format padat ini.
        if ((float) $userValue !== (float) ($layoutDefaults[$biKey] ?? $biDefault)) {
            $layoutBi[$biKey] = (float) $userValue;
        }
    }
    $paperSize = $layout['paper_size'] ?? 'a4';
    $paperCss = match ($paperSize) {
        'folio' => '215mm 330mm',
        'letter' => 'letter',
        default => 'A4',
    };
    $printDate = $distributionDate ?? now();
    $printCity = $distributionCity ?: ($studyGroup->school?->city?->display_name ?? 'Mataram');
    // Nama kota versi Arab: pakai kamus ArabicText agar "Mataram" menjadi
    // "ماتارام", bukan sekadar transliterasi huruf Latin.
    $printCityAr = \App\Support\ArabicText::cityName($printCity);
    // Hijri::parse() mengubah locale objek tanggal yang dilewatkan, jadi setiap
    // format memakai salinan sendiri agar tanggal Masehi tidak ikut berubah.
    $printDateLatin = \App\Support\ArabicText::formatMasehiDate($printDate);
    $hijriDate = \App\Support\ArabicText::formatHijriDate(\Carbon\Carbon::parse($printDate))
        ?: \App\Support\ArabicText::formatDate(\Carbon\Carbon::parse($printDate));
    $hijriDateLatin = \App\Support\ArabicText::formatHijriDateLatin(\Carbon\Carbon::parse($printDate));
    $printDateAr = \App\Support\ArabicText::formatDate(\Carbon\Carbon::parse($printDate));
    // Penanda tahun dimasukkan ke string SEBELUM shaping: menambahkannya
    // setelah toHtml() menaruh huruf itu di posisi visual yang salah.
    $printDateArMasehi = $printDateAr !== '' ? $printDateAr.' م' : '';
    // toHtml() menyisipkan spasi biasa di antara potongan hasil shaping; pada
    // tanggal, spasi itu membuat Dompdf memecah baris (mis. angka "١٨" jatuh
    // sendirian). Spasi diganti NBSP agar tanggal tetap satu baris.
    $arRapat = static fn (?string $nilai): string => str_replace(' ', '&nbsp;', \App\Support\ArabicText::toHtml((string) $nilai, false));
    $waliNupy = $studyGroup->homeroomTeacher?->employment?->nupy
        ?? $studyGroup->homeroomTeacher?->gtkProfile?->nupy;

    // Tinggi baris tabel nilai: 5.8pt dikonversi ke mm (1pt = 0.3528mm)
    // lalu dikali line-height + padding atas-bawah.
    $tableRowPad = (float) ($layout['table_row_padding'] ?? 0.5);
    $tableLineHeight = (float) ($layout['table_line_height'] ?? 1.05);
    $rowHeight = round((float) $layout['font_size'] * 0.3528 * $tableLineHeight + 2 * $tableRowPad, 2);
    $borderWidth = (float) ($layout['table_border_width'] ?? 0.3);
    $boldHeader = (bool) ($layout['bold_table_header'] ?? true);
    $boldSubject = (bool) ($layout['bold_subject'] ?? true);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rapor Bilingual — {{ $santri[array_key_first($santri)]['Nama'] ?? '' }}</title>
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
            font-size: 8pt;
            line-height: 1.2;
            color: #000;
        }

        .ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            unicode-bidi: embed;
        }

        .page {
            padding: {{ $layout['margin_top'] }}mm {{ $layout['margin_right'] }}mm {{ $layout['margin_bottom'] }}mm {{ $layout['margin_left'] }}mm;
            position: relative;
        }

        /* Hanya antar-santri; halaman terakhir tidak boleh menambah halaman kosong. */
        .page-break {
            page-break-after: always;
        }

        .kop {
            display: block;
            width: 100%;
            object-fit: contain;
            margin-bottom: 1.4mm;
        }

        .kop-fallback {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 1.5mm;
            margin-bottom: 2mm;
        }

        .kop-fallback .school {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        .kop-fallback .unit {
            font-size: 9pt;
            font-weight: bold;
        }

        .title {
            text-align: center;
            margin: {{ $layout['title_margin_top'] ?? 0.8 }}mm 0 {{ $layout['title_margin_bottom'] ?? 1.2 }}mm;
            line-height: {{ $layout['title_line_height'] ?? 1.2 }};
        }

        .title .ar-title {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            font-size: {{ $layoutBi['title_font_size'] }}pt;
            font-weight: bold;
        }

        .title .id-title {
            margin-top: {{ $layout['title_gap'] ?? 0.5 }}mm;
            font-size: {{ max(6, $layoutBi['title_font_size'] - 0.5) }}pt;
            font-weight: bold;
            text-transform: uppercase;
        }

        table.ident {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: {{ $layout['ident_to_table_gap'] ?? 3 }}mm;
            font-size: {{ $layoutBi['info_font_size'] }}pt;
            line-height: {{ $layout['ident_line_height'] ?? 1.05 }};
        }

        table.ident td {
            padding: {{ $layout['ident_row_padding'] ?? 0.15 }}mm 0;
            vertical-align: top;
        }

        table.ident td.lbl { width: 12%; }
        table.ident td.colon { width: 2%; text-align: center; }
        /* Kolom nilai (termasuk nama) dilebarkan agar nama panjang tidak
           cepat turun baris. Sisa lebar diambil dari kolom label. */
        table.ident td.val { width: 35%; font-weight: bold; }

        table.ident td.lbl-ar {
            width: 12%;
            text-align: right;
            direction: rtl;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        table.ident td.val-ar {
            width: 35%;
            text-align: right;
            direction: rtl;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            font-weight: bold;
        }

        /* Satu tabel memuat dua bahasa: kolom kiri Indonesia, kanan Arab.
           Dipisah satu kolom tipis (spacer) agar tidak ada garis ganda. */
        table.dual {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.dual td.spacer,
        table.dual th.spacer {
            border: none;
            padding: 0;
            width: 2%;
        }

        /* Sel angka Arab (٠١٢…) butuh font Arab, bukan Times. */
        table.dual td.num-ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        table.nilai {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ $layout['font_size'] }}pt;
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
        }

        table.nilai th,
        table.nilai td {
            border: {{ $borderWidth }}mm solid #000;
            padding: {{ $layout['table_row_padding'] ?? 0.5 }}mm 0.5mm;
            vertical-align: middle;
        }

        table.nilai th {
            text-align: center;
            font-weight: {{ $boldHeader ? 'bold' : 'normal' }};
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
            padding: {{ ($layout['table_row_padding'] ?? 0.5) + 0.25 }}mm 0.5mm;
            height: 6.5mm;
        }

        /* Tinggi baris dihitung dari line-height & padding agar bisa diatur;
           dikunci eksplisit supaya kiri & kanan tetap sejajar. */
        table.nilai tbody td {
            height: {{ $rowHeight }}mm;
        }

        table.nilai tbody tr {
            height: {{ $rowHeight }}mm;
        }

        table.nilai td.center {
            text-align: center;
        }

        table.nilai td.subject {
            text-align: left;
            font-weight: {{ $boldSubject ? 'bold' : 'normal' }};
            word-wrap: break-word;
        }

        table.nilai td.arabic-cell {
            direction: rtl;
            text-align: right;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            font-weight: {{ $boldSubject ? 'bold' : 'normal' }};
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
        }

        table.nilai th.arabic-cell {
            text-align: center;
        }

        table.nilai tr.summary td {
            font-weight: bold;
            text-align: center;
        }

        table.nilai tr.summary td.summary-label {
            text-align: left;
        }

        table.nilai tr.summary td.summary-label-ar {
            direction: rtl;
            text-align: right;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        table.section {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ (float) $layout['font_size'] + 0.2 }}pt;
            line-height: {{ $layout['table_line_height'] ?? 1.05 }};
            margin-top: {{ $blokGap }}mm;
        }

        table.section th,
        table.section td {
            border: {{ $borderWidth }}mm solid #000;
            padding: 0.45mm 0.8mm;
            vertical-align: middle;
        }

        table.section th {
            text-align: center;
            font-weight: {{ $boldHeader ? 'bold' : 'normal' }};
        }

        table.section tbody td {
            height: 3.2mm;
        }

        /* Kolom nomor kehadiran: 2,5% — sama dengan kolom No tabel nilai. */
        table.section td.att-no {
            width: 2.5%;
            padding-left: 0;
            padding-right: 0;
        }

        table.section td.notes {
            vertical-align: top;
            line-height: 1.2;
            text-align: justify;
        }

        table.section td.catatan-umum-cell {
            font-size: 5.4pt;
            line-height: 1.15;
            padding: 0.5mm 0.8mm;
            text-align: left;
            vertical-align: middle;
        }

        table.section td.catatan-umum-cell .cu-label { font-weight: bold; }

        table.section td.catatan-umum-ar {
            direction: rtl;
            text-align: right;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            font-size: 5.6pt;
        }

        table.section td.catatan-umum-ar .cu-latin {
            font-family: 'Times New Roman', Times, serif;
            font-size: 5.4pt;
        }

        table.section td.notes-ar {
            vertical-align: top;
            line-height: 1.2;
            direction: rtl;
            text-align: right;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        .issued {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 0.4mm;
            font-size: {{ $layoutBi['footer_font_size'] }}pt;
            line-height: 1.1;
        }

        .issued > tbody > tr > td {
            width: 50%;
            vertical-align: top;
            padding: 0;
        }

        .issued td.issued-id { text-align: left; }

        .issued td.issued-ar {
            text-align: right;
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        .issued-inner {
            border-collapse: collapse;
            width: 100%;
        }

        .issued-inner td {
            border: none;
            padding: 0;
            vertical-align: top;
        }

        .issued-inner td.lbl { white-space: nowrap; width: 1%; }
        .issued-inner td.sep { width: 1%; padding: 0 1mm; }

        .issued .issued-sub { padding-right: 12mm; }
        .issued td.issued-ar .issued-sub { display: inline-block; padding-right: 12mm; }

        /* Tanggal Arab: label dan dua baris tanggal rata kanan. */
        .issued-ar-dates {
            border-collapse: collapse;
            float: right;
        }
        .issued-ar-dates td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .issued-ar-dates td.lbl {
            padding-left: 1mm;
            white-space: nowrap;
        }
        .issued-ar-dates td.val {
            text-align: right;
            line-height: 1.25;
        }

        .num-ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }

        .approval {
            width: 100%;
            border-collapse: collapse;
            margin-top: {{ $blokGap }}mm;
            font-size: {{ $layoutBi['footer_font_size'] + 0.2 }}pt;
            line-height: 1.15;
        }
        .approval td {
            vertical-align: top;
            padding: 0.8mm;
        }
        /* Baris 1 (tempat & tanggal) selebar halaman; ketiga kolom jabatan
           di bawahnya dibagi rata. */
        .approval td.approval-meta-row,
        .approval-meta-row > td {
            text-align: left;
            padding-bottom: {{ $layout['date_to_title_gap'] ?? 1 }}mm;
            /* Tanpa padding samping agar blok tanggal rata dengan tepi
               kiri/kanan tabel nilai. */
            padding-left: 0;
            padding-right: 0;
        }
        .approval td.approval-col {
            width: 33.33%;
            text-align: center;
        }

        /* Grid "label : nilai" dua bahasa. Sisi Indonesia dan sisi Arab
           memakai tabel masing-masing, dipisah kolom kosong (place-gap). */
        .place-wrap {
            border-collapse: collapse;
            table-layout: fixed;
            width: 100%;
        }
        .place-wrap > tr > td,
        .place-wrap td {
            vertical-align: top;
            padding: 0;
        }
        .place-id {
            text-align: left;
            width: 46%;
        }
        /* Sisi Arab menempel ke tepi kanan, sejajar dengan tepi kanan
           tabel nilai di atasnya. */
        .place-ar {
            text-align: right;
            width: 46%;
        }
        .place-gap {
            width: 8%;
        }
        .place-grid {
            border-collapse: collapse;
            width: 100%;
        }
        .place-grid td {
            padding: 0 0 {{ max(0, (float) ($layout['date_line_gap'] ?? -2)) }}mm 0;
            vertical-align: top;
            white-space: nowrap;
        }
        .place-label {
            font-weight: bold;
            text-align: left;
            width: 18mm;
        }
        .place-sep {
            width: 3mm;
            text-align: center;
        }
        .place-value {
            text-align: left;
        }
        /* Dompdf menghormati nowrap pada elemen inline-block, bukan pada td. */
        .nowrap {
            display: inline-block;
            white-space: nowrap;
        }
        /* Sisi Arab: arah RTL, label di kanan. Kolom label diberi lebar tetap
           agar kedua baris (tempat & tanggal) rata kanan pada posisi sama. */
        .place-grid-ar {
            direction: rtl;
        }
        .place-grid-ar .place-label-ar {
            width: 18mm;
        }
        .place-label-ar,
        .place-value-ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
        }
        .place-label-ar {
            font-weight: bold;
            text-align: right;
        }
        .place-sep-ar {
            width: 3mm;
            text-align: center;
        }
        .place-value-ar {
            text-align: left;
        }

        /* Judul jabatan: Arab di atas, Indonesia di bawah. Arab ditulis tebal
           agar sepadan dengan versi Indonesianya. */
        .approval .role {
            font-weight: bold;
            line-height: 1.3;
            text-align: center;
        }
        .approval .role-ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            font-weight: bold;
            line-height: 1.4;
            text-align: center;
        }

        .sig-area {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            position: relative;
        }

        /* Nama Latin tebal bergaris bawah. Garis ditempel pada kotak nama
           (bukan text-decoration) agar lebarnya persis selebar nama. */
        .sig-name {
            display: inline-block;
            font-weight: bold;
            border-bottom: 1px solid #000;
            padding: 0 0.8mm 0.3mm 0.8mm;
            line-height: 1.25;
            white-space: nowrap;
        }
        .sig-name.sig-name-kosong {
            width: 40mm;
            height: 1.25em;
            padding: 0;
        }
        /* Nama Arab di atas nama Latin. Garis nama menempel tepat di bawah
           baris Arab, jadi huruf berdescender (ي، ج) diberi ruang agar tidak
           tertimpa garis. */
        .sig-name-ar {
            font-family: {!! \App\Services\Ljk\LjkPdfFonts::arabicStack() !!};
            direction: rtl;
            font-weight: bold;
            line-height: 1.6;
            text-align: center;
            padding-bottom: 0.8mm;
        }

        .sig-detail {
            font-size: {{ $layoutBi['footer_font_size'] }}pt;
            line-height: 1.2;
            margin-top: 0.3mm;
        }

        /* Label "NUPY." dua poin lebih kecil dari angka NUPY-nya. */
        .sig-detail .sig-detail-label {
            font-size: {{ max(4, $layoutBi['footer_font_size'] - 2) }}pt;
        }

        .footer-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            border-top: {{ ($layout['footer_border'] ?? false) ? '1px solid #000' : 'none' }};
            padding: {{ $layout['footer_padding'] ?? 2 }}mm {{ $layout['margin_right'] }}mm {{ $layout['footer_padding'] ?? 2 }}mm {{ $layout['margin_left'] }}mm;
            font-size: {{ max(5.5, $layoutBi['footer_font_size']) }}pt;
        }

        .footer-bar table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-bar td {
            border: none;
        }

        .footer-bar td.center { text-align: center; }
        .footer-bar td.right { text-align: right; }
    </style>
</head>
<body>

@foreach($santri as $key => $data)
    @php
        $isSas = ($data['Jenis'] ?? 'sts') === 'sas';
        $sick = $data['Sakit'] ?? 0;
        $izin = $data['Izin'] ?? 0;
        $alpa = $data['Alpa'] ?? 0;
    @endphp
    <div class="page{{ $loop->last ? '' : ' page-break' }}">

        {{-- Kop surat --}}
        @if(($layout['show_kop'] ?? true) && $kopBase64)
            <img src="{{ $kopBase64 }}" class="kop" style="height: {{ $layout['kop_height'] }}mm;" alt="Kop Surat">
        @else
            <div class="kop-fallback">
                <div class="school">{{ $studyGroup->school?->name ?? 'PONPES ABU HURAIRAH MATARAM' }}</div>
                <div class="unit">{{ $studyGroup->school?->level_text ?? '' }}</div>
            </div>
        @endif

        {{-- Judul dua bahasa (teks dapat diatur per varian). Bilingual selalu
             memakai dua judul: baris Arab dari Judul Arab, baris Latin dari
             Judul Indonesia — tidak pernah tercampur satu bahasa saja. --}}
        <div class="title">
            <div class="ar-title">{!! $ar($layout['title_ar_text'] ?? $la($isSas ? 'title_sas' : 'title_sts')) !!}</div>
            <div class="id-title">{{ $layout['title_id_text'] ?? $li($isSas ? 'title_sas' : 'title_sts') }}</div>
        </div>

        {{-- Identitas: satu tabel, kiri Indonesia, kanan Arab --}}
        <table class="ident dual">
            <tbody>
                <tr>
                    <td class="lbl">{{ $li('nama') }}</td>
                    <td class="colon">:</td>
                    <td class="val">{{ $data['Nama'] ?? '—' }}</td>
                    <td class="spacer"></td>
                    <td class="val-ar">{!! $ar($data['NamaAr'] ?? $data['Nama'] ?? '—') !!}</td>
                    <td class="colon">:</td>
                    <td class="lbl-ar">{!! $ar($la('nama')) !!}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ $li('kelas') }}</td>
                    <td class="colon">:</td>
                    <td class="val">{{ $data['Kelas'] ?? '—' }}</td>
                    <td class="spacer"></td>
                    <td class="val-ar">{!! $ar($kelasAr($data)) !!}</td>
                    <td class="colon">:</td>
                    <td class="lbl-ar">{!! $ar($la('kelas')) !!}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ $li('nis_nisn') }}</td>
                    <td class="colon">:</td>
                    <td class="val">{{ $data['NIS'] ?? '—' }} / {{ $data['NISN'] ?? '—' }}</td>
                    <td class="spacer"></td>
                    <td class="val-ar">{{ $arNum($data['NIS'] ?? '—') }} / {{ $arNum($data['NISN'] ?? '—') }}</td>
                    <td class="colon">:</td>
                    <td class="lbl-ar">{!! $ar($la('nis_nisn')) !!}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ $li('semester') }}</td>
                    <td class="colon">:</td>
                    <td class="val">{{ ucfirst((string) ($data['Semester'] ?? '—')) }}</td>
                    <td class="spacer"></td>
                    <td class="val-ar">{!! $ar($semesterAr($data['Semester'] ?? '')) !!}</td>
                    <td class="colon">:</td>
                    <td class="lbl-ar">{!! $ar($la('semester')) !!}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ $li('tahun_ajaran') }}</td>
                    <td class="colon">:</td>
                    <td class="val">{{ $data['TahunAjaran'] ?? '—' }}</td>
                    <td class="spacer"></td>
                    <td class="val-ar">{{ $arNum($data['TahunAjaran'] ?? '—') }}</td>
                    <td class="colon">:</td>
                    <td class="lbl-ar">{!! $ar($la('tahun_ajaran')) !!}</td>
                </tr>
            </tbody>
        </table>

        {{-- Tabel nilai: satu tabel, separuh kiri Indonesia, separuh kanan Arab.
             Digabung agar baris kedua bahasa pasti sejajar. --}}
        @php
            $wn = $isSas
                ? ['no' => 2.5, 'mapel' => 15.5, 'kktp' => 4, 'bobot' => 4, 'nilai' => 4, 'jumlah' => 6.5, 'ket' => 12.5]
                : ['no' => 2.5, 'mapel' => 20.5, 'kktp' => 4.5, 'nilai' => 5, 'ket' => 16.5];
            $w = fn (string $k) => $wn[$k] . '%';
            $halfSpan = $isSas ? 7 : 5;
        @endphp
        <table class="nilai dual">
            <thead>
                <tr>
                    <th style="width:{{ $w('no') }}">{{ $li('no') }}</th>
                    <th style="width:{{ $w('mapel') }}">{{ $li('mapel') }}</th>
                    <th style="width:{{ $w('kktp') }}">{{ $li('kktp') }}</th>
                    @if($isSas)
                        <th style="width:{{ $w('bobot') }}">{{ $li('bobot') }}</th>
                        <th style="width:{{ $w('nilai') }}">{{ $li('nilai') }}</th>
                        <th style="width:{{ $w('jumlah') }}">{{ $li('jumlah_bobot_nilai') }}</th>
                    @else
                        <th style="width:{{ $w('nilai') }}">{{ $li('nilai') }}</th>
                    @endif
                    <th style="width:{{ $w('ket') }}">{{ $li('keterangan') }}</th>

                    <th class="spacer"></th>

                    <th style="width:{{ $w('ket') }}">{!! $ar($laShort['keterangan']) !!}</th>
                    @if($isSas)
                        <th style="width:{{ $w('jumlah') }}">{!! $ar($laShort['jumlah_bobot_nilai']) !!}</th>
                        <th style="width:{{ $w('nilai') }}">{!! $ar($la('nilai')) !!}</th>
                        <th style="width:{{ $w('bobot') }}">{!! $ar($la('bobot')) !!}</th>
                    @else
                        <th style="width:{{ $w('nilai') }}">{!! $ar($la('nilai')) !!}</th>
                    @endif
                    <th style="width:{{ $w('kktp') }}">{!! $ar($laShort['kktp']) !!}</th>
                    <th style="width:{{ $w('mapel') }}">{!! $ar($laShort['mapel']) !!}</th>
                    <th style="width:{{ $w('no') }}">{!! $ar($la('no')) !!}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['Mapel'] as $row)
                    <tr>
                        <td class="center">{{ $row['no'] }}</td>
                        <td class="subject">{{ $row['mapel'] }}</td>
                        <td class="center">{{ $row['kkm'] }}</td>
                        @if($isSas)
                            <td class="center">{{ $row['bobot'] ?? '' }}</td>
                            <td class="center">{{ $row['nilai'] }}</td>
                            <td class="center">{{ $row['jumlah'] ?? '' }}</td>
                        @else
                            <td class="center">{{ $row['nilai'] }}</td>
                        @endif
                        <td class="center">{{ $row['keterangan'] }}</td>

                        <td class="spacer"></td>

                        <td class="arabic-cell">{!! $ar($ketAr($row['keterangan'])) !!}</td>
                        @if($isSas)
                            <td class="center num-ar">{{ $arNum($row['jumlah'] ?? '') }}</td>
                            <td class="center num-ar">{{ $arNum($row['nilai']) }}</td>
                            <td class="center num-ar">{{ $arNum($row['bobot'] ?? '') }}</td>
                        @else
                            <td class="center num-ar">{{ $arNum($row['nilai']) }}</td>
                        @endif
                        <td class="center num-ar">{{ $arNum($row['kkm']) }}</td>
                        <td class="arabic-cell">{!! $ar($row['mapel_ar'] ?? $row['mapel']) !!}</td>
                        <td class="center num-ar">{{ $arNum($row['no']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $halfSpan }}" class="center">Belum ada data nilai</td>
                        <td class="spacer"></td>
                        <td colspan="{{ $halfSpan }}" class="center">لا توجد بيانات</td>
                    </tr>
                @endforelse

                @if($isSas)
                    <tr class="summary">
                        <td colspan="3" class="summary-label">{{ $li('total_bobot') }}</td>
                        <td>{{ $data['JumlahBobot'] ?? '-' }}</td>
                        <td colspan="2">{{ $data['JumlahTertimbang'] ?? '-' }}</td>
                        <td></td>
                        <td class="spacer"></td>
                        <td></td>
                        <td colspan="2" class="num-ar">{{ $arNum($data['JumlahTertimbang'] ?? '-') }}</td>
                        <td class="num-ar">{{ $arNum($data['JumlahBobot'] ?? '-') }}</td>
                        <td colspan="3" class="summary-label-ar">{!! $ar($la('total_bobot')) !!}</td>
                    </tr>
                @else
                    <tr class="summary">
                        <td colspan="3" class="summary-label">{{ $li('jumlah_nilai') }}</td>
                        <td>{{ $data['Jumlah'] ?? '-' }}</td>
                        <td></td>
                        <td class="spacer"></td>
                        <td></td>
                        <td class="num-ar">{{ $arNum($data['Jumlah'] ?? '-') }}</td>
                        <td colspan="3" class="summary-label-ar">{!! $ar($la('jumlah_nilai')) !!}</td>
                    </tr>
                @endif
                <tr class="summary">
                    <td colspan="3" class="summary-label">{{ $li('rata_rata') }}</td>
                    <td colspan="{{ $isSas ? 4 : 2 }}">{{ $data['Rata'] ?? '-' }}</td>
                    <td class="spacer"></td>
                    <td colspan="{{ $isSas ? 4 : 2 }}" class="num-ar">{{ $arNum($data['Rata'] ?? '-') }}</td>
                    <td colspan="3" class="summary-label-ar">{!! $ar($la('rata_rata')) !!}</td>
                </tr>
                <tr class="summary">
                    <td colspan="3" class="summary-label">{{ $li('predikat') }}</td>
                    <td colspan="{{ $isSas ? 4 : 2 }}">{{ $data['Predikat'] ?? '—' }}</td>
                    <td class="spacer"></td>
                    <td colspan="{{ $isSas ? 4 : 2 }}" class="arabic-cell">{!! $ar($predAr($data['Predikat'] ?? '—')) !!}</td>
                    <td colspan="3" class="summary-label-ar">{!! $ar($la('predikat')) !!}</td>
                </tr>
            </tbody>
        </table>

        {{-- Kehadiran & catatan: satu tabel, kiri Indonesia, kanan Arab --}}
        @php
            // Satu catatan saja: catatan wali/predikat + catatan umum digabung.
            $catatanId = filled($data['CatatanWali'] ?? null)
                ? $data['CatatanWali']
                : ($data['CatatanPredikat'] ?? null);
            $catatanIdSatu = trim(implode("\n", array_filter(
                [$catatanId, $distributionNote ?? null],
                fn ($value) => filled($value)
            )));
            $catatanAr = filled($data['CatatanWaliAr'] ?? null)
                ? $data['CatatanWaliAr']
                : (filled($data['CatatanWali'] ?? null)
                    ? $data['CatatanWali']
                    : (filled($data['CatatanPredikatAr'] ?? null)
                        ? $data['CatatanPredikatAr']
                        : ($data['CatatanPredikat'] ?? null)));
        @endphp
        <table class="section dual">
            {{-- Kolom nomor (1., 2., 3.) dipersempit; label kehadiran mengambil
                 sisa lebar kolom Catatan Kehadiran. --}}
            <colgroup>
                {{-- Nomor kehadiran HARUS sama dengan kolom No tabel nilai
                     (2,5% lebar halaman), bukan sekadar 3%. --}}
                <col style="width:2.5%">
                <col style="width:12.5%">
                <col style="width:10%">
                <col style="width:24%">
                <col style="width:2%">
                <col style="width:24%">
                <col style="width:10%">
                <col style="width:12.5%">
                <col style="width:2.5%">
            </colgroup>
            <thead>
                <tr>
                    {{-- Nomor dipisah dari label agar lebarnya benar-benar
                         2,5% — sama dengan kolom No tabel nilai. --}}
                    <th style="width:2.5%"></th>
                    <th style="width:15.5%">{{ $li('catatan_kehadiran') }}</th>
                    <th style="width:7.5%">{{ $li('hari') }}</th>
                    <th style="width:23.5%">{{ $li('catatan_wali') }}</th>
                    <th class="spacer"></th>
                    <th style="width:23.5%">{!! $ar($la('catatan_wali')) !!}</th>
                    <th style="width:7.5%">{!! $ar($la('hari')) !!}</th>
                    <th style="width:15.5%">{!! $ar($la('catatan_kehadiran')) !!}</th>
                    <th style="width:2.5%"></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="center att-no" style="text-align:center">1.</td>
                    <td class="center">{{ $li('sakit') }}</td>
                    <td class="center" style="text-align:center">{{ $sick }}</td>
                    <td rowspan="3" class="notes">
                        @if(filled($catatanIdSatu))
                            {!! nl2br(e($catatanIdSatu)) !!}
                        @else
                            —
                        @endif
                    </td>
                    <td class="spacer" rowspan="3"></td>
                    <td rowspan="3" class="notes-ar">
                        @if(filled($catatanAr))
                            {!! \App\Support\ArabicText::toHtml($catatanAr) !!}
                        @endif
                        @if(filled($distributionNote ?? null))
                            @if(filled($catatanAr))<br>@endif
                            <span class="cu-latin">{{ $distributionNote }}</span>
                        @endif
                        @if(! filled($catatanAr) && ! filled($distributionNote ?? null))
                            —
                        @endif
                    </td>
                    <td class="center num-ar" style="text-align:center">{{ $arNum($sick) }}</td>
                    <td class="center" style="text-align:right">{!! $ar($la('sakit')) !!}</td>
                    <td class="center att-no" style="text-align:center">1.</td>
                </tr>
                <tr>
                    <td class="center att-no" style="text-align:center">2.</td>
                    <td class="center">{{ $li('izin') }}</td>
                    <td class="center" style="text-align:center">{{ $izin }}</td>
                    <td class="center num-ar" style="text-align:center">{{ $arNum($izin) }}</td>
                    <td class="center" style="text-align:right">{!! $ar($la('izin')) !!}</td>
                    <td class="center att-no" style="text-align:center">2.</td>
                </tr>
                <tr>
                    <td class="center att-no" style="text-align:center">3.</td>
                    <td class="center">{{ $li('alpa') }}</td>
                    <td class="center" style="text-align:center">{{ $alpa }}</td>
                    <td class="center num-ar" style="text-align:center">{{ $arNum($alpa) }}</td>
                    <td class="center" style="text-align:right">{!! $ar($la('alpa')) !!}</td>
                    <td class="center att-no" style="text-align:center">3.</td>
                </tr>
            </tbody>
        </table>

        {{-- Pengesahan: dua bahasa sejajar. Tiap kolom menampilkan judul
             jabatan Arab di atas dan Indonesia di bawah, dengan garis nama
             terpisah di bawah nama (bukan underline teks). --}}
        @php
            // Ruang tanda tangan mengikuti gambar yang benar-benar ada; bila
            // belum ada TTD/stempel, cukup 10mm agar tidak menyisakan ruang kosong.
            $sigAreaHeight = min(16.0, max(
                ! empty($ttdWaliBase64) ? (float) ($layout['ttd_wali_height'] ?? 0) : 0,
                ! empty($ttdKspBase64) ? (float) ($layout['ttd_ksp_height'] ?? 0) : 0,
                ! empty($stampBase64) ? (float) ($layout['stamp_height'] ?? 0) : 0,
            )) ?: 9.0;
            $waliNameFinal = $waliName ?? null;
            $kspNameFinal = $principal['display_name'] ?? $studyGroup->school?->principal_full_name ?? null;
        @endphp
        <table class="approval">
            {{-- Baris 1: keterangan tempat & tanggal, dua bahasa berdampingan.
                 Berdiri sendiri di atas judul jabatan supaya ketiga kolom
                 jabatan di bawahnya bisa sejajar sempurna. --}}
            <tr class="approval-meta-row">
                <td colspan="3">
                    <table class="place-wrap">
                        <tr>
                            <td class="place-id">
                                <table class="place-grid">
                                    <tr>
                                        <td class="place-label">{{ $li('diberikan_di') }}</td>
                                        <td class="place-sep">:</td>
                                        <td class="place-value"><b>{{ $printCity }}</b></td>
                                    </tr>
                                    <tr>
                                        <td class="place-label">{{ $li('tanggal') }}</td>
                                        <td class="place-sep">:</td>
                                        <td class="place-value"><strong>{{ $printDateLatin }} M</strong></td>
                                    </tr>
                                    <tr>
                                        <td class="place-label"></td>
                                        <td class="place-sep"></td>
                                        <td class="place-value"><strong>{{ $hijriDateLatin }}</strong></td>
                                    </tr>
                                </table>
                            </td>
                            <td class="place-gap"></td>
                            <td class="place-ar">
                                <table class="place-grid place-grid-ar" dir="rtl">
                                    <tr>
                                        <td class="place-value-ar" style="text-align:right"><b>{!! $ar($printCityAr) !!}</b></td>
                                        <td class="place-sep-ar" style="text-align:right">:</td>
                                        <td class="place-label-ar" style="text-align:right">{!! $ar($la('diberikan_di')) !!}</td>
                                    </tr>
                                    <tr>
                                        <td class="place-value-ar" style="text-align:right"><strong>{!! $arRapat($printDateArMasehi) !!}</strong></td>
                                        <td class="place-sep-ar" style="text-align:right">:</td>
                                        {{-- Tanggal Arab memuat beberapa potongan hasil
                                             shaping; NBSP menahan agar angka tidak
                                             terlempar ke baris sendiri. --}}
                                        <td class="place-label-ar" style="text-align:right">{!! $ar($la('tanggal')) !!}</td>
                                    </tr>
                                    <tr>
                                        <td class="place-value-ar" style="text-align:right"><strong>{!! $arRapat($hijriDate) !!}</strong></td>
                                        <td class="place-sep-ar" style="text-align:right"></td>
                                        <td class="place-label-ar"></td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- Baris 2: judul jabatan ketiga kolom, selalu sejajar. --}}
            <tr class="approval-head-row">
                <td class="approval-col">
                    <div class="role-ar">{!! $ar($la('orang_tua')) !!}</div>
                    <div class="role">{{ $li('orang_tua') }}</div>
                </td>
                <td class="approval-col">
                    <div class="role-ar">{!! $ar($la('wali_kelas')) !!}</div>
                    <div class="role">{{ $li('wali_kelas') }}</div>
                </td>
                <td class="approval-col">
                    <div class="role-ar">{!! $ar($la('mengetahui_kepala')) !!}</div>
                    <div class="role">{{ $li('mengetahui_kepala') }}</div>
                </td>
            </tr>

            {{-- Baris 3: ruang tanda tangan, garis nama, dan NUPY. --}}
            <tr class="approval-sign-row">
                <td class="approval-col">
                    <div class="sig-area" style="height: {{ $sigAreaHeight }}mm;"></div>
                    {{-- Ruang kosong sepadan dengan tinggi nama Arab + nama
                         Latin + NUPY di kolom sebelah, agar garis ketiga
                         kolom berada di ketinggian yang sama. --}}
                    <div class="sig-name-ar">&nbsp;</div>
                    <div class="sig-name sig-name-kosong">&nbsp;</div>
                    <div class="sig-detail">&nbsp;</div>
                </td>
                <td class="approval-col">
                    <div class="sig-area" style="height: {{ $sigAreaHeight }}mm;">
                        @if(! ($hideTtdStamp ?? false) && ($layout['show_ttd_wali'] ?? false) && ! empty($ttdWaliBase64))
                            <img src="{{ $ttdWaliBase64 }}"
                                 style="width: {{ $layout['ttd_wali_width'] }}mm; height: {{ $layout['ttd_wali_height'] }}mm; object-fit: contain;"
                                 alt="TTD Wali Kelas">
                        @endif
                    </div>
                    @if(filled($waliNameAr ?? null))
                        <div class="sig-name-ar">{!! $ar($waliNameAr) !!}</div>
                    @endif
                    <div class="sig-name {{ filled($waliNameFinal) ? '' : 'sig-name-kosong' }}">{{ $waliNameFinal ?: '' }}</div>
                    <div class="sig-detail"><span class="sig-detail-label">{{ $li('nip') }}</span> {{ $num($waliNupy ?? '...................') }}</div>
                </td>
                <td class="approval-col">
                    <div class="sig-area" style="height: {{ $sigAreaHeight }}mm;">
                        {{-- Wrapper ini sengaja absolute agar tinggi stempel/TTD
                             tidak menambah tinggi baris (sig-area sudah menyediakan ruang). --}}
                        <div style="position: absolute; left: 0; top: 0; width: 100%; height: 100%;">
                            @if(! ($hideTtdStamp ?? false) && ($layout['show_stamp'] ?? false) && ! empty($stampBase64))
                                <img src="{{ $stampBase64 }}"
                                     style="position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:{{ $layout['stamp_width'] }}mm;height:{{ $layout['stamp_height'] }}mm;object-fit:contain;opacity:.9;"
                                     alt="Stempel Sekolah">
                            @endif
                            @if(! ($hideTtdStamp ?? false) && ($layout['show_ttd_ksp'] ?? false) && ! empty($ttdKspBase64))
                                <img src="{{ $ttdKspBase64 }}"
                                     style="position:absolute;left:50%;bottom:0;transform:translateX(-50%);width:{{ $layout['ttd_ksp_width'] }}mm;height:{{ $layout['ttd_ksp_height'] }}mm;object-fit:contain;"
                                     alt="TTD Kepala Sekolah">
                            @endif
                        </div>
                    </div>
                    @if(filled($kspNameAr ?? null))
                        <div class="sig-name-ar">{!! $ar($kspNameAr) !!}</div>
                    @endif
                    <div class="sig-name {{ filled($kspNameFinal) ? '' : 'sig-name-kosong' }}">{{ $kspNameFinal ?: '' }}</div>
                    <div class="sig-detail"><span class="sig-detail-label">{{ $li('nip') }}</span> {{ $num($principal['nupy'] ?? $studyGroup->school?->principal_nupy_display ?? '...................') }}</div>
                </td>
            </tr>
        </table>

        {{-- Pengesahan --}}
        @if($layout['show_qr'] ?? false)
            @include('documents._qr-footer', ['verification' => $verificationByStudent[$key] ?? null])
        @endif
    </div>
@endforeach

@if($layout['show_footer'] ?? true)
<div class="footer-bar">
    <table>
        <tr>
            <td>{{ ($layout['footer_left'] ?? null) ?: 'PAH-KSP-FORM-14-04' }}</td>
            <td class="center">{{ ($layout['footer_center'] ?? null) ?: 'REV.01 / 10 September 2025' }}</td>
            <td class="right">Hal. 1 dari 1</td>
        </tr>
    </table>
</div>
@endif

</body>
</html>
