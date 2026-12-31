<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kelas_kuliah_pengajars', function (Blueprint $table) {
            $table->uuid('id_aktivitas_mengajar')->primary();
            $table->foreignUuid('id_kelas_kuliah')->index()->constrained('kelas_kuliahs', 'id_kelas_kuliah')->cascadeOnDelete();
            $table->uuid('id_dosen');
            $table->string('nama_dosen')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kelas_kuliah_pengajars');
    }
};
