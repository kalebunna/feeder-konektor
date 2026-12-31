<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ditulis massal oleh KelasKuliahService. */
class KelasKuliahPeserta extends Model
{
    protected $table = 'kelas_kuliah_pesertas';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['id_kelas_kuliah'];
}
