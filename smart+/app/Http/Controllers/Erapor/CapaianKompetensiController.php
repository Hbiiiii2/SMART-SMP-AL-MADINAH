<?php

namespace App\Http\Controllers\Erapor;

use App\Http\Controllers\Controller;
use App\Models\CapaianPembelajaran;
use App\Models\MataPelajaran;
use App\Models\RaporSetting;
use App\Models\Siswa;
use App\Models\SubjectGradeSummary;
use App\Models\TahunAjaran;
use App\Services\GradingCalculationService;
use App\Services\RaporArchiveService;
use Illuminate\Http\Request;

class CapaianKompetensiController extends Controller
{
    /**
     * Extract normalized grade level prefix (7/8/9) from class name.
     */
    protected function resolveGradeLevel(string $kelas): string
    {
        $clean = strtoupper(trim($kelas));
        if (preg_match('/^(IX|9)\b/i', $clean)) {
            return '9';
        }
        if (preg_match('/^(VIII|8)\b/i', $clean)) {
            return '8';
        }
        if (preg_match('/^(VII|7)\b/i', $clean)) {
            return '7';
        }
        if (preg_match('/^(\d+)/', $clean, $m)) {
            return $m[1];
        }
        return '';
    }

    /**
     * Display interface for subject teachers to input Master TP/CP and student competence descriptions.
     */
    public function index(Request $request)
    {
        $activeYear = TahunAjaran::where('is_aktif', true)->first() ?? TahunAjaran::first();
        $allYears = TahunAjaran::orderBy('id', 'desc')->get();
        $subjects = MataPelajaran::orderBy('nama', 'asc')->get();
        $classes = Siswa::select('kelas')->distinct()->whereNotNull('kelas')->orderBy('kelas')->pluck('kelas');

        $mapelId = (int) $request->query('mata_pelajaran_id', $subjects->first()?->id ?? 1);
        $kelas = (string) $request->query('kelas', $classes->first() ?? '7-A');
        $tahunId = (int) $request->query('tahun_ajaran_id', $activeYear?->id ?? 1);
        $semester = (string) $request->query('semester', 'Ganjil');

        $targetYear = TahunAjaran::find($tahunId) ?? $activeYear;
        $targetMapel = MataPelajaran::find($mapelId) ?? $subjects->first();

        $students = Siswa::where('kelas', $kelas)
            ->orderBy('nama_lengkap', 'asc')
            ->get();

        $summaries = $targetMapel
            ? SubjectGradeSummary::whereIn('siswa_id', $students->pluck('id'))
                ->where('mata_pelajaran_id', $targetMapel->id)
                ->where('tahun_ajaran_id', $tahunId)
                ->where('semester', $semester)
                ->get()
                ->keyBy('siswa_id')
            : collect();

        $masterCps = ($targetMapel && $kelas !== '')
            ? CapaianPembelajaran::where('mata_pelajaran_id', $targetMapel->id)
                ->where('tahun_ajaran_id', $tahunId)
                ->where('kelas', $kelas)
                ->where(function ($q) use ($semester) {
                    $q->where('semester', $semester)->orWhereNull('semester');
                })
                ->orderBy('no_cp')
                ->get()
            : collect();

        $masterCpTexts = $masterCps->pluck('deskripsi')
            ->map(fn ($d) => trim((string) $d))
            ->filter(fn ($d) => $d !== '')
            ->values()
            ->all();

        return view('pages.erapor.capaian-kompetensi', compact(
            'subjects',
            'targetMapel',
            'classes',
            'kelas',
            'allYears',
            'targetYear',
            'semester',
            'students',
            'summaries',
            'masterCps',
            'masterCpTexts'
        ));
    }

