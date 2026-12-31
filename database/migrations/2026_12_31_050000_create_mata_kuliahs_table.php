<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Salinan mata kuliah Neo Feeder. Berbeda dari matakuliah_lokal yang diisi manual.
        Schema::create('mata_kuliahs', function (Blueprint $table) {
            $table->uuid('id_matkul')->primary();
            $table->uuid('id_prodi')->index();
            $table->string('nama_program_studi')->nullable();
            $table->string('kode_mata_kuliah');
            $table->string('nama_mata_kuliah');
            $table->string('id_jenis_mata_kuliah')->nullable();
            $table->string('nama_jenis_mata_kuliah')->nullable();
            $table->decimal('sks_mata_kuliah', 5, 2)->default(0);
            $table->decimal('sks_tatap_muka', 5, 2)->default(0);
            $table->decimal('sks_praktek', 5, 2)->default(0);
            $table->decimal('sks_praktek_lapangan', 5, 2)->default(0);
            $table->decimal('sks_simulasi', 5, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mata_kuliahs');
    }
};
