<?php

use App\Http\Controllers\Api\DosenApiController;
use App\Http\Controllers\Api\JurusanApiController;
use App\Http\Controllers\Api\KelasKuliahApiController;
use App\Http\Controllers\Api\KurikulumApiController;
use App\Http\Controllers\Api\MahasiswaApiController;
use App\Http\Controllers\Api\MataKuliahApiController;
use App\Http\Controllers\Api\NilaiApiController;
use App\Http\Controllers\Api\PeriodePerkuliahanApiController;
use App\Http\Controllers\Api\ProfilPTApiController;
use App\Http\Controllers\Api\SemesterApiController;
use App\Http\Controllers\Api\SkalaNilaiApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API Version 1 - Terproteksi Laravel Sanctum & Rate Limiting (Maks 60 req/menit)
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('v1')->group(function () {
    // 1. Data Semester (Langsung semua)
    Route::get('/semesters', [SemesterApiController::class, 'index'])->name('api.v1.semesters.index');

    // Periode perkuliahan per prodi (segarkan=1 membaca ulang Feeder). PUT menulis ke Neo Feeder.
    Route::get('/periode-perkuliahan', [PeriodePerkuliahanApiController::class, 'index'])->name('api.v1.periode-perkuliahan.index');
    Route::put('/periode-perkuliahan/{prodi}/{semester}', [PeriodePerkuliahanApiController::class, 'kirim'])
        ->whereUuid('prodi')->where('semester', '[0-9]{5}')->middleware(CheckAbilities::class.':periode-perkuliahan:kirim')
        ->name('api.v1.periode-perkuliahan.kirim');

    // 2. Data Jurusan / Program Studi (Langsung semua dengan ID Neo Feeder)
    Route::get('/jurusans', [JurusanApiController::class, 'index'])->name('api.v1.jurusans.index');

    Route::get('/profil-pt', [ProfilPTApiController::class, 'index'])->name('api.v1.profil-pt.index');
    Route::get('/dosen', [DosenApiController::class, 'index'])->name('api.v1.dosen.index');

    // Mata kuliah (segarkan=1 membaca ulang Feeder). Tidak ada pengiriman ke Feeder.
    Route::get('/mata-kuliah', [MataKuliahApiController::class, 'index'])->name('api.v1.mata-kuliah.index');

    // Skala nilai per prodi (segarkan=1 membaca ulang Feeder). Tidak ada pengiriman ke Feeder.
    Route::get('/skala-nilai', [SkalaNilaiApiController::class, 'index'])->name('api.v1.skala-nilai.index');

    // Kurikulum beserta mata kuliah tiap semester (segarkan=1 membaca ulang Feeder).
    Route::get('/kurikulum', [KurikulumApiController::class, 'index'])->name('api.v1.kurikulum.index');

    // Kelas kuliah satu semester beserta pengajarnya (wajib semester; segarkan=1 membaca ulang Feeder).
    Route::get('/kelas-kuliah', [KelasKuliahApiController::class, 'index'])->name('api.v1.kelas-kuliah.index');
    // POST dan PUT menulis ke Neo Feeder.
    Route::post('/kelas-kuliah', [KelasKuliahApiController::class, 'buka'])
        ->middleware(CheckAbilities::class.':kelas-kuliah:kirim')->name('api.v1.kelas-kuliah.buka');
    Route::put('/kelas-kuliah/{kelas}/peserta', [KelasKuliahApiController::class, 'peserta'])->whereUuid('kelas')
        ->middleware(CheckAbilities::class.':peserta-kelas:kirim')->name('api.v1.kelas-kuliah.peserta');
    Route::put('/kelas-kuliah/{kelas}', [KelasKuliahApiController::class, 'kirim'])->whereUuid('kelas')
        ->middleware(CheckAbilities::class.':kelas-kuliah:kirim')->name('api.v1.kelas-kuliah.kirim');

    // 3. Data Mahasiswa per registrasi, berhalaman (opsional: id_prodi, angkatan, updated_since, page, per_page)
    Route::get('/mahasiswa', [MahasiswaApiController::class, 'index'])->name('api.v1.mahasiswa.index');
    // Per orang: biodata + seluruh registrasi. ringkas=1 hanya mengirim sidik data untuk pembandingan.
    Route::get('/mahasiswa/batch', [MahasiswaApiController::class, 'batch'])->name('api.v1.mahasiswa.batch');
    Route::get('/mahasiswa/{id_mahasiswa}/biodata', [MahasiswaApiController::class, 'biodata'])->name('api.v1.mahasiswa.biodata');

    // Referensi Feeder untuk form perbaikan biodata
    Route::get('/referensi', [\App\Http\Controllers\Api\ReferensiApiController::class, 'index'])->name('api.v1.referensi.index');
    Route::get('/referensi/wilayah', [\App\Http\Controllers\Api\ReferensiApiController::class, 'wilayah'])->name('api.v1.referensi.wilayah');

    // 4. Data Nilai Perkuliahan Mahasiswa (Wajib parameter id_prodi & id_semester)
    Route::get('/nilai-perkuliahan', [NilaiApiController::class, 'index'])->name('api.v1.nilai.index');
});
