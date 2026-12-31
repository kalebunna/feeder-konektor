<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kelas_kuliahs', function (Blueprint $table) {
            $table->uuid('id_kelas_kuliah')->primary();
            $table->uuid('id_prodi');
            $table->string('id_semester', 5)->index();
            $table->uuid('id_matkul');
            $table->string('kode_mata_kuliah')->nullable();
            $table->string('nama_mata_kuliah')->nullable();
            $table->string('nama_kelas_kuliah');
            $table->decimal('sks', 5, 2)->default(0);
            $table->unsignedInteger('jumlah_mahasiswa')->default(0);
            $table->date('tanggal_mulai_efektif')->nullable();
            $table->date('tanggal_akhir_efektif')->nullable();
            $table->unsignedInteger('kapasitas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kelas_kuliahs');
    }
};
