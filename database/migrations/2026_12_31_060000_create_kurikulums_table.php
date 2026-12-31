<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kurikulums', function (Blueprint $table) {
            $table->uuid('id_kurikulum')->primary();
            $table->uuid('id_prodi')->index();
            $table->string('nama_program_studi')->nullable();
            $table->string('nama_kurikulum');
            $table->string('id_semester', 5);
            $table->string('semester_mulai_berlaku')->nullable();
            $table->unsignedSmallInteger('jumlah_sks_lulus')->default(0);
            $table->unsignedSmallInteger('jumlah_sks_wajib')->default(0);
            $table->unsignedSmallInteger('jumlah_sks_pilihan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kurikulums');
    }
};
