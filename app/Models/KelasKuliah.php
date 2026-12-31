<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KelasKuliah extends Model
{
    protected $table = 'kelas_kuliahs';

    protected $primaryKey = 'id_kelas_kuliah';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id_kelas_kuliah',
        'id_prodi',
        'id_semester',
        'id_matkul',
        'kode_mata_kuliah',
        'nama_mata_kuliah',
        'nama_kelas_kuliah',
        'sks',
        'jumlah_mahasiswa',
        'tanggal_mulai_efektif',
        'tanggal_akhir_efektif',
        'kapasitas',
    ];

    protected $casts = [
        'sks' => 'decimal:2',
        'jumlah_mahasiswa' => 'integer',
        'tanggal_mulai_efektif' => 'date:Y-m-d',
        'tanggal_akhir_efektif' => 'date:Y-m-d',
        'kapasitas' => 'integer',
    ];

    public function pengajar(): HasMany
    {
        return $this->hasMany(KelasKuliahPengajar::class, 'id_kelas_kuliah', 'id_kelas_kuliah');
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(KelasKuliahPeserta::class, 'id_kelas_kuliah', 'id_kelas_kuliah');
    }
}
