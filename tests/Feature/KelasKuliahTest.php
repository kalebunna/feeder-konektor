<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KelasKuliahTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<array<string, mixed>>> Isi Neo Feeder tiruan. */
    private array $feeder = ['GetListKelasKuliah' => [], 'GetDetailKelasKuliah' => [], 'GetDosenPengajarKelasKuliah' => [], 'GetDetailNilaiPerkuliahanKelas' => []];

    private ?string $tolak = null;

    private bool $abaikanTulis = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['feeder.url' => 'http://feeder.uji/ws']);
        foreach (['20252' => 'Fikih', '20261' => 'Statistik'] as $semester => $nama) {
            $id = (string) Str::uuid();
            $this->feeder['GetListKelasKuliah'][] = [
                'id_kelas_kuliah' => $id, 'id_prodi' => (string) Str::uuid(), 'id_semester' => (string) $semester, 'id_matkul' => (string) Str::uuid(),
                'kode_mata_kuliah' => 'MK', 'nama_mata_kuliah' => $nama, 'nama_kelas_kuliah' => 'ES 1', 'sks' => '2.00', 'jumlah_mahasiswa' => '0',
            ];
            $this->feeder['GetDetailKelasKuliah'][] = ['id_kelas_kuliah' => $id, 'id_semester' => (string) $semester, 'tanggal_mulai_efektif' => '05-09-2026', 'tanggal_akhir_efektif' => null, 'id_prodi' => end($this->feeder['GetListKelasKuliah'])['id_prodi'], 'id_matkul' => end($this->feeder['GetListKelasKuliah'])['id_matkul'], 'nama_kelas_kuliah' => 'ES 1', 'sks_mk' => '2.00', 'bahasan' => null, 'kapasitas' => null];
            $this->feeder['GetDosenPengajarKelasKuliah'][] = [
                'id_aktivitas_mengajar' => (string) Str::uuid(), 'id_kelas_kuliah' => $id, 'id_dosen' => (string) Str::uuid(), 'nama_dosen' => 'ANI', 'nidn' => '123', 'id_semester' => (string) $semester,
            ];
            foreach (range(1, 2) as $ke) {
                $this->feeder['GetDetailNilaiPerkuliahanKelas'][] = ['id_kelas_kuliah' => $id, 'id_semester' => (string) $semester, 'id_registrasi_mahasiswa' => (string) Str::uuid(), 'nama_mahasiswa' => 'RANI', 'nilai_angka' => null];
            }
        }
        Http::preventStrayRequests();
        Http::fake(['feeder.uji/*' => function (Request $request) {
            if ($request['act'] === 'GetToken') {
                return Http::response(['error_code' => 0, 'data' => ['token' => 't']]);
            }
            if (in_array($request['act'], ['InsertKelasKuliah', 'InsertPesertaKelasKuliah', 'DeletePesertaKelasKuliah'], true)) {
                return $this->tulis($request->data());
            }
            if ($request['act'] === 'UpdateKelasKuliah') {
                return $this->ubah($request->data());
            }
            $filter = $request->data()['filter'] ?? '';
            $cocok = array_values(array_filter($this->feeder[$request['act']], fn (array $b) => $filter === ''
                || str_contains($filter, "'{$b['id_semester']}'") && (! str_contains($filter, 'id_matkul') || str_contains($filter, "'{$b['id_matkul']}'")) || str_contains($filter, "'".($b['id_kelas_kuliah'] ?? '-')."'")));

            return Http::response(['error_code' => 0, 'data' => array_slice($cocok, $request->data()['offset'] ?? 0, $request['limit'])]);
        }]);
    }

    private function tulis(array $data): \GuzzleHttp\Promise\PromiseInterface
    {
        if ($this->tolak) {
            return Http::response(['error_code' => 700, 'error_desc' => $this->tolak, 'data' => []]);
        }
        $peserta = &$this->feeder['GetDetailNilaiPerkuliahanKelas'];
        if ($data['act'] === 'InsertKelasKuliah') {
            $baru = $data['record'] + ['id_kelas_kuliah' => (string) Str::uuid(), 'nama_mata_kuliah' => 'Akhlak', 'sks' => '2.00', 'kapasitas' => null];
            $this->feeder['GetListKelasKuliah'][] = $baru;
            $this->feeder['GetDetailKelasKuliah'][] = ['tanggal_mulai_efektif' => date('d-m-Y', strtotime($baru['tanggal_mulai_efektif'])), 'tanggal_akhir_efektif' => null] + $baru;
        } elseif ($data['act'] === 'InsertPesertaKelasKuliah') {
            $peserta[] = $data['record'] + ['id_semester' => '20261', 'nilai_huruf' => null];
        } else {
            $peserta = array_values(array_filter($peserta, fn (array $b) => array_intersect_key($b, $data['key']) != $data['key']));
        }

        return Http::response(['error_code' => 0, 'data' => []]);
    }

    public function test_kelas_baru_dibuka_sekali_walaupun_diulang(): void
    {
        $this->bukaPeriode();
        $isi = ['id_prodi' => (string) Str::uuid(), 'id_semester' => '20261', 'id_matkul' => (string) Str::uuid(), 'nama_kelas_kuliah' => 'ES 3',
            'tanggal_mulai_efektif' => '2026-09-05', 'tanggal_akhir_efektif' => null, 'kapasitas' => null, 'mode' => 'F', 'lingkup' => 1];
        $kirim = fn (array $ubah = []) => $this->postJson('/api/v1/kelas-kuliah', $ubah + $isi);
        Sanctum::actingAs(User::factory()->create(), ['peserta-kelas:kirim']);
        $kirim()->assertForbidden();
        Sanctum::actingAs(User::factory()->create(), ['kelas-kuliah:kirim']);
        $id = $kirim()->assertOk()->assertJsonPath('hasil', 'dikirim')->assertJsonPath('data.tanggal_mulai_efektif', '2026-09-05')->json('id');
        $kirim(['nama_kelas_kuliah' => 'es3'])->assertOk()->assertJsonPath('hasil', 'sama')->assertJsonPath('id', $id);
        $this->assertCount(1, Http::recorded(fn (Request $r) => $r['act'] === 'InsertKelasKuliah' && ! array_key_exists('kapasitas', $r['record'])));
        $this->assertDatabaseHas('kelas_kuliahs', ['id_kelas_kuliah' => $id, 'nama_mata_kuliah' => 'Akhlak']);

        $kirim(['id_semester' => '20252'])->assertConflict()->assertJsonPath('status', 'tertutup');
        $this->tolak = 'Mata kuliah tidak ada';
        $kirim(['nama_kelas_kuliah' => 'ES 4'])->assertConflict()->assertJsonPath('status', 'ditolak')->assertJsonPath('alasan', 'Mata kuliah tidak ada');
    }

    public function test_peserta_ditambah_dan_dikeluarkan_dengan_aman(): void
    {
        $this->bukaPeriode();
        $kelas = $this->feeder['GetListKelasKuliah'][1]['id_kelas_kuliah'];
        [$satu, $dua] = array_column(array_slice($this->feeder['GetDetailNilaiPerkuliahanKelas'], 2), 'id_registrasi_mahasiswa');
        $baru = (string) Str::uuid();
        $kirim = fn (array $tambah, array $keluarkan = [], ?string $ke = null) => $this->putJson('/api/v1/kelas-kuliah/'.($ke ?? $kelas).'/peserta', ['tambah' => $tambah, 'keluarkan' => $keluarkan]);
        Sanctum::actingAs(User::factory()->create(), ['kelas-kuliah:kirim']);
        $kirim([$baru])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->getJson('/api/v1/kelas-kuliah?semester=20261&segarkan=1')->assertOk();

        $kirim([$baru, $satu], [$dua])->assertOk()->assertJsonPath('data.peserta', [$satu, $baru]);
        $kirim([$baru, $satu], [$dua])->assertOk()->assertJsonCount(2, 'data.peserta');
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_ends_with($r['act'], 'PesertaKelasKuliah')));
        $this->assertDatabaseHas('kelas_kuliahs', ['id_kelas_kuliah' => $kelas, 'jumlah_mahasiswa' => 2]);

        // Yang sudah punya nilai tidak dikeluarkan, dan penolakan Feeder dikirim balik per mahasiswa.
        $this->feeder['GetDetailNilaiPerkuliahanKelas'][2]['nilai_huruf'] = 'A';
        $kirim([], [$satu])->assertOk()->assertJsonPath("data.ditolak.{$satu}", 'Sudah punya nilai di Feeder, jadi tidak dikeluarkan.');
        $this->tolak = 'Mahasiswa sudah keluar';
        $kirim([$dua])->assertOk()->assertJsonPath("data.ditolak.{$dua}", 'Mahasiswa sudah keluar')->assertJsonCount(2, 'data.peserta');
        $kirim([$dua], [$dua])->assertUnprocessable();
        $kirim([$dua], ke: $this->feeder['GetListKelasKuliah'][0]['id_kelas_kuliah'])->assertConflict()->assertJsonPath('status', 'tertutup');
    }

    private function ubah(array $data): \GuzzleHttp\Promise\PromiseInterface
    {
        if ($this->tolak) {
            return Http::response(['error_code' => 700, 'error_desc' => $this->tolak, 'data' => []]);
        }
        foreach ($this->feeder['GetDetailKelasKuliah'] as &$baris) {
            if (! $this->abaikanTulis && $baris['id_kelas_kuliah'] === $data['key']['id_kelas_kuliah']) {
                $isi = array_intersect_key($data['record'], $baris);
                foreach (['tanggal_mulai_efektif', 'tanggal_akhir_efektif'] as $kolom) {
                    if (isset($isi[$kolom])) {
                        $isi[$kolom] = date('d-m-Y', strtotime($isi[$kolom]));
                    }
                }
                $baris = array_replace($baris, $isi);
            }
        }

        return Http::response(['error_code' => 0, 'data' => []]);
    }

    private function isi(array $ubah = []): array
    {
        return $ubah + ['nama_kelas_kuliah' => 'ES 1', 'tanggal_mulai_efektif' => '2026-09-05', 'tanggal_akhir_efektif' => null, 'kapasitas' => null];
    }

    private function kirim(array $ubah, array $acuan = [], array $tambahan = [], int $ke = 1): \Illuminate\Testing\TestResponse
    {
        return $this->putJson('/api/v1/kelas-kuliah/'.$this->feeder['GetDetailKelasKuliah'][$ke]['id_kelas_kuliah'],
            ['data' => $this->isi($ubah), 'acuan' => $this->isi($acuan)] + $tambahan);
    }

    private function jumlahTulis(): int
    {
        return Http::recorded(fn (Request $r) => $r['act'] === 'UpdateKelasKuliah')->count();
    }

    private function bukaPeriode(): void
    {
        TahunAjaran::create(['id_tahun_ajaran' => '2026', 'nama_tahun_ajaran' => '2026/2027', 'a_periode_aktif' => '1']);
        foreach (['20252' => '0', '20261' => '1'] as $id => $aktif) {
            Semester::create(['id_semester' => (string) $id, 'id_tahun_ajaran' => '2026', 'nama_semester' => (string) $id, 'semester' => substr((string) $id, -1), 'a_periode_aktif' => $aktif]);
        }
    }

    public function test_kirim_mengubah_kelas_tanpa_menghapus_isian_lain(): void
    {
        $this->bukaPeriode();
        Sanctum::actingAs(User::factory()->create(), ['kelas-kuliah:kirim']);
        $this->kirim(['nama_kelas_kuliah' => 'ES 2', 'kapasitas' => 30], [], ['mode' => 'O'])->assertOk()
            ->assertJsonPath('hasil', 'dikirim')->assertJsonPath('data.kapasitas', 30);
        $asli = $this->feeder['GetDetailKelasKuliah'][1];
        Http::assertSent(fn (Request $r) => $r['act'] === 'UpdateKelasKuliah' && $r['key'] === ['id_kelas_kuliah' => $asli['id_kelas_kuliah']]
            && $r['record']['id_matkul'] === $asli['id_matkul'] && $r['record']['sks_mata_kuliah'] === '2.00' && $r['record']['mode'] === 'O'
            && ! array_key_exists('bahasan', $r['record']) && ! array_key_exists('tanggal_akhir_efektif', $r['record']) && ! array_key_exists('lingkup', $r['record']));
        // Jawaban pertama dianggap hilang: pengirim mengulang dengan acuan lama.
        $this->kirim(['nama_kelas_kuliah' => 'ES 2', 'kapasitas' => 30])->assertOk()->assertJsonPath('hasil', 'sama');
        $this->assertSame(1, $this->jumlahTulis());
        // Isian yang dikosongkan ikut dikirim.
        $this->kirim(['nama_kelas_kuliah' => 'ES 2'], ['nama_kelas_kuliah' => 'ES 2', 'kapasitas' => 30])->assertOk()->assertJsonPath('data.kapasitas', null);
    }

    public function test_kirim_ditolak_saat_bentrok_tertutup_atau_tidak_berhak(): void
    {
        $this->bukaPeriode();
        Sanctum::actingAs(User::factory()->create(), ['semester:read']);
        $this->kirim(['kapasitas' => 30])->assertForbidden();
        Sanctum::actingAs(User::factory()->create(), ['kelas-kuliah:kirim']);
        $this->kirim(['kapasitas' => 30], ['nama_kelas_kuliah' => 'ES 9'])->assertConflict()->assertJsonPath('status', 'bentrok')->assertJsonPath('data.nama_kelas_kuliah', 'ES 1');
        $this->kirim(['kapasitas' => 30], ke: 0)->assertConflict()->assertJsonPath('status', 'tertutup');
        $this->kirim(['nama_kelas_kuliah' => 'KEPANJANGAN'])->assertUnprocessable();
        $this->assertSame(0, $this->jumlahTulis());

        $this->tolak = 'Kelas sudah memiliki nilai';
        $this->kirim(['kapasitas' => 30])->assertConflict()->assertJsonPath('status', 'ditolak')->assertJsonPath('alasan', 'Kelas sudah memiliki nilai');
        $this->tolak = null;
        $this->abaikanTulis = true;
        $this->kirim(['kapasitas' => 30])->assertStatus(502);
        array_pop($this->feeder['GetDetailKelasKuliah']);
        $this->putJson('/api/v1/kelas-kuliah/'.Str::uuid(), ['data' => $this->isi(), 'acuan' => $this->isi()])->assertStatus(502);
    }

    public function test_kelas_dibaca_per_semester_tanpa_mengubah_semester_lain(): void
    {
        $url = fn (string $semester, bool $segarkan = true) => "/api/v1/kelas-kuliah?semester={$semester}".($segarkan ? '&segarkan=1' : '');
        $this->getJson($url('20261'))->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/kelas-kuliah')->assertUnprocessable();
        $this->getJson($url("2026' OR 1"))->assertUnprocessable();
        $this->getJson($url('20252'))->assertOk()->assertJsonPath('data.0.nama_mata_kuliah', 'Fikih');
        $this->getJson($url('20261'))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.jumlah_mahasiswa', 2)
            ->assertJsonPath('data.0.peserta.0', fn (array $isi) => array_keys($isi) === ['id_registrasi_mahasiswa'])
            ->assertJsonPath('data.0.tanggal_mulai_efektif', '2026-09-05')->assertJsonPath('data.0.tanggal_akhir_efektif', null)
            ->assertJsonPath('data.0.pengajar.0.nama_dosen', 'ANI')->assertJsonMissingPath('data.0.pengajar.0.nidn');
        $this->getJson($url('20262'))->assertOk()->assertJsonPath('total', 0);

        // Satu peserta keluar. Daftar yang mendadak kosong atau ganda ditolak.
        $peserta = $this->feeder['GetDetailNilaiPerkuliahanKelas'];
        array_pop($this->feeder['GetDetailNilaiPerkuliahanKelas']);
        $this->getJson($url('20261'))->assertOk()->assertJsonCount(1, 'data.0.peserta')->assertJsonPath('data.0.jumlah_mahasiswa', 1);
        array_pop($this->feeder['GetDetailNilaiPerkuliahanKelas']);
        $this->getJson($url('20261'))->assertStatus(502);
        $this->feeder['GetDetailNilaiPerkuliahanKelas'] = [...$peserta, $peserta[3]];
        $this->getJson($url('20261'))->assertStatus(502);
        $this->getJson($url('20261', false))->assertOk()->assertJsonCount(1, 'data.0.peserta');
        $this->feeder['GetDetailNilaiPerkuliahanKelas'] = $peserta;

        // Kelas berganti dan pengajarnya dicabut.
        $this->feeder['GetListKelasKuliah'][1]['nama_kelas_kuliah'] = 'ES 3';
        array_pop($this->feeder['GetDosenPengajarKelasKuliah']);
        $this->getJson($url('20261'))->assertOk()->assertJsonPath('data.0.nama_kelas_kuliah', 'ES 3')->assertJsonCount(0, 'data.0.pengajar');

        $this->feeder['GetDetailKelasKuliah'][1]['tanggal_mulai_efektif'] = '2026-09-05';
        $this->getJson($url('20261'))->assertStatus(502);
        $detail = array_pop($this->feeder['GetDetailKelasKuliah']);
        $this->getJson($url('20261'))->assertStatus(502);
        $this->feeder['GetDetailKelasKuliah'][] = ['tanggal_mulai_efektif' => '05-09-2026'] + $detail;

        $this->feeder['GetListKelasKuliah'][1]['id_matkul'] = null;
        $this->getJson($url('20261'))->assertStatus(502);
        array_pop($this->feeder['GetListKelasKuliah']);
        $this->getJson($url('20261'))->assertStatus(502);
        foreach (['20252', '20261'] as $semester) {
            $this->getJson($url($semester, false))->assertOk()->assertJsonPath('total', 1);
        }
        $this->assertCount(0, Http::recorded(fn (Request $r) => ! str_starts_with($r['act'], 'Get')));
    }
}
