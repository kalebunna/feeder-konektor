<?php

namespace Tests\Feature;

use App\Models\MataKuliah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MataKuliahTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> Isi Neo Feeder tiruan. */
    private array $feeder = [];

    private bool $rusak = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['feeder.url' => 'http://feeder.uji/ws']);
        $this->feeder = [$this->baris('ES1', 'Fikih Muamalah'), $this->baris('ES2', 'Skripsi', '6.00')];
        Http::preventStrayRequests();
        Http::fake(['feeder.uji/*' => function (Request $request) {
            $data = $request->data();
            if ($data['act'] === 'GetToken') {
                return Http::response(['error_code' => 0, 'data' => ['token' => 't']]);
            }

            return $this->rusak ? Http::response(['error_code' => 1, 'error_desc' => 'rahasia', 'data' => []])
                : Http::response(['error_code' => 0, 'data' => array_slice($this->feeder, $data['offset'] ?? 0, $data['limit'])]);
        }]);
    }

    private function baris(string $kode, string $nama, string $sks = '3.00'): array
    {
        return [
            'id_matkul' => (string) Str::uuid(), 'id_prodi' => '69a210b6-22a3-4b86-b12d-96d6008b664b', 'nama_program_studi' => 'S1 Ekonomi Syariah',
            'kode_mata_kuliah' => $kode.' ', 'nama_mata_kuliah' => $nama, 'id_jenis_mata_kuliah' => 'A', 'nama_jenis_mata_kuliah' => 'Wajib',
            'sks_mata_kuliah' => $sks, 'sks_tatap_muka' => $sks, 'sks_praktek' => null, 'sks_praktek_lapangan' => '0.00', 'sks_simulasi' => '0.00',
        ];
    }

    public function test_salinan_disegarkan_dan_bertahan_saat_feeder_gagal_atau_kosong(): void
    {
        $this->getJson('/api/v1/mata-kuliah')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/mata-kuliah')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/mata-kuliah?segarkan=1')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.kode_mata_kuliah', 'ES1')->assertJsonPath('data.0.sks_mata_kuliah', '3.00')
            ->assertJsonPath('data.0.sks_praktek', '0.00');

        // Yang dihapus di Feeder ikut hilang, yang diubah ikut berubah.
        $this->feeder = [['nama_mata_kuliah' => 'Fikih Muamalah I'] + $this->feeder[0]];
        $this->getJson('/api/v1/mata-kuliah?segarkan=1')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nama_mata_kuliah', 'Fikih Muamalah I');

        $this->rusak = true;
        $this->getJson('/api/v1/mata-kuliah?segarkan=1')->assertStatus(502)->assertDontSee('rahasia');
        $this->rusak = false;
        foreach ([[], [['kode_mata_kuliah' => ' '] + $this->feeder[0]]] as $isi) {
            $this->feeder = $isi;
            $this->getJson('/api/v1/mata-kuliah?segarkan=1')->assertStatus(502);
        }
        $this->getJson('/api/v1/mata-kuliah')->assertOk()->assertJsonPath('total', 1);
        $this->assertCount(0, Http::recorded(fn (Request $r) => ! in_array($r['act'], ['GetToken', 'GetListMataKuliah'], true)));
    }

    public function test_semua_halaman_feeder_dibaca(): void
    {
        $this->feeder = array_map(fn (int $i) => $this->baris("MK{$i}", "Mata kuliah {$i}"), range(1, 1001));
        $this->actingAs(User::factory()->create())->postJson('/admin/mata-kuliah/sync')->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1001, MataKuliah::count());
    }

    public function test_halaman_mata_kuliah(): void
    {
        $this->get('/admin/mata-kuliah')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin/mata-kuliah')->assertOk()->assertSee('Belum ada data');
        $this->postJson('/admin/mata-kuliah/sync')->assertOk()->assertJsonPath('success', true);
        $this->get('/admin/mata-kuliah')->assertOk()->assertSee('Fikih Muamalah')->assertSee('S1 Ekonomi Syariah');
    }
}
