<?php

namespace App\Services;

use App\Models\SkalaNilai;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Hanya membaca Neo Feeder. */
class SkalaNilaiService
{
    public function __construct(private FeederService $feeder) {}

    /** Menyamakan salinan dengan Neo Feeder. Salinan lama tetap utuh kalau pembacaan gagal. */
    public function segarkan(): int
    {
        $data = [];
        foreach ($this->feeder->semua('GetListSkalaNilaiProdi', 'id_bobot_nilai') as $baris) {
            $baris = $this->rapikan($baris);
            if (isset($data[$baris['id_bobot_nilai']])) {
                throw new RuntimeException('Neo Feeder mengirim skala nilai ganda.');
            }
            $data[$baris['id_bobot_nilai']] = $baris;
        }

        if ($data === []) {
            throw new RuntimeException('Neo Feeder mengirim daftar skala nilai kosong.');
        }

        DB::transaction(function () use ($data): void {
            SkalaNilai::upsert(array_values($data), ['id_bobot_nilai']);
            SkalaNilai::whereNotIn('id_bobot_nilai', array_keys($data))->delete();
        });

        return count($data);
    }

    /** @return array<string, string|null> */
    private function rapikan(array $baris): array
    {
        $teks = function (string $kolom) use ($baris): ?string {
            $isi = trim((string) ($baris[$kolom] ?? ''));

            return $isi === '' ? null : $isi;
        };
        $data = [
            'id_bobot_nilai' => strtolower((string) $teks('id_bobot_nilai')),
            'id_prodi' => strtolower((string) $teks('id_prodi')),
            'nama_program_studi' => $teks('nama_program_studi'),
            'nilai_huruf' => $teks('nilai_huruf'),
            'nilai_indeks' => $teks('nilai_indeks'),
            'bobot_nilai_min' => $teks('bobot_nilai_min'),
            'bobot_nilai_maks' => $teks('bobot_nilai_maks'),
            'tanggal_mulai_efektif' => $this->tanggal($teks('tanggal_mulai_efektif')),
            'tanggal_akhir_efektif' => $this->tanggal($teks('tanggal_akhir_efektif')),
        ];
        if (! Str::isUuid($data['id_bobot_nilai']) || ! Str::isUuid($data['id_prodi'])
            || $data['nilai_huruf'] === null || $data['tanggal_mulai_efektif'] === null
            || ! is_numeric($data['nilai_indeks']) || ! is_numeric($data['bobot_nilai_min']) || ! is_numeric($data['bobot_nilai_maks'])) {
            throw new RuntimeException('Data skala nilai dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }

    /** Feeder menulis tanggal sebagai 31-12-2026. */
    private function tanggal(?string $tanggal): ?string
    {
        if ($tanggal === null) {
            return null;
        }
        if (! Carbon::canBeCreatedFromFormat($tanggal, 'd-m-Y')) {
            throw new RuntimeException('Tanggal skala nilai dari Neo Feeder tidak valid.');
        }

        return Carbon::createFromFormat('!d-m-Y', $tanggal)->toDateString();
    }
}
