<?php

use App\Http\Controllers\Api\JurusanApiController;
use App\Http\Controllers\Api\MahasiswaApiController;
use App\Http\Controllers\Api\NilaiApiController;
use App\Http\Controllers\Api\SemesterApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API Version 1 - Terproteksi Laravel Sanctum & Rate Limiting (Maks 60 req/menit)
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('v1')->group(function () {
    // 1. Data Semester (Langsung semua)
    Route::get('/semesters', [SemesterApiController::class, 'index'])->name('api.v1.semesters.index');

    // 2. Data Jurusan / Program Studi (Langsung semua dengan ID Neo Feeder)
    Route::get('/jurusans', [JurusanApiController::class, 'index'])->name('api.v1.jurusans.index');

    // 3. Data Mahasiswa per registrasi, berhalaman (opsional: id_prodi, angkatan, updated_since, page, per_page)
    Route::get('/mahasiswa', [MahasiswaApiController::class, 'index'])->name('api.v1.mahasiswa.index');
    Route::get('/mahasiswa/{id_mahasiswa}/biodata', [MahasiswaApiController::class, 'biodata'])->name('api.v1.mahasiswa.biodata');

    // Referensi Feeder untuk form perbaikan biodata
    Route::get('/referensi', [\App\Http\Controllers\Api\ReferensiApiController::class, 'index'])->name('api.v1.referensi.index');
    Route::get('/referensi/wilayah', [\App\Http\Controllers\Api\ReferensiApiController::class, 'wilayah'])->name('api.v1.referensi.wilayah');

    // 4. Data Nilai Perkuliahan Mahasiswa (Wajib parameter id_prodi & id_semester)
    Route::get('/nilai-perkuliahan', [NilaiApiController::class, 'index'])->name('api.v1.nilai.index');
});
