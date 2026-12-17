<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class RaporSetting extends Model
{
    use HasFactory;

    public const DEFAULT_EKSTRAKURIKULER = [
        'Pramuka',
        'Pencak Silat',
        'Futsal',
        'Paskibra',
        'Rohis',
        'Tahfidz',
        'PMR',
        'Basket',
        'Seni Tari',
        'Hadroh',
    ];

    protected $table = 'rapor_settings';

    protected $fillable = [
        'nama_kurikulum',
        'tipe_judul_rapor',
        'judul_rapor_sts',
        'judul_rapor_akhir',
        'show_kurikulum',
        'show_fase',
        'fase_text',
        'ukuran_kertas',
        'show_ranking',
        'show_qr_code',
        'sumber_absensi',
        'show_kkm',
        'default_kkm',
        'kota_pembagian',
        'tanggal_rapor',
        'nama_kepala_sekolah',
        'nip_kepala_sekolah',
        'ttd_kepala_sekolah',
        'stempel_sekolah',
        'header_yayasan',
        'header_sekolah',
        'daftar_ekstrakurikuler',
        'kokurikuler_kegiatan',
    ];

    protected $casts = [
        'show_kurikulum' => 'boolean',
        'show_fase' => 'boolean',
        'show_ranking' => 'boolean',
        'show_qr_code' => 'boolean',
        'show_kkm' => 'boolean',
        'default_kkm' => 'float',
        'tanggal_rapor' => 'date',
        'daftar_ekstrakurikuler' => 'array',
    ];

    /**
     * Ensure new columns exist on rapor_settings table (auto-heal for Docker containers).
     */
    protected static function ensureColumnsExist(): void
    {
        try {
            if (Schema::hasTable('rapor_settings')) {
                $missingPaper = !Schema::hasColumn('rapor_settings', 'ukuran_kertas');
                $missingRanking = !Schema::hasColumn('rapor_settings', 'show_ranking');
                $missingShowQr = !Schema::hasColumn('rapor_settings', 'show_qr_code');
                $missingSumberAbsensi = !Schema::hasColumn('rapor_settings', 'sumber_absensi');
                $missingShowKkm = !Schema::hasColumn('rapor_settings', 'show_kkm');
                $missingDefaultKkm = !Schema::hasColumn('rapor_settings', 'default_kkm');
                $missingTipeJudul = !Schema::hasColumn('rapor_settings', 'tipe_judul_rapor');
                $missingJudulSts = !Schema::hasColumn('rapor_settings', 'judul_rapor_sts');
                $missingJudulAkhir = !Schema::hasColumn('rapor_settings', 'judul_rapor_akhir');
                $missingEkskulList = !Schema::hasColumn('rapor_settings', 'daftar_ekstrakurikuler');
                $missingKokurikuler = !Schema::hasColumn('rapor_settings', 'kokurikuler_kegiatan');

                if ($missingPaper || $missingRanking || $missingShowQr || $missingSumberAbsensi || $missingShowKkm || $missingDefaultKkm || $missingTipeJudul || $missingJudulSts || $missingJudulAkhir || $missingEkskulList || $missingKokurikuler) {
                    Schema::table('rapor_settings', function (Blueprint $table) use ($missingPaper, $missingRanking, $missingShowQr, $missingSumberAbsensi, $missingShowKkm, $missingDefaultKkm, $missingTipeJudul, $missingJudulSts, $missingJudulAkhir, $missingEkskulList, $missingKokurikuler) {
                        if ($missingPaper) {
                            $table->string('ukuran_kertas', 20)->default('A4')->after('show_fase');
                        }
                        if ($missingRanking) {
                            $table->boolean('show_ranking')->default(true);
                        }
                        if ($missingShowQr) {
                            $table->boolean('show_qr_code')->default(true);
                        }
                        if ($missingSumberAbsensi) {
                            $table->string('sumber_absensi', 20)->default('smart');
                        }
                        if ($missingShowKkm) {
                            $table->boolean('show_kkm')->default(false);
                        }
                        if ($missingDefaultKkm) {
                            $table->decimal('default_kkm', 5, 2)->default(75.00);
                        }
                        if ($missingTipeJudul) {
                            $table->string('tipe_judul_rapor', 20)->default('template')->after('nama_kurikulum');
                        }
                        if ($missingJudulSts) {
                            $table->string('judul_rapor_sts', 191)->nullable()->after('tipe_judul_rapor');
                        }
                        if ($missingJudulAkhir) {
                            $table->string('judul_rapor_akhir', 191)->nullable()->after('judul_rapor_sts');
                        }
                        if ($missingEkskulList) {
                            $table->json('daftar_ekstrakurikuler')->nullable();
                        }
                        if ($missingKokurikuler) {
                            $table->string('kokurikuler_kegiatan', 150)->nullable();
                        }
                    });
                }
            }

            if (Schema::hasTable('student_sts_summaries')) {
                $missingKokurikulerSum = !Schema::hasColumn('student_sts_summaries', 'kokurikuler');
                $missingEkskulSum = !Schema::hasColumn('student_sts_summaries', 'ekstrakurikuler');
                $missingAbsensiSumber = !Schema::hasColumn('student_sts_summaries', 'absensi_sumber');
                $missingAbsensiSakit = !Schema::hasColumn('student_sts_summaries', 'absensi_sakit');
                $missingAbsensiIzin = !Schema::hasColumn('student_sts_summaries', 'absensi_izin');
                $missingAbsensiAlfa = !Schema::hasColumn('student_sts_summaries', 'absensi_alfa');
                if ($missingKokurikulerSum || $missingEkskulSum || $missingAbsensiSumber || $missingAbsensiSakit || $missingAbsensiIzin || $missingAbsensiAlfa) {
                    Schema::table('student_sts_summaries', function (Blueprint $table) use ($missingKokurikulerSum, $missingEkskulSum, $missingAbsensiSumber, $missingAbsensiSakit, $missingAbsensiIzin, $missingAbsensiAlfa) {
                        if ($missingKokurikulerSum) {
                            $table->json('kokurikuler')->nullable();
                        }
                        if ($missingEkskulSum) {
                            $table->json('ekstrakurikuler')->nullable();
                        }
                        if ($missingAbsensiSumber) {
                            $table->string('absensi_sumber', 20)->nullable();
                        }
                        if ($missingAbsensiSakit) {
                            $table->unsignedSmallInteger('absensi_sakit')->nullable();
                        }
                        if ($missingAbsensiIzin) {
                            $table->unsignedSmallInteger('absensi_izin')->nullable();
                        }
                        if ($missingAbsensiAlfa) {
                            $table->unsignedSmallInteger('absensi_alfa')->nullable();
                        }
                    });
                }
            }

            if (Schema::hasTable('mata_pelajaran')) {
                if (!Schema::hasColumn('mata_pelajaran', 'kkm')) {
                    Schema::table('mata_pelajaran', function (Blueprint $table) {
                        $table->decimal('kkm', 5, 2)->nullable()->default(75.00)->after('nama');
                    });
                }
            }
        } catch (\Throwable $e) {
            // Ignore schema inspection errors
        }
    }

    /**
     * Get or create singleton instance of RaporSetting.
     */
    public static function instance(): self
    {
        if (auth()->user()?->isAkunDemo()) {
            return self::find(1) ?? new self([
                'nama_kurikulum' => 'Kurikulum Merdeka',
                'tipe_judul_rapor' => 'template',
                'show_kurikulum' => true,
                'show_fase' => false,
                'fase_text' => 'Fase D',
                'ukuran_kertas' => 'A4',
                'show_ranking' => true,
                'sumber_absensi' => 'smart',
                'show_kkm' => false,
                'default_kkm' => 75.00,
                'kota_pembagian' => 'Bogor',
                'header_yayasan' => 'YAYASAN KELUARGA BESAR MASYARAKAT BANTEN (KKMB)',
                'header_sekolah' => 'SMP AL - MADINAH ISLAMIC CENTER',
            ]);
        }

        self::ensureColumnsExist();

        return self::firstOrCreate(
            ['id' => 1],
            [
                'nama_kurikulum' => 'Kurikulum Merdeka',
                'show_kurikulum' => true,
                'show_fase' => false, // Default is false per user requirement: "gak ada fase/d dll"
                'fase_text' => 'Fase D',
                'ukuran_kertas' => 'A4',
                'show_ranking' => true,
                'sumber_absensi' => 'smart',
                'kota_pembagian' => 'Bogor',
                'header_yayasan' => 'YAYASAN KELUARGA BESAR MASYARAKAT BANTEN (KKMB)',
                'header_sekolah' => 'SMP AL - MADINAH ISLAMIC CENTER',
            ]
        );
    }

    /**
     * Resolve effective report title based on template vs custom setting.
     */
    public function getEffectiveJudulRapor(string $jenisRapor = 'sts'): string
    {
        if ($this->tipe_judul_rapor === 'custom') {
            if ($jenisRapor === 'sts' && !empty(trim($this->judul_rapor_sts ?? ''))) {
                return trim($this->judul_rapor_sts);
            }
            if ($jenisRapor !== 'sts' && !empty(trim($this->judul_rapor_akhir ?? ''))) {
                return trim($this->judul_rapor_akhir);
            }
        }

        return ($jenisRapor === 'sts')
            ? 'LAPORAN PENILAIAN SUMATIF TENGAH SEMESTER (STS)'
            : 'LAPORAN CAPAIAN HASIL BELAJAR PESERTA DIDIK';
    }

    /**
     * Get configured extracurricular name options (with defaults).
     */
    public function getEkstrakurikulerOptions(): array
    {
        $custom = is_array($this->daftar_ekstrakurikuler) ? $this->daftar_ekstrakurikuler : [];
        $cleaned = [];
        foreach ($custom as $item) {
            $name = trim((string) $item);
            if ($name !== '' && !in_array($name, $cleaned, true)) {
                $cleaned[] = $name;
            }
        }

        return !empty($cleaned) ? $cleaned : self::DEFAULT_EKSTRAKURIKULER;
    }

    /**
     * Resolve a stored image path into a base64 data URI, returning null if missing.
     */
    public static function resolveImageDataUri(?string $storagePath): ?string
    {
        if (empty($storagePath)) {
            return null;
        }

        $raw = ltrim(str_replace('\\', '/', trim($storagePath)), '/');
        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, 'storage/')) {
            $raw = substr($raw, 8);
        }

        try {
            $disk = Storage::disk('public');
            if ($disk->exists($raw)) {
                $bytes = $disk->get($raw);
                if ($bytes !== null && $bytes !== '') {
                    $ext = strtolower(pathinfo($raw, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'jpg', 'jpeg' => 'image/jpeg',
                        'gif' => 'image/gif',
                        'webp' => 'image/webp',
                        'svg' => 'image/svg+xml',
                        default => 'image/png',
                    };
                    if (class_exists(\finfo::class)) {
                        $finfo = new \finfo(FILEINFO_MIME_TYPE);
                        $detected = $finfo->buffer($bytes);
                        if (is_string($detected) && str_starts_with($detected, 'image/')) {
                            $mime = $detected;
                        }
                    }

                    return 'data:' . $mime . ';base64,' . base64_encode($bytes);
                }
            }
        } catch (\Throwable) {
            // Fall back to direct filesystem checks
        }

        $candidates = [
            storage_path('app/public/' . $raw),
            public_path('storage/' . $raw),
            public_path($raw),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $mime = @mime_content_type($candidate) ?: 'image/png';
                $contents = @file_get_contents($candidate);
                if ($contents !== false) {
                    return 'data:' . $mime . ';base64,' . base64_encode($contents);
                }
            }
        }

        return null;
    }
}
