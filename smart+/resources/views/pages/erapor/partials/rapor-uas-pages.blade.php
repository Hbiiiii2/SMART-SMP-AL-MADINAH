@php
    $itemSchool = $schoolSettings ?? null;
    $itemRapor = $raporSettings ?? null;
    $itemHomeroom = $homeroom ?? null;
    $itemWali = $waliKelas ?? null;
    $itemKepsek = $kepalaSekolah ?? null;
    $itemTanggal = $tanggalRaporFormatted ?? date('d F Y');
    $itemArchive = $archive ?? null;
    $itemQrSvg = $qrSvg ?? null;
    $showQrFlag = (bool) ($showQr ?? true);

    $displayClass = $kelasHistoris ?? ($studentData['kelas'] ?? $siswa->kelas ?? '-');
    $namaMurid = strtoupper($studentData['nama_lengkap'] ?? $siswa->nama_lengkap ?? '-');
    $nisVal = trim((string) ($studentData['nis'] ?? $siswa->nis ?? ''));
    $nisnVal = trim((string) ($studentData['nisn'] ?? $siswa->nisn ?? ''));
    if ($nisVal !== '' && $nisnVal !== '') {
        $nisNisnDisplay = "{$nisVal} / {$nisnVal}";
    } elseif ($nisVal !== '') {
        $nisNisnDisplay = $nisVal;
    } elseif ($nisnVal !== '') {
        $nisNisnDisplay = $nisnVal;
    } else {
        $nisNisnDisplay = '-';
    }
    $footerId = $nisVal !== '' ? $nisVal : ($nisnVal !== '' ? $nisnVal : '-');

    $sekolahNama = strtoupper($itemRapor?->header_sekolah ?: ($itemSchool?->nama_sekolah ?: 'SMP AL-MADINAH ISLAMIC CENTER KKMB'));
    $sekolahAlamat = $itemSchool?->alamat_sekolah ?: 'JL. PUSPITA RAYA BLOK L1 No.IA Sektor III.2 BSD City';
    $faseDisplay = $resolvedFase ?? ($studentData['fase'] ?? \App\Services\RaporArchiveService::resolveFase($itemRapor?->fase_text ?? 'D'));
    $semesterNum = strtolower(trim((string) $semester)) === 'genap' ? '2' : '1';
    $tahunAjaranNama = $targetYear->nama ?? '-';

    $kokurikulerLines = \App\Services\RaporArchiveService::formatKokurikulerLines(
        $kokurikuler ?? ($stsSummary?->kokurikuler ?? null),
        $itemRapor?->kokurikuler_kegiatan ?? 'Kokurikuler Sekolah'
    );

    $ekskulList = \App\Services\RaporArchiveService::normalizeEkstrakurikuler(
        $ekstrakurikuler ?? ($stsSummary?->ekstrakurikuler ?? [])
    );
    while (count($ekskulList) < 2) {
        $ekskulList[] = ['nama' => '-', 'keterangan' => '-'];
    }

    $waliNama = $itemHomeroom?->effective_nama ?? $itemWali?->nama_lengkap ?? 'Wali Kelas';
    $waliNip = $itemHomeroom?->effective_nip ?? $itemWali?->nip ?? '-';
    $kepsekNama = $itemRapor?->nama_kepala_sekolah ?: ($itemKepsek?->name ?? 'Kepala Sekolah');
    $kepsekNip = $itemRapor?->nip_kepala_sekolah ?: ($itemKepsek?->guru?->nip ?? '-');
    $kotaPembagian = $itemRapor?->kota_pembagian ?: 'Tangerang Selatan';

    $ttdWaliUri = \App\Models\RaporSetting::resolveImageDataUri($itemHomeroom?->ttd_wali_kelas ?? null);
    $ttdKepsekUri = \App\Models\RaporSetting::resolveImageDataUri($itemRapor?->ttd_kepala_sekolah ?? null);
    $stempelUri = \App\Models\RaporSetting::resolveImageDataUri($itemRapor?->stempel_sekolah ?? null);

    $footerLeftText = "{$displayClass}  |  {$namaMurid}  |  {$footerId}";
@endphp

