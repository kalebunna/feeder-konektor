<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MataKuliah extends Model
{
    protected $table = 'mata_kuliahs';

    protected $primaryKey = 'id_matkul';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id_matkul',
        'id_prodi',
        'nama_program_studi',
        'kode_mata_kuliah',
        'nama_mata_kuliah',
        'id_jenis_mata_kuliah',
        'nama_jenis_mata_kuliah',
        'sks_mata_kuliah',
        'sks_tatap_muka',
        'sks_praktek',
        'sks_praktek_lapangan',
        'sks_simulasi',
    ];

    protected $casts = [
        'sks_mata_kuliah' => 'decimal:2',
        'sks_tatap_muka' => 'decimal:2',
        'sks_praktek' => 'decimal:2',
        'sks_praktek_lapangan' => 'decimal:2',
        'sks_simulasi' => 'decimal:2',
    ];
}