    /**
     * Save Master Tujuan Pembelajaran (TP) / Capaian Pembelajaran per subject & class,
     * and propagate Kurikulum Merdeka descriptions to student summaries & active archives.
     */
    public function saveMasterCp(Request $request)
    {
        $request->validate([
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'kelas' => 'required|string|max:50',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|string|max:20',
            'cp_items' => 'nullable|array',
            'cp_items.*' => 'nullable|string|max:1000',
            'apply_same_tingkat' => 'nullable|boolean',
        ]);

        $mapelId = (int) $request->input('mata_pelajaran_id');
        $kelas = (string) $request->input('kelas');
        $tahunId = (int) $request->input('tahun_ajaran_id');
        $semester = (string) $request->input('semester', 'Ganjil');

        $mapel = MataPelajaran::findOrFail($mapelId);
        $defaultKkm = (float) ($mapel->kkm ?? RaporSetting::instance()->default_kkm ?? 75);

        $cleanedCps = collect($request->input('cp_items', []))
            ->map(fn ($text) => trim((string) $text))
            ->filter(fn ($text) => $text !== '')
            ->values()
            ->all();

        $targetClasses = [$kelas];
        if ($request->boolean('apply_same_tingkat')) {
            $baseLevel = $this->resolveGradeLevel($kelas);
            if ($baseLevel !== '') {
                $allClasses = Siswa::select('kelas')->distinct()->whereNotNull('kelas')->pluck('kelas');
                foreach ($allClasses as $cand) {
                    if ($this->resolveGradeLevel((string) $cand) === $baseLevel && !in_array($cand, $targetClasses, true)) {
                        $targetClasses[] = (string) $cand;
                    }
                }
            }
        }

        $gradingService = app(GradingCalculationService::class);
        $archiveService = app(RaporArchiveService::class);

        foreach ($targetClasses as $targetCls) {
            CapaianPembelajaran::where('mata_pelajaran_id', $mapelId)
                ->where('tahun_ajaran_id', $tahunId)
                ->where('kelas', $targetCls)
                ->where(function ($q) use ($semester) {
                    $q->where('semester', $semester)->orWhereNull('semester');
                })
                ->delete();

            foreach ($cleanedCps as $idx => $deskripsi) {
                CapaianPembelajaran::create([
                    'mata_pelajaran_id' => $mapelId,
                    'tahun_ajaran_id' => $tahunId,
                    'kelas' => $targetCls,
                    'semester' => $semester,
                    'no_cp' => $idx + 1,
                    'deskripsi' => $deskripsi,
                    'updated_by' => auth()->id(),
                ]);
            }

            if (empty($cleanedCps)) {
                continue;
            }

            $students = Siswa::where('kelas', $targetCls)->get();
            if ($students->isEmpty()) {
                continue;
            }

            $summaries = SubjectGradeSummary::whereIn('siswa_id', $students->pluck('id'))
                ->where('mata_pelajaran_id', $mapelId)
                ->where('tahun_ajaran_id', $tahunId)
                ->where('semester', $semester)
                ->get();

            $updatedIds = [];
            foreach ($summaries as $sum) {
                $formatif = $gradingService->calculateFormatifAverage([
                    $sum->uh_avg,
                    $sum->tugas_avg,
                    $sum->praktek_avg,
                    $sum->projek_avg,
                    $sum->portofolio_avg,
                ], 1);

                $score = $sum->final_score ?? $sum->sts_score ?? $formatif;
                if ($score === null) {
                    continue;
                }

                $predikat = CetakRaporController::calculatePredikat((float) $score);
                $sum->kelas = $targetCls;
                $sum->capaian_kompetensi = CetakRaporController::generateDeskripsi(
                    $mapel->nama,
                    (float) $score,
                    $predikat,
                    $cleanedCps,
                    $defaultKkm
                );
                $sum->save();
                $updatedIds[] = $sum->siswa_id;
            }

            if (!empty($updatedIds)) {
                $archiveService->syncActiveArchivesForStudents($tahunId, $semester, collect($updatedIds));
            }
        }

        $msg = empty($cleanedCps)
            ? 'Master Tujuan Pembelajaran (TP) dikosongkan untuk mata pelajaran ini.'
            : 'Master Tujuan Pembelajaran (TP) berhasil disimpan dan narasi capaian kompetensi siswa telah diperbarui.';

        return redirect()->route('erapor.capaian.index', [
            'mata_pelajaran_id' => $mapelId,
            'kelas' => $kelas,
            'tahun_ajaran_id' => $tahunId,
            'semester' => $semester,
        ])->with('success', $msg);
    }

