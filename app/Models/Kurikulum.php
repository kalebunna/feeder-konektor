<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kurikulum extends Model
{
    protected $table = 'kurikulums';

    protected $primaryKey = 'id_kurikulum';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id_kurikulum',
        'id_prodi',
        'nama_program_studi',
        'nama_kurikulum',
        'id_semester',
        'semester_mulai_berlaku',
        'jumlah_sks_lulus',
        'jumlah_sks_wajib',
        'jumlah_sks_pilihan',
    ];

    protected $casts = [
        'jumlah_sks_lulus' => 'integer',
        'jumlah_sks_wajib' => 'integer',
        'jumlah_sks_pilihan' => 'integer',
    ];

    public function mataKuliah(): HasMany
    {
        return $this->hasMany(KurikulumMataKuliah::class, 'id_kurikulum', 'id_kurikulum');
    }
}
