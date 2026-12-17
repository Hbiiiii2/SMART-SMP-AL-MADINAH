<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $paperSize = $raporSettings?->ukuran_kertas ?? 'A4';
        $cssPageSize = match($paperSize) {
            'F4' => '215mm 330mm',
            'Letter' => 'letter',
            default => 'A4',
        };
        $uasMinHeight = match($paperSize) {
            'F4' => '306mm',
            'Letter' => '256mm',
            default => '274mm',
        };
        $showRanking = $raporSettings?->show_ranking ?? true;
        $isSts = ($jenisRapor === 'sts');
        $logoSrc = \App\Models\RaporSetting::resolveImageDataUri($schoolSettings?->logo ?? null);
    @endphp
    <title>Cetak Semua Rapor Kelas {{ $kelas }} - {{ strtoupper($jenisRapor) }} ({{ $semester }} {{ $targetYear->nama }})</title>
    <style>
        @page {
            size: {{ $cssPageSize }} portrait;
            margin: {{ $isSts ? '8mm 14mm 8mm 14mm' : '10mm 14mm 10mm 14mm' }};
        }

        body {
            font-family: {{ $isSts ? "'Times New Roman', Times, serif" : "'Calibri', 'Arial', 'Helvetica', sans-serif" }};
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
            font-size: 9.5pt;
            line-height: 1.25;
        }

        .rapor-page {
            width: 100%;
            max-width: 780px;
            margin: 0 auto;
            padding-top: 4px;
            @if($isSts)
                page-break-inside: avoid;
                break-inside: avoid;
            @endif
        }

        .page-break {
            page-break-after: always;
            break-after: page;
        }

        /* Kop Surat (STS) */
        .kop-table { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
        .kop-table td { vertical-align: middle; }
        .kop-logo { width: 68px; text-align: center; }
        .kop-logo img { max-width: 58px; max-height: 58px; object-fit: contain; }
        .kop-logo-badge {
            width: 52px; height: 52px; border: 1.5px solid #000; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-weight: bold; font-size: 14pt; letter-spacing: 0.5px;
        }
        .kop-text { text-align: center; padding-right: 30px; }
        .kop-text h4 { margin: 0; font-size: 9.5pt; font-weight: normal; letter-spacing: 0.5px; }
        .kop-text h2 { margin: 2px 0; font-size: 13.5pt; font-weight: bold; letter-spacing: 0.5px; }
        .kop-text p { margin: 0; font-size: 8.5pt; color: #222; line-height: 1.2; }
        .kop-divider { border-top: 2px solid #000; border-bottom: 0.5px solid #000; height: 1px; margin: 4px 0 9px 0; }

        /* Document Title (STS) */
        .doc-title { text-align: center; margin-bottom: 9px; }
        .doc-title h3 { margin: 0; font-size: 10.5pt; font-weight: bold; text-decoration: underline; text-transform: uppercase; letter-spacing: 0.4px; }
        .doc-title p { margin: 2px 0 0 0; font-size: 9pt; color: #222; font-weight: bold; }

        /* Biodata (STS) */
        .biodata-table { width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 9px; }
        .biodata-table td { padding: 2px 0; vertical-align: top; }
        .biodata-label { width: 17%; }
        .biodata-colon { width: 2%; text-align: center; }
        .biodata-val { width: 35%; font-weight: bold; }
        .biodata-label-right { width: 15%; }
        .biodata-val-right { width: 29%; font-weight: bold; }

        /* Grade Table (STS) */
        .grade-table { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-bottom: 9px; }
        .grade-table th, .grade-table td { border: 1px solid #000; padding: 4px 6px; line-height: 1.2; }
        .grade-table th { background-color: #f2f2f2; text-align: center; font-weight: bold; padding: 5px 6px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }

        .footer-keep-together { page-break-inside: avoid; break-inside: avoid; }
        .sig-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 9pt; line-height: 1.35; page-break-inside: avoid; break-inside: avoid; }
        .sig-table td { vertical-align: top; text-align: center; width: 33.33%; }
        .sig-space { height: 50px; }

        /* UAS 2-Page Kurikulum Merdeka Layout */
        .uas-sheet { width: 100%; }
        .uas-page {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: {{ $uasMinHeight }};
            box-sizing: border-box;
        }
        .uas-page-1 {
            page-break-after: always;
            break-after: page;
        }
        .uas-bold { font-weight: bold; }
        .uas-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

        .uas-biodata { width: 100%; border-collapse: collapse; font-size: 8.8pt; margin-bottom: 10px; line-height: 1.35; }
        .uas-biodata td { padding: 1.5px 2px; vertical-align: top; }
        .uas-bio-l1 { width: 14%; }
        .uas-bio-col { width: 2%; text-align: center; }
        .uas-bio-v1 { width: 47%; padding-right: 12px; }
        .uas-bio-l2 { width: 15%; }
        .uas-bio-v2 { width: 20%; }

        .uas-grade-table { width: 100%; border-collapse: collapse; font-size: 8.3pt; margin-bottom: 10px; }
        .uas-grade-table th, .uas-grade-table td { border: 1px solid #000; padding: 3.5px 6px; line-height: 1.24; }
        .uas-grade-table th { background-color: #f3f4f6; text-align: center; font-weight: bold; padding: 5px 6px; }
        .uas-capaian-cell { font-size: 8pt; line-height: 1.24; text-align: left; }

        .uas-kokurikuler-table { width: 100%; border-collapse: collapse; font-size: 8.3pt; margin-bottom: 10px; page-break-inside: avoid; break-inside: avoid; }
        .uas-kokurikuler-table th, .uas-kokurikuler-table td { border: 1px solid #000; padding: 5px 8px; }
        .uas-kokurikuler-table th { background-color: #f3f4f6; text-align: center; font-weight: bold; }
        .uas-kokurikuler-body { font-size: 8pt; line-height: 1.3; }

        .uas-simple-table { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        .uas-simple-table th, .uas-simple-table td { border: 1px solid #000; padding: 4px 7px; line-height: 1.28; }
        .uas-simple-table th { background-color: #f3f4f6; font-weight: bold; }

        .uas-mid-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .uas-catatan-cell { vertical-align: top; min-height: 54px; height: 58px; font-size: 8.5pt; line-height: 1.35; }

        .uas-sig-table { width: 100%; border-collapse: collapse; font-size: 8.8pt; line-height: 1.35; page-break-inside: avoid; break-inside: avoid; }
        .uas-sig-table td { width: 33.33%; vertical-align: top; text-align: center; }
        .uas-ttd-space { height: 54px; display: flex; align-items: center; justify-content: center; }

        .uas-qr-strip {
            margin-top: 14px;
            border-top: 1px dashed #64748b;
            padding-top: 7px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .uas-qr-meta { font-size: 7.4pt; color: #334155; line-height: 1.35; }
        .uas-qr-box { flex-shrink: 0; border: 1px solid #cbd5e1; padding: 3px; background: #fff; }

        .uas-footer-bar {
            border-top: 1px solid #444;
            padding-top: 4px;
            margin-top: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 8pt;
            color: #111;
            font-style: italic;
        }

        /* Toolbar (screen only) */
        .no-print {
            background: #1e293b; color: #fff; padding: 12px 24px;
            display: flex; align-items: center; justify-content: space-between;
            font-family: sans-serif; font-size: 13px; box-shadow: 0 2px 8px rgba(0,0,0,0.3);
            position: sticky; top: 0; z-index: 100; gap: 10px; flex-wrap: wrap;
        }
        .no-print button {
            background: #10b981; color: #fff; border: none; padding: 8px 16px;
            border-radius: 8px; font-weight: bold; font-size: 12px; cursor: pointer; margin-left: 8px;
        }
        .no-print button:hover { background: #059669; }
        .archive-pill {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: bold; margin-left: 8px;
        }
        .archive-pill.locked { background: #065f46; color: #d1fae5; }
        .archive-pill.draft { background: #92400e; color: #fef3c7; }

        @media print {
            .no-print { display: none !important; }
            body { padding: 0; margin: 0; }
            .rapor-page { padding-top: 0 !important; max-width: 100%; }
            .uas-page-2 { margin-top: 0; }
        }
        @media screen {
            .uas-page { background: #fff; padding: 12px 0; }
            .uas-page-1 { border-bottom: 2px dashed #cbd5e1; margin-bottom: 18px; padding-bottom: 16px; }
        }
    </style>
</head>
<body>

<!-- Action Toolbar (hidden on print) -->
<div class="no-print">
    <div>
        <strong>SMP Al Madinah</strong> — Cetak Masal Rapor {{ strtoupper($jenisRapor) }} Kelas {{ $kelas }} ({{ count($raporData) }} Siswa • Kertas {{ $paperSize }})
        @if(!empty($hasAnyArchived))
            <span class="archive-pill locked">✓ Menggunakan Arsip Resmi</span>
        @else
            <span class="archive-pill draft">Draf Live</span>
        @endif
    </div>
    <div style="display: flex; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('erapor.cetak.kelas', ['kelas' => $kelas, 'semester' => $semester, 'tahun_ajaran_id' => $targetYear->id, 'jenis_rapor' => 'sts']) }}" style="text-decoration: none; color: #fff; background: {{ $jenisRapor === 'sts' ? '#d97706' : 'rgba(255,255,255,0.15)' }}; padding: 8px 14px; border-radius: 8px; font-size: 12px; font-weight: bold; margin-left: 6px;">
            Opsi 1: Rapor STS
        </a>
        <a href="{{ route('erapor.cetak.kelas', ['kelas' => $kelas, 'semester' => $semester, 'tahun_ajaran_id' => $targetYear->id, 'jenis_rapor' => 'uas']) }}" style="text-decoration: none; color: #fff; background: {{ $jenisRapor !== 'sts' ? '#2563eb' : 'rgba(255,255,255,0.15)' }}; padding: 8px 14px; border-radius: 8px; font-size: 12px; font-weight: bold; margin-left: 6px;">
            Opsi 2: Rapor UAS (2 Halaman)
        </a>
        <button onclick="window.print()">🖨️ Cetak Semua ({{ count($raporData) }} Siswa {{ $paperSize }})</button>
        <button onclick="window.close()" style="background: rgba(255,255,255,0.2);">Tutup</button>
    </div>
</div>

@foreach($raporData as $dataIdx => $item)
    @php
        $siswa = $item['siswa'];
        $studentData = $item['studentData'] ?? [];
        $kelasHistoris = $item['kelasHistoris'] ?? $siswa->kelas;
        $resolvedFase = $item['resolvedFase'] ?? 'D';
        $kokurikuler = $item['kokurikuler'] ?? [];
        $ekstrakurikuler = $item['ekstrakurikuler'] ?? [];
        $gradeItems = $item['gradeItems'];
        $totalNilai = $item['totalNilai'];
        $rataRata = $item['rataRata'];
        $rataRataKelasItem = $item['rataRataKelas'] ?? $rataRataKelas ?? null;
        $displayRank = $item['displayRank'] ?? null;
        $stsSummary = $item['stsSummary'];
        $attendance = $item['attendance'];
        $itemHomeroom = $item['homeroom'] ?? $homeroom;
        $itemWali = $item['waliKelas'] ?? $waliKelas;
        $itemKepsek = $item['kepalaSekolah'] ?? $kepalaSekolah;
        $itemRaporSettings = $item['raporSettings'] ?? $raporSettings;
        $itemSchoolSettings = $item['schoolSettings'] ?? $schoolSettings;
        $itemTanggal = $item['tanggalRaporFormatted'] ?? $tanggalRaporFormatted;
        $archive = $item['archive'] ?? null;
        $qrSvg = $item['qrSvg'] ?? null;
        $ttdWaliSrc = \App\Models\RaporSetting::resolveImageDataUri($itemHomeroom?->ttd_wali_kelas ?? null);
        $isLast = $dataIdx === (count($raporData) - 1);
    @endphp

    <div class="rapor-page {{ !$isLast ? 'page-break' : '' }}">
        @if($jenisRapor === 'sts')
            <!-- Kop Surat Resmi -->
            <table class="kop-table">
                <tr>
                    <td class="kop-logo">
                        @if($logoSrc)
                            <img src="{{ $logoSrc }}" alt="Logo">
                        @else
                            <div class="kop-logo-badge">AM</div>
                        @endif
                    </td>
                    <td class="kop-text">
                        <h4>{{ $itemRaporSettings?->header_yayasan ?? 'YAYASAN KELUARGA BESAR MASYARAKAT BANTEN (KKMB)' }}</h4>
                        <h2>{{ $itemRaporSettings?->header_sekolah ?? 'SMP AL - MADINAH ISLAMIC CENTER' }}</h2>
                        <p>{{ $itemSchoolSettings?->alamat_sekolah ?? 'JL. PUSPITA RAYA BLOK L1 No.IA Sektor III.2 BSD City' }}</p>
                        <p>Telp: {{ $itemSchoolSettings?->no_telepon_sekolah ?? '08970555677' }} | Email: {{ $itemSchoolSettings?->email_sekolah ?? 'smpamickkmb@gmail.com' }}</p>
                    </td>
                </tr>
            </table>
            <div class="kop-divider"></div>

            <!-- Judul Dokumen -->
            <div class="doc-title">
                <h3>
                    {{ $itemRaporSettings?->getEffectiveJudulRapor($jenisRapor) ?? 'LAPORAN PENILAIAN SUMATIF TENGAH SEMESTER (STS)' }}
                </h3>
                <p>
                    @if($itemRaporSettings?->show_kurikulum && !empty($itemRaporSettings?->nama_kurikulum))
                        {{ strtoupper($itemRaporSettings->nama_kurikulum) }} —
                    @endif
                    TAHUN AJARAN {{ strtoupper($targetYear->nama) }}
                </p>
            </div>

            <!-- Identitas Peserta Didik -->
            <table class="biodata-table">
                <tr>
                    <td class="biodata-label">Nama Peserta Didik</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val">{{ strtoupper($siswa->nama_lengkap) }}</td>

                    <td class="biodata-label-right">Kelas{{ $itemRaporSettings?->show_fase ? ' / Fase' : '' }}</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val-right">{{ $kelasHistoris }}{{ $itemRaporSettings?->show_fase ? ' / ' . ($itemRaporSettings->fase_text ?: 'Fase D') : '' }}</td>
                </tr>
                <tr>
                    <td class="biodata-label">NISN / NIS</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val">{{ $siswa->nisn }}</td>

                    <td class="biodata-label-right">Semester</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val-right">{{ $semester }} ({{ $semester === 'Ganjil' ? 'Satu' : 'Dua' }})</td>
                </tr>
                <tr>
                    <td class="biodata-label">Nama Sekolah</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val">SMP Al Madinah</td>

                    <td class="biodata-label-right">Tahun Pelajaran</td>
                    <td class="biodata-colon">:</td>
                    <td class="biodata-val-right">{{ $targetYear->nama }}</td>
                </tr>
            </table>

            @php
                $fmtScore = function ($val) {
                    if ($val === null || $val === '') return '-';
                    $num = (float) $val;
                    return floor($num) == $num ? number_format($num, 0) : number_format($num, 1);
                };
            @endphp
            <table class="grade-table" style="font-size: 8.5pt;">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 24px; vertical-align: middle;">No</th>
                        <th rowspan="2" style="text-align: center; vertical-align: middle;">Mata Pelajaran</th>
                        @if(!empty($showKkm))
                            <th rowspan="2" style="width: 36px; text-align: center; vertical-align: middle;">KKM</th>
                        @endif
                        <th colspan="3" style="text-align: center;">Ulangan Harian</th>
                        <th colspan="3" style="text-align: center;">Tugas</th>
                        <th colspan="2" style="text-align: center;">Praktek</th>
                        <th colspan="2" style="text-align: center;">Projek</th>
                        <th colspan="2" style="text-align: center;">Portofolio</th>
                        <th rowspan="2" style="width: 52px; text-align: center; vertical-align: middle;">Nilai PTS</th>
                    </tr>
                    <tr>
                        @for($i = 1; $i <= 3; $i++)
                            <th style="width: 23px; text-align: center; padding: 2px 1px;">{{ $i }}</th>
                        @endfor
                        @for($i = 1; $i <= 3; $i++)
                            <th style="width: 23px; text-align: center; padding: 2px 1px;">{{ $i }}</th>
                        @endfor
                        @for($i = 1; $i <= 2; $i++)
                            <th style="width: 23px; text-align: center; padding: 2px 1px;">{{ $i }}</th>
                        @endfor
                        @for($i = 1; $i <= 2; $i++)
                            <th style="width: 23px; text-align: center; padding: 2px 1px;">{{ $i }}</th>
                        @endfor
                        @for($i = 1; $i <= 2; $i++)
                            <th style="width: 23px; text-align: center; padding: 2px 1px;">{{ $i }}</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach($gradeItems as $idx => $g)
                        @php
                            $skorSts = $g['nilai_sts'] ?? $g['sumatif'] ?? $g['nilai_rapor'];
                        @endphp
                        <tr>
                            <td class="text-center" style="padding: 3px 2px;">{{ $idx + 1 }}</td>
                            <td style="padding: 3px 6px; font-weight: 600;">{{ $g['nama'] }}</td>
                            @if(!empty($showKkm))
                                <td class="text-center font-bold" style="padding: 3px 2px;">
                                    {{ isset($g['kkm']) ? (floor($g['kkm']) == $g['kkm'] ? number_format($g['kkm'], 0) : number_format($g['kkm'], 1)) : '-' }}
                                </td>
                            @endif
                            @for($i = 1; $i <= 3; $i++)
                                <td class="text-center" style="padding: 3px 1px;">{{ $fmtScore($g['uh'][$i] ?? null) }}</td>
                            @endfor
                            @for($i = 1; $i <= 3; $i++)
                                <td class="text-center" style="padding: 3px 1px;">{{ $fmtScore($g['tugas'][$i] ?? null) }}</td>
                            @endfor
                            @for($i = 1; $i <= 2; $i++)
                                <td class="text-center" style="padding: 3px 1px;">{{ $fmtScore($g['praktek'][$i] ?? null) }}</td>
                            @endfor
                            @for($i = 1; $i <= 2; $i++)
                                <td class="text-center" style="padding: 3px 1px;">{{ $fmtScore($g['projek'][$i] ?? null) }}</td>
                            @endfor
                            @for($i = 1; $i <= 2; $i++)
                                <td class="text-center" style="padding: 3px 1px;">{{ $fmtScore($g['portofolio'][$i] ?? null) }}</td>
                            @endfor
                            <td class="text-center font-bold" style="padding: 3px 2px;">
                                {{ $fmtScore($skorSts) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <!-- Tabel Ketidakhadiran & Jumlah + Tanda Tangan (Format STS/PTS) -->
            <div class="footer-keep-together">
                <table class="grade-table" style="margin-top: 10px; font-size: 8.5pt;">
                    <thead>
                        <tr>
                            <th colspan="3" style="text-align: center; width: 48%; padding: 4px;">Ketidakhadiran</th>
                            <th colspan="3" style="text-align: center; width: 52%; padding: 4px;">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-center" style="width: 24px; padding: 3px 2px;">1</td>
                            <td style="padding: 3px 6px;">Sakit</td>
                            <td class="text-center" style="width: 85px; padding: 3px 4px;">{{ $attendance->s ?? 0 }} Hari</td>
                            <td class="text-center" style="width: 24px; padding: 3px 2px;">4</td>
                            <td style="padding: 3px 6px;">Nilai Total PTS</td>
                            <td class="text-center font-bold" style="width: 85px; padding: 3px 4px;">
                                {{ $totalNilai > 0 ? $fmtScore($totalNilai) : '-' }}
                            </td>
                        </tr>
                        <tr>
                            <td class="text-center" style="padding: 3px 2px;">2</td>
                            <td style="padding: 3px 6px;">Izin</td>
                            <td class="text-center" style="padding: 3px 4px;">{{ $attendance->i ?? 0 }} Hari</td>
                            <td class="text-center" style="padding: 3px 2px;">5</td>
                            <td style="padding: 3px 6px;">Nilai Rata-rata Siswa</td>
                            <td class="text-center font-bold" style="padding: 3px 4px;">
                                {{ $rataRata !== null ? number_format($rataRata, 2) : '-' }}
                            </td>
                        </tr>
                        <tr>
                            <td class="text-center" style="padding: 3px 2px;">3</td>
                            <td style="padding: 3px 6px;">Tanpa Keterangan</td>
                            <td class="text-center" style="padding: 3px 4px;">{{ $attendance->a ?? 0 }} Hari</td>
                            <td class="text-center" style="padding: 3px 2px;">6</td>
                            <td style="padding: 3px 6px;">Nilai Rata-rata Kelas</td>
                            <td class="text-center font-bold" style="padding: 3px 4px;">
                                {{ ($rataRataKelasItem ?? null) !== null ? number_format($rataRataKelasItem, 2) : '-' }}
                            </td>
                        </tr>
                        @if($showRanking)
                            <tr>
                                <td colspan="3" style="padding: 3px 6px; font-style: italic; font-size: 8pt; color: #333;">
                                    @if(!empty($stsSummary?->catatan_wali_kelas))
                                        Catatan: "{{ $stsSummary->catatan_wali_kelas }}"
                                    @endif
                                </td>
                                <td class="text-center" style="padding: 3px 2px;">7</td>
                                <td style="padding: 3px 6px; font-weight: bold;">Peringkat Kelas</td>
                                <td class="text-center font-bold" style="padding: 3px 4px;">
                                    @if($displayRank ?? $stsSummary?->rank)
                                        Ke-{{ $displayRank ?? $stsSummary?->rank }} / {{ $totalSiswaKelas }}
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>

                <!-- Tanda Tangan STS/PTS (2 Kolom: Wali Murid & Wali Kelas) -->
                <table class="sig-table" style="margin-top: 20px;">
                    <tr>
                        <td style="width: 50%; text-align: center;">
                            <br>
                            Wali Murid
                            <div class="sig-space"></div>
                            <strong>( ..................................................... )</strong>
                        </td>
                        <td style="width: 50%; text-align: center;">
                            {{ $itemRaporSettings?->kota_pembagian ?? 'Bogor' }}, {{ $itemTanggal }}<br>
                            Wali Kelas
                            <div class="sig-space" style="display: flex; align-items: center; justify-content: center;">
                                @if($ttdWaliSrc)
                                    <img src="{{ $ttdWaliSrc }}" alt="TTD Wali Kelas" style="max-height: 45px; max-width: 125px; object-fit: contain;">
                                @endif
                            </div>
                            <strong>( {{ $itemHomeroom?->effective_nama ?? $itemWali?->nama_lengkap ?? 'Wali Kelas' }} )</strong>
                        </td>
                    </tr>
                </table>

                @if(($showQr ?? true) && !empty($archive) && !empty($qrSvg))
                    <div class="uas-qr-strip" style="margin-top: 14px;">
                        <div class="uas-qr-meta">
                            <strong>ARSIP RAPOR DIGITAL RESMI &mdash; {{ strtoupper($itemRaporSettings?->header_sekolah ?? $itemSchoolSettings?->nama_sekolah ?? 'SMP AL-MADINAH') }}</strong><br>
                            No. Arsip: <span class="uas-mono">{{ $archive->archive_number }}</span> · Versi: v{{ $archive->version }} · Disahkan: {{ $archive->finalized_at?->translatedFormat('d M Y H:i') }} WIB<br>
                            Sidik Jari Digital (SHA-256): <span class="uas-mono">{{ substr($archive->document_hash, 0, 24) }}...</span>
                        </div>
                        <div class="uas-qr-box">
                            {!! $qrSvg !!}
                        </div>
                    </div>
                @endif
            </div>
        @else
            @include('pages.erapor.partials.rapor-uas-pages', [
                'raporSettings' => $itemRaporSettings,
                'schoolSettings' => $itemSchoolSettings,
                'homeroom' => $itemHomeroom,
                'waliKelas' => $itemWali,
                'kepalaSekolah' => $itemKepsek,
                'tanggalRaporFormatted' => $itemTanggal,
                'archive' => $archive,
                'qrSvg' => $qrSvg,
            ])
        @endif
    </div>
@endforeach

</body>
</html>
