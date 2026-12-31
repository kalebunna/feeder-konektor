<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ditulis massal oleh KelasKuliahService. */
class KelasKuliahPengajar extends Model
{
    protected $table = 'kelas_kuliah_pengajars';

    protected $primaryKey = 'id_aktivitas_mengajar';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['id_kelas_kuliah'];
}
