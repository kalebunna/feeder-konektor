<?php

namespace App\Services;

use App\Models\Kurikulum;
use App\Models\KurikulumMataKuliah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Hanya membaca Neo Feeder. */
class KurikulumService
{
    private const SKS = ['jumlah_sks_lulus', 'jumlah_sks_wajib', 'jumlah_sks_pilihan'];

    public function __construct(private FeederService $feeder) {}

    /** Menyamakan salinan dengan Neo Feeder. Salinan lama tetap utuh kalau pembacaan gagal. */
    public function segarkan(): int
    {
        $kurikulum = [];
        foreach ($this->feeder->semua('GetListKurikulum', 'id_kurikulum') as $baris) {
            $baris = $this->rapikan($baris);
            if (isset($kurikulum[$baris['id_kurikulum']])) {
                throw new RuntimeException('Neo Feeder mengirim kurikulum ganda.');
            }
            $kurikulum[$baris['id_kurikulum']] = $baris;
        }

        $isi = [];
        foreach ($this->feeder->semua('GetMatkulKurikulum', 'id_kurikulum, id_matkul') as $baris) {
            $baris = $this->rapikanIsi($baris);
            $kunci = $baris['id_kurikulum'].'/'.$baris['id_matkul'];
            if (! isset($kurikulum[$baris['id_kurikulum']]) || isset($isi[$kunci])) {
                throw new RuntimeException('Mata kuliah kurikulum dari Neo Feeder ganda atau tanpa kurikulum.');
            }
            $isi[$kunci] = $baris;
        }

        if ($kurikulum === [] || $isi === []) {
            throw new RuntimeException('Neo Feeder mengirim daftar kurikulum kosong.');
        }

        DB::transaction(function () use ($kurikulum, $isi): void {
            Kurikulum::upsert(array_values($kurikulum), ['id_kurikulum']);
            Kurikulum::whereNotIn('id_kurikulum', array_keys($kurikulum))->delete();
            KurikulumMataKuliah::query()->delete();
            foreach (array_chunk($isi, 500) as $bagian) {
                KurikulumMataKuliah::insert($bagian);
            }
        });

        return count($kurikulum);
    }

    /** @return array<string, string|int|null> */
    private function rapikan(array $baris): array
    {
        $teks = fn (string $kolom) => trim((string) ($baris[$kolom] ?? ''));
        $data = [
            'id_kurikulum' => strtolower($teks('id_kurikulum')),
            'id_prodi' => strtolower($teks('id_prodi')),
            'nama_program_studi' => $teks('nama_program_studi') ?: null,
            'nama_kurikulum' => $teks('nama_kurikulum'),
            'id_semester' => $teks('id_semester'),
            'semester_mulai_berlaku' => $teks('semester_mulai_berlaku') ?: null,
        ];
        foreach (self::SKS as $kolom) {
            $data[$kolom] = (int) $teks($kolom);
        }
        if (! Str::isUuid($data['id_kurikulum']) || ! Str::isUuid($data['id_prodi']) || $data['nama_kurikulum'] === ''
            || ! preg_match('/^\d{5}$/D', $data['id_semester'])) {
            throw new RuntimeException('Data kurikulum dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }

    /** @return array{id_kurikulum: string, id_matkul: string, semester: int, apakah_wajib: bool} */
    private function rapikanIsi(array $baris): array
    {
        $data = [
            'id_kurikulum' => strtolower(trim((string) ($baris['id_kurikulum'] ?? ''))),
            'id_matkul' => strtolower(trim((string) ($baris['id_matkul'] ?? ''))),
            'semester' => (int) ($baris['semester'] ?? 0),
            'apakah_wajib' => (string) ($baris['apakah_wajib'] ?? '') === '1',
        ];
        if (! Str::isUuid($data['id_matkul']) || $data['semester'] < 1 || $data['semester'] > 20) {
            throw new RuntimeException('Mata kuliah kurikulum dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }
}
