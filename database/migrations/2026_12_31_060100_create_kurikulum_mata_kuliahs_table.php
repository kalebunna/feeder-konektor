<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kurikulum_mata_kuliahs', function (Blueprint $table) {
            $table->foreignUuid('id_kurikulum')->constrained('kurikulums', 'id_kurikulum')->cascadeOnDelete();
            $table->uuid('id_matkul')->index();
            $table->unsignedTinyInteger('semester');
            $table->boolean('apakah_wajib');

            $table->primary(['id_kurikulum', 'id_matkul']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kurikulum_mata_kuliahs');
    }
};
