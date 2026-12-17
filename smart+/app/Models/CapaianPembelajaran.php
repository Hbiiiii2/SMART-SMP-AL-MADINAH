<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CapaianPembelajaran extends Model
{
    use HasFactory;

    protected $table = 'capaian_pembelajaran';

    protected $fillable = [
        'mata_pelajaran_id',
        'tahun_ajaran_id',
        'kelas',
        'semester',
        'no_cp',
        'deskripsi',
        'updated_by',
    ];

    public function mataPelajaran()
    {
        return $this->belongsTo(MataPelajaran::class, 'mata_pelajaran_id');
    }

    public function tahunAjaran()
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Fetch ordered non-empty TP/CP descriptions for a subject, academic year, class, and optional semester.
     */
    public static function forSubjectClass(
        int $mapelId,
        int $tahunId,
        string $kelas,
        ?string $semester = null
    ): array {
        $baseQuery = self::where('mata_pelajaran_id', $mapelId)
            ->where('tahun_ajaran_id', $tahunId)
            ->where('kelas', $kelas)
            ->orderBy('no_cp');

        if ($semester !== null && $semester !== '') {
            $semRows = (clone $baseQuery)->where('semester', $semester)->pluck('deskripsi');
            if ($semRows->isNotEmpty()) {
                return $semRows->map(fn ($d) => trim((string) $d))
                    ->filter(fn ($d) => $d !== '')
                    ->values()
                    ->all();
            }

            $sharedRows = (clone $baseQuery)->whereNull('semester')->pluck('deskripsi');
            if ($sharedRows->isNotEmpty()) {
                return $sharedRows->map(fn ($d) => trim((string) $d))
                    ->filter(fn ($d) => $d !== '')
                    ->values()
                    ->all();
            }
        }

        return $baseQuery->pluck('deskripsi')
            ->map(fn ($d) => trim((string) $d))
            ->filter(fn ($d) => $d !== '')
            ->values()
            ->all();
    }
}
