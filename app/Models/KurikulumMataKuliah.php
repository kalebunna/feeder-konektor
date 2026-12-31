<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ditulis massal oleh KurikulumService, bukan satu per satu. */
class KurikulumMataKuliah extends Model
{
    protected $table = 'kurikulum_mata_kuliahs';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['id_kurikulum'];

    protected $casts = [
        'semester' => 'integer',
        'apakah_wajib' => 'boolean',
    ];
}
