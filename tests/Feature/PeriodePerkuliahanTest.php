<?php

namespace Tests\Feature;

use App\Models\PeriodePerkuliahan;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PeriodePerkuliahanTest extends TestCase
{
    use RefreshDatabase;

    private const PRODI = '69a210b6-22a3-4b86-b12d-96d6008b664b';

    /** @var array<string, array<string, mixed>> Isi Neo Feeder tiruan. */
    private array $feeder = [];

    private bool $rusak = false;

    private bool $abaikanTulis = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['feeder.url' => 'http://feeder.uji/ws']);
        $this->feeder['20261'] = [
            'id_prodi' => self::PRODI, 'nama_program_studi' => 'S1 Ekonomi Syariah', 'id_semester' => '20261', 'nama_semester' => '2026/2027 Ganjil',
            'jumlah_target_mahasiswa_baru' => '30', 'jumlah_daftar_ulang' => null,
            'tanggal_awal_perkuliahan' => '05-09-2026', 'tanggal_akhir_perkuliahan' => '30-01-2027', 'jumlah_minggu_pertemuan' => '0',
        ];
        Http::preventStrayRequests();
        Http::fake(['feeder.uji/*' => function (Request $request) {
            $data = $request->data();
            if ($data['act'] === 'GetToken') {
                return Http::response(['error_code' => 0, 'data' => ['token' => 't']]);
            }
            if ($this->rusak) {
                return Http::response(['error_code' => 1, 'error_desc' => 'rahasia', 'data' => []]);
            }
            if ($data['act'] === 'GetDetailPeriodePerkuliahan') {
                return Http::response(['error_code' => 0, 'data' => array_values($this->feeder)]);
            }
            if (! $this->abaikanTulis) {
                $kunci = $data['key'] ?? $data['record'];
                $this->feeder[$kunci['id_semester']] = array_merge($this->feeder[$kunci['id_semester']] ?? [], $kunci, $data['record'], [
                    'tanggal_awal_perkuliahan' => date('d-m-Y', strtotime($data['record']['tanggal_awal_perkuliahan'])),
                    'tanggal_akhir_perkuliahan' => date('d-m-Y', strtotime($data['record']['tanggal_akhir_perkuliahan'])),
                ]);
            }

            return Http::response(['error_code' => 0, 'data' => []]);
        }]);
    }

    private function isi(string $awal = '2026-09-05', string $akhir = '2027-01-30', int $minggu = 0): array
    {
        return ['tanggal_awal_perkuliahan' => $awal, 'tanggal_akhir_perkuliahan' => $akhir, 'jumlah_minggu_pertemuan' => $minggu];
    }

    private function kirim(array $data, ?array $acuan, string $semester = '20261')
    {
        return $this->putJson('/api/v1/periode-perkuliahan/'.self::PRODI.'/'.$semester, compact('data', 'acuan'));
    }

    private function jumlahTulis(): int
    {
        return Http::recorded(fn (Request $r) => preg_match('/^(Insert|Update)/', $r['act']) === 1)->count();
    }

    public function test_salinan_disegarkan_dan_bertahan_saat_feeder_gagal_atau_kosong(): void
    {
        $this->getJson('/api/v1/periode-perkuliahan')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(), ['semester:read']);
        $this->getJson('/api/v1/periode-perkuliahan')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/periode-perkuliahan?segarkan=1')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.tanggal_awal_perkuliahan', '2026-09-05')->assertJsonPath('data.0.jumlah_minggu_pertemuan', 0);

        $this->rusak = true;
        $this->getJson('/api/v1/periode-perkuliahan?segarkan=1')->assertStatus(502)->assertDontSee('rahasia');
        $this->rusak = false;
        $this->feeder = [];
        $this->getJson('/api/v1/periode-perkuliahan?segarkan=1')->assertStatus(502);
        $this->getJson('/api/v1/periode-perkuliahan')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_kirim_mengubah_menambah_dan_aman_diulang(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['periode-perkuliahan:kirim']);
        $baru = $this->isi('2026-09-07', '2027-01-30', 16);
        $this->kirim($baru, $this->isi())->assertOk()->assertJsonPath('hasil', 'dikirim')->assertJsonPath('data.jumlah_minggu_pertemuan', 16);
        $this->assertSame('07-09-2026', $this->feeder['20261']['tanggal_awal_perkuliahan']);
        Http::assertSent(fn (Request $r) => $r['act'] === 'UpdatePeriodePerkuliahan' && $r['record']['jumlah_target_mahasiswa_baru'] === '30'
            && ! array_key_exists('jumlah_daftar_ulang', $r['record']) && $r['key'] === ['id_prodi' => self::PRODI, 'id_semester' => '20261']);

        // Jawaban pertama dianggap hilang: pengirim mengulang dengan acuan lama.
        $this->kirim($baru, $this->isi())->assertOk()->assertJsonPath('hasil', 'sama');
        $this->assertSame(1, $this->jumlahTulis());

        $this->kirim($this->isi('2027-02-10', '2027-06-30'), null, '20262')->assertOk()->assertJsonPath('hasil', 'dikirim');
        $this->assertDatabaseCount('periode_perkuliahans', 2);
    }

    public function test_kirim_ditolak_saat_bentrok_tidak_tersimpan_atau_tidak_berhak(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['semester:read']);
        $this->kirim($this->isi('2026-09-07'), $this->isi())->assertForbidden();

        Sanctum::actingAs(User::factory()->create(), ['periode-perkuliahan:kirim']);
        $this->kirim($this->isi('2026-09-07'), $this->isi('2026-09-01'))->assertConflict()
            ->assertJsonPath('status', 'bentrok')->assertJsonPath('data.tanggal_awal_perkuliahan', '2026-09-05');
        $this->kirim($this->isi('2026-09-07'), null)->assertConflict();
        $this->kirim($this->isi('2027-02-01'), $this->isi())->assertUnprocessable();
        $this->assertSame(0, $this->jumlahTulis());

        $this->abaikanTulis = true;
        $this->kirim($this->isi('2026-09-07'), $this->isi())->assertStatus(502);
        $this->assertSame('2026-09-05', PeriodePerkuliahan::sole()->tanggal_awal_perkuliahan->toDateString());
    }

    public function test_halaman_periode_dan_tombol_sinkronisasi(): void
    {
        $this->get('/admin/periode-perkuliahan')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/periode-perkuliahan')->assertOk()->assertSee('Belum ada data');
        $this->postJson('/admin/periode-perkuliahan/sync')->assertOk()->assertJsonPath('success', true);
        $this->get('/admin/periode-perkuliahan')->assertOk()->assertSee('05-09-2026');
    }

    public function test_tanggal_semester_memakai_wib(): void
    {
        TahunAjaran::create(['id_tahun_ajaran' => '2026', 'nama_tahun_ajaran' => '2026/2027', 'a_periode_aktif' => '1']);
        $this->mock(\App\Services\FeederService::class)->shouldReceive('proxy')->once()->andReturn(['error_code' => 0, 'data' => [[
            'id_semester' => '20261', 'id_tahun_ajaran' => '2026', 'nama_semester' => '2026/2027 Ganjil', 'semester' => '1', 'a_periode_aktif' => '1',
            'tanggal_mulai' => '2026-07-31T17:00:00.000Z', 'tanggal_selesai' => '2026-12-30T17:00:00.000Z',
        ]]]);
        $this->actingAs(User::factory()->create())->postJson('/admin/semester/sync')->assertOk()->assertJsonPath('success', true);
        $semester = Semester::sole();
        $this->assertSame(['2026-08-01', '2026-12-31'], [$semester->tanggal_mulai->toDateString(), $semester->tanggal_selesai->toDateString()]);
    }
}
