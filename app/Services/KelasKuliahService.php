<?php

namespace App\Services;

use App\Models\KelasKuliah;
use App\Models\KelasKuliahPengajar;
use App\Models\KelasKuliahPeserta;
use App\Models\Semester;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class KelasKuliahService
{
    /** Isian kelas yang boleh diubah dari luar dan bisa dibaca kembali untuk memastikan hasilnya. */
    public const KOLOM = ['nama_kelas_kuliah', 'tanggal_mulai_efektif', 'tanggal_akhir_efektif', 'kapasitas'];

    /** Dikirim ulang apa adanya saat mengubah, supaya tidak hilang. Nama kolom baca dan tulisnya berbeda di Feeder. */
    private const DIPERTAHANKAN = [
        'id_prodi' => 'id_prodi', 'id_semester' => 'id_semester', 'id_matkul' => 'id_matkul', 'bahasan' => 'bahasan',
        'sks_mata_kuliah' => 'sks_mk', 'sks_tatap_muka' => 'sks_tm', 'sks_praktek' => 'sks_prak',
        'sks_praktek_lapangan' => 'sks_prak_lap', 'sks_simulasi' => 'sks_sim',
    ];

    public function __construct(private FeederService $feeder) {}

    /** Menyamakan salinan kelas satu semester dengan Neo Feeder. Salinan lama tetap utuh kalau pembacaan gagal. */
    public function segarkan(string $semester): int
    {
        // Masuk ke filter Feeder, jadi formatnya wajib dipastikan.
        if (! preg_match('/^\d{5}$/D', $semester)) {
            throw new RuntimeException('Semester tidak valid.');
        }
        $filter = "id_semester = '{$semester}'";

        $kelas = [];
        foreach ($this->feeder->semua('GetListKelasKuliah', 'id_kelas_kuliah', filter: $filter) as $baris) {
            $baris = $this->rapikan($baris, $semester);
            if (isset($kelas[$baris['id_kelas_kuliah']])) {
                throw new RuntimeException('Neo Feeder mengirim kelas ganda.');
            }
            $kelas[$baris['id_kelas_kuliah']] = $baris;
        }
        // Semester yang memang belum punya kelas itu wajar, tetapi kelas yang mendadak hilang semua tidak.
        if ($kelas === [] && KelasKuliah::where('id_semester', $semester)->exists()) {
            throw new RuntimeException('Neo Feeder mengirim daftar kelas kosong.');
        }

        // Tanggal dan kapasitas hanya ada di data detail.
        foreach ($kelas === [] ? [] : $this->feeder->semua('GetDetailKelasKuliah', 'id_kelas_kuliah', filter: $filter) as $baris) {
            $id = $this->teks($baris, 'id_kelas_kuliah', true);
            if (! isset($kelas[$id])) {
                throw new RuntimeException('Detail kelas dari Neo Feeder tidak sesuai.');
            }
            $kelas[$id] = array_replace($kelas[$id], array_diff_key($this->isi($baris), ['nama_kelas_kuliah' => true]));
        }
        foreach ($kelas as $baris) {
            if (! array_key_exists('tanggal_mulai_efektif', $baris)) {
                throw new RuntimeException('Detail kelas dari Neo Feeder tidak lengkap.');
            }
        }

        $pengajar = [];
        foreach ($kelas === [] ? [] : $this->feeder->semua('GetDosenPengajarKelasKuliah', 'id_aktivitas_mengajar', filter: $filter) as $baris) {
            $baris = [
                'id_aktivitas_mengajar' => $this->teks($baris, 'id_aktivitas_mengajar', true),
                'id_kelas_kuliah' => $this->teks($baris, 'id_kelas_kuliah', true),
                'id_dosen' => $this->teks($baris, 'id_dosen', true),
                'nama_dosen' => $this->teks($baris, 'nama_dosen') ?: null,
            ];
            if (! Str::isUuid($baris['id_aktivitas_mengajar']) || ! Str::isUuid($baris['id_dosen'])
                || ! isset($kelas[$baris['id_kelas_kuliah']]) || isset($pengajar[$baris['id_aktivitas_mengajar']])) {
                throw new RuntimeException('Data pengajar kelas dari Neo Feeder tidak lengkap.');
            }
            $pengajar[$baris['id_aktivitas_mengajar']] = $baris;
        }

        // GetPesertaKelasKuliah tidak bisa disaring per semester, sedangkan daftar nilai memuat peserta yang sama.
        $peserta = [];
        foreach ($kelas === [] ? [] : $this->feeder->semua('GetDetailNilaiPerkuliahanKelas', 'id_kelas_kuliah,id_registrasi_mahasiswa', filter: $filter) as $baris) {
            $baris = [
                'id_kelas_kuliah' => $this->teks($baris, 'id_kelas_kuliah', true),
                'id_registrasi_mahasiswa' => $this->teks($baris, 'id_registrasi_mahasiswa', true),
            ];
            $kunci = implode('/', $baris);
            if (! Str::isUuid($baris['id_registrasi_mahasiswa']) || ! isset($kelas[$baris['id_kelas_kuliah']]) || isset($peserta[$kunci])) {
                throw new RuntimeException('Data peserta kelas dari Neo Feeder tidak lengkap.');
            }
            $peserta[$kunci] = $baris;
            // Jumlah di daftar kelas Feeder tidak selalu terisi, jadi dihitung dari pesertanya.
            $kelas[$baris['id_kelas_kuliah']]['jumlah_mahasiswa']++;
        }
        if ($peserta === [] && KelasKuliahPeserta::whereIn('id_kelas_kuliah', array_keys($kelas))->exists()) {
            throw new RuntimeException('Neo Feeder mengirim daftar peserta kosong.');
        }

        DB::transaction(function () use ($semester, $kelas, $pengajar, $peserta): void {
            foreach (array_chunk($kelas, 500) as $bagian) {
                KelasKuliah::upsert($bagian, ['id_kelas_kuliah']);
            }
            KelasKuliah::where('id_semester', $semester)->whereNotIn('id_kelas_kuliah', array_keys($kelas))->delete();
            KelasKuliahPengajar::whereIn('id_kelas_kuliah', array_keys($kelas))->delete();
            foreach (array_chunk($pengajar, 500) as $bagian) {
                KelasKuliahPengajar::insert($bagian);
            }
            KelasKuliahPeserta::whereIn('id_kelas_kuliah', array_keys($kelas))->delete();
            foreach (array_chunk($peserta, 500) as $bagian) {
                KelasKuliahPeserta::insert($bagian);
            }
        });

        return count($kelas);
    }

    /**
     * Mengubah satu kelas di Feeder, lalu memastikan hasilnya dengan membaca ulang.
     *
     * @param  array<string, mixed>  $baru
     * @param  array<string, mixed>  $acuan  Isi Feeder yang terakhir diketahui pengirim.
     * @param  array{mode?: string, lingkup?: int}  $tambahan  Tidak bisa dibaca kembali dari Feeder.
     * @return array{hasil: 'dikirim'|'sama'|'bentrok'|'tertutup'|'ditolak', data: array<string, mixed>, alasan?: string}
     */
    public function kirim(string $id, array $baru, array $acuan, array $tambahan = []): array
    {
        $mentah = $this->bacaSatu($id);
        $sekarang = $this->isi($mentah);
        [$baru, $acuan] = [$this->samakan($baru), $this->samakan($acuan)];

        // Pengiriman sebelumnya mungkin sudah masuk walaupun jawabannya terputus.
        if ($sekarang === $baru && $tambahan === []) {
            return ['hasil' => 'sama', 'data' => $this->simpan($id, $sekarang)];
        }
        if ($sekarang !== $baru && $sekarang !== $acuan) {
            return ['hasil' => 'bentrok', 'data' => $this->simpan($id, $sekarang)];
        }
        if (! Semester::whereKey($this->teks($mentah, 'id_semester'))->where('a_periode_aktif', '1')->exists()) {
            return ['hasil' => 'tertutup', 'data' => $sekarang];
        }

        $record = array_filter(array_map(fn (string $kolom) => $this->teks($mentah, $kolom), self::DIPERTAHANKAN), fn (string $nilai) => $nilai !== '')
            // Isian yang sejak awal kosong tidak perlu dikirim.
            + array_filter($baru, fn ($nilai, string $kolom) => $nilai !== null || $sekarang[$kolom] !== null, ARRAY_FILTER_USE_BOTH)
            + $tambahan;
        $jawaban = $this->feeder->update('UpdateKelasKuliah', ['id_kelas_kuliah' => $id], $record);
        if (! is_array($jawaban) || ! isset($jawaban['error_code'])) {
            throw new RuntimeException('Neo Feeder: respons ubah kelas tidak valid.');
        }
        if ((int) $jawaban['error_code'] !== 0) {
            return ['hasil' => 'ditolak', 'data' => $sekarang, 'alasan' => Str::limit(strip_tags((string) ($jawaban['error_desc'] ?? '')), 200)];
        }

        $akhir = $this->isi($this->bacaSatu($id));
        if ($akhir !== $baru) {
            throw new RuntimeException('Neo Feeder menerima pengiriman, tetapi isi kelasnya belum berubah.');
        }

        return ['hasil' => 'dikirim', 'data' => $this->simpan($id, $akhir)];
    }

    /**
     * Membuka kelas baru di Feeder. Kelas yang sudah ada dengan nama yang sama dipakai, bukan dibuat lagi,
     * jadi aman diulang kalau jawaban sebelumnya terputus.
     *
     * @param  array<string, mixed>  $data
     * @return array{hasil: 'dikirim'|'sama'|'tertutup'|'ditolak', id?: string, data?: array<string, mixed>, alasan?: string}
     */
    public function buka(array $data): array
    {
        if (! $this->periodeTerbuka($data['id_semester'])) {
            return ['hasil' => 'tertutup'];
        }
        $hasil = 'sama';
        $baris = $this->cariKembar($data);
        if (! $baris) {
            $jawaban = $this->pastikanSah($this->feeder->post('InsertKelasKuliah', array_filter($data, fn ($nilai) => $nilai !== null)));
            if ((int) $jawaban['error_code'] !== 0) {
                return ['hasil' => 'ditolak', 'alasan' => $this->alasan($jawaban)];
            }
            $hasil = 'dikirim';
            $baris = $this->cariKembar($data) ?? throw new RuntimeException('Neo Feeder menerima kelas baru, tetapi kelasnya belum terbaca.');
        }

        $id = $baris['id_kelas_kuliah'];
        $isi = $this->isi($this->bacaSatu($id));
        KelasKuliah::upsert([array_replace($baris, $isi)], ['id_kelas_kuliah'], array_keys($isi));

        return ['hasil' => $hasil, 'id' => $id, 'data' => $isi];
    }

    /**
     * Menambah dan mengeluarkan peserta satu kelas, lalu membaca ulang daftarnya. Aman diulang.
     *
     * @param  list<string>  $tambah  ID registrasi mahasiswa.
     * @param  list<string>  $keluarkan
     * @return array{hasil: 'dikirim'|'tertutup', peserta: list<string>, ditolak: array<string, string>}
     */
    public function kirimPeserta(string $id, array $tambah, array $keluarkan): array
    {
        if (! $this->periodeTerbuka($this->teks($this->bacaSatu($id), 'id_semester'))) {
            return ['hasil' => 'tertutup', 'peserta' => [], 'ditolak' => []];
        }
        $sekarang = $this->bacaPeserta($id);
        $ditolak = [];
        foreach (array_diff($tambah, array_keys($sekarang)) as $registrasi) {
            $jawaban = $this->pastikanSah($this->feeder->post('InsertPesertaKelasKuliah', ['id_kelas_kuliah' => $id, 'id_registrasi_mahasiswa' => $registrasi]));
            if ((int) $jawaban['error_code'] !== 0) {
                $ditolak[$registrasi] = $this->alasan($jawaban);
            }
        }
        foreach (array_intersect($keluarkan, array_keys($sekarang)) as $registrasi) {
            if ($sekarang[$registrasi]) {
                $ditolak[$registrasi] = 'Sudah punya nilai di Feeder, jadi tidak dikeluarkan.';

                continue;
            }
            $jawaban = $this->pastikanSah($this->feeder->delete('DeletePesertaKelasKuliah', ['id_kelas_kuliah' => $id, 'id_registrasi_mahasiswa' => $registrasi]));
            if ((int) $jawaban['error_code'] !== 0) {
                $ditolak[$registrasi] = $this->alasan($jawaban);
            }
        }

        $akhir = array_keys($this->bacaPeserta($id));
        if (array_diff($tambah, $akhir, array_keys($ditolak)) !== [] || array_diff(array_intersect($keluarkan, $akhir), array_keys($ditolak)) !== []) {
            throw new RuntimeException('Neo Feeder menerima pengiriman, tetapi daftar pesertanya belum berubah.');
        }
        DB::transaction(function () use ($id, $akhir): void {
            if (KelasKuliah::whereKey($id)->update(['jumlah_mahasiswa' => count($akhir)])) {
                KelasKuliahPeserta::where('id_kelas_kuliah', $id)->delete();
                KelasKuliahPeserta::insert(array_map(fn (string $registrasi) => ['id_kelas_kuliah' => $id, 'id_registrasi_mahasiswa' => $registrasi], $akhir));
            }
        });

        return ['hasil' => 'dikirim', 'peserta' => $akhir, 'ditolak' => $ditolak];
    }

    /** @return array<string, bool> ID registrasi dan apakah nilainya sudah terisi. */
    private function bacaPeserta(string $id): array
    {
        $peserta = [];
        foreach ($this->feeder->semua('GetDetailNilaiPerkuliahanKelas', 'id_registrasi_mahasiswa', filter: "id_kelas_kuliah = '{$id}'") as $baris) {
            if ($this->teks($baris, 'id_kelas_kuliah', true) !== $id) {
                throw new RuntimeException('Data peserta kelas dari Neo Feeder tidak sesuai.');
            }
            $peserta[$this->teks($baris, 'id_registrasi_mahasiswa', true)] = $this->teks($baris, 'nilai_huruf') !== '' || (float) $this->teks($baris, 'nilai_angka') > 0;
        }

        return $peserta;
    }

    /** @return ?array<string, mixed> Kelas di Feeder untuk mata kuliah, semester, dan prodi yang sama. "ES 1" dan "es1" dianggap sama. */
    private function cariKembar(array $data): ?array
    {
        $kunci = fn (string $nama): string => Str::upper(preg_replace('/\s+/', '', $nama));
        $filter = "id_semester = '{$data['id_semester']}' and id_matkul = '{$data['id_matkul']}'";
        foreach ($this->feeder->semua('GetListKelasKuliah', 'id_kelas_kuliah', filter: $filter) as $baris) {
            $baris = $this->rapikan($baris, $data['id_semester']);
            if ($baris['id_matkul'] === $data['id_matkul'] && $baris['id_prodi'] === $data['id_prodi'] && $kunci($baris['nama_kelas_kuliah']) === $kunci($data['nama_kelas_kuliah'])) {
                return $baris;
            }
        }

        return null;
    }

    private function periodeTerbuka(string $semester): bool
    {
        return Semester::whereKey($semester)->where('a_periode_aktif', '1')->exists();
    }

    /** @return array<string, mixed> */
    private function pastikanSah(mixed $jawaban): array
    {
        if (! is_array($jawaban) || ! isset($jawaban['error_code'])) {
            throw new RuntimeException('Neo Feeder: respons pengiriman tidak valid.');
        }

        return $jawaban;
    }

    private function alasan(array $jawaban): string
    {
        return Str::limit(strip_tags((string) ($jawaban['error_desc'] ?? '')), 200) ?: 'Ditolak Neo Feeder tanpa keterangan.';
    }

    /** @return array<string, mixed> */
    private function bacaSatu(string $id): array
    {
        // Masuk ke filter Feeder, jadi formatnya wajib dipastikan.
        if (! Str::isUuid($id)) {
            throw new RuntimeException('ID kelas tidak valid.');
        }

        // Dicocokkan lagi supaya filter yang diabaikan Feeder tidak menghasilkan kelas lain.
        return collect($this->feeder->semua('GetDetailKelasKuliah', 'id_kelas_kuliah', filter: "id_kelas_kuliah = '{$id}'"))
            ->first(fn (array $baris) => $this->teks($baris, 'id_kelas_kuliah', true) === $id)
            ?? throw new RuntimeException('Kelas tidak ditemukan di Neo Feeder.');
    }

    /** @return array{nama_kelas_kuliah: string, tanggal_mulai_efektif: ?string, tanggal_akhir_efektif: ?string, kapasitas: ?int} */
    private function isi(array $baris): array
    {
        $kapasitas = $this->teks($baris, 'kapasitas');
        if ($kapasitas !== '' && ! is_numeric($kapasitas)) {
            throw new RuntimeException('Kapasitas kelas dari Neo Feeder tidak valid.');
        }

        return [
            'nama_kelas_kuliah' => $this->teks($baris, 'nama_kelas_kuliah'),
            'tanggal_mulai_efektif' => $this->tanggal($baris, 'tanggal_mulai_efektif'),
            'tanggal_akhir_efektif' => $this->tanggal($baris, 'tanggal_akhir_efektif'),
            'kapasitas' => $kapasitas === '' ? null : (int) $kapasitas,
        ];
    }

    /** Urutan dan tipe disamakan supaya bisa dibandingkan persis. */
    private function samakan(array $data): array
    {
        return [
            'nama_kelas_kuliah' => trim((string) $data['nama_kelas_kuliah']),
            'tanggal_mulai_efektif' => $data['tanggal_mulai_efektif'] ?: null,
            'tanggal_akhir_efektif' => $data['tanggal_akhir_efektif'] ?: null,
            'kapasitas' => $data['kapasitas'] === null ? null : (int) $data['kapasitas'],
        ];
    }

    private function simpan(string $id, array $isi): array
    {
        KelasKuliah::whereKey($id)->update($isi);

        return $isi;
    }

    /** @return array<string, string|int|null> */
    private function rapikan(array $baris, string $semester): array
    {
        $data = [
            'id_kelas_kuliah' => $this->teks($baris, 'id_kelas_kuliah', true),
            'id_prodi' => $this->teks($baris, 'id_prodi', true),
            'id_semester' => $this->teks($baris, 'id_semester'),
            'id_matkul' => $this->teks($baris, 'id_matkul', true),
            'kode_mata_kuliah' => $this->teks($baris, 'kode_mata_kuliah') ?: null,
            'nama_mata_kuliah' => $this->teks($baris, 'nama_mata_kuliah') ?: null,
            'nama_kelas_kuliah' => $this->teks($baris, 'nama_kelas_kuliah'),
            'sks' => $this->teks($baris, 'sks') ?: '0',
            'jumlah_mahasiswa' => 0,
        ];
        if (! Str::isUuid($data['id_kelas_kuliah']) || ! Str::isUuid($data['id_prodi']) || ! Str::isUuid($data['id_matkul'])
            || $data['id_semester'] !== $semester || $data['nama_kelas_kuliah'] === '' || ! is_numeric($data['sks'])) {
            throw new RuntimeException('Data kelas dari Neo Feeder tidak lengkap.');
        }

        return $data;
    }

    /** Feeder mengirim 05-09-2026. */
    private function tanggal(array $baris, string $kolom): ?string
    {
        $teks = $this->teks($baris, $kolom);
        if ($teks === '') {
            return null;
        }
        $tanggal = DateTimeImmutable::createFromFormat('!d-m-Y', $teks);
        if (! $tanggal || $tanggal->format('d-m-Y') !== $teks) {
            throw new RuntimeException('Tanggal kelas dari Neo Feeder tidak valid.');
        }

        return $tanggal->format('Y-m-d');
    }

    private function teks(array $baris, string $kolom, bool $id = false): string
    {
        $teks = trim((string) ($baris[$kolom] ?? ''));

        return $id ? strtolower($teks) : $teks;
    }
}
