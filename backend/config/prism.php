<?php

// Konfigurasi khusus PRISM (PRD bagian 12.5). Nilai dapat diubah lewat .env.
return [

    // Masa berlaku akses unduh sejak dataset tersedia bagi divisi (BR-050)
    'masa_berlaku_hari' => (int) env('PRISM_MASA_BERLAKU_HARI', 7),

    // Batas file unggahan dataset (BR-035; v3: file bulanan berisi puluhan sheet → 100 MB)
    'maks_ukuran_unggah_kb' => (int) env('PRISM_MAKS_UNGGAH_KB', 102400),
    'maks_baris' => (int) env('PRISM_MAKS_BARIS', 20000),
    'maks_kolom' => (int) env('PRISM_MAKS_KOLOM', 300),

    // Jumlah baris yang dibaca & disimpan per putaran saat impor (FR-042)
    'chunk_impor' => (int) env('PRISM_CHUNK_IMPOR', 500),

    // v3: file sebesar ini atau lebih diimpor di latar belakang oleh queue worker (KB), dengan
    // progres yang bisa dipantau. Hanya berlaku bila QUEUE_CONNECTION bukan "sync".
    'impor_latar_mulai_kb' => (int) env('PRISM_IMPOR_LATAR_KB', 1024),
    // Batas waktu satu impor latar (detik). retry_after queue harus lebih besar dari ini.
    'impor_batas_detik' => (int) env('PRISM_IMPOR_BATAS_DETIK', 1800),

    // Batas unduhan per user per menit (BR-059)
    'rate_limit_unduh_per_menit' => (int) env('PRISM_RATE_UNDUH', 10),

    // Zona waktu untuk tampilan & nama file; penyimpanan tetap UTC (A-19)
    'zona_waktu_tampilan' => env('PRISM_ZONA_WAKTU_TAMPILAN', 'Asia/Jakarta'),

    // ---- Addendum v2 (docs/PRD.md Bagian 37) ----

    // FR-112: dataset yang diunggah Admin A hanya boleh diterbitkan Admin B (butuh ≥ 2 Admin HR aktif)
    'pemisahan_tugas' => (bool) env('PRISM_PEMISAHAN_TUGAS', false),

    // FR-113: isi baris dataset dimusnahkan setelah N bulan sejak periode. 0 = tidak pernah.
    'retensi_bulan' => (int) env('PRISM_RETENSI_BULAN', 0),
    'retensi_notifikasi_hari' => (int) env('PRISM_RETENSI_NOTIFIKASI_HARI', 90),

    // FR-110: ambang temuan kualitas data (persen)
    'kualitas' => [
        'perubahan_baris_peringatan' => (float) env('PRISM_KUALITAS_BARIS_PERINGATAN', 10),
        'perubahan_baris_kritis' => (float) env('PRISM_KUALITAS_BARIS_KRITIS', 20),
        'nip_hilang_kritis' => (float) env('PRISM_KUALITAS_NIP_HILANG_KRITIS', 10),
        'keterisian_turun_peringatan' => (float) env('PRISM_KUALITAS_KETERISIAN_PERINGATAN', 30),
        'keterisian_turun_kritis' => (float) env('PRISM_KUALITAS_KETERISIAN_KRITIS', 60),
        'pola_sensitif_minimal' => (float) env('PRISM_KUALITAS_POLA_MINIMAL', 30),
    ],

    // FR-153: ringkasan agregat — kelompok dengan anggota < ambang tidak ditampilkan angkanya
    'ambang_sel_kecil' => (int) env('PRISM_AMBANG_SEL_KECIL', 5),

    // FR-161: anomali unduhan
    'anomali' => [
        'lonjakan_per_jam' => (int) env('PRISM_ANOMALI_LONJAKAN', 5),
        'jam_kerja_mulai' => (int) env('PRISM_JAM_KERJA_MULAI', 6),
        'jam_kerja_selesai' => (int) env('PRISM_JAM_KERJA_SELESAI', 20),
        'jam_setelah_reset' => (int) env('PRISM_ANOMALI_JAM_SETELAH_RESET', 24),
    ],

    // FR-141: pengingat akses yang akan berakhir (jam sebelum berlaku_sampai)
    'pengingat_berakhir_jam' => (int) env('PRISM_PENGINGAT_BERAKHIR_JAM', 48),

];
