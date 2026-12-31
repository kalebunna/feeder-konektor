<?php

namespace App\Services;

use App\Models\MataKuliah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Hanya membaca Neo Feeder. */
class MataKuliahService
{
    private const SKS = ['sks_mata_kuliah', 'sks_tatap_muka', 'sks_praktek', 'sks_praktek_lapangan', 'sks_simulasi'];

    public function __construct(private FeederService $feeder) {}

    /** Menyamakan salinan dengan Neo Feeder. Salinan lama tetap utuh kalau pembacaan gagal. */
    public function segarkan(): int
    {
        $data = [];
        foreach ($this->feeder->semua('GetListMataKuliah', 'id_matkul') as $baris) {
            $baris = $this->rapikan($baris);
            if (isset($data[$baris['id_matkul']])) {
                throw new RuntimeException('Neo Feeder mengirim mata kuliah ganda.');
            }
            $data[$baris['id_matkul']] = $baris;
        }

        if ($data === []) {
            throw new RuntimeException('Neo Feeder mengirim daftar mata kuliah kosong.');
        }

        DB::transaction(function () use ($data): void {
            foreach (array_chunk($data, 500) as $bagian) {
                MataKuliah::upsert($bagian, ['id_matkul']);
            }
            MataKuliah::pluck('id_matkul')->diff(array_keys($data))->chunk(500)
                ->each(fn ($hilang) => MataKuliah::whereIn('id_matkul', $hilang)->delete());
        });

        return count($data);
    }

    /** @return array<string, string|null> */
    private function rapikan(array $baris): array
    {
        $teks = fn (string $kolom) => trim((string) ($baris[$kolom] ?? '')) ?: null;
        $data = [
            'id_matkul' => strtolower((string) $teks('id_matkul')),
            'id_prodi' => strtolower((string) $teks('id_prodi')),
            'nama_program_studi' => $teks('nama_program_studi'),
            'kode_mata_kuliah' => $teks('kode_mata_kuliah'),
            'nama_mata_kuliah' => $teks('nama_mata_kuliah'),
            'id_jenis_mata_kuliah' => $teks('id_jenis_mata_kuliah'),
            'nama_jenis_mata_kuliah' => $teks('nama_jenis_mata_kuliah'),
        ];
        foreach (self::SKS as $kolom) {
            $data[$kolom] = $teks($kolom) ?? '0';
        }
        if (! Str::isUuid($data['id_matkul']) || ! Str::isUuid($data['id_prodi'])
            || $data['kode_mata_kuliah'] === null || $data['nama_mata_kuliah'] === null
            || array_filter(self::SKS, fn (string $kolom) => ! is_numeric($data[$kolom]))) {
            throw new RuntimeException('Data mata kuliah dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }
}