    /**
     * Save competence descriptions per student for a specific subject.
     */
    public function save(Request $request)
    {
        $request->validate([
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'kelas' => 'required|string',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|string',
            'capaian' => 'array',
        ]);

        $mapelId = (int) $request->input('mata_pelajaran_id');
        $kelas = (string) $request->input('kelas');
        $tahunId = (int) $request->input('tahun_ajaran_id');
        $semester = (string) $request->input('semester');
        $capaianList = $request->input('capaian', []);

        $updatedIds = [];
        foreach ($capaianList as $siswaId => $text) {
            $sid = (int) $siswaId;
            SubjectGradeSummary::updateOrCreate(
                [
                    'siswa_id' => $sid,
                    'mata_pelajaran_id' => $mapelId,
                    'tahun_ajaran_id' => $tahunId,
                    'semester' => $semester,
                ],
                [
                    'kelas' => $kelas,
                    'capaian_kompetensi' => trim((string) $text),
                ]
            );
            $updatedIds[] = $sid;
        }

        app(RaporArchiveService::class)->syncActiveArchivesForStudents($tahunId, $semester, collect($updatedIds));

        return redirect()->route('erapor.capaian.index', [
            'mata_pelajaran_id' => $mapelId,
            'kelas' => $kelas,
            'tahun_ajaran_id' => $tahunId,
            'semester' => $semester,
        ])->with('success', 'Deskripsi Capaian Kompetensi berhasil disimpan dan siap dicetak pada Rapor.');
    }

    /**
     * Auto-generate Kurikulum Merdeka competence descriptors for all students in the class based on their scores & TP list.
     */
    public function autoGenerate(Request $request)
    {
        $request->validate([
            'mata_pelajaran_id' => 'required|exists:mata_pelajaran,id',
            'kelas' => 'required|string',
            'tahun_ajaran_id' => 'required|exists:tahun_ajaran,id',
            'semester' => 'required|string',
        ]);

        $mapelId = (int) $request->input('mata_pelajaran_id');
        $kelas = (string) $request->input('kelas');
        $tahunId = (int) $request->input('tahun_ajaran_id');
        $semester = (string) $request->input('semester');

        $mapel = MataPelajaran::findOrFail($mapelId);
        $defaultKkm = (float) ($mapel->kkm ?? RaporSetting::instance()->default_kkm ?? 75);
        $students = Siswa::where('kelas', $kelas)->get();
        $gradingService = app(GradingCalculationService::class);
        $masterCpTexts = CapaianPembelajaran::forSubjectClass($mapelId, $tahunId, $kelas, $semester);

        foreach ($students as $siswa) {
            $sum = SubjectGradeSummary::firstOrNew([
                'siswa_id' => $siswa->id,
                'mata_pelajaran_id' => $mapelId,
                'tahun_ajaran_id' => $tahunId,
                'semester' => $semester,
            ]);

            $formatif = $gradingService->calculateFormatifAverage([
                $sum->uh_avg,
                $sum->tugas_avg,
                $sum->praktek_avg,
                $sum->projek_avg,
                $sum->portofolio_avg,
            ], 1);

            $score = $sum->final_score ?? $sum->sts_score ?? $formatif;
            $predikat = CetakRaporController::calculatePredikat($score);
            $sum->kelas = $kelas;
            $sum->capaian_kompetensi = CetakRaporController::generateDeskripsi(
                $mapel->nama,
                $score,
                $predikat,
                $masterCpTexts,
                $defaultKkm
            );
            $sum->save();
        }

        app(RaporArchiveService::class)->syncActiveArchivesForStudents($tahunId, $semester, $students->pluck('id'));

        return redirect()->route('erapor.capaian.index', [
            'mata_pelajaran_id' => $mapelId,
            'kelas' => $kelas,
            'tahun_ajaran_id' => $tahunId,
            'semester' => $semester,
        ])->with('success', 'Seluruh Capaian Kompetensi Kurikulum Merdeka berhasil digenerate otomatis.');
    }
}
