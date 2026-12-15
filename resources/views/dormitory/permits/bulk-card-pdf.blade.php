<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Kartu Izin — {{ $dormitory->name ?? 'Asrama Santri' }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        @page { margin: 7mm; }

        body {
            font-family: 'Courier New', Courier, monospace;
            font-size: 6.6pt;
            line-height: 1.15;
            color: #000;
            background: #fff;
        }

        /* 6 kartu per halaman A4 (2 kolom x 3 baris), rapat. */
        table.sheet {
            width: 100%;
            border-collapse: separate;
            border-spacing: 2mm 2mm;
            margin: -2mm;
        }

        table.sheet td {
            width: 50%;
            vertical-align: top;
            padding: 0;
        }

        .card {
            width: 95mm;
            page-break-inside: avoid;
        }

        .card-inner {
            border: 0.8px solid #000;
            padding: 1.5mm 2mm;
        }

        .section-divider {
            border: none;
            border-top: 0.8px dashed #000;
            margin: 0.8mm 0;
        }

        .logo-top { text-align: center; padding: 0 0 0.4mm; }
        .logo-top img { height: 8mm; }

        .student-name {
            text-align: center;
            font-weight: 700;
            line-height: 1.05;
            white-space: nowrap;
            letter-spacing: 0.2px;
            margin: 0.5mm 0 0.9mm;
            padding-bottom: 0.7mm;
            border-bottom: 0.8px dashed #000;
        }

        .header {
            text-align: center;
            padding: 0.6mm 1mm 0.8mm;
            border-bottom: 1px solid #000;
            margin-bottom: 0.9mm;
        }
        .header .school { font-size: 5.6pt; font-weight: 600; color: #444; margin-bottom: 0.3mm; }
        .header .dormitory { font-size: 6.8pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.2px; }
        .header .title { font-size: 7.6pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 0.5mm; }

        .info-table { width: 100%; border-collapse: collapse; font-size: 6.6pt; }
        .info-table td { vertical-align: top; padding: 0.05mm 0; }
        .info-table .label { width: 20mm; white-space: nowrap; padding-right: 1mm; }
        .info-table .sep { width: 2.5mm; text-align: center; white-space: nowrap; }
        .info-table .value { word-break: break-word; }

        .qr-section { text-align: center; padding: 0.8mm 0 0.6mm; }
        .qr-section img { width: 25mm; height: 25mm; }

        .footer { border-top: 0.8px solid #000; padding: 0.8mm 1mm; margin-top: 0.6mm; }
        .footer-row { display: flex; justify-content: space-between; align-items: center; }
        .badge { display: inline-block; padding: 0.3mm 1.5mm; border: 0.8px solid #000; font-size: 5.4pt; font-weight: 700; }
        .footer-tagline { text-align: center; font-size: 5.6pt; font-style: italic; letter-spacing: 0.1px; margin-top: 0.5mm; }
    </style>
</head>
<body>
    @php $chunks = $permits->chunk(2); @endphp
    <table class="sheet">
    @foreach($chunks as $pair)
        <tr>
        @foreach($pair as $permit)
            @php
                $classHistory = $permit->student?->currentClassHistory;
                $kelas = '';
                if ($classHistory && $classHistory->studyGroup) {
                    $sg = $classHistory->studyGroup;
                    $parts = [];
                    if ($sg->gradeLevel?->name) $parts[] = $sg->gradeLevel->name;
                    if ($sg->name) $parts[] = $sg->name;
                    $kelas = implode(' ', $parts) ?: '—';
                } elseif ($classHistory && $classHistory->gradeLevel) {
                    $parts = [];
                    if ($classHistory->gradeLevel?->name) $parts[] = $classHistory->gradeLevel->name;
                    if ($classHistory->name) $parts[] = $classHistory->name;
                    $kelas = implode(' ', $parts) ?: '—';
                }
                $studentName = $permit->student?->name ?? '—';
                $nameLength = mb_strlen($studentName);
                $nameSize = $nameLength <= 18 ? '9.5pt' : ($nameLength <= 24 ? '8.5pt' : ($nameLength <= 30 ? '7.5pt' : '6.6pt'));
            @endphp
            <td>
                <div class="card">
                    <div class="card-inner">
                        @if($logoData)
                            <div class="logo-top"><img src="{{ $logoData }}" alt="ALIM"></div>
                        @endif
                        <div class="header">
                            <div class="school">PONPES ABU HURAIRAH MATARAM</div>
                            <div class="dormitory">{{ $dormitory->name ?? 'Asrama Santri' }}</div>
                            <div class="title">KARTU IZIN PULANG SANTRI</div>
                        </div>

                        <div class="student-name" style="font-size:{{ $nameSize }}">{{ $studentName }}</div>

                        <table class="info-table">
                            <tr>
                                <td class="label">Kamar</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->room?->name ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td class="label">Kls</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $kelas ?: '—' }}</td>
                            </tr>
                            <tr><td colspan="3"><hr class="section-divider"></td></tr>
                            <tr>
                                <td class="label">Pulang</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->departure_datetime ? $permit->departure_datetime->format('d/m/Y H:i') : '—' }}</td>
                            </tr>
                            <tr>
                                <td class="label">Kembali</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->expected_return_datetime ? $permit->expected_return_datetime->format('d/m/Y H:i') : '—' }}</td>
                            </tr>
                            <tr><td colspan="3"><hr class="section-divider"></td></tr>
                            <tr>
                                <td class="label">Penjemput</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->isMassal() && ! $permit->pickup_scanned_at ? 'Diisi saat scan kartu' : ($permit->companion_name ?? '—') }}</td>
                            </tr>
                            @if($permit->companion_relation || $permit->companion_phone)
                            <tr>
                                <td class="label">Hub.</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->companion_relation ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td class="label">Telp</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->companion_phone ?? '—' }}</td>
                            </tr>
                            @endif
                            <tr>
                                <td class="label">Tujuan</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $permit->destination ?? '—' }}</td>
                            </tr>
                            @if($permit->status === 'pending')
                            <tr>
                                <td colspan="3" style="padding-top:1mm;font-size:5.6pt;font-weight:700;border-top:0.8px dashed #000;">
                                    MENUNGGU PERSETUJUAN — DISETUJUI SAAT SCAN KARTU
                                </td>
                            </tr>
                            @elseif($permit->pickup_authorization_status === 'pending')
                            <tr>
                                <td colspan="3" style="padding-top:1mm;font-size:5.6pt;font-weight:700;border-top:0.8px dashed #000;">
                                    PENJEMPUT BELUM DIVERIFIKASI — SCAN KELUAR DIBLOKIR
                                </td>
                            </tr>
                            @elseif($permit->pickup_authorization_status === 'rejected')
                            <tr>
                                <td colspan="3" style="padding-top:1mm;font-size:5.6pt;font-weight:700;border-top:0.8px dashed #000;">
                                    PENJEMPUT DITOLAK — KARTU TIDAK BERLAKU
                                </td>
                            </tr>
                            @endif
                        </table>

                        <div class="qr-section">
                            <img src="{{ $qrs[$permit->id] ?? '' }}" alt="QR">
                        </div>

                        <hr class="section-divider" style="margin:1mm">

                        <table class="info-table">
                            <tr>
                                <td class="label">Dicetak</td>
                                <td class="sep">:</td>
                                <td class="value">{{ $now->format('d/m/Y H:i') }}</td>
                            </tr>
                        </table>

                        <div class="footer">
                            <div class="footer-row">
                                @if($permit->is_emergency)
                                    <span class="badge">DARURAT</span>
                                @endif
                            </div>
                            <div class="footer-tagline">Berkarakter dengan Ilmu, Amal, dan Adab</div>
                        </div>
                    </div>
                </div>
            </td>
        @endforeach
        @if($pair->count() === 1)
            <td></td>
        @endif
        </tr>
    @endforeach
    </table>
</body>
</html>
