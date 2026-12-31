<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PeriodePerkuliahan extends Model
{
    use HasUuids;

    protected $fillable = [
        'id_prodi',
        'id_semester',
        'nama_program_studi',
        'nama_semester',
        'tanggal_awal_perkuliahan',
        'tanggal_akhir_perkuliahan',
        'jumlah_minggu_pertemuan',
    ];

    protected $casts = [
        'tanggal_awal_perkuliahan' => 'date:Y-m-d',
        'tanggal_akhir_perkuliahan' => 'date:Y-m-d',
        'jumlah_minggu_pertemuan' => 'integer',
    ];
}
