<?php

namespace App\Services;

use App\Http\Controllers\Erapor\CetakRaporController;
use App\Models\AbsensiSiswa;
use App\Models\AssessmentItem;
use App\Models\CapaianPembelajaran;
use App\Models\ClassHomeroom;
use App\Models\EraporAuditLog;
use App\Models\Jadwal;
use App\Models\MataPelajaran;
use App\Models\PengaturanSekolah;
use App\Models\RaporArchive;
use App\Models\RaporSetting;
use App\Models\ReportFinalization;
use App\Models\RiwayatKelasSiswa;
use App\Models\Siswa;
use App\Models\StudentAssessmentScore;
use App\Models\StudentStsSummary;
use App\Models\SubjectGradeSummary;
use App\Models\TahunAjaran;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RaporArchiveService
{
    public function __construct(
        protected GradingCalculationService $gradingService
    ) {}

    /**
     * Resolve the student's authentic historical class for a given academic year & semester.
     */
    public function resolveHistoricalClass(Siswa $siswa, int $tahunAjaranId, string $semester): ?string
    {
        $isGenericAlumniLabel = static function (?string $kelas): bool {
            $clean = strtolower(trim((string) $kelas));
            return $clean === '' || str_starts_with($clean, 'alumni') || str_starts_with($clean, 'lulus');
        };

        $exact = RiwayatKelasSiswa::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->first();
        if ($exact && !$isGenericAlumniLabel($exact->kelas)) {
            return $exact->kelas;
        }

        $sameYear = RiwayatKelasSiswa::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->get()
            ->first(fn ($rw) => !$isGenericAlumniLabel($rw->kelas));
        if ($sameYear) {
            return $sameYear->kelas;
        }

        $fromGrade = SubjectGradeSummary::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->whereNotNull('kelas')
            ->value('kelas');
        if (!$isGenericAlumniLabel($fromGrade)) {
            return $fromGrade;
        }

        $fromArchive = RaporArchive::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->value('kelas');
        if (!empty($fromArchive)) {
            return $fromArchive;
        }

        return $siswa->kelas;
    }

    /**
     * Resolve all student IDs who belonged to a class during an academic year & semester.
     */
    public function resolveCohortStudentIds(string $kelas, int $tahunAjaranId, string $semester): Collection
    {
        $exactIds = RiwayatKelasSiswa::where('kelas', $kelas)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->pluck('siswa_id');

        if ($exactIds->isNotEmpty()) {
            return $exactIds->unique()->values();
        }

        $yearIds = RiwayatKelasSiswa::where('kelas', $kelas)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->pluck('siswa_id');

        if ($yearIds->isNotEmpty()) {
            return $yearIds->unique()->values();
        }

        return Siswa::where('kelas', $kelas)->pluck('id');
    }

    /**
     * Resolve distinct non-alumni classes for an academic year & semester.
     */
    public function resolveClassesForPeriod(int $tahunAjaranId, string $semester): Collection
    {
        $historical = RiwayatKelasSiswa::where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->distinct()
            ->pluck('kelas');

        $yearFallback = $historical->isEmpty()
            ? RiwayatKelasSiswa::where('tahun_ajaran_id', $tahunAjaranId)->distinct()->pluck('kelas')
            : collect();

        $master = Siswa::select('kelas')
            ->distinct()
            ->whereNotNull('kelas')
            ->pluck('kelas');

        return $historical
            ->merge($yearFallback)
            ->merge($master)
            ->map(fn ($c) => trim((string) $c))
            ->filter(function (string $c) {
                if ($c === '') {
                    return false;
                }
                $lower = strtolower($c);
                return !str_starts_with($lower, 'alumni') && !str_starts_with($lower, 'lulus');
            })
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Resolve semester-specific attendance date range within an academic year.
     */
    public function resolveSemesterDateRange(?TahunAjaran $year, string $semester): ?array
    {
        if (!$year?->tanggal_mulai || !$year?->tanggal_selesai) {
            return null;
        }

        $start = Carbon::parse($year->tanggal_mulai);
        $end = Carbon::parse($year->tanggal_selesai);

        if ($start->year < $end->year) {
            if (strtolower(trim($semester)) === 'ganjil') {
                $semStart = $start->copy();
                $semEnd = Carbon::create($start->year, 12, 31)->min($end);
                return [$semStart->toDateString(), $semEnd->toDateString()];
            }

            $semStart = Carbon::create($end->year, 1, 1)->max($start);
            $semEnd = $end->copy();
            return [$semStart->toDateString(), $semEnd->toDateString()];
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * Resolve effective attendance (Sakit, Izin, Alfa) for a list of students in a period.
     * Supports per-student/class override ('manual' vs 'smart') falling back to global RaporSetting::sumber_absensi.
     */
    public function resolveAttendanceMapForStudents(
        $studentIds,
        ?TahunAjaran $year,
        string $semester,
        ?Collection $stsSummaries = null,
        ?RaporSetting $raporSettings = null
    ): array {
        $ids = collect($studentIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $attQuery = AbsensiSiswa::whereIn('siswa_id', $ids);
        $dateRange = $this->resolveSemesterDateRange($year, $semester);
        if ($dateRange !== null) {
            $attQuery->whereBetween('tanggal', $dateRange);
        }

        $smartMap = $attQuery->selectRaw("
                siswa_id,
                COUNT(DISTINCT CASE WHEN LOWER(status) = 'sakit' THEN tanggal END) as s,
                COUNT(DISTINCT CASE WHEN LOWER(status) = 'izin' THEN tanggal END) as i,
                COUNT(DISTINCT CASE WHEN LOWER(status) IN ('alfa', 'alpha') THEN tanggal END) as a
            ")
            ->groupBy('siswa_id')
            ->get()
            ->keyBy('siswa_id');

        if ($stsSummaries === null && $year?->id) {
            $stsSummaries = StudentStsSummary::whereIn('siswa_id', $ids)
                ->where('tahun_ajaran_id', $year->id)
                ->where('semester', $semester)
                ->get()
                ->keyBy('siswa_id');
        }

        $settings = $raporSettings ?? RaporSetting::instance();
        $globalMode = ($settings->sumber_absensi === 'manual') ? 'manual' : 'smart';

        $result = [];
        foreach ($ids as $sid) {
            $smartRow = $smartMap->get($sid);
            $smart = [
                's' => (int) ($smartRow->s ?? 0),
                'i' => (int) ($smartRow->i ?? 0),
                'a' => (int) ($smartRow->a ?? 0),
            ];

            $sum = $stsSummaries?->get($sid);
            $source = in_array($sum?->absensi_sumber, ['manual', 'smart'], true)
                ? $sum->absensi_sumber
                : $globalMode;

            if ($source === 'manual') {
                $s = (int) ($sum?->absensi_sakit ?? 0);
                $i = (int) ($sum?->absensi_izin ?? 0);
                $a = (int) ($sum?->absensi_alfa ?? 0);
            } else {
                $s = $smart['s'];
                $i = $smart['i'];
                $a = $smart['a'];
            }

            $result[$sid] = [
                's' => $s,
                'i' => $i,
                'a' => $a,
                'sakit' => $s,
                'izin' => $i,
                'alfa' => $a,
                'source' => $source,
                'smart' => $smart,
            ];
        }

        return $result;
    }

    /**
     * Resolve effective attendance (Sakit, Izin, Alfa) for a single student in a period.
     */
    public function resolveAttendanceForStudent(
        int $siswaId,
        ?TahunAjaran $year,
        string $semester,
        ?StudentStsSummary $stsSummary = null,
        ?RaporSetting $raporSettings = null
    ): array {
        $settings = $raporSettings ?? RaporSetting::instance();
        $globalMode = ($settings->sumber_absensi === 'manual') ? 'manual' : 'smart';
        $summaries = $stsSummary !== null ? collect([$siswaId => $stsSummary]) : null;
        $map = $this->resolveAttendanceMapForStudents([$siswaId], $year, $semester, $summaries, $settings);

        return $map[$siswaId] ?? [
            's' => 0,
            'i' => 0,
            'a' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alfa' => 0,
            'source' => $globalMode,
            'smart' => ['s' => 0, 'i' => 0, 'a' => 0],
        ];
    }

    /**
     * Resolve cumulative attendance (Sakit, Izin, Alfa) across multiple periods for Buku Induk.
     */
    public function resolveCumulativeAttendanceForStudent(
        int $siswaId,
        Collection $periods,
        ?Collection $stsSummariesByKey = null,
        ?RaporSetting $raporSettings = null
    ): object {
        $settings = $raporSettings ?? RaporSetting::instance();
        $totalS = 0;
        $totalI = 0;
        $totalA = 0;

        foreach ($periods as $p) {
            $year = $p->tahunAjaran ?? TahunAjaran::find($p->tahun_ajaran_id);
            $sem = (string) $p->semester;
            $sum = $stsSummariesByKey?->get("{$p->tahun_ajaran_id}_{$sem}");
            $att = $this->resolveAttendanceForStudent($siswaId, $year, $sem, $sum, $settings);
            $totalS += (int) ($att['s'] ?? 0);
            $totalI += (int) ($att['i'] ?? 0);
            $totalA += (int) ($att['a'] ?? 0);
        }

        return (object) [
            's' => $totalS,
            'i' => $totalI,
            'a' => $totalA,
        ];
    }

    /**
     * Normalize Ekstrakurikuler entries (up to 8 rows).
     */
    public static function normalizeEkstrakurikuler($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nama = trim((string) ($row['nama'] ?? ''));
            $ket = trim((string) ($row['keterangan'] ?? ''));
            if (($nama === '' && $ket === '') || ($nama === '-' && $ket === '-')) {
                continue;
            }
            $items[] = [
                'nama' => $nama !== '' ? $nama : '-',
                'keterangan' => $ket !== '' ? $ket : '-',
            ];
        }

        return array_slice($items, 0, 8);
    }

    /**
     * Default 6 dimensions of Profil Lulusan for Kurikulum Merdeka Kokurikuler section.
     */
    public static function defaultKokurikulerDimensi(): array
    {
        return [
            [
                'nama' => 'keimanan dan ketakwaan terhadap Tuhan Yang Maha Esa',
                'predikat' => 'mahir',
                'subdimensi' => 'hubungan dengan lingkungan alam, hubungan dengan tuhan yang maha esa',
            ],
            [
                'nama' => 'penalaran kritis',
                'predikat' => 'berkembang',
                'subdimensi' => 'penyampaian argumentasi',
            ],
            [
                'nama' => 'kemandirian',
                'predikat' => 'mahir',
                'subdimensi' => 'bertanggung jawab',
            ],
            [
                'nama' => 'kolaborasi',
                'predikat' => 'mahir',
                'subdimensi' => 'kerja sama, berbagi',
            ],
            [
                'nama' => 'komunikasi',
                'predikat' => 'mahir',
                'subdimensi' => 'membaca, menyimak',
            ],
            [
                'nama' => 'kesehatan',
                'predikat' => 'mahir',
                'subdimensi' => 'kesehatan lingkungan, hidup bersih dan sehat',
            ],
        ];
    }

    /**
     * Normalize Kokurikuler structure (kegiatan, ringkasan, dimensi, catatan).
     */
    public static function normalizeKokurikuler($raw, ?string $defaultKegiatan = null): array
    {
        $kegiatanFallback = trim((string) ($defaultKegiatan ?: 'Kokurikuler Sekolah'));
        if (!is_array($raw)) {
            $rawText = is_string($raw) ? trim($raw) : '';
            return [
                'kegiatan' => $kegiatanFallback,
                'ringkasan' => '',
                'dimensi' => [],
                'catatan' => $rawText,
            ];
        }

        $kegiatan = trim((string) ($raw['kegiatan'] ?? ''));
        $ringkasan = trim((string) ($raw['ringkasan'] ?? ''));
        $catatan = trim((string) ($raw['catatan'] ?? ''));

        $dimensi = [];
        if (isset($raw['dimensi']) && is_array($raw['dimensi'])) {
            foreach ($raw['dimensi'] as $d) {
                if (!is_array($d)) {
                    continue;
                }
                $nama = trim((string) ($d['nama'] ?? ''));
                $predikat = trim((string) ($d['predikat'] ?? ''));
                $sub = trim((string) ($d['subdimensi'] ?? ''));
                if ($nama === '' && $sub === '') {
                    continue;
                }
                $dimensi[] = [
                    'nama' => $nama,
                    'predikat' => $predikat !== '' ? $predikat : 'berkembang',
                    'subdimensi' => $sub,
                ];
            }
        }

        return [
            'kegiatan' => $kegiatan !== '' ? $kegiatan : $kegiatanFallback,
            'ringkasan' => $ringkasan,
            'dimensi' => $dimensi,
            'catatan' => $catatan,
        ];
    }

    /**
     * Format Kokurikuler data into printable lines for the UAS report card box.
     */
    public static function formatKokurikulerLines(?array $data, ?string $defaultKegiatan = null): array
    {
        $norm = self::normalizeKokurikuler($data, $defaultKegiatan);
        if ($norm['catatan'] !== '' && empty($norm['dimensi']) && $norm['ringkasan'] === '') {
            return preg_split("/\r\n|\r|\n/", $norm['catatan']) ?: [$norm['catatan']];
        }

        $lines = [];
        if ($norm['ringkasan'] !== '') {
            $lines[] = $norm['ringkasan'];
        } elseif (!empty($norm['dimensi'])) {
            $lines[] = "Pada semester ini, ananda menunjukkan capaian yang baik dalam penguatan profil lulusan, yang ditunjukkan melalui kegiatan kokurikuler {$norm['kegiatan']}.";
        }

        foreach ($norm['dimensi'] as $d) {
            $nama = $d['nama'];
            $pred = $d['predikat'];
            $sub = $d['subdimensi'];
            if ($sub !== '') {
                $lines[] = "Pada dimensi {$nama}, ananda {$pred} dalam subdimensi {$sub}.";
            } elseif ($nama !== '') {
                $lines[] = "Pada dimensi {$nama}, ananda menunjukkan capaian {$pred}.";
            }
        }

        if ($norm['catatan'] !== '') {
            $lines[] = $norm['catatan'];
        }

        if (empty($lines)) {
            $lines[] = "Pada semester ini, ananda aktif mengikuti kegiatan kokurikuler {$norm['kegiatan']} dan menunjukkan perkembangan karakter profil lulusan yang baik.";
        }

        return $lines;
    }

    /**
     * Resolve Fase text cleanly (defaults to 'D' for SMP).
     */
    public static function resolveFase(?string $faseText): string
    {
        $clean = trim((string) $faseText);
        if ($clean === '') {
            return 'D';
        }
        return trim((string) preg_replace('/^fase\s+/i', '', $clean)) ?: 'D';
    }

    /**
     * Build the full canonical report card payload from live tables (using historical class).
     */
    public function buildLiveReportData(
        Siswa $siswa,
        int $tahunAjaranId,
        string $semester,
        string $jenisRapor,
        bool $recalculate = true
    ): array {
        $jenisRapor = ($jenisRapor === 'akhir') ? 'uas' : $jenisRapor;
        $targetYear = TahunAjaran::find($tahunAjaranId)
            ?? TahunAjaran::where('is_aktif', true)->first()
            ?? TahunAjaran::first();

        $kelasHistoris = $this->resolveHistoricalClass($siswa, $tahunAjaranId, $semester) ?? ($siswa->kelas ?? '-');
        $cohortIds = $this->resolveCohortStudentIds($kelasHistoris, $tahunAjaranId, $semester);
        if (!$cohortIds->contains($siswa->id)) {
            $cohortIds = $cohortIds->push($siswa->id)->unique()->values();
        }

        $authUser = auth()->user();
        $isDemoUser = $authUser !== null && method_exists($authUser, 'isAkunDemo') && $authUser->isAkunDemo();

        if ($recalculate && $kelasHistoris !== '' && !$isDemoUser) {
            $this->gradingService->recalculateClassSTS($kelasHistoris, $tahunAjaranId, $semester);
        }

        $schoolSettings = PengaturanSekolah::first();
        $raporSettings = RaporSetting::instance();
        $subjects = MataPelajaran::orderBy('nama', 'asc')->get();

        $summaries = SubjectGradeSummary::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('mata_pelajaran_id');

        $stsSummary = StudentStsSummary::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->first();

        $resolvedAttendance = $this->resolveAttendanceForStudent(
            $siswa->id,
            $targetYear,
            $semester,
            $stsSummary,
            $raporSettings
        );
        $attendance = (object) [
            's' => (int) ($resolvedAttendance['s'] ?? 0),
            'i' => (int) ($resolvedAttendance['i'] ?? 0),
            'a' => (int) ($resolvedAttendance['a'] ?? 0),
            'source' => $resolvedAttendance['source'] ?? 'smart',
        ];

        $homeroom = ClassHomeroom::where('kelas', $kelasHistoris)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->with('guru')
            ->first();

        $waliKelas = $homeroom?->guru ?? Jadwal::where('kelas', $kelasHistoris)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->with('guru')
            ->first()?->guru;

        $kepalaSekolah = User::where('role', 'kepala_sekolah')->with('guru')->first();
        $tanggalRaporFormatted = $raporSettings->tanggal_rapor
            ? $raporSettings->tanggal_rapor->translatedFormat('d F Y')
            : date('d F Y');

        $jadwalGuruMap = [];
        $classJadwals = Jadwal::where('kelas', $kelasHistoris)
            ->with('guru')
            ->orderByRaw('tahun_ajaran_id = ? DESC', [$tahunAjaranId])
            ->get();
        foreach ($classJadwals as $j) {
            if ($j->mata_pelajaran_id && $j->guru && !isset($jadwalGuruMap[$j->mata_pelajaran_id])) {
                $jadwalGuruMap[$j->mata_pelajaran_id] = $j->guru->nama_lengkap;
            }
        }
        $fallbackJadwals = Jadwal::with('guru')->orderBy('id', 'desc')->get();
        foreach ($fallbackJadwals as $j) {
            if ($j->mata_pelajaran_id && $j->guru && !isset($jadwalGuruMap[$j->mata_pelajaran_id])) {
                $jadwalGuruMap[$j->mata_pelajaran_id] = $j->guru->nama_lengkap;
            }
        }

        $assessmentItems = AssessmentItem::with('component')
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->get();
        $studentScoresByItem = StudentAssessmentScore::where('siswa_id', $siswa->id)
            ->whereIn('assessment_item_id', $assessmentItems->pluck('id'))
            ->get()
            ->keyBy('assessment_item_id');
        $itemsBySubject = $assessmentItems->groupBy('mata_pelajaran_id');

        $masterCpsBySubject = CapaianPembelajaran::where('tahun_ajaran_id', $tahunAjaranId)
            ->where('kelas', $kelasHistoris)
            ->where(function ($q) use ($semester) {
                $q->where('semester', $semester)->orWhereNull('semester');
            })
            ->orderBy('no_cp')
            ->get()
            ->groupBy('mata_pelajaran_id');

        $gradeItems = [];
        $totalNilai = 0.0;
        $filledCount = 0;

        $slotTemplates = [
            'uh' => [1 => null, 2 => null, 3 => null],
            'tugas' => [1 => null, 2 => null, 3 => null],
            'praktek' => [1 => null, 2 => null],
            'projek' => [1 => null, 2 => null],
            'portofolio' => [1 => null, 2 => null],
        ];

        foreach ($subjects as $mapel) {
            $sum = $summaries->get($mapel->id);
            $subjectItems = $itemsBySubject->get($mapel->id, collect());

            $slots = $slotTemplates;
            $stsItemScores = [];
            $uasItemScores = [];

            foreach ($subjectItems as $item) {
                $code = strtolower($item->component?->code ?? '');
                if ($code === '' && !empty($item->title)) {
                    $tLower = strtolower($item->title);
                    if (str_starts_with($tLower, 'tugas')) {
                        $code = 'tugas';
                    } elseif (str_starts_with($tLower, 'uh') || str_contains($tLower, 'ulangan')) {
                        $code = 'uh';
                    } elseif (str_starts_with($tLower, 'praktek') || str_starts_with($tLower, 'praktik')) {
                        $code = 'praktek';
                    } elseif (str_starts_with($tLower, 'projek') || str_starts_with($tLower, 'proyek')) {
                        $code = 'projek';
                    } elseif (str_starts_with($tLower, 'portofolio')) {
                        $code = 'portofolio';
                    } elseif (str_starts_with($tLower, 'sts') || str_starts_with($tLower, 'pts')) {
                        $code = 'sts';
                    } elseif (str_starts_with($tLower, 'uas') || str_starts_with($tLower, 'sas') || str_starts_with($tLower, 'pas')) {
                        $code = 'uas';
                    }
                }

                $val = $studentScoresByItem->get($item->id)?->score;
                if ($val === null) {
                    continue;
                }

                if (isset($slots[$code])) {
                    $seq = (int) $item->sequence;
                    if ($seq <= 0 && preg_match('/\d+/', $item->title, $m)) {
                        $seq = (int) $m[0];
                    }
                    $targetSeq = array_key_exists($seq, $slots[$code]) ? $seq : null;
                    if ($targetSeq === null || $slots[$code][$targetSeq] !== null) {
                        foreach ($slots[$code] as $k => $existing) {
                            if ($existing === null) {
                                $targetSeq = $k;
                                break;
                            }
                        }
                    }
                    if ($targetSeq !== null && array_key_exists($targetSeq, $slots[$code])) {
                        $slots[$code][$targetSeq] = (float) $val;
                    }
                } elseif ($code === 'sts') {
                    $stsItemScores[] = (float) $val;
                } elseif ($code === 'uas') {
                    $uasItemScores[] = (float) $val;
                }
            }

            $summaryAvgMap = [
                'uh' => $sum?->uh_avg,
                'tugas' => $sum?->tugas_avg,
                'praktek' => $sum?->praktek_avg,
                'projek' => $sum?->projek_avg,
                'portofolio' => $sum?->portofolio_avg,
            ];
            foreach ($summaryAvgMap as $code => $avgVal) {
                if (empty(array_filter($slots[$code], fn ($v) => $v !== null)) && $avgVal !== null) {
                    $slots[$code][1] = (float) $avgVal;
                }
            }

            $formatifRaw = $sum
                ? $this->gradingService->calculateFormatifAverage([
                    $sum->uh_avg,
                    $sum->tugas_avg,
                    $sum->praktek_avg,
                    $sum->projek_avg,
                    $sum->portofolio_avg,
                ])
                : $this->gradingService->calculateFormatifAverage(array_map(
                    fn ($vals) => $this->gradingService->calculateComponentAverage($vals),
                    $slots
                ));
            $formatif = $formatifRaw !== null ? round($formatifRaw, 1) : null;

            $utsScore = $this->gradingService->calculateComponentAverage($stsItemScores) ?? $sum?->sts_score;
            $uasScore = $this->gradingService->calculateComponentAverage($uasItemScores) ?? $sum?->uas_score;

            $nilaiSts = $utsScore ?? $sum?->final_score ?? $formatif;
            $nilaiRapor = $sum?->final_score
                ?? $this->gradingService->calculateWeightedUasFinalScore($formatifRaw, $utsScore, $uasScore);

            $sumatif = ($jenisRapor === 'sts') ? $utsScore : $uasScore;
            $acuanSkor = ($jenisRapor === 'sts') ? $nilaiSts : $nilaiRapor;

            if ($acuanSkor !== null) {
                $totalNilai += $acuanSkor;
                $filledCount++;
            }

            $subjectKkm = $homeroom
                ? $homeroom->getKkmForSubject($mapel->id, $mapel->kkm ?? $raporSettings->default_kkm ?? 75)
                : ($mapel->kkm !== null ? (float) $mapel->kkm : (float) ($raporSettings->default_kkm ?? 75));

            $subjectCpRows = $masterCpsBySubject->get($mapel->id, collect());
            $semSpecific = $subjectCpRows->where('semester', $semester);
            $effectiveCpList = ($semSpecific->isNotEmpty() ? $semSpecific : $subjectCpRows->whereNull('semester'))
                ->pluck('deskripsi')
                ->map(fn ($d) => trim((string) $d))
                ->filter(fn ($d) => $d !== '')
                ->values()
                ->all();

            $predikat = CetakRaporController::calculatePredikat($acuanSkor);
            $deskripsi = !empty($sum?->capaian_kompetensi)
                ? $sum->capaian_kompetensi
                : CetakRaporController::generateDeskripsi($mapel->nama, $acuanSkor, $predikat, $effectiveCpList, $subjectKkm);

            $gradeItems[] = [
                'mata_pelajaran_id' => $mapel->id,
                'nama' => $mapel->nama,
                'guru_nama' => $jadwalGuruMap[$mapel->id] ?? null,
                'kode' => $mapel->kode ?? '-',
                'kkm' => $subjectKkm,
                'uh' => $slots['uh'],
                'tugas' => $slots['tugas'],
                'praktek' => $slots['praktek'],
                'projek' => $slots['projek'],
                'portofolio' => $slots['portofolio'],
                'formatif' => $formatif,
                'sumatif' => $sumatif,
                'uts' => $utsScore,
                'uas' => $uasScore,
                'nilai_sts' => $nilaiSts,
                'nilai_rapor' => $nilaiRapor,
                'predikat' => $predikat,
                'deskripsi' => $deskripsi,
            ];
        }

        $rataRata = $filledCount > 0 ? round($totalNilai / $filledCount, 1) : null;
        $totalSiswaKelas = $cohortIds->count();

        $avgColumn = ($jenisRapor === 'sts') ? 'average_score' : 'uas_average_score';
        $classAvgRaw = StudentStsSummary::whereIn('siswa_id', $cohortIds)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->whereNotNull($avgColumn)
            ->avg($avgColumn);
        $rataRataKelas = $classAvgRaw !== null ? round((float) $classAvgRaw, 1) : $rataRata;

        $stsRank = $stsSummary?->rank;
        $uasRank = $stsSummary?->uas_rank ?? $stsSummary?->rank;
        $displayRank = ($jenisRapor === 'sts') ? $stsRank : $uasRank;

        $ekstrakurikuler = self::normalizeEkstrakurikuler($stsSummary?->ekstrakurikuler);
        $kokurikuler = self::normalizeKokurikuler(
            $stsSummary?->kokurikuler,
            $raporSettings->kokurikuler_kegiatan ?? 'Kokurikuler Sekolah'
        );

        return [
            'student' => [
                'id' => $siswa->id,
                'nama_lengkap' => $siswa->nama_lengkap,
                'nis' => $siswa->nis,
                'nisn' => $siswa->nisn,
                'kelas' => $kelasHistoris,
                'fase' => self::resolveFase($raporSettings->fase_text),
            ],
            'period' => [
                'tahun_ajaran_id' => $targetYear?->id ?? $tahunAjaranId,
                'tahun_ajaran_nama' => $targetYear?->nama ?? '-',
                'semester' => $semester,
                'jenis_rapor' => $jenisRapor,
            ],
            'school' => [
                'nama_sekolah' => $schoolSettings?->nama_sekolah ?? 'SMP AL-MADINAH ISLAMIC CENTER KKMB',
                'alamat_sekolah' => $schoolSettings?->alamat_sekolah ?? 'JL. PUSPITA RAYA BLOK L1 No.IA Sektor III.2 BSD City',
                'no_telepon_sekolah' => $schoolSettings?->no_telepon_sekolah ?? '08970555677',
                'email_sekolah' => $schoolSettings?->email_sekolah ?? 'smpamickkmb@gmail.com',
                'logo' => $schoolSettings?->logo,
                'header_yayasan' => $raporSettings->header_yayasan,
                'header_sekolah' => $raporSettings->header_sekolah ?? ($schoolSettings?->nama_sekolah ?? 'SMP AL - MADINAH ISLAMIC CENTER'),
            ],
            'format' => [
                'judul_rapor' => $raporSettings->getEffectiveJudulRapor($jenisRapor),
                'nama_kurikulum' => $raporSettings->nama_kurikulum ?? 'Kurikulum Merdeka',
                'show_kurikulum' => (bool) ($raporSettings->show_kurikulum ?? true),
                'show_fase' => (bool) ($raporSettings->show_fase ?? false),
                'fase_text' => $raporSettings->fase_text ?: 'Fase D',
                'ukuran_kertas' => $raporSettings->ukuran_kertas ?? 'A4',
                'show_ranking' => (bool) ($raporSettings->show_ranking ?? true),
                'show_qr_code' => (bool) ($raporSettings->show_qr_code ?? true),
                'show_kkm' => (bool) ($raporSettings->show_kkm ?? false),
                'kota_pembagian' => $raporSettings->kota_pembagian ?? 'Tangerang Selatan',
                'tanggal_rapor_formatted' => $tanggalRaporFormatted,
                'kokurikuler_kegiatan' => $raporSettings->kokurikuler_kegiatan ?? 'Kokurikuler Sekolah',
            ],
            'signatories' => [
                'wali_kelas_nama' => $homeroom?->effective_nama ?? $waliKelas?->nama_lengkap ?? 'Wali Kelas',
                'wali_kelas_nip' => $homeroom?->effective_nip ?? $waliKelas?->nip ?? '-',
                'ttd_wali_kelas' => $homeroom?->ttd_wali_kelas,
                'kepala_sekolah_nama' => $raporSettings->nama_kepala_sekolah ?: ($kepalaSekolah?->name ?? 'Kepala Sekolah'),
                'kepala_sekolah_nip' => $raporSettings->nip_kepala_sekolah ?: ($kepalaSekolah?->guru?->nip ?? '-'),
                'ttd_kepala_sekolah' => $raporSettings->ttd_kepala_sekolah,
                'stempel_sekolah' => $raporSettings->stempel_sekolah,
            ],
            'grades' => $gradeItems,
            'summary' => [
                'total_nilai' => $totalNilai,
                'rata_rata' => $rataRata,
                'rata_rata_kelas' => $rataRataKelas,
                'rank' => $displayRank,
                'sts_rank' => $stsRank,
                'uas_rank' => $uasRank,
                'total_siswa_kelas' => $totalSiswaKelas,
                'catatan_wali_kelas' => $stsSummary?->catatan_wali_kelas,
                'kokurikuler' => $kokurikuler,
                'ekstrakurikuler' => $ekstrakurikuler,
                'filled_count' => $filledCount,
            ],
            'attendance' => [
                's' => (int) ($attendance->s ?? 0),
                'i' => (int) ($attendance->i ?? 0),
                'a' => (int) ($attendance->a ?? 0),
                'source' => $attendance->source ?? 'smart',
            ],
        ];
    }

    /**
     * Freeze a student's report card into an immutable RaporArchive snapshot.
     */
    public function archiveStudent(
        Siswa $siswa,
        int $tahunAjaranId,
        string $semester,
        string $jenisRapor,
        ?int $userId = null,
        bool $recalculate = true
    ): RaporArchive {
        $jenisRapor = ($jenisRapor === 'akhir') ? 'uas' : $jenisRapor;
        $payload = $this->buildLiveReportData($siswa, $tahunAjaranId, $semester, $jenisRapor, $recalculate);
        $hash = RaporArchive::computeHash($payload);

        $existing = RaporArchive::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('jenis_rapor', $jenisRapor)
            ->first();

        $kelas = $payload['student']['kelas'];

        if ($existing) {
            if ($existing->document_hash === $hash) {
                return $existing;
            }

            $existing->update([
                'kelas' => $kelas,
                'document_hash' => $hash,
                'version' => $existing->version + 1,
                'payload' => $payload,
                'finalized_by' => $userId ?? $existing->finalized_by,
                'finalized_at' => now(),
            ]);

            return $existing->fresh();
        }

        $taSlug = str_replace(['/', ' '], '-', (string) $payload['period']['tahun_ajaran_nama']);
        $semSlug = strtolower($semester) === 'genap' ? 'GNP' : 'GJL';
        $jenisSlug = strtoupper($jenisRapor);
        $kelasSlug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $kelas));
        $idSlug = strtoupper((string) preg_replace('/[^A-Za-z0-9._-]+/', '', (string) ($siswa->nis ?: ($siswa->nisn ?: $siswa->id))));

        $baseArchiveNumber = "RPR/{$taSlug}/{$semSlug}/{$jenisSlug}/{$kelasSlug}/{$idSlug}";
        $archiveNumber = $baseArchiveNumber;
        $suffix = 1;
        while (RaporArchive::where('archive_number', $archiveNumber)->exists()) {
            $archiveNumber = "{$baseArchiveNumber}-{$suffix}";
            $suffix++;
        }

        return RaporArchive::create([
            'siswa_id' => $siswa->id,
            'tahun_ajaran_id' => $tahunAjaranId,
            'semester' => $semester,
            'jenis_rapor' => $jenisRapor,
            'kelas' => $kelas,
            'archive_number' => $archiveNumber,
            'verification_token' => (string) Str::uuid(),
            'document_hash' => $hash,
            'version' => 1,
            'payload' => $payload,
            'finalized_by' => $userId,
            'finalized_at' => now(),
        ]);
    }

    /**
     * Archive report cards for every student in a class for the given period.
     */
    public function archiveClass(
        string $kelas,
        int $tahunAjaranId,
        string $semester,
        array $jenisList = ['sts', 'uas'],
        ?int $userId = null
    ): int {
        $this->gradingService->recalculateClassSTS($kelas, $tahunAjaranId, $semester);

        $studentIds = $this->resolveCohortStudentIds($kelas, $tahunAjaranId, $semester);
        $students = Siswa::whereIn('id', $studentIds)->orderBy('nama_lengkap')->get();

        $archivedCount = 0;
        foreach ($students as $siswa) {
            foreach ($jenisList as $jenis) {
                $this->archiveStudent($siswa, $tahunAjaranId, $semester, $jenis, $userId, recalculate: false);
                $archivedCount++;
            }
        }

        EraporAuditLog::record(
            action: 'archive',
            entityType: 'RaporArchive',
            entityId: "{$kelas}_{$tahunAjaranId}_{$semester}",
            before: null,
            after: [
                'kelas' => $kelas,
                'semester' => $semester,
                'jenis_list' => $jenisList,
                'archived_count' => $archivedCount,
            ],
            reason: "Pengarsipan permanen rapor digital kelas {$kelas} ({$semester})"
        );

        return $archivedCount;
    }

    /**
     * Revert finalization status back to draft and remove frozen QR archives for a class & period.
     */
    public function unfinalizeClass(
        string $kelas,
        int $tahunAjaranId,
        string $semester,
        ?int $userId = null,
        ?string $reason = null
    ): array {
        return DB::transaction(function () use ($kelas, $tahunAjaranId, $semester, $reason) {
            $normalizedKelas = trim($kelas);
            $upperKelas = mb_strtoupper($normalizedKelas);
            $cohortIds = $this->resolveCohortStudentIds($normalizedKelas, $tahunAjaranId, $semester);

            $finalizations = ReportFinalization::where('tahun_ajaran_id', $tahunAjaranId)
                ->where('semester', $semester)
                ->whereRaw('UPPER(TRIM(kelas)) = ?', [$upperKelas])
                ->get();

            $beforeState = $finalizations->isNotEmpty()
                ? $finalizations->map(fn ($f) => [
                    'id' => $f->id,
                    'kelas' => $f->kelas,
                    'status' => $f->status,
                    'finalized_at' => $f->finalized_at?->toIso8601String(),
                ])->values()->all()
                : null;

            $deletedFinalizations = ReportFinalization::where('tahun_ajaran_id', $tahunAjaranId)
                ->where('semester', $semester)
                ->whereRaw('UPPER(TRIM(kelas)) = ?', [$upperKelas])
                ->delete();

            $archiveQuery = RaporArchive::where('tahun_ajaran_id', $tahunAjaranId)
                ->where('semester', $semester)
                ->where(function ($query) use ($upperKelas, $cohortIds) {
                    $query->whereRaw('UPPER(TRIM(kelas)) = ?', [$upperKelas]);
                    if ($cohortIds->isNotEmpty()) {
                        $query->orWhereIn('siswa_id', $cohortIds);
                    }
                });

            $deletedArchives = $archiveQuery->delete();

            EraporAuditLog::record(
                action: 'unfinalize',
                entityType: 'ReportFinalization',
                entityId: "{$normalizedKelas}_{$tahunAjaranId}_{$semester}",
                before: $beforeState,
                after: [
                    'status' => 'draft',
                    'kelas' => $normalizedKelas,
                    'semester' => $semester,
                    'deleted_finalizations' => $deletedFinalizations,
                    'deleted_archives' => $deletedArchives,
                ],
                reason: $reason ?? "Pembatalan finalisasi & hapus arsip QR rapor kelas {$normalizedKelas} ({$semester})"
            );

            return [
                'deleted_finalizations' => $deletedFinalizations,
                'deleted_archives' => $deletedArchives,
            ];
        });
    }

    /**
     * Refresh existing active-year report card snapshots for active students (alumni/past years stay immutable).
     */
    public function syncActiveArchivesForStudents(int $tahunId, string $semester, Collection $studentIds): void
    {
        $targetYear = TahunAjaran::find($tahunId);
        if (!$targetYear?->is_aktif || $studentIds->isEmpty()) {
            return;
        }

        $activeStudents = Siswa::whereIn('id', $studentIds)
            ->get()
            ->filter(fn ($st) => !$st->is_alumni)
            ->keyBy('id');

        if ($activeStudents->isEmpty()) {
            return;
        }

        $existingArchives = RaporArchive::whereIn('siswa_id', $activeStudents->keys())
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->get();

        foreach ($existingArchives as $arch) {
            $stModel = $activeStudents->get($arch->siswa_id);
            if ($stModel) {
                $this->archiveStudent(
                    $stModel,
                    $tahunId,
                    $semester,
                    $arch->jenis_rapor,
                    auth()->id(),
                    recalculate: false
                );
            }
        }
    }

    /**
     * Resolve view-ready print data, preferring the immutable RaporArchive snapshot when available.
     */
    public function resolveViewDataForPrint(
        Siswa $siswa,
        int $tahunAjaranId,
        string $semester,
        string $jenisRapor,
        bool $preferArchive = true,
        bool $trackReprint = true,
        ?bool $showQr = null
    ): array {
        $jenisRapor = ($jenisRapor === 'akhir') ? 'uas' : $jenisRapor;
        $effectiveShowQr = $showQr ?? (bool) (RaporSetting::instance()->show_qr_code ?? true);

        $archive = null;
        if ($preferArchive) {
            $archive = RaporArchive::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran_id', $tahunAjaranId)
                ->where('semester', $semester)
                ->where('jenis_rapor', $jenisRapor)
                ->first();
        }

        $authUser = auth()->user();
        $isDemoUser = $authUser !== null && method_exists($authUser, 'isAkunDemo') && $authUser->isAkunDemo();

        if ($archive && is_array($archive->payload)) {
            if ($trackReprint && !$isDemoUser) {
                $archive->increment('reprint_count');
                $archive->forceFill(['last_reprinted_at' => now()])->save();
            }

            $payload = $archive->payload;
            $verifyUrl = $effectiveShowQr ? route('rapor.verify', $archive->verification_token) : null;
            $qrSvg = $effectiveShowQr ? QrCodeSvgService::svg($verifyUrl, 74) : null;

            return $this->hydrateViewDataFromPayload($siswa, $payload, $archive, $qrSvg, $verifyUrl, $effectiveShowQr);
        }

        $payload = $this->buildLiveReportData(
            $siswa,
            $tahunAjaranId,
            $semester,
            $jenisRapor,
            recalculate: !$isDemoUser
        );

        return $this->hydrateViewDataFromPayload($siswa, $payload, null, null, null, $effectiveShowQr);
    }

    /**
     * Hydrate Blade view data uniformly from either a frozen snapshot payload or a live payload.
     */
    protected function hydrateViewDataFromPayload(
        Siswa $siswa,
        array $payload,
        ?RaporArchive $archive,
        ?string $qrSvg,
        ?string $verifyUrl,
        bool $showQr = true
    ): array {
        $period = $payload['period'];
        $student = $payload['student'];
        $school = $payload['school'];
        $format = $payload['format'];
        $signatories = $payload['signatories'];
        $summary = $payload['summary'];
        $att = $payload['attendance'];

        $targetYear = TahunAjaran::find($period['tahun_ajaran_id']) ?? (object) [
            'id' => $period['tahun_ajaran_id'],
            'nama' => $period['tahun_ajaran_nama'],
        ];

        $schoolSettings = (object) $school;
        $raporSettings = new RaporSetting([
            'nama_kurikulum' => $format['nama_kurikulum'],
            'tipe_judul_rapor' => 'custom',
            'judul_rapor_sts' => $format['judul_rapor'],
            'judul_rapor_akhir' => $format['judul_rapor'],
            'show_kurikulum' => $format['show_kurikulum'],
            'show_fase' => $format['show_fase'],
            'fase_text' => $format['fase_text'],
            'ukuran_kertas' => $format['ukuran_kertas'],
            'show_ranking' => $format['show_ranking'],
            'show_qr_code' => $format['show_qr_code'] ?? true,
            'show_kkm' => $format['show_kkm'],
            'kota_pembagian' => $format['kota_pembagian'],
            'nama_kepala_sekolah' => $signatories['kepala_sekolah_nama'],
            'nip_kepala_sekolah' => $signatories['kepala_sekolah_nip'],
            'ttd_kepala_sekolah' => $signatories['ttd_kepala_sekolah'],
            'stempel_sekolah' => $signatories['stempel_sekolah'],
            'header_yayasan' => $school['header_yayasan'],
            'header_sekolah' => $school['header_sekolah'],
            'kokurikuler_kegiatan' => $format['kokurikuler_kegiatan'] ?? 'Kokurikuler Sekolah',
        ]);

        $homeroom = (object) [
            'effective_nama' => $signatories['wali_kelas_nama'],
            'effective_nip' => $signatories['wali_kelas_nip'],
            'ttd_wali_kelas' => $signatories['ttd_wali_kelas'],
        ];

        $ekstrakurikuler = self::normalizeEkstrakurikuler($summary['ekstrakurikuler'] ?? null);
        $kokurikuler = self::normalizeKokurikuler(
            $summary['kokurikuler'] ?? null,
            $format['kokurikuler_kegiatan'] ?? 'Kokurikuler Sekolah'
        );

        $stsSummary = (object) [
            'rank' => $summary['sts_rank'] ?? $summary['rank'],
            'uas_rank' => $summary['uas_rank'] ?? $summary['rank'],
            'catatan_wali_kelas' => $summary['catatan_wali_kelas'],
            'kokurikuler' => $kokurikuler,
            'ekstrakurikuler' => $ekstrakurikuler,
        ];

        $attendance = (object) $att;

        return [
            'siswa' => $siswa,
            'studentData' => $student,
            'kelasHistoris' => $student['kelas'],
            'resolvedFase' => $student['fase'] ?? self::resolveFase($format['fase_text'] ?? null),
            'kokurikuler' => $kokurikuler,
            'ekstrakurikuler' => $ekstrakurikuler,
            'targetYear' => $targetYear,
            'semester' => $period['semester'],
            'jenisRapor' => $period['jenis_rapor'],
            'schoolSettings' => $schoolSettings,
            'schoolData' => $school,
            'raporSettings' => $raporSettings,
            'formatData' => $format,
            'signatoriesData' => $signatories,
            'showKkm' => (bool) ($format['show_kkm'] ?? false),
            'homeroom' => $homeroom,
            'tanggalRaporFormatted' => $format['tanggal_rapor_formatted'],
            'gradeItems' => $payload['grades'] ?? [],
            'totalNilai' => $summary['total_nilai'],
            'rataRata' => $summary['rata_rata'],
            'rataRataKelas' => $summary['rata_rata_kelas'],
            'displayRank' => $summary['rank'],
            'stsSummary' => $stsSummary,
            'attendance' => $attendance,
            'waliKelas' => (object) ['nama_lengkap' => $signatories['wali_kelas_nama'], 'nip' => $signatories['wali_kelas_nip']],
            'kepalaSekolah' => (object) ['name' => $signatories['kepala_sekolah_nama']],
            'totalSiswaKelas' => $summary['total_siswa_kelas'],
            'archive' => $archive,
            'isArchived' => $archive !== null,
            'showQr' => $showQr,
            'qrSvg' => $qrSvg,
            'verifyUrl' => $verifyUrl,
        ];
    }

    /**
     * Pick the canonical official archive for an academic period ("uas" preferred, fallback "sts").
     */
    public function resolveOfficialPeriodArchive(Collection $archivesByKey, int $tahunAjaranId, string $semester): ?RaporArchive
    {
        return $archivesByKey->get("{$tahunAjaranId}_{$semester}_uas")
            ?? $archivesByKey->get("{$tahunAjaranId}_{$semester}_sts");
    }

    /**
     * Resolve per-period transcript scores and summary stats for a student, preferring frozen official RaporArchive snapshots.
     */
    public function resolveTranscriptDataForStudent(
        Siswa $siswa,
        Collection $periods,
        Collection $allSummaries,
        Collection $stsSummaries,
        Collection $archivesByKey,
        array $uasPeriodMap = []
    ): array {
        $scores = [];
        $periodStats = [];
        $flatScores = [];
        $mapelIdByName = null;

        foreach ($periods as $p) {
            $tahunId = (int) $p->tahun_ajaran_id;
            $sem = (string) $p->semester;
            $periodKey = "{$tahunId}_{$sem}";
            $scores[$periodKey] = [];

            $officialArchive = $this->resolveOfficialPeriodArchive($archivesByKey, $tahunId, $sem);
            if ($officialArchive && is_array($officialArchive->payload['grades'] ?? null)) {
                foreach ($officialArchive->payload['grades'] as $gradeItem) {
                    $mapelId = (int) ($gradeItem['mata_pelajaran_id'] ?? 0);
                    if ($mapelId <= 0) {
                        $mapelIdByName ??= MataPelajaran::all(['id', 'nama'])
                            ->mapWithKeys(fn ($m) => [mb_strtolower(trim((string) $m->nama)) => (int) $m->id]);
                        $nameKey = mb_strtolower(trim((string) ($gradeItem['nama'] ?? '')));
                        $mapelId = (int) ($mapelIdByName[$nameKey] ?? 0);
                    }
                    $val = $officialArchive->jenis_rapor === 'sts'
                        ? ($gradeItem['nilai_sts'] ?? $gradeItem['nilai_rapor'] ?? null)
                        : ($gradeItem['nilai_rapor'] ?? $gradeItem['nilai_sts'] ?? null);
                    if ($mapelId > 0 && $val !== null && is_numeric($val)) {
                        $fVal = (float) $val;
                        $scores[$periodKey][$mapelId] = $fVal;
                        $flatScores[] = $fVal;
                    }
                }

                $sumPayload = $officialArchive->payload['summary'] ?? [];
                $periodStats[$periodKey] = [
                    'average_score' => isset($sumPayload['rata_rata']) && is_numeric($sumPayload['rata_rata'])
                        ? (float) $sumPayload['rata_rata']
                        : null,
                    'rank' => $sumPayload['rank'] ?? null,
                    'is_archived' => true,
                ];
            } else {
                $hasUas = $uasPeriodMap[$periodKey] ?? false;
                $periodSummaries = $allSummaries
                    ->where('tahun_ajaran_id', $tahunId)
                    ->where('semester', $sem);

                foreach ($periodSummaries as $rec) {
                    $val = $hasUas
                        ? ($rec->final_score ?? $rec->sts_score)
                        : ($rec->sts_score ?? $rec->final_score);
                    if ($val !== null) {
                        $fVal = (float) $val;
                        $scores[$periodKey][(int) $rec->mata_pelajaran_id] = $fVal;
                        $flatScores[] = $fVal;
                    }
                }

                $stsInfo = $stsSummaries[$periodKey] ?? null;
                $pAvg = $hasUas
                    ? ($stsInfo?->uas_average_score ?? $stsInfo?->average_score)
                    : ($stsInfo?->average_score ?? $stsInfo?->uas_average_score);
                $pRank = $hasUas
                    ? ($stsInfo?->uas_rank ?? $stsInfo?->rank)
                    : ($stsInfo?->rank ?? $stsInfo?->uas_rank);

                $periodStats[$periodKey] = [
                    'average_score' => $pAvg !== null ? (float) $pAvg : null,
                    'rank' => $pRank,
                    'is_archived' => false,
                ];
            }
        }

        $cumulativeAvg = !empty($flatScores) ? round(array_sum($flatScores) / count($flatScores), 2) : null;

        return [
            'scores' => $scores,
            'period_stats' => $periodStats,
            'cumulative_avg' => $cumulativeAvg,
            'grades_count' => count($flatScores),
        ];
    }

    /**
     * Batch-compute cumulative averages for Buku Induk index pagination without N+1 queries.
     */
    public function resolveCumulativeStatsForStudents(Collection $students): array
    {
        $studentIds = $students->pluck('id')->filter()->values();
        if ($studentIds->isEmpty()) {
            return [];
        }

        $summariesByStudent = SubjectGradeSummary::whereIn('siswa_id', $studentIds)
            ->where(function ($q) {
                $q->whereNotNull('sts_score')
                    ->orWhereNotNull('uas_score')
                    ->orWhereNotNull('final_score');
            })
            ->get()
            ->groupBy('siswa_id');

        $archivesByStudent = RaporArchive::whereIn('siswa_id', $studentIds)
            ->get()
            ->groupBy('siswa_id');

        $result = [];
        foreach ($students as $student) {
            $sid = $student->id;
            $studentSummaries = $summariesByStudent->get($sid, collect());
            $studentArchives = $archivesByStudent->get($sid, collect())
                ->keyBy(fn ($a) => "{$a->tahun_ajaran_id}_{$a->semester}_{$a->jenis_rapor}");

            $periodKeys = collect();
            foreach ($studentSummaries as $rec) {
                $periodKeys->put("{$rec->tahun_ajaran_id}_{$rec->semester}", [(int) $rec->tahun_ajaran_id, (string) $rec->semester]);
            }
            foreach ($studentArchives as $arch) {
                $periodKeys->put("{$arch->tahun_ajaran_id}_{$arch->semester}", [(int) $arch->tahun_ajaran_id, (string) $arch->semester]);
            }

            $flatScores = [];
            foreach ($periodKeys as [$tahunId, $sem]) {
                $officialArchive = $this->resolveOfficialPeriodArchive($studentArchives, $tahunId, $sem);
                if ($officialArchive && is_array($officialArchive->payload['grades'] ?? null)) {
                    foreach ($officialArchive->payload['grades'] as $gradeItem) {
                        $val = $officialArchive->jenis_rapor === 'sts'
                            ? ($gradeItem['nilai_sts'] ?? $gradeItem['nilai_rapor'] ?? null)
                            : ($gradeItem['nilai_rapor'] ?? $gradeItem['nilai_sts'] ?? null);
                        if ($val !== null && is_numeric($val)) {
                            $flatScores[] = (float) $val;
                        }
                    }
                } else {
                    $periodRows = $studentSummaries->where('tahun_ajaran_id', $tahunId)->where('semester', $sem);
                    $hasUas = $periodRows->whereNotNull('uas_score')->isNotEmpty();
                    foreach ($periodRows as $rec) {
                        $val = $hasUas
                            ? ($rec->final_score ?? $rec->sts_score)
                            : ($rec->sts_score ?? $rec->final_score);
                        if ($val !== null) {
                            $flatScores[] = (float) $val;
                        }
                    }
                }
            }

            $result[$sid] = [
                'cumulative_avg' => !empty($flatScores) ? round(array_sum($flatScores) / count($flatScores), 1) : null,
                'grades_count' => count($flatScores),
            ];
        }

        return $result;
    }
}
