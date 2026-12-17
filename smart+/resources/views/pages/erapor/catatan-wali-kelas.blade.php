@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-screen-2xl p-4 md:p-6 2xl:p-10">
    <!-- Header -->
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erapor.cetak.index', ['kelas' => $kelas, 'semester' => $semester, 'tahun_ajaran_id' => $targetYear->id]) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                    &larr; Kembali ke Cetak Rapor
                </a>
                <span class="text-xs text-gray-400">•</span>
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700 dark:bg-brand-900/30 dark:text-brand-300">
                    Wali Kelas
                </span>
                <span class="text-xs text-gray-400">•</span>
                <span class="text-xs text-gray-500 dark:text-gray-400">SMP Al Madinah</span>
            </div>
            <h2 class="mt-1 text-2xl font-bold text-gray-800 dark:text-white">Form Input Catatan Wali Kelas, Absensi, Kokurikuler &amp; Ekstrakurikuler</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Input catatan bimbingan, ketidakhadiran (manual atau otomatis SMART+), kokurikuler, dan ekstrakurikuler untuk lembar rapor resmi siswa kelas <span class="font-semibold text-brand-600 dark:text-brand-400">{{ $kelas }}</span>.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('erapor.cetak.index', ['kelas' => $kelas, 'semester' => $semester, 'tahun_ajaran_id' => $targetYear->id]) }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-700 transition">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Lihat Lembar Cetak Rapor
            </a>
        </div>
    </div>

    <!-- Success Message -->
    @if(session('success'))
        <div class="mb-6 flex items-center justify-between gap-3 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-300">
            <div class="flex items-center gap-3">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-600 text-white font-bold text-sm">✓</span>
                <p class="text-sm font-semibold">{{ session('success') }}</p>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 dark:text-emerald-400">&times;</button>
        </div>
    @endif

    <!-- Filter Card -->
    <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-white/[0.03]">
        <form method="GET" action="{{ route('erapor.cetak.catatan-wali') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <!-- Kelas -->
            <div>
                <label class="block text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-1">Rombel / Kelas</label>
                <select name="kelas" class="w-full rounded-xl border border-gray-300 p-2.5 text-sm dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                    @foreach($classes as $c)
                        <option value="{{ $c }}" {{ $kelas === $c ? 'selected' : '' }}>{{ $c }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Tahun Ajaran -->
            <div>
                <label class="block text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-1">Tahun Ajaran</label>
                <select name="tahun_ajaran_id" class="w-full rounded-xl border border-gray-300 p-2.5 text-sm dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                    @foreach($allYears as $y)
                        <option value="{{ $y->id }}" {{ $targetYear->id == $y->id ? 'selected' : '' }}>
                            {{ $y->nama }} {{ $y->is_aktif ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Semester -->
            <div>
                <label class="block text-xs font-semibold uppercase text-gray-500 dark:text-gray-400 mb-1">Semester</label>
                <select name="semester" class="w-full rounded-xl border border-gray-300 p-2.5 text-sm dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                    <option value="Ganjil" {{ $semester === 'Ganjil' ? 'selected' : '' }}>Ganjil (1)</option>
                    <option value="Genap" {{ $semester === 'Genap' ? 'selected' : '' }}>Genap (2)</option>
                </select>
            </div>

            <!-- Filter Button -->
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-xl bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-black dark:bg-brand-600 dark:hover:bg-brand-700 transition">
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Instruction & Batch Action Bar -->
    <div class="mb-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-5 rounded-2xl bg-gradient-to-r from-brand-50/80 via-purple-50/40 to-white border border-brand-100 text-brand-900 dark:from-brand-950/30 dark:via-purple-950/20 dark:to-gray-900 dark:border-brand-900/40 dark:text-brand-300">
        <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white font-bold text-lg shadow-sm">💡</span>
            <div>
                <h4 class="text-sm font-bold text-gray-900 dark:text-white">Dua Metode Pengisian Catatan Wali Kelas</h4>
                <p class="text-xs text-gray-600 dark:text-gray-300 mt-1 max-w-2xl leading-relaxed">
                    Tersedia 2 opsi otomatis untuk mempermudah wali kelas: 
                    <span class="font-semibold text-brand-700 dark:text-brand-300">1. Template Standar</span> (formula baku Kurikulum Merdeka & presensi), dan 
                    <span class="font-semibold text-purple-700 dark:text-purple-300">2. Generate via AI</span> (narasi personal, islami & menyentuh via OpenRouter). Anda juga bebas mengetik/mengedit manual.
                </p>
            </div>
        </div>
        @unless(auth()->user()?->isAkunDemo())
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button type="button" onclick="autoFillEmptyNotes()" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-gray-200 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-700 transition">
                    <svg class="h-3.5 w-3.5 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Isi Template Standar (Kosong)
                </button>
                <button type="button" id="btn_batch_ai" onclick="generateAllAiNotes()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-purple-600 text-xs font-bold text-white shadow-sm hover:bg-purple-700 dark:bg-purple-600 dark:hover:bg-purple-500 transition">
                    <span id="batch_ai_icon">✨</span>
                    <span id="batch_ai_label">Generate Semua via AI</span>
                </button>
                <button type="button" onclick="applyKokurikulerTemplateAll()" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-600 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition">
                    Isi Template Kokurikuler Semua
                </button>
            </div>
        @endunless
    </div>

    <!-- Form Input Table -->
    <form method="POST" action="{{ route('erapor.cetak.save-catatan-wali') }}" id="formCatatanWali">
        @csrf
        <input type="hidden" name="kelas" value="{{ $kelas }}">
        <input type="hidden" name="tahun_ajaran_id" value="{{ $targetYear->id }}">
        <input type="hidden" name="semester" value="{{ $semester }}">

        <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-white/[0.03]">
            @php
                $selectedAbsensiSource = old('absensi_sumber', $classAttendanceSource ?? $globalAttendanceSource ?? 'smart');
                $defaultGlobalLabel = ($globalAttendanceSource ?? 'smart') === 'manual' ? 'Input Manual di E-Rapor' : 'Otomatis dari SMART+';
            @endphp
            <div class="border-b border-gray-100 px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 dark:border-gray-800">
                <div>
                    <h3 class="text-base font-bold text-gray-800 dark:text-white">Daftar Siswa Kelas {{ $kelas }}</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Total {{ $students->count() }} siswa terdaftar.</p>
                </div>
                @unless(auth()->user()?->isAkunDemo())
                    <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Simpan Semua Data
                    </button>
                @endunless
            </div>

            <!-- Sumber Data Absensi (SMART+ vs Input Manual E-Rapor) -->
            <div class="border-b border-gray-100 bg-indigo-50/40 px-6 py-3.5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 dark:border-gray-800 dark:bg-indigo-950/20">
                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <div>
                        <div class="text-xs font-bold text-gray-800 dark:text-white">Sumber Data Absensi Rapor (Ketidakhadiran)</div>
                        <div class="text-[11px] text-gray-500 dark:text-gray-400">Default Sekolah: <span class="font-semibold">{{ $defaultGlobalLabel }}</span></div>
                    </div>
                    @unless(auth()->user()?->isAkunDemo())
                        <div class="flex flex-wrap items-center gap-2">
                            <label id="pill_absensi_smart" class="inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition {{ $selectedAbsensiSource === 'smart' ? 'border-brand-500 bg-white text-brand-700 shadow-2xs dark:bg-gray-800 dark:text-brand-300' : 'border-gray-200 bg-white/70 text-gray-600 dark:border-gray-700 dark:bg-gray-900/50 dark:text-gray-300' }}">
                                <input type="radio" name="absensi_sumber" value="smart" {{ $selectedAbsensiSource === 'smart' ? 'checked' : '' }} onchange="toggleAbsensiMode('smart')" class="h-3.5 w-3.5 text-brand-600 focus:ring-brand-500">
                                <span>Otomatis dari SMART+</span>
                            </label>
                            <label id="pill_absensi_manual" class="inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition {{ $selectedAbsensiSource === 'manual' ? 'border-brand-500 bg-white text-brand-700 shadow-2xs dark:bg-gray-800 dark:text-brand-300' : 'border-gray-200 bg-white/70 text-gray-600 dark:border-gray-700 dark:bg-gray-900/50 dark:text-gray-300' }}">
                                <input type="radio" name="absensi_sumber" value="manual" {{ $selectedAbsensiSource === 'manual' ? 'checked' : '' }} onchange="toggleAbsensiMode('manual')" class="h-3.5 w-3.5 text-brand-600 focus:ring-brand-500">
                                <span>Input Manual di E-Rapor</span>
                            </label>
                        </div>
                    @endunless
                </div>
                @unless(auth()->user()?->isAkunDemo())
                    <div id="absensi_manual_tools" class="flex flex-wrap items-center gap-2" style="{{ $selectedAbsensiSource === 'manual' ? '' : 'display: none;' }}">
                        <button type="button" onclick="copySmartAttendanceToManual()" class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:bg-gray-800 dark:text-indigo-300 dark:hover:bg-gray-700 transition">
                            Salin dari SMART+
                        </button>
                        <button type="button" onclick="resetManualAttendanceToZero()" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 transition">
                            Reset ke 0
                        </button>
                    </div>
                @endunless
            </div>

            <div class="max-w-full overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 dark:bg-gray-800/50 dark:text-gray-400 border-b border-gray-200 dark:border-gray-800">
                        <tr>
                            <th class="px-4 py-3.5 text-center w-12">No</th>
                            <th class="px-4 py-3.5 min-w-[220px]">Nama & Identitas Siswa</th>
                            <th class="px-4 py-3.5 text-center min-w-[205px]">Akademik &amp; Ketidakhadiran (S/I/A)</th>
                            <th class="px-4 py-3.5 min-w-[420px]">Catatan Wali Kelas (Rapor Resmi)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($students as $idx => $s)
                                @php
                                $sts = $stsSummaries->get($s->id);
                                $att = $attendances->get($s->id);
                                $effectiveAtt = ($effectiveAttendances ?? collect())->get($s->id);
                                $manualSakit = old('absensi_sakit.' . $s->id, $sts?->absensi_sakit ?? 0);
                                $manualIzin = old('absensi_izin.' . $s->id, $sts?->absensi_izin ?? 0);
                                $manualAlfa = old('absensi_alfa.' . $s->id, $sts?->absensi_alfa ?? 0);
                                $ekskulRows = old('ekskul.' . $s->id, is_array($sts?->ekstrakurikuler) ? $sts->ekstrakurikuler : []);
                                $kokRaw = old('kokurikuler.' . $s->id, is_array($sts?->kokurikuler) ? $sts->kokurikuler : []);
                                $kokKegiatan = trim((string) ($kokRaw['kegiatan'] ?? ($defaultKokurikulerKegiatan ?? 'Festival Bahasa')));
                                $kokRingkasan = trim((string) ($kokRaw['ringkasan'] ?? ''));
                                $kokDimensi = (isset($kokRaw['dimensi']) && is_array($kokRaw['dimensi']) && count($kokRaw['dimensi']) > 0)
                                    ? $kokRaw['dimensi']
                                    : ($defaultDimensi ?? []);
                                $rataRata = !empty($hasUasScores)
                                    ? ($sts?->uas_average_score ?? $sts?->average_score)
                                    : ($sts?->average_score ?? $sts?->uas_average_score);
                                $rank = !empty($hasUasScores)
                                    ? ($sts?->uas_rank ?? $sts?->rank)
                                    : ($sts?->rank ?? $sts?->uas_rank);

                                // Suggestion calculation
                                if ($rataRata && $rataRata >= 85) {
                                    $defaultSuggestion = "Prestasi belajar sangat memuaskan dan patut diapresiasi. Pertahankan semangat belajar, ketekunan, dan akhlak mulia dalam setiap kegiatan.";
                                } elseif ($rataRata && $rataRata >= 75) {
                                    $defaultSuggestion = "Pencapaian belajar sudah baik. Tingkatkan terus kedisiplinan dan konsistensi dalam menyelesaikan tugas-tugas akademik serta aktif di kelas.";
                                } else {
                                    $defaultSuggestion = "Tingkatkan motivasi dan waktu belajar di rumah. Jangan ragu berdiskusi dengan guru pengampu mata pelajaran jika menemui kesulitan materi.";
                                }

                                if (($effectiveAtt?->a ?? $att?->a ?? 0) >= 3) {
                                    $defaultSuggestion .= " Mohon lebih memperhatikan kehadiran di sekolah dan kurangi ketidakhadiran tanpa keterangan.";
                                }
                            @endphp
                            <tr class="hover:bg-gray-50/50 dark:hover:bg-white/[0.01] transition-colors">
                                <td class="px-4 py-3 text-center text-xs text-gray-400 font-medium align-top pt-4">
                                    {{ $idx + 1 }}
                                </td>
                                <td class="px-4 py-3 align-top pt-4">
                                    <div class="flex items-center gap-3">
                                        <div class="h-9 w-9 rounded-full bg-brand-100 text-brand-700 dark:bg-brand-900/50 dark:text-brand-300 font-bold flex items-center justify-center text-xs shrink-0">
                                            {{ strtoupper(substr($s->nama_lengkap, 0, 2)) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-gray-800 dark:text-white">
                                                {{ $s->nama_lengkap }}
                                            </div>
                                            <div class="text-xs text-gray-500 dark:text-gray-400 flex items-center gap-2">
                                                <span>NIS: {{ $s->nis ?? '-' }}</span>
                                                <span>•</span>
                                                <span>NISN: {{ $s->nisn ?? '-' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top pt-4 text-center">
                                    <div class="inline-flex flex-col items-center gap-1.5 w-full">
                                        @if($rataRata !== null)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-brand-50 text-brand-700 dark:bg-brand-900/30 dark:text-brand-300 text-xs font-bold">
                                                Nilai: {{ number_format($rataRata, 1) }}
                                                @if($rank)
                                                    <span class="text-brand-500 font-normal">#{{ $rank }}</span>
                                                @endif
                                            </span>
                                        @else
                                            <span class="text-xs text-gray-400 italic">Belum ada nilai</span>
                                        @endif

                                        <!-- Mode Otomatis SMART+ -->
                                        <div class="absensi-smart-view flex flex-col items-center gap-1 mt-0.5" style="{{ $selectedAbsensiSource === 'smart' ? '' : 'display: none;' }}">
                                            <div class="text-[11px] text-gray-500 dark:text-gray-400 flex items-center gap-1">
                                                <span title="Sakit" class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300 font-medium">S: {{ $att->s ?? 0 }}</span>
                                                <span title="Izin" class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 font-medium">I: {{ $att->i ?? 0 }}</span>
                                                <span title="Alpha" class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 font-medium">A: {{ $att->a ?? 0 }}</span>
                                            </div>
                                            <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">Otomatis SMART+</span>
                                        </div>

                                        <!-- Mode Input Manual E-Rapor -->
                                        <div class="absensi-manual-view w-full max-w-[185px] mt-0.5" style="{{ $selectedAbsensiSource === 'manual' ? '' : 'display: none;' }}">
                                            <div class="grid grid-cols-3 gap-1.5">
                                                <div>
                                                    <label class="block text-[10px] font-bold text-amber-700 dark:text-amber-300 mb-0.5">S</label>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="365"
                                                        name="absensi_sakit[{{ $s->id }}]"
                                                        value="{{ $manualSakit }}"
                                                        data-smart-val="{{ $att->s ?? 0 }}"
                                                        {{ auth()->user()?->isAkunDemo() ? 'readonly' : '' }}
                                                        class="absensi-manual-input w-full rounded-lg border border-gray-300 px-1.5 py-1 text-center text-xs font-mono font-bold text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                        title="Sakit (Manual)"
                                                    >
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-blue-700 dark:text-blue-300 mb-0.5">I</label>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="365"
                                                        name="absensi_izin[{{ $s->id }}]"
                                                        value="{{ $manualIzin }}"
                                                        data-smart-val="{{ $att->i ?? 0 }}"
                                                        {{ auth()->user()?->isAkunDemo() ? 'readonly' : '' }}
                                                        class="absensi-manual-input w-full rounded-lg border border-gray-300 px-1.5 py-1 text-center text-xs font-mono font-bold text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                        title="Izin (Manual)"
                                                    >
                                                </div>
                                                <div>
                                                    <label class="block text-[10px] font-bold text-rose-700 dark:text-rose-300 mb-0.5">A</label>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="365"
                                                        name="absensi_alfa[{{ $s->id }}]"
                                                        value="{{ $manualAlfa }}"
                                                        data-smart-val="{{ $att->a ?? 0 }}"
                                                        {{ auth()->user()?->isAkunDemo() ? 'readonly' : '' }}
                                                        class="absensi-manual-input w-full rounded-lg border border-gray-300 px-1.5 py-1 text-center text-xs font-mono font-bold text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                        title="Tanpa Keterangan / Alfa (Manual)"
                                                    >
                                                </div>
                                            </div>
                                            <div class="mt-1 text-[10px] text-gray-400 dark:text-gray-500">
                                                SMART+: S {{ $att->s ?? 0 }} · I {{ $att->i ?? 0 }} · A {{ $att->a ?? 0 }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="space-y-1.5">
                                        <textarea
                                            name="catatan[{{ $s->id }}]"
                                            id="note_{{ $s->id }}"
                                            data-suggestion="{{ $defaultSuggestion }}"
                                            rows="2"
                                            {{ auth()->user()?->isAkunDemo() ? 'readonly' : '' }}
                                            class="w-full rounded-xl border border-gray-300 p-2.5 text-xs text-gray-800 placeholder-gray-400 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 dark:bg-gray-800 dark:border-gray-700 dark:text-white dark:placeholder-gray-500"
                                            placeholder="Tuliskan catatan wali kelas untuk {{ $s->nama_lengkap }}..."
                                        >{{ old('catatan.' . $s->id, $sts?->catatan_wali_kelas) }}</textarea>

                                        @unless(auth()->user()?->isAkunDemo())
                                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <!-- Tombol 1: Template Rule Based -->
                                                    <button
                                                        type="button"
                                                        onclick="applySuggestion('{{ $s->id }}')"
                                                        title="Gunakan formula standar Kurikulum Merdeka & data presensi"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 font-semibold text-[11px] transition shadow-2xs"
                                                    >
                                                        <svg class="h-3.5 w-3.5 text-brand-600 dark:text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                        Template Standar
                                                    </button>

                                                    <!-- Tombol 2: AI OpenRouter Catatan Wali Kelas -->
                                                    <button
                                                        type="button"
                                                        id="btn_ai_{{ $s->id }}"
                                                        onclick="generateAiNote('{{ $s->id }}')"
                                                        title="Generate narasi personal dan islami via AI OpenRouter"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-purple-200 bg-purple-50 text-purple-700 hover:bg-purple-100 dark:border-purple-800/60 dark:bg-purple-950/40 dark:text-purple-300 dark:hover:bg-purple-900/50 font-bold text-[11px] transition shadow-2xs"
                                                    >
                                                        <span id="ai_icon_{{ $s->id }}">✨</span>
                                                        <span id="ai_label_{{ $s->id }}">Generate via AI</span>
                                                    </button>
                                                </div>
                                                <span class="text-[11px] text-gray-400">Maks 300 karakter</span>
                                            </div>
                                        @endunless

                                        <!-- Ekstrakurikuler & Kokurikuler (Halaman 1 & 2 Rapor UAS) -->
                                        <div class="mt-2.5 space-y-2 rounded-xl border border-gray-100 bg-gray-50/70 p-2.5 dark:border-gray-800 dark:bg-gray-900/40">
                                            <!-- Ekstrakurikuler -->
                                            <div>
                                                <div class="text-[11px] font-bold uppercase text-gray-600 dark:text-gray-300 mb-1.5">
                                                    Ekstrakurikuler (Halaman 2 Rapor UAS)
                                                </div>
                                                <datalist id="ekskul_datalist_{{ $s->id }}">
                                                    @foreach(($ekskulOptions ?? []) as $ekOpt)
                                                        <option value="{{ $ekOpt }}">
                                                    @endforeach
                                                </datalist>
                                                <div class="space-y-1.5">
                                                    @for($ei = 0; $ei < 3; $ei++)
                                                        @php
                                                            $ekRow = $ekskulRows[$ei] ?? [];
                                                            $ekNama = trim((string) ($ekRow['nama'] ?? ''));
                                                            if ($ekNama === '-') $ekNama = '';
                                                            $ekKet = trim((string) ($ekRow['keterangan'] ?? ''));
                                                            if ($ekKet === '-') $ekKet = '';
                                                        @endphp
                                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-1.5 items-center">
                                                            <input
                                                                type="text"
                                                                list="ekskul_datalist_{{ $s->id }}"
                                                                name="ekskul[{{ $s->id }}][{{ $ei }}][nama]"
                                                                value="{{ $ekNama }}"
                                                                placeholder="Nama Ekskul {{ $ei + 1 }} (misal: Pramuka)"
                                                                class="sm:col-span-4 rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                            >
                                                            <input
                                                                type="text"
                                                                name="ekskul[{{ $s->id }}][{{ $ei }}][keterangan]"
                                                                value="{{ $ekKet }}"
                                                                placeholder="Keterangan capaian ekskul..."
                                                                class="sm:col-span-8 rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs text-gray-800 dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                            >
                                                        </div>
                                                    @endfor
                                                </div>
                                            </div>

                                            <!-- Kokurikuler (Profil Lulusan) -->
                                            <details class="pt-2 border-t border-gray-200/70 dark:border-gray-800">
                                                <summary class="cursor-pointer select-none text-[11px] font-bold uppercase text-emerald-700 dark:text-emerald-400 flex items-center justify-between">
                                                    <span>Kokurikuler / Penguatan Profil Lulusan (Halaman 1 Rapor UAS)</span>
                                                    <span class="text-[10px] font-normal text-gray-500">Klik untuk buka/edit</span>
                                                </summary>
                                                <div class="mt-2 space-y-2">
                                                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                                        <div class="sm:col-span-5">
                                                            <label class="block text-[10px] font-semibold text-gray-500 mb-0.5">Nama Kegiatan</label>
                                                            <input
                                                                type="text"
                                                                name="kokurikuler[{{ $s->id }}][kegiatan]"
                                                                value="{{ $kokKegiatan }}"
                                                                placeholder="Festival Bahasa"
                                                                class="kok-kegiatan w-full rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                            >
                                                        </div>
                                                        <div class="sm:col-span-7">
                                                            <label class="block text-[10px] font-semibold text-gray-500 mb-0.5">Ringkasan Pembuka (Opsional)</label>
                                                            <input
                                                                type="text"
                                                                name="kokurikuler[{{ $s->id }}][ringkasan]"
                                                                value="{{ $kokRingkasan }}"
                                                                placeholder="Otomatis dari kegiatan jika dikosongkan"
                                                                class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                            >
                                                        </div>
                                                    </div>

                                                    <div class="space-y-1">
                                                        @foreach($kokDimensi as $di => $dim)
                                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-1.5 items-center">
                                                                <input
                                                                    type="text"
                                                                    name="kokurikuler[{{ $s->id }}][dimensi][{{ $di }}][nama]"
                                                                    value="{{ $dim['nama'] ?? '' }}"
                                                                    placeholder="Dimensi"
                                                                    class="sm:col-span-4 rounded-lg border border-gray-300 bg-white px-2 py-1 text-[11px] dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                                >
                                                                <select
                                                                    name="kokurikuler[{{ $s->id }}][dimensi][{{ $di }}][predikat]"
                                                                    class="sm:col-span-3 rounded-lg border border-gray-300 bg-white px-2 py-1 text-[11px] font-semibold dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                                >
                                                                    @php $curPred = $dim['predikat'] ?? 'berkembang'; @endphp
                                                                    <option value="mahir" {{ $curPred === 'mahir' ? 'selected' : '' }}>mahir</option>
                                                                    <option value="berkembang" {{ $curPred === 'berkembang' ? 'selected' : '' }}>berkembang</option>
                                                                    <option value="mulai berkembang" {{ $curPred === 'mulai berkembang' ? 'selected' : '' }}>mulai berkembang</option>
                                                                </select>
                                                                <input
                                                                    type="text"
                                                                    name="kokurikuler[{{ $s->id }}][dimensi][{{ $di }}][subdimensi]"
                                                                    value="{{ $dim['subdimensi'] ?? '' }}"
                                                                    placeholder="Subdimensi yang dicapai"
                                                                    class="sm:col-span-5 rounded-lg border border-gray-300 bg-white px-2 py-1 text-[11px] dark:bg-gray-800 dark:border-gray-700 dark:text-white"
                                                                >
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </details>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Tidak ada data siswa ditemukan untuk kelas {{ $kelas }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Footer Action -->
            @if($students->isNotEmpty() && !auth()->user()?->isAkunDemo())
                <div class="border-t border-gray-100 bg-gray-50/50 px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-3 dark:border-gray-800 dark:bg-white/[0.01]">
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        Pastikan seluruh catatan sudah diteliti sebelum mencetak rapor siswa.
                    </span>
                    <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Simpan Semua Catatan Wali Kelas
                    </button>
                </div>
            @endif
        </div>
    </form>
</div>

<script>
    function applySuggestion(studentId) {
        const textarea = document.getElementById('note_' + studentId);
        if (textarea) {
            textarea.value = textarea.getAttribute('data-suggestion');
            textarea.focus();
            flashHighlight(textarea);
        }
    }

    function autoFillEmptyNotes() {
        const textareas = document.querySelectorAll('textarea[name^="catatan["]');
        let filledCount = 0;
        textareas.forEach(textarea => {
            if (!textarea.value.trim()) {
                textarea.value = textarea.getAttribute('data-suggestion');
                flashHighlight(textarea);
                filledCount++;
            }
        });
        alert(filledCount + ' kolom catatan wali kelas yang kosong berhasil diisi dengan formula template standar.');
    }

    async function generateAiNote(studentId) {
        const textarea = document.getElementById('note_' + studentId);
        const btn = document.getElementById('btn_ai_' + studentId);
        const icon = document.getElementById('ai_icon_' + studentId);
        const label = document.getElementById('ai_label_' + studentId);

        if (!btn || !textarea) return;

        btn.disabled = true;
        const oldLabel = label.textContent;
        icon.textContent = '⏳';
        label.textContent = 'Menulis AI...';

        try {
            const response = await fetch("{{ route('erapor.cetak.ai-catatan-wali') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    siswa_id: studentId,
                    tahun_ajaran_id: '{{ $targetYear->id }}',
                    semester: '{{ $semester }}'
                })
            });

            const data = await response.json();
            if (data.success && data.catatan) {
                textarea.value = data.catatan;
                flashHighlight(textarea);
            } else {
                alert(data.message || 'Gagal memproses AI. Menggunakan template standar sebagai fallback.');
                applySuggestion(studentId);
            }
        } catch (error) {
            console.error('Error generating AI note:', error);
            applySuggestion(studentId);
        } finally {
            btn.disabled = false;
            icon.textContent = '✨';
            label.textContent = oldLabel;
        }
    }

    async function generateAllAiNotes() {
        const textareas = document.querySelectorAll('textarea[name^="catatan["]');
        const emptyIds = [];
        textareas.forEach(ta => {
            if (!ta.value.trim()) {
                const id = ta.id.replace('note_', '');
                if (id) emptyIds.push(id);
            }
        });

        if (emptyIds.length === 0) {
            alert('Seluruh siswa sudah memiliki catatan wali kelas.');
            return;
        }

        const batchBtn = document.getElementById('btn_batch_ai');
        const batchIcon = document.getElementById('batch_ai_icon');
        const batchLabel = document.getElementById('batch_ai_label');
        batchBtn.disabled = true;

        let processed = 0;
        for (const id of emptyIds) {
            batchIcon.textContent = '⏳';
            batchLabel.textContent = `AI: ${processed + 1}/${emptyIds.length}...`;
            await generateAiNote(id);
            processed++;
        }

        batchBtn.disabled = false;
        batchIcon.textContent = '✨';
        batchLabel.textContent = 'Generate Semua via AI';
        alert(`Selesai! Sebanyak ${processed} catatan siswa berhasil di-generate secara personal via AI.`);
    }

    function flashHighlight(element) {
        element.classList.add('ring-2', 'ring-purple-400', 'bg-purple-50/30');
        setTimeout(() => {
            element.classList.remove('ring-2', 'ring-purple-400', 'bg-purple-50/30');
        }, 1200);
    }

    function toggleAbsensiMode(mode) {
        const smartViews = document.querySelectorAll('.absensi-smart-view');
        const manualViews = document.querySelectorAll('.absensi-manual-view');
        const tools = document.getElementById('absensi_manual_tools');
        const pillSmart = document.getElementById('pill_absensi_smart');
        const pillManual = document.getElementById('pill_absensi_manual');
        const activeClass = 'inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition border-brand-500 bg-white text-brand-700 shadow-2xs dark:bg-gray-800 dark:text-brand-300';
        const idleClass = 'inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer transition border-gray-200 bg-white/70 text-gray-600 dark:border-gray-700 dark:bg-gray-900/50 dark:text-gray-300';

        smartViews.forEach(el => {
            el.style.display = (mode === 'smart') ? '' : 'none';
        });
        manualViews.forEach(el => {
            el.style.display = (mode === 'manual') ? '' : 'none';
        });
        if (tools) tools.style.display = (mode === 'manual') ? '' : 'none';
        if (pillSmart) pillSmart.className = (mode === 'smart') ? activeClass : idleClass;
        if (pillManual) pillManual.className = (mode === 'manual') ? activeClass : idleClass;
    }

    function copySmartAttendanceToManual() {
        document.querySelectorAll('.absensi-manual-input').forEach(input => {
            const smartVal = input.getAttribute('data-smart-val');
            if (smartVal !== null) {
                input.value = smartVal;
                flashHighlight(input);
            }
        });
    }

    function resetManualAttendanceToZero() {
        document.querySelectorAll('.absensi-manual-input').forEach(input => {
            input.value = 0;
            flashHighlight(input);
        });
    }

    function applyKokurikulerTemplateAll() {
        const defaultKegiatan = @json($defaultKokurikulerKegiatan ?? 'Festival Bahasa');
        document.querySelectorAll('.kok-kegiatan').forEach(el => {
            if (!el.value.trim()) {
                el.value = defaultKegiatan;
            }
        });
        document.querySelectorAll('details').forEach(d => d.open = true);
        alert('Template dimensi Profil Lulusan & kegiatan Kokurikuler siap disimpan. Jangan lupa klik Simpan Semua Catatan.');
    }
</script>
@endsection
