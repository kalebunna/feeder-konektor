<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kelas_kuliah_pesertas', function (Blueprint $table) {
            $table->foreignUuid('id_kelas_kuliah')->constrained('kelas_kuliahs', 'id_kelas_kuliah')->cascadeOnDelete();
            $table->uuid('id_registrasi_mahasiswa')->index();

            $table->primary(['id_kelas_kuliah', 'id_registrasi_mahasiswa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kelas_kuliah_pesertas');
    }
};
