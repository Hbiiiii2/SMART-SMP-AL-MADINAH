<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rapor_settings')) {
            Schema::table('rapor_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('rapor_settings', 'sumber_absensi')) {
                    $table->string('sumber_absensi', 20)->default('smart')->after('show_qr_code');
                }
            });
        }

        if (Schema::hasTable('student_sts_summaries')) {
            Schema::table('student_sts_summaries', function (Blueprint $table) {
                if (!Schema::hasColumn('student_sts_summaries', 'absensi_sumber')) {
                    $table->string('absensi_sumber', 20)->nullable()->after('ekstrakurikuler');
                }
                if (!Schema::hasColumn('student_sts_summaries', 'absensi_sakit')) {
                    $table->unsignedSmallInteger('absensi_sakit')->nullable()->after('absensi_sumber');
                }
                if (!Schema::hasColumn('student_sts_summaries', 'absensi_izin')) {
                    $table->unsignedSmallInteger('absensi_izin')->nullable()->after('absensi_sakit');
                }
                if (!Schema::hasColumn('student_sts_summaries', 'absensi_alfa')) {
                    $table->unsignedSmallInteger('absensi_alfa')->nullable()->after('absensi_izin');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rapor_settings') && Schema::hasColumn('rapor_settings', 'sumber_absensi')) {
            Schema::table('rapor_settings', function (Blueprint $table) {
                $table->dropColumn('sumber_absensi');
            });
        }

        if (Schema::hasTable('student_sts_summaries')) {
            Schema::table('student_sts_summaries', function (Blueprint $table) {
                foreach (['absensi_sumber', 'absensi_sakit', 'absensi_izin', 'absensi_alfa'] as $col) {
                    if (Schema::hasColumn('student_sts_summaries', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
