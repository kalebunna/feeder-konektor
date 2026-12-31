<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periode_perkuliahans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('id_prodi');
            $table->string('id_semester', 5);
            $table->string('nama_program_studi')->nullable();
            $table->string('nama_semester')->nullable();
            $table->date('tanggal_awal_perkuliahan');
            $table->date('tanggal_akhir_perkuliahan');
            $table->unsignedSmallInteger('jumlah_minggu_pertemuan')->default(0);
            $table->timestamps();

            $table->unique(['id_semester', 'id_prodi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periode_perkuliahans');
    }
};
