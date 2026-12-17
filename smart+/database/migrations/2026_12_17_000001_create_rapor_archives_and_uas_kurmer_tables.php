<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('rapor_archives')) {
            Schema::create('rapor_archives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran')->cascadeOnDelete();
                $table->string('semester', 20);
                $table->string('jenis_rapor', 20);
                $table->string('kelas', 50);
                $table->string('archive_number', 100)->unique();
                $table->uuid('verification_token')->unique();
                $table->string('document_hash', 64);
                $table->unsignedSmallInteger('version')->default(1);
                $table->longText('payload');
                $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('finalized_at')->nullable();
                $table->unsignedInteger('reprint_count')->default(0);
                $table->timestamp('last_reprinted_at')->nullable();
                $table->timestamps();

                $table->unique(['siswa_id', 'tahun_ajaran_id', 'semester', 'jenis_rapor'], 'rapor_archives_unique_slot');
                $table->index(['tahun_ajaran_id', 'semester', 'kelas', 'jenis_rapor'], 'rapor_archives_period_kelas_idx');
            });
        }

        if (!Schema::hasTable('capaian_pembelajaran')) {
            Schema::create('capaian_pembelajaran', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mata_pelajaran_id')->constrained('mata_pelajaran')->cascadeOnDelete();
                $table->foreignId('tahun_ajaran_id')->constrained('tahun_ajaran')->cascadeOnDelete();
                $table->string('kelas', 50);
                $table->string('semester', 20)->nullable();
                $table->unsignedSmallInteger('no_cp')->default(1);
                $table->text('deskripsi');
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['mata_pelajaran_id', 'tahun_ajaran_id', 'kelas', 'no_cp'], 'idx_cp_mapel_ta_kelas_no');
            });
        }

        if (Schema::hasTable('student_sts_summaries')) {
            Schema::table('student_sts_summaries', function (Blueprint $table) {
                if (!Schema::hasColumn('student_sts_summaries', 'kokurikuler')) {
                    $table->json('kokurikuler')->nullable()->after('catatan_wali_kelas');
                }
                if (!Schema::hasColumn('student_sts_summaries', 'ekstrakurikuler')) {
                    $table->json('ekstrakurikuler')->nullable()->after('kokurikuler');
                }
            });
        }

        if (Schema::hasTable('rapor_settings')) {
            Schema::table('rapor_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('rapor_settings', 'show_qr_code')) {
                    $table->boolean('show_qr_code')->default(true)->after('show_ranking');
                }
                if (!Schema::hasColumn('rapor_settings', 'daftar_ekstrakurikuler')) {
                    $table->json('daftar_ekstrakurikuler')->nullable()->after('header_sekolah');
                }
                if (!Schema::hasColumn('rapor_settings', 'kokurikuler_kegiatan')) {
                    $table->string('kokurikuler_kegiatan', 150)->nullable()->after('daftar_ekstrakurikuler');
                }
            });
        }

        if (Schema::hasTable('siswa')) {
            Schema::table('siswa', function (Blueprint $table) {
                if (!Schema::hasColumn('siswa', 'nis')) {
                    $table->string('nis', 30)->nullable()->after('nisn');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('capaian_pembelajaran');
        Schema::dropIfExists('rapor_archives');

        if (Schema::hasTable('student_sts_summaries')) {
            Schema::table('student_sts_summaries', function (Blueprint $table) {
                foreach (['ekstrakurikuler', 'kokurikuler'] as $col) {
                    if (Schema::hasColumn('student_sts_summaries', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('rapor_settings')) {
            Schema::table('rapor_settings', function (Blueprint $table) {
                foreach (['kokurikuler_kegiatan', 'daftar_ekstrakurikuler', 'show_qr_code'] as $col) {
                    if (Schema::hasColumn('rapor_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('siswa') && Schema::hasColumn('siswa', 'nis')) {
            Schema::table('siswa', function (Blueprint $table) {
                $table->dropColumn('nis');
            });
        }
    }
};