<div class="uas-sheet">
    <!-- ==================== HALAMAN 1: IDENTITAS, NILAI AKADEMIK & KOKURIKULER ==================== -->
    <div class="uas-page uas-page-1">
        <div class="uas-page-body">
            <!-- Header Identitas Halaman 1 -->
            <table class="uas-biodata">
                <tr>
                    <td class="uas-bio-l1">Nama Murid</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1 uas-bold">{{ $namaMurid }}</td>
                    <td class="uas-bio-l2">Kelas</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2 uas-bold">{{ $displayClass }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">NIS/NISN</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $nisNisnDisplay }}</td>
                    <td class="uas-bio-l2">Fase</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $faseDisplay }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">Sekolah</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $sekolahNama }}</td>
                    <td class="uas-bio-l2">Semester</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $semesterNum }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">Alamat</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $sekolahAlamat }}</td>
                    <td class="uas-bio-l2">Tahun Ajaran</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $tahunAjaranNama }}</td>
                </tr>
            </table>

            <!-- Tabel Nilai Akademik (4 Kolom: No | Mata Pelajaran | Nilai Akhir | Capaian Kompetensi) -->
            <table class="uas-grade-table">
                <thead>
                    <tr>
                        <th style="width: 28px;">No</th>
                        <th style="width: 155px;">Mata Pelajaran</th>
                        <th style="width: 58px;">Nilai Akhir</th>
                        <th>Capaian Kompetensi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($gradeItems as $idx => $g)
                        @php
                            $rawScore = $g['nilai_rapor'] ?? null;
                            $roundedScore = ($rawScore !== null && $rawScore !== '' && is_numeric($rawScore))
                                ? (string) round((float) $rawScore)
                                : '-';
                        @endphp
                        <tr>
                            <td class="text-center" style="vertical-align: middle;">{{ $idx + 1 }}</td>
                            <td style="vertical-align: middle;">{{ $g['nama'] }}</td>
                            <td class="text-center uas-bold" style="vertical-align: middle;">{{ $roundedScore }}</td>
                            <td class="uas-capaian-cell">{{ $g['deskripsi'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <!-- Kotak Kokurikuler -->
            <table class="uas-kokurikuler-table">
                <thead>
                    <tr>
                        <th>Kokurikuler</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="uas-kokurikuler-body">
                            @foreach($kokurikulerLines as $line)
                                <div>{{ $line }}</div>
                            @endforeach
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Footer Halaman 1 -->
        <div class="uas-footer-bar">
            <div class="uas-footer-left">{{ $footerLeftText }}</div>
            <div class="uas-footer-right">Halaman : 1</div>
        </div>
    </div>

    <!-- ==================== HALAMAN 2: EKSKUL, KEHADIRAN, CATATAN, TANGGAPAN & PENGESAHAN ==================== -->
    <div class="uas-page uas-page-2">
        <div class="uas-page-body">
            <!-- Header Identitas Halaman 2 -->
            <table class="uas-biodata">
                <tr>
                    <td class="uas-bio-l1">Nama Murid</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1 uas-bold">{{ $namaMurid }}</td>
                    <td class="uas-bio-l2">Kelas</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2 uas-bold">{{ $displayClass }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">NIS/NISN</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $nisNisnDisplay }}</td>
                    <td class="uas-bio-l2">Fase</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $faseDisplay }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">Sekolah</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $sekolahNama }}</td>
                    <td class="uas-bio-l2">Semester</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $semesterNum }}</td>
                </tr>
                <tr>
                    <td class="uas-bio-l1">Alamat</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v1">{{ $sekolahAlamat }}</td>
                    <td class="uas-bio-l2">Tahun Ajaran</td>
                    <td class="uas-bio-col">:</td>
                    <td class="uas-bio-v2">{{ $tahunAjaranNama }}</td>
                </tr>
            </table>

            <!-- Tabel Ekstrakurikuler -->
            <table class="uas-simple-table" style="margin-bottom: 14px;">
                <thead>
                    <tr>
                        <th style="width: 30px; text-align: center;">No</th>
                        <th style="width: 175px; text-align: center;">Ekstrakurikuler</th>
                        <th style="text-align: center;">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ekskulList as $ekIdx => $ek)
                        <tr>
                            <td class="text-center" style="vertical-align: middle;">{{ $ekIdx + 1 }}</td>
                            <td style="vertical-align: middle;">{{ $ek['nama'] }}</td>
                            <td style="vertical-align: middle;">{{ $ek['keterangan'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <!-- Ketidakhadiran & Catatan Wali Kelas (Berdampingan) -->
            <table class="uas-mid-grid">
                <tr>
                    <td style="width: 34%; vertical-align: top; padding: 0;">
                        <table class="uas-simple-table">
                            <thead>
                                <tr>
                                    <th colspan="3" style="text-align: center;">Ketidakhadiran</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td style="width: 58%;">Sakit</td>
                                    <td style="width: 10px; border-right: none; text-align: center;">:</td>
                                    <td style="border-left: none;">{{ (int) ($attendance->s ?? 0) }} hari</td>
                                </tr>
                                <tr>
                                    <td>Izin</td>
                                    <td style="border-right: none; text-align: center;">:</td>
                                    <td style="border-left: none;">{{ (int) ($attendance->i ?? 0) }} hari</td>
                                </tr>
                                <tr>
                                    <td>Tanpa Keterangan</td>
                                    <td style="border-right: none; text-align: center;">:</td>
                                    <td style="border-left: none;">{{ (int) ($attendance->a ?? 0) }} hari</td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                    <td style="width: 4%; border: none;"></td>
                    <td style="width: 62%; vertical-align: top; padding: 0;">
                        <table class="uas-simple-table" style="height: 100%;">
                            <thead>
                                <tr>
                                    <th style="text-align: center;">Catatan Wali Kelas</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="uas-catatan-cell">
                                        @if(!empty($stsSummary?->catatan_wali_kelas))
                                            {{ $stsSummary->catatan_wali_kelas }}
                                        @elseif($rataRata && $rataRata >= 85)
                                            Prestasi belajar sangat memuaskan. Pertahankan semangat belajar, ketekunan, dan akhlak mulia dalam setiap kegiatan di sekolah.
                                        @elseif($rataRata && $rataRata >= 75)
                                            Pencapaian belajar sudah baik. Tingkatkan terus kedisiplinan dan konsistensi dalam menyelesaikan tugas-tugas akademik.
                                        @else
                                            Tingkatkan motivasi dan waktu belajar di rumah. Jangan ragu berdiskusi dengan guru pengampu jika menemui kesulitan materi.
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- Tanggapan Orang Tua/Wali Murid -->
            <table class="uas-simple-table" style="margin-bottom: 22px;">
                <thead>
                    <tr>
                        <th style="text-align: center;">Tanggapan Orang Tua/Wali Murid</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="height: 62px;">&nbsp;</td>
                    </tr>
                </tbody>
            </table>

            <!-- Tanda Tangan Pengesahan (3 Kolom: Ortu — Kepala Sekolah — Tanggal + Wali Kelas) -->
            <table class="uas-sig-table">
                <tr>
                    <td>
                        <div style="height: 15px;"></div>
                        <div>Orang Tua Murid</div>
                        <div class="uas-ttd-space"></div>
                        <div>.................................................</div>
                    </td>
                    <td>
                        <div style="height: 15px;"></div>
                        <div>Kepala Sekolah</div>
                        <div class="uas-ttd-space" style="position: relative;">
                            @if($ttdKepsekUri)
                                <img src="{{ $ttdKepsekUri }}" alt="TTD Kepala Sekolah" style="max-height: 50px; max-width: 130px; object-fit: contain;">
                            @endif
                            @if($stempelUri)
                                <img src="{{ $stempelUri }}" alt="Stempel Sekolah" style="max-height: 58px; position: absolute; left: 50%; transform: translateX(-80%); top: -4px; opacity: 0.85; pointer-events: none;">
                            @endif
                        </div>
                        <div class="uas-bold"><u>{{ $kepsekNama }}</u></div>
                        <div>NIP {{ $kepsekNip }}</div>
                    </td>
                    <td>
                        <div>{{ $kotaPembagian }}, {{ $itemTanggal }}</div>
                        <div>Wali Kelas</div>
                        <div class="uas-ttd-space">
                            @if($ttdWaliUri)
                                <img src="{{ $ttdWaliUri }}" alt="TTD Wali Kelas" style="max-height: 50px; max-width: 130px; object-fit: contain;">
                            @endif
                        </div>
                        <div class="uas-bold"><u>{{ $waliNama }}</u></div>
                        <div>NIP {{ $waliNip }}</div>
                    </td>
                </tr>
            </table>

            @if($showQrFlag && !empty($itemArchive) && !empty($itemQrSvg))
                <div class="uas-qr-strip">
                    <div class="uas-qr-meta">
                        <strong>ARSIP RAPOR DIGITAL RESMI &mdash; {{ $sekolahNama }}</strong><br>
                        No. Arsip: <span class="uas-mono">{{ $itemArchive->archive_number }}</span> · Versi: v{{ $itemArchive->version }} · Disahkan: {{ $itemArchive->finalized_at?->translatedFormat('d M Y H:i') }} WIB<br>
                        Sidik Jari Digital (SHA-256): <span class="uas-mono">{{ substr($itemArchive->document_hash, 0, 24) }}...</span>
                    </div>
                    <div class="uas-qr-box">
                        {!! $itemQrSvg !!}
                    </div>
                </div>
            @endif
        </div>

        <!-- Footer Halaman 2 -->
        <div class="uas-footer-bar">
            <div class="uas-footer-left">{{ $footerLeftText }}</div>
            <div class="uas-footer-right">Halaman : 2</div>
        </div>
    </div>
</div>
