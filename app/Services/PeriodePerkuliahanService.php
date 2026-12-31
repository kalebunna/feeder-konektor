<?php

namespace App\Services;

use App\Models\PeriodePerkuliahan;
use App\Support\TanggalFeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PeriodePerkuliahanService
{
    /** Kolom yang boleh diubah dari luar. */
    public const KOLOM = ['tanggal_awal_perkuliahan', 'tanggal_akhir_perkuliahan', 'jumlah_minggu_pertemuan'];

    /** Dikirim ulang apa adanya saat mengubah, supaya angka penerimaan mahasiswa di Feeder tidak hilang. */
    private const DIPERTAHANKAN = [
        'jumlah_target_mahasiswa_baru', 'jumlah_pendaftar_ikut_seleksi', 'jumlah_pendaftar_lulus_seleksi',
        'jumlah_daftar_ulang', 'jumlah_mengundurkan_diri',
    ];

    public function __construct(private FeederService $feeder) {}

    /** Menyalin semua periode dari Feeder. Salinan lama tetap utuh kalau Feeder gagal atau mengirim daftar kosong. */
    public function segarkan(): int
    {
        $data = array_map($this->rapikan(...), $this->baca());
        if ($data === []) {
            throw new RuntimeException('Neo Feeder mengirim daftar periode kosong.');
        }

        DB::transaction(function () use ($data): void {
            $dipakai = array_map(fn (array $baris) => $this->simpan($baris)->id, $data);
            PeriodePerkuliahan::whereNotIn('id', $dipakai)->delete();
        });

        return count($data);
    }

    /**
     * Mengirim satu periode ke Feeder, lalu memastikan hasilnya dengan membaca ulang.
     *
     * @param  array<string, mixed>  $baru
     * @param  array<string, mixed>|null  $acuan  Isi Feeder yang terakhir diketahui pengirim; null berarti belum ada.
     * @return array{hasil: 'dikirim'|'sama'|'bentrok', data: ?PeriodePerkuliahan}
     */
    public function kirim(string $prodi, string $semester, array $baru, ?array $acuan): array
    {
        $mentah = $this->bacaSatu($prodi, $semester);
        $sekarang = $mentah ? $this->rapikan($mentah) : null;

        // Pengiriman sebelumnya mungkin sudah masuk walaupun jawabannya terputus.
        if ($sekarang && $this->isi($sekarang) === $this->isi($baru)) {
            return ['hasil' => 'sama', 'data' => $this->simpan($sekarang)];
        }
        if (($sekarang ? $this->isi($sekarang) : null) !== ($acuan ? $this->isi($acuan) : null)) {
            return ['hasil' => 'bentrok', 'data' => $sekarang ? $this->simpan($sekarang) : null];
        }

        $kunci = ['id_prodi' => $prodi, 'id_semester' => $semester];
        $record = array_map(strval(...), $this->isi($baru));
        $jawaban = $mentah
            ? $this->feeder->update('UpdatePeriodePerkuliahan', $kunci, $record + array_filter(
                array_intersect_key($mentah, array_flip(self::DIPERTAHANKAN)), fn ($nilai) => $nilai !== null && $nilai !== ''))
            : $this->feeder->post('InsertPeriodePerkuliahan', $kunci + $record);
        $this->pastikanBerhasil($jawaban);

        $akhir = $this->bacaSatu($prodi, $semester);
        if (! $akhir || $this->isi($this->rapikan($akhir)) !== $this->isi($baru)) {
            throw new RuntimeException('Neo Feeder menerima pengiriman, tetapi isinya belum berubah.');
        }

        return ['hasil' => 'dikirim', 'data' => $this->simpan($this->rapikan($akhir))];
    }

    /** @return list<array<string, mixed>> */
    private function baca(string $filter = ''): array
    {
        $jawaban = $this->feeder->proxy('GetDetailPeriodePerkuliahan', $filter);
        $this->pastikanBerhasil($jawaban);
        if (! is_array($jawaban['data'] ?? null) || ! array_is_list($jawaban['data'])) {
            throw new RuntimeException('Respons periode perkuliahan Neo Feeder tidak valid.');
        }

        return $jawaban['data'];
    }

    /** @return array<string, mixed>|null */
    private function bacaSatu(string $prodi, string $semester): ?array
    {
        // Keduanya masuk ke filter Feeder, jadi formatnya wajib dipastikan.
        if (! Str::isUuid($prodi) || ! preg_match('/^\d{5}$/D', $semester)) {
            throw new RuntimeException('ID prodi atau semester tidak valid.');
        }

        // Dicocokkan lagi supaya filter yang diabaikan Feeder tidak menghasilkan baris prodi lain.
        return collect($this->baca("id_prodi = '{$prodi}' AND id_semester = '{$semester}'"))
            ->first(fn (array $baris) => strtolower($baris['id_prodi'] ?? '') === strtolower($prodi) && ($baris['id_semester'] ?? null) === $semester);
    }

    private function pastikanBerhasil(mixed $jawaban): void
    {
        if (! is_array($jawaban) || ! in_array($jawaban['error_code'] ?? null, [0, '0'], true)) {
            throw new RuntimeException('Neo Feeder: '.(is_array($jawaban) ? ($jawaban['error_desc'] ?? 'respons tidak valid') : 'respons tidak valid'));
        }
    }

    /** @return array<string, mixed> */
    private function rapikan(array $baris): array
    {
        $data = [
            'id_prodi' => strtolower((string) ($baris['id_prodi'] ?? '')),
            'id_semester' => (string) ($baris['id_semester'] ?? ''),
            'nama_program_studi' => $baris['nama_program_studi'] ?? null,
            'nama_semester' => $baris['nama_semester'] ?? null,
        ] + $this->isi([
            'tanggal_awal_perkuliahan' => TanggalFeeder::ubah($baris['tanggal_awal_perkuliahan'] ?? null),
            'tanggal_akhir_perkuliahan' => TanggalFeeder::ubah($baris['tanggal_akhir_perkuliahan'] ?? null),
            'jumlah_minggu_pertemuan' => $baris['jumlah_minggu_pertemuan'] ?? 0,
        ]);
        if (! Str::isUuid($data['id_prodi']) || ! preg_match('/^\d{5}$/D', $data['id_semester'])
            || $data['tanggal_awal_perkuliahan'] === '' || $data['tanggal_akhir_perkuliahan'] === '') {
            throw new RuntimeException('Data periode perkuliahan dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }

    /** @return array{tanggal_awal_perkuliahan: string, tanggal_akhir_perkuliahan: string, jumlah_minggu_pertemuan: int} */
    private function isi(array $data): array
    {
        return [
            'tanggal_awal_perkuliahan' => (string) ($data['tanggal_awal_perkuliahan'] ?? ''),
            'tanggal_akhir_perkuliahan' => (string) ($data['tanggal_akhir_perkuliahan'] ?? ''),
            'jumlah_minggu_pertemuan' => (int) ($data['jumlah_minggu_pertemuan'] ?? 0),
        ];
    }

    private function simpan(array $data): PeriodePerkuliahan
    {
        return PeriodePerkuliahan::updateOrCreate(
            ['id_prodi' => $data['id_prodi'], 'id_semester' => $data['id_semester']], $data
        );
    }
}
