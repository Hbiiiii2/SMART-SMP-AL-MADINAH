<?php

namespace App\Http\Controllers\Erapor;

use App\Http\Controllers\Controller;
use App\Models\AbsensiSiswa;
use App\Models\ClassHomeroom;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\MataPelajaran;
use App\Models\PengaturanSekolah;
use App\Models\RaporArchive;
use App\Models\RaporSetting;
use App\Models\ReportFinalization;
use App\Models\Siswa;
use App\Models\StudentStsSummary;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\GradingCalculationService;
use App\Services\OpenRouterService;
use App\Services\RaporArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CetakRaporController extends Controller
{
    /**
     * Resolve allowed homeroom classes for the authenticated user.
     * - Returns null for super_admin, admin_sekolah, kepala_sekolah (unrestricted).
     * - For role 'guru', returns array of classes where the teacher is assigned as Wali Kelas in ClassHomeroom,
     *   or aborts with 403 if the teacher is not assigned as a Wali Kelas.
     */
    protected function resolveAllowedHomeroomClasses(?int $tahunId = null, ?string $targetKelas = null): ?array
    {
        $user = auth()->user();
        if (!$user || $user->role !== 'guru') {
            return null;
        }

        $guruId = $user->guru?->id;
        if (!$guruId) {
            abort(403, 'Akses Cetak Rapor hanya untuk Wali Kelas yang telah ditetapkan pada Pengaturan Format & TTD Rapor.');
        }

        $query = ClassHomeroom::where('guru_id', $guruId);
        if ($tahunId) {
            $yearClasses = (clone $query)->where('tahun_ajaran_id', $tahunId)->pluck('kelas')->filter()->unique()->values()->all();
            if (!empty($yearClasses)) {
                if ($targetKelas !== null && !in_array($targetKelas, $yearClasses, true)) {
                    abort(403, "Anda bukan Wali Kelas untuk rombel {$targetKelas}.");
                }
                return $yearClasses;
            }
        }

        $allAssignedClasses = $query->pluck('kelas')->filter()->unique()->values()->all();
        if (empty($allAssignedClasses)) {
            abort(403, 'Akses Cetak Rapor hanya untuk Wali Kelas yang telah ditetapkan pada Pengaturan Format & TTD Rapor.');
        }

        if ($targetKelas !== null && !in_array($targetKelas, $allAssignedClasses, true)) {
            abort(403, "Anda bukan Wali Kelas untuk rombel {$targetKelas}.");
        }

        return $allAssignedClasses;
    }

    /**
     * Display list of students ready for report card printing.
     */
    public function index(Request $request)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $allYears = TahunAjaran::orderBy('id', 'desc')->get();
        $tahunId = (int) $request->query('tahun_ajaran_id', $activeYear?->id ?? 1);
        $semester = $request->query('semester', 'Ganjil');

        $allowedHomerooms = $this->resolveAllowedHomeroomClasses($tahunId);
        $archiveService = app(RaporArchiveService::class);

        $classes = $archiveService->resolveClassesForPeriod($tahunId, $semester);
        if ($allowedHomerooms !== null) {
            $classes = $classes->filter(fn ($c) => in_array($c, $allowedHomerooms, true))->values();
        }

        $kelas = $request->query('kelas', $classes->first() ?? ($allowedHomerooms[0] ?? '7-A'));
        if ($allowedHomerooms !== null && !in_array($kelas, $allowedHomerooms, true)) {
            $kelas = $allowedHomerooms[0];
        }

        $targetYear = TahunAjaran::find($tahunId) ?? $activeYear;
        $raporSettings = RaporSetting::instance();
        $schoolSettings = PengaturanSekolah::first();

        $cohortIds = $archiveService->resolveCohortStudentIds($kelas, $tahunId, $semester);
        $students = Siswa::whereIn('id', $cohortIds)
            ->orderBy('nama_lengkap', 'asc')
            ->get();

        $gradingService = app(GradingCalculationService::class);
        $hasUasScores = $gradingService->hasUasScoresForStudents($students->pluck('id'), $tahunId, $semester);

        $jenisRapor = $request->query('jenis_rapor', $hasUasScores ? 'uas' : 'sts'); // sts | uas
        if ($jenisRapor === 'akhir') {
            $jenisRapor = 'uas';
        }

        if ($kelas && !auth()->user()?->isAkunDemo()) {
            $gradingService->recalculateClassSTS($kelas, $tahunId, $semester);
        }

        $stsSummaries = StudentStsSummary::whereIn('siswa_id', $students->pluck('id'))
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('siswa_id');

        $finalization = ReportFinalization::with('finalizedBy')
            ->where('kelas', $kelas)
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->first();

        $archivedMap = RaporArchive::whereIn('siswa_id', $students->pluck('id'))
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->get()
            ->keyBy(fn ($a) => "{$a->siswa_id}_{$a->jenis_rapor}");

        $showQr = $request->has('show_qr')
            ? $request->boolean('show_qr')
            : (bool) ($raporSettings->show_qr_code ?? true);

        $totalSubjectsCount = MataPelajaran::count();

        $activeAttendanceSource = $stsSummaries
            ->pluck('absensi_sumber')
            ->first(fn ($v) => in_array($v, ['manual', 'smart'], true))
            ?? (($raporSettings->sumber_absensi === 'manual') ? 'manual' : 'smart');

        return view('pages.erapor.cetak-rapor', compact(
            'classes',
            'kelas',
            'allYears',
            'targetYear',
            'semester',
            'jenisRapor',
            'hasUasScores',
            'raporSettings',
            'schoolSettings',
            'students',
            'stsSummaries',
            'finalization',
            'archivedMap',
            'showQr',
            'totalSubjectsCount',
            'activeAttendanceSource'
        ));
    }

    /**
     * Finalize and freeze digital rapor archives for all students in a class & period.
     */
    public function archiveClass(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'required|string|max:50',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|in:Ganjil,Genap',
            'jenis_rapor' => 'nullable|in:all,sts,uas',
        ]);

        $kelas = $validated['kelas'];
        $tahunId = (int) $validated['tahun_ajaran_id'];
        $semester = $validated['semester'];
        $jenisScope = $validated['jenis_rapor'] ?? 'all';
        $jenisList = $jenisScope === 'all' ? ['sts', 'uas'] : [$jenisScope];

        ReportFinalization::updateOrCreate(
            [
                'kelas' => $kelas,
                'tahun_ajaran_id' => $tahunId,
                'semester' => $semester,
            ],
            [
                'status' => 'final',
                'reviewed_by' => auth()->id(),
                'approved_by' => auth()->id(),
                'finalized_at' => now(),
                'notes' => 'Difinalisasi dan diarsipkan dari halaman Cetak Rapor.',
            ]
        );

        $count = app(RaporArchiveService::class)->archiveClass($kelas, $tahunId, $semester, $jenisList, auth()->id());

        return back()->with('success', "Berhasil mengarsipkan {$count} dokumen rapor digital kelas {$kelas} ({$semester}). Arsip kini terkunci permanen dengan QR verifikasi.");
    }

    /**
     * Revert class report finalization back to draft and remove frozen QR archives.
     */
    public function unarchiveClass(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'required|string|max:50',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|in:Ganjil,Genap',
        ]);

        $result = app(RaporArchiveService::class)->unfinalizeClass(
            $validated['kelas'],
            (int) $validated['tahun_ajaran_id'],
            $validated['semester'],
            auth()->id()
        );

        return back()->with('success', "Finalisasi rapor kelas {$validated['kelas']} ({$validated['semester']}) berhasil dibatalkan. Status kembali ke Draf dan {$result['deleted_archives']} arsip QR telah dihapus.");
    }

    /**
     * Form for Homeroom Teacher (Wali Kelas) to input notes, Kokurikuler, and Ekstrakurikuler.
     */
    public function catatanWaliKelas(Request $request)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $allYears = TahunAjaran::orderBy('id', 'desc')->get();
        $tahunId = (int) $request->query('tahun_ajaran_id', $activeYear?->id ?? 1);
        $semester = $request->query('semester', 'Ganjil');

        $allowedHomerooms = $this->resolveAllowedHomeroomClasses($tahunId);
        $archiveService = app(RaporArchiveService::class);

        $classes = $archiveService->resolveClassesForPeriod($tahunId, $semester);
        if ($allowedHomerooms !== null) {
            $classes = $classes->filter(fn ($c) => in_array($c, $allowedHomerooms, true))->values();
        }

        $kelas = $request->query('kelas', $classes->first() ?? ($allowedHomerooms[0] ?? '7-A'));
        if ($allowedHomerooms !== null && !in_array($kelas, $allowedHomerooms, true)) {
            $kelas = $allowedHomerooms[0];
        }

        $targetYear = TahunAjaran::find($tahunId) ?? $activeYear;
        $cohortIds = $archiveService->resolveCohortStudentIds($kelas, $tahunId, $semester);

        $students = Siswa::whereIn('id', $cohortIds)
            ->orderBy('nama_lengkap', 'asc')
            ->get();

        $gradingService = app(GradingCalculationService::class);
        if ($kelas && !auth()->user()?->isAkunDemo()) {
            $gradingService->recalculateClassSTS($kelas, $tahunId, $semester);
        }
        $hasUasScores = $gradingService->hasUasScoresForStudents($students->pluck('id'), $tahunId, $semester);

        $stsSummaries = StudentStsSummary::whereIn('siswa_id', $students->pluck('id'))
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('siswa_id');

        $raporSettings = RaporSetting::instance();
        $resolvedAttendanceMap = $archiveService->resolveAttendanceMapForStudents(
            $students->pluck('id'),
            $targetYear,
            $semester,
            $stsSummaries,
            $raporSettings
        );

        $attendances = collect();
        $effectiveAttendances = collect();
        foreach ($resolvedAttendanceMap as $sid => $row) {
            $smart = $row['smart'] ?? ['s' => 0, 'i' => 0, 'a' => 0];
            $attendances->put($sid, (object) [
                'siswa_id' => $sid,
                's' => (int) ($smart['s'] ?? 0),
                'i' => (int) ($smart['i'] ?? 0),
                'a' => (int) ($smart['a'] ?? 0),
            ]);
            $effectiveAttendances->put($sid, (object) [
                'siswa_id' => $sid,
                's' => (int) ($row['s'] ?? 0),
                'i' => (int) ($row['i'] ?? 0),
                'a' => (int) ($row['a'] ?? 0),
                'source' => $row['source'] ?? 'smart',
            ]);
        }

        $globalAttendanceSource = ($raporSettings->sumber_absensi === 'manual') ? 'manual' : 'smart';
        $classAttendanceSource = $stsSummaries
            ->pluck('absensi_sumber')
            ->first(fn ($v) => in_array($v, ['manual', 'smart'], true))
            ?? $globalAttendanceSource;

        $ekskulOptions = $raporSettings->getEkstrakurikulerOptions();
        $defaultKokurikulerKegiatan = $raporSettings->kokurikuler_kegiatan ?: 'Kokurikuler Sekolah';
        $defaultDimensi = RaporArchiveService::defaultKokurikulerDimensi();

        return view('pages.erapor.catatan-wali-kelas', compact(
            'classes',
            'kelas',
            'allYears',
            'targetYear',
            'semester',
            'students',
            'stsSummaries',
            'hasUasScores',
            'attendances',
            'effectiveAttendances',
            'raporSettings',
            'globalAttendanceSource',
            'classAttendanceSource',
            'ekskulOptions',
            'defaultKokurikulerKegiatan',
            'defaultDimensi'
        ));
    }

    /**
     * Save Homeroom Teacher (Wali Kelas) notes, Kokurikuler, and Ekstrakurikuler for students.
     */
    public function saveCatatanWaliKelas(Request $request)
    {
        $request->validate([
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|string',
            'kelas' => 'required|string',
            'catatan' => 'array',
            'ekskul' => 'nullable|array',
            'kokurikuler' => 'nullable|array',
            'absensi_sumber' => 'nullable|string|in:smart,manual',
            'absensi_sakit' => 'nullable|array',
            'absensi_sakit.*' => 'nullable|integer|min:0|max:365',
            'absensi_izin' => 'nullable|array',
            'absensi_izin.*' => 'nullable|integer|min:0|max:365',
            'absensi_alfa' => 'nullable|array',
            'absensi_alfa.*' => 'nullable|integer|min:0|max:365',
        ]);

        $tahunId = (int) $request->input('tahun_ajaran_id');
        $semester = (string) $request->input('semester');
        $kelas = (string) $request->input('kelas');
        $this->resolveAllowedHomeroomClasses($tahunId, $kelas);

        $catatanList = $request->input('catatan', []);
        $ekskulInput = $request->input('ekskul', []);
        $kokurikulerInput = $request->input('kokurikuler', []);
        $absensiSumber = $request->filled('absensi_sumber') ? $request->input('absensi_sumber') : null;
        $absensiSakitInput = $request->input('absensi_sakit', []);
        $absensiIzinInput = $request->input('absensi_izin', []);
        $absensiAlfaInput = $request->input('absensi_alfa', []);

        $hasEkskulInput = $request->has('ekskul');
        $hasKokurikulerInput = $request->has('kokurikuler');
        $hasAbsensiSakitInput = $request->has('absensi_sakit');
        $hasAbsensiIzinInput = $request->has('absensi_izin');
        $hasAbsensiAlfaInput = $request->has('absensi_alfa');
        $defaultKegiatan = RaporSetting::instance()->kokurikuler_kegiatan ?: 'Kokurikuler Sekolah';

        $allStudentIds = collect(array_keys($catatanList))
            ->merge(array_keys($ekskulInput))
            ->merge(array_keys($kokurikulerInput))
            ->merge(array_keys($absensiSakitInput))
            ->merge(array_keys($absensiIzinInput))
            ->merge(array_keys($absensiAlfaInput))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($absensiSumber !== null && $allStudentIds->isEmpty()) {
            $allStudentIds = app(RaporArchiveService::class)
                ->resolveCohortStudentIds($kelas, $tahunId, $semester);
        }

        foreach ($allStudentIds as $siswaId) {
            $payload = ['kelas' => $kelas];

            if (array_key_exists($siswaId, $catatanList)) {
                $payload['catatan_wali_kelas'] = trim((string) ($catatanList[$siswaId] ?? ''));
            }

            if ($hasEkskulInput && array_key_exists($siswaId, $ekskulInput)) {
                $payload['ekstrakurikuler'] = RaporArchiveService::normalizeEkstrakurikuler($ekskulInput[$siswaId] ?? []);
            }

            if ($hasKokurikulerInput && array_key_exists($siswaId, $kokurikulerInput)) {
                $rawKok = $kokurikulerInput[$siswaId] ?? [];
                $payload['kokurikuler'] = RaporArchiveService::normalizeKokurikuler($rawKok, $defaultKegiatan);
            }

            if ($absensiSumber !== null) {
                $payload['absensi_sumber'] = $absensiSumber;
            }

            if ($hasAbsensiSakitInput && array_key_exists($siswaId, $absensiSakitInput)) {
                $rawS = $absensiSakitInput[$siswaId];
                $payload['absensi_sakit'] = ($rawS === null || $rawS === '') ? 0 : max(0, (int) $rawS);
            }

            if ($hasAbsensiIzinInput && array_key_exists($siswaId, $absensiIzinInput)) {
                $rawI = $absensiIzinInput[$siswaId];
                $payload['absensi_izin'] = ($rawI === null || $rawI === '') ? 0 : max(0, (int) $rawI);
            }

            if ($hasAbsensiAlfaInput && array_key_exists($siswaId, $absensiAlfaInput)) {
                $rawA = $absensiAlfaInput[$siswaId];
                $payload['absensi_alfa'] = ($rawA === null || $rawA === '') ? 0 : max(0, (int) $rawA);
            }

            StudentStsSummary::updateOrCreate(
                [
                    'siswa_id' => $siswaId,
                    'tahun_ajaran_id' => $tahunId,
                    'semester' => $semester,
                ],
                $payload
            );
        }

        app(RaporArchiveService::class)->syncActiveArchivesForStudents($tahunId, $semester, $allStudentIds);

        return redirect()->route('erapor.cetak.catatan-wali', [
            'kelas' => $kelas,
            'tahun_ajaran_id' => $tahunId,
            'semester' => $semester,
        ])->with('success', 'Catatan Wali Kelas, Absensi, Kokurikuler, dan Ekstrakurikuler berhasil disimpan dan siap dicetak pada Lembar Rapor Siswa.');
    }

    /**
     * Generate AI-powered note for a single student via OpenRouter.
     */
    public function generateAiCatatan(Request $request, OpenRouterService $aiService)
    {
        $request->validate([
            'siswa_id' => 'required|exists:siswa,id',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|string',
        ]);

        $siswa = Siswa::findOrFail($request->input('siswa_id'));
        $tahunId = (int) $request->input('tahun_ajaran_id');
        $semester = $request->input('semester');
        $this->resolveAllowedHomeroomClasses($tahunId, $siswa->kelas);

        $stsSummary = StudentStsSummary::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahunId)
            ->where('semester', $semester)
            ->first();

        $targetYear = TahunAjaran::find($tahunId);
        $resolvedAtt = app(RaporArchiveService::class)->resolveAttendanceForStudent(
            $siswa->id,
            $targetYear,
            $semester,
            $stsSummary
        );

        $attendance = [
            's' => (int) ($resolvedAtt['s'] ?? 0),
            'i' => (int) ($resolvedAtt['i'] ?? 0),
            'a' => (int) ($resolvedAtt['a'] ?? 0),
        ];

        $hasUasScores = app(GradingCalculationService::class)
            ->hasUasScoresForStudents([$siswa->id], $tahunId, $semester);

        $avgScore = $hasUasScores
            ? ($stsSummary?->uas_average_score ?? $stsSummary?->average_score)
            : ($stsSummary?->average_score ?? $stsSummary?->uas_average_score);
        $rank = $hasUasScores
            ? ($stsSummary?->uas_rank ?? $stsSummary?->rank)
            : ($stsSummary?->rank ?? $stsSummary?->uas_rank);

        $aiNote = $aiService->generateCatatanWaliKelas(
            $siswa,
            $avgScore,
            $rank,
            $attendance
        );

        return response()->json([
            'success' => true,
            'catatan' => $aiNote,
            'siswa_id' => $siswa->id,
            'siswa_nama' => $siswa->nama_lengkap,
        ]);
    }

    /**
     * Display configuration interface for report card formatting & homeroom signatures.
     */
    public function pengaturan(Request $request)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $allYears = TahunAjaran::orderBy('id', 'desc')->get();
        $tahunId = (int) $request->query('tahun_ajaran_id', $activeYear?->id ?? 1);
        $targetYear = TahunAjaran::find($tahunId) ?? $activeYear;

        $raporSettings = RaporSetting::instance();

        $classes = Siswa::select('kelas')->distinct()->whereNotNull('kelas')->orderBy('kelas')->pluck('kelas');
        $teachers = Guru::orderBy('nama_lengkap', 'asc')->get();

        $homerooms = ClassHomeroom::where('tahun_ajaran_id', $tahunId)
            ->with('guru')
            ->get()
            ->keyBy('kelas');

        $defaultKepalaSekolah = User::where('role', 'kepala_sekolah')->first();
        $subjects = MataPelajaran::orderBy('nama', 'asc')->get();

        return view('pages.erapor.pengaturan-cetak-rapor', compact(
            'raporSettings',
            'allYears',
            'targetYear',
            'classes',
            'teachers',
            'homerooms',
            'defaultKepalaSekolah',
            'subjects'
        ));
    }

    /**
     * Update global report card document format and headmaster info.
     */
    public function updatePengaturan(Request $request)
    {
        $request->validate([
            'nama_kurikulum' => 'nullable|string|max:100',
            'tipe_judul_rapor' => 'nullable|string|in:template,custom',
            'judul_rapor_sts' => 'nullable|string|max:191',
            'judul_rapor_akhir' => 'nullable|string|max:191',
            'fase_text' => 'nullable|string|max:50',
            'ukuran_kertas' => 'nullable|string|in:A4,F4,Letter',
            'default_kkm' => 'nullable|numeric|min:0|max:100',
            'class_kkm' => 'nullable|array',
            'class_kkm.*' => 'nullable|numeric|min:0|max:100',
            'mapel_kkm' => 'nullable|array',
            'mapel_kkm.*' => 'nullable|numeric|min:0|max:100',
            'kota_pembagian' => 'required|string|max:100',
            'tanggal_rapor' => 'nullable|date',
            'nama_kepala_sekolah' => 'nullable|string|max:150',
            'nip_kepala_sekolah' => 'nullable|string|max:50',
            'header_yayasan' => 'nullable|string|max:150',
            'header_sekolah' => 'nullable|string|max:150',
            'kokurikuler_kegiatan' => 'nullable|string|max:150',
            'daftar_ekstrakurikuler_text' => 'nullable|string|max:2000',
            'ttd_kepala_sekolah' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120',
            'stempel_sekolah' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120',
            'remove_ttd_kepala_sekolah' => 'nullable|boolean',
            'remove_stempel_sekolah' => 'nullable|boolean',
            'sumber_absensi' => 'nullable|string|in:smart,manual',
        ]);

        $settings = RaporSetting::instance();

        $data = [
            'nama_kurikulum' => $request->input('nama_kurikulum', 'Kurikulum Merdeka'),
            'tipe_judul_rapor' => $request->input('tipe_judul_rapor', 'template'),
            'judul_rapor_sts' => $request->input('judul_rapor_sts'),
            'judul_rapor_akhir' => $request->input('judul_rapor_akhir'),
            'show_kurikulum' => $request->has('show_kurikulum'),
            'show_fase' => $request->has('show_fase'),
            'fase_text' => $request->input('fase_text', 'Fase D'),
            'ukuran_kertas' => $request->input('ukuran_kertas', 'A4'),
            'show_ranking' => $request->has('show_ranking'),
            'show_qr_code' => $request->has('show_qr_code'),
            'sumber_absensi' => $request->input('sumber_absensi', $settings->sumber_absensi ?? 'smart'),
            'show_kkm' => $request->has('show_kkm'),
            'default_kkm' => $request->input('default_kkm', 75),
            'kota_pembagian' => $request->input('kota_pembagian', 'Tangerang Selatan'),
            'tanggal_rapor' => $request->input('tanggal_rapor'),
            'nama_kepala_sekolah' => $request->input('nama_kepala_sekolah'),
            'nip_kepala_sekolah' => $request->input('nip_kepala_sekolah'),
            'header_yayasan' => $request->input('header_yayasan'),
            'header_sekolah' => $request->input('header_sekolah'),
            'kokurikuler_kegiatan' => trim((string) $request->input('kokurikuler_kegiatan', '')) ?: null,
        ];

        if ($request->has('daftar_ekstrakurikuler_text')) {
            $rawLines = preg_split('/[\r\n,]+/', (string) $request->input('daftar_ekstrakurikuler_text', '')) ?: [];
            $cleanedEkskul = collect($rawLines)
                ->map(fn ($v) => trim((string) $v))
                ->filter(fn ($v) => $v !== '')
                ->unique()
                ->values()
                ->all();
            $data['daftar_ekstrakurikuler'] = !empty($cleanedEkskul) ? $cleanedEkskul : null;
        }

        $targetTahunId = (int) $request->input('tahun_ajaran_id', 0);
        if ($targetTahunId <= 0) {
            $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
            $targetTahunId = (int) ($activeYear?->id ?? 1);
        }

        if ($request->has('class_kkm') && is_array($request->class_kkm)) {
            foreach ($request->class_kkm as $cls => $kkmVal) {
                if ($kkmVal !== null && $kkmVal !== '') {
                    $hr = ClassHomeroom::firstOrNew([
                        'kelas' => $cls,
                        'tahun_ajaran_id' => $targetTahunId,
                    ]);
                    $hr->kkm_default = (float) $kkmVal;
                    $hr->save();
                }
            }
        }

        if ($request->has('mapel_kkm') && is_array($request->mapel_kkm)) {
            foreach ($request->mapel_kkm as $mapelId => $kkmVal) {
                if ($kkmVal !== null && $kkmVal !== '') {
                    MataPelajaran::where('id', $mapelId)->update(['kkm' => (float) $kkmVal]);
                }
            }
        }

        if ($request->hasFile('ttd_kepala_sekolah')) {
            if ($settings->ttd_kepala_sekolah && Storage::disk('public')->exists($settings->ttd_kepala_sekolah)) {
                Storage::disk('public')->delete($settings->ttd_kepala_sekolah);
            }
            $data['ttd_kepala_sekolah'] = $request->file('ttd_kepala_sekolah')->store('rapor/ttd', 'public');
        } elseif ($request->boolean('remove_ttd_kepala_sekolah')) {
            if ($settings->ttd_kepala_sekolah && Storage::disk('public')->exists($settings->ttd_kepala_sekolah)) {
                Storage::disk('public')->delete($settings->ttd_kepala_sekolah);
            }
            $data['ttd_kepala_sekolah'] = null;
        }

        if ($request->hasFile('stempel_sekolah')) {
            if ($settings->stempel_sekolah && Storage::disk('public')->exists($settings->stempel_sekolah)) {
                Storage::disk('public')->delete($settings->stempel_sekolah);
            }
            $data['stempel_sekolah'] = $request->file('stempel_sekolah')->store('rapor/stempel', 'public');
        } elseif ($request->boolean('remove_stempel_sekolah')) {
            if ($settings->stempel_sekolah && Storage::disk('public')->exists($settings->stempel_sekolah)) {
                Storage::disk('public')->delete($settings->stempel_sekolah);
            }
            $data['stempel_sekolah'] = null;
        }

        $settings->update($data);

        return redirect()->route('erapor.cetak.pengaturan')
            ->with('success', 'Format dokumen rapor & pengesahan kepala sekolah berhasil diperbarui.');
    }

    /**
     * Update homeroom teachers & digital signatures per class.
     */
    public function updateHomerooms(Request $request)
    {
        $request->validate([
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'homerooms' => 'array',
            'homerooms.*.kkm_default' => 'nullable|numeric|min:0|max:100',
            'homerooms.*.kkm_mapel' => 'nullable|array',
            'homerooms.*.kkm_mapel.*' => 'nullable|numeric|min:0|max:100',
            'homerooms.*.ttd_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120',
            'homerooms.*.remove_ttd' => 'nullable|boolean',
        ]);

        $tahunId = (int) $request->input('tahun_ajaran_id');
        $homeroomsInput = $request->input('homerooms', []);
        $uploadedHomeroomFiles = $request->file('homerooms', []);

        foreach ($homeroomsInput as $kelas => $row) {
            $homeroom = ClassHomeroom::firstOrNew([
                'kelas' => $kelas,
                'tahun_ajaran_id' => $tahunId,
            ]);

            $guruId = !empty($row['guru_id']) ? (int) $row['guru_id'] : null;
            $selectedGuru = $guruId ? Guru::find($guruId) : null;

            $homeroom->guru_id = $guruId;
            $homeroom->nama_wali_kelas = !empty($row['nama_wali_kelas'])
                ? trim($row['nama_wali_kelas'])
                : ($selectedGuru?->nama_lengkap ?? null);
            $homeroom->nip_wali_kelas = !empty($row['nip_wali_kelas'])
                ? trim($row['nip_wali_kelas'])
                : ($selectedGuru?->nip ?? null);

            if (array_key_exists('kkm_default', $row) && $row['kkm_default'] !== null && $row['kkm_default'] !== '') {
                $homeroom->kkm_default = (float) $row['kkm_default'];
            }

            if (isset($row['kkm_mapel']) && is_array($row['kkm_mapel'])) {
                $cleanMap = [];
                foreach ($row['kkm_mapel'] as $mId => $mVal) {
                    if ($mVal !== null && $mVal !== '') {
                        $cleanMap[$mId] = (float) $mVal;
                    }
                }
                $homeroom->kkm_mapel = !empty($cleanMap) ? $cleanMap : null;
            }

            // Read uploaded file directly from array (avoids Laravel dot-notation split bugs when $kelas contains '.')
            $ttdFile = $uploadedHomeroomFiles[$kelas]['ttd_file'] ?? null;
            if ($ttdFile && $ttdFile->isValid()) {
                if ($homeroom->ttd_wali_kelas && Storage::disk('public')->exists($homeroom->ttd_wali_kelas)) {
                    Storage::disk('public')->delete($homeroom->ttd_wali_kelas);
                }
                $homeroom->ttd_wali_kelas = $ttdFile->store('rapor/ttd/wali', 'public');
            } elseif (!empty($row['remove_ttd'])) {
                if ($homeroom->ttd_wali_kelas && Storage::disk('public')->exists($homeroom->ttd_wali_kelas)) {
                    Storage::disk('public')->delete($homeroom->ttd_wali_kelas);
                }
                $homeroom->ttd_wali_kelas = null;
            }

            $homeroom->save();
        }

        return redirect()->route('erapor.cetak.pengaturan', ['tahun_ajaran_id' => $tahunId])
            ->with('success', 'Daftar Wali Kelas, Nilai KKM Kelas, dan Tanda Tangan per rombel berhasil diperbarui.');
    }

    /**
     * Print single student formal report card (A4/F4/Letter portrait).
     */
    public function printSiswa(Request $request, Siswa $siswa)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $tahunId = (int) $request->query('tahun_ajaran_id', $siswa->tahun_ajaran_id ?? $activeYear?->id ?? 1);
        $this->resolveAllowedHomeroomClasses($tahunId, $siswa->kelas);
        $semester = $request->query('semester', 'Ganjil');
        $jenisRapor = $request->query('jenis_rapor', 'sts');
        if ($jenisRapor === 'akhir') {
            $jenisRapor = 'uas';
        }

        $preferArchive = $request->query('mode') !== 'live';
        $showQr = $request->has('show_qr') ? $request->boolean('show_qr') : null;
        $isDemo = (bool) auth()->user()?->isAkunDemo();

        $viewData = app(RaporArchiveService::class)->resolveViewDataForPrint(
            $siswa,
            $tahunId,
            $semester,
            $jenisRapor,
            preferArchive: $preferArchive,
            trackReprint: !$isDemo,
            showQr: $showQr
        );

        return view('pages.erapor.cetak-rapor-print', $viewData);
    }

    /**
     * Bulk print all students report card in a class (portrait with page-break).
     */
    public function printKelas(Request $request, $kelas)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $tahunId = (int) $request->query('tahun_ajaran_id', $activeYear?->id ?? 1);
        $this->resolveAllowedHomeroomClasses($tahunId, $kelas);
        $semester = $request->query('semester', 'Ganjil');
        $jenisRapor = $request->query('jenis_rapor', 'sts');
        if ($jenisRapor === 'akhir') {
            $jenisRapor = 'uas';
        }

        $archiveService = app(RaporArchiveService::class);
        $preferArchive = $request->query('mode') !== 'live';
        $cohortIds = $archiveService->resolveCohortStudentIds($kelas, $tahunId, $semester);
        $students = Siswa::whereIn('id', $cohortIds)
            ->orderBy('nama_lengkap', 'asc')
            ->get();

        $targetYear = TahunAjaran::find($tahunId) ?? $activeYear;
        $schoolSettings = PengaturanSekolah::first();
        $raporSettings = RaporSetting::instance();
        $homeroom = ClassHomeroom::where('kelas', $kelas)
            ->where('tahun_ajaran_id', $tahunId)
            ->with('guru')
            ->first();
        $waliKelas = $homeroom?->guru ?? Jadwal::where('kelas', $kelas)
            ->where('tahun_ajaran_id', $tahunId)
            ->with('guru')
            ->first()?->guru;
        $kepalaSekolah = User::where('role', 'kepala_sekolah')->with('guru')->first();
        $tanggalRaporFormatted = $raporSettings->tanggal_rapor
            ? $raporSettings->tanggal_rapor->translatedFormat('d F Y')
            : date('d F Y');
        $totalSiswaKelas = $students->count();
        $showKkm = (bool) ($raporSettings->show_kkm ?? false);
        $showQr = $request->has('show_qr') ? $request->boolean('show_qr') : (bool) ($raporSettings->show_qr_code ?? true);
        $rataRataKelas = null;

        $isDemo = (bool) auth()->user()?->isAkunDemo();
        $raporData = [];
        foreach ($students as $siswa) {
            $item = $archiveService->resolveViewDataForPrint(
                $siswa,
                $tahunId,
                $semester,
                $jenisRapor,
                preferArchive: $preferArchive,
                trackReprint: !$isDemo,
                showQr: $showQr
            );
            $rataRataKelas = $item['rataRataKelas'] ?? $rataRataKelas;
            $raporData[] = $item;
        }

        $hasAnyArchived = collect($raporData)->contains(fn ($r) => !empty($r['isArchived']));

        return view('pages.erapor.cetak-rapor-kelas-print', compact(
            'kelas',
            'targetYear',
            'semester',
            'jenisRapor',
            'schoolSettings',
            'raporSettings',
            'showKkm',
            'showQr',
            'hasAnyArchived',
            'homeroom',
            'tanggalRaporFormatted',
            'raporData',
            'rataRataKelas',
            'waliKelas',
            'kepalaSekolah',
            'totalSiswaKelas'
        ));
    }

    /**
     * Determine predicate letter based on score.
     */
    public static function calculatePredikat(?float $score): string
    {
        if ($score === null) {
            return '-';
        }
        if ($score >= 90) {
            return 'A';
        }
        if ($score >= 80) {
            return 'B';
        }
        if ($score >= 70) {
            return 'C';
        }
        return 'D';
    }

    /**
     * Generate Kurikulum Merdeka competence description based on TP/CP list and score.
     */
    public static function generateDeskripsi(
        string $mapelNama,
        ?float $score,
        string $predikat,
        array $cpDescriptions = [],
        ?float $kkm = null
    ): string {
        if ($score === null || $predikat === '-') {
            return "Belum ada penilaian tercatat untuk mata pelajaran {$mapelNama}.";
        }

        $cleaned = [];
        foreach ($cpDescriptions as $raw) {
            $text = trim((string) $raw);
            $text = rtrim($text, " \t\n\r\0\x0B.;");
            if ($text !== '') {
                $cleaned[] = $text;
            }
        }

        if (!empty($cleaned)) {
            $tuntasMin = $kkm !== null ? max(70.0, (float) $kkm) : 75.0;
            $sangatBaikMin = max(80.0, $tuntasMin + 5.0);

            if ($score >= $sangatBaikMin) {
                return 'Mencapai Kompetensi dengan sangat baik dalam hal ' . implode(', ', $cleaned) . '.';
            }

            if ($score >= 70.0) {
                if (count($cleaned) >= 2) {
                    $splitAt = max(1, count($cleaned) - 1);
                    $achieved = implode(', ', array_slice($cleaned, 0, $splitAt));
                    $improve = implode(', ', array_slice($cleaned, $splitAt));

                    return "Mencapai Kompetensi dengan sangat baik dalam hal {$achieved}. Perlu peningkatan dalam hal {$improve}.";
                }

                return "Mencapai Kompetensi dengan baik dalam hal {$cleaned[0]}. Perlu peningkatan dalam pendalaman materi.";
            }

            if (count($cleaned) >= 2) {
                $achieved = $cleaned[0];
                $improve = implode(', ', array_slice($cleaned, 1));

                return "Mencapai Kompetensi dalam hal {$achieved}. Perlu peningkatan dalam hal {$improve}.";
            }

            return "Perlu peningkatan dalam hal {$cleaned[0]}.";
        }

        return match ($predikat) {
            'A' => "Menunjukkan penguasaan materi {$mapelNama} yang sangat baik dan melampaui kriteria ketercapaian tujuan pembelajaran.",
            'B' => "Menunjukkan penguasaan materi {$mapelNama} yang baik dan telah mencapai tujuan pembelajaran yang ditetapkan.",
            'C' => "Cukup mampu menguasai materi {$mapelNama}, disarankan untuk terus berlatih dan memperdalam pemahaman.",
            'D' => "Perlu bimbingan dan pendampingan intensif dalam mencapai tujuan pembelajaran materi {$mapelNama}.",
            default => "Capaian pembelajaran materi {$mapelNama} memenuhi standar minimal.",
        };
    }
}
