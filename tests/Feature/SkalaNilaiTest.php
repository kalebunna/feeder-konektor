<?php

namespace Tests\Feature;

use App\Models\SkalaNilai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SkalaNilaiTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> Isi Neo Feeder tiruan. */
    private array $feeder = [];

    private bool $rusak = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['feeder.url' => 'http://feeder.uji/ws']);
        $this->feeder = [$this->baris('E', '0.00', '0.00', '40.99'), $this->baris('A', '4.00', '91.00', '100.00')];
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

    private function baris(string $huruf, string $indeks, string $min, string $maks): array
    {
        return [
            'id_bobot_nilai' => (string) Str::uuid(), 'id_prodi' => '69a210b6-22a3-4b86-b12d-96d6008b664b', 'nama_program_studi' => 'S1 Ekonomi Syariah',
            'nilai_huruf' => $huruf.' ', 'nilai_indeks' => $indeks, 'bobot_nilai_min' => $min, 'bobot_nilai_maks' => $maks,
            'tanggal_mulai_efektif' => '22-09-2023', 'tanggal_akhir_efektif' => '31-12-2026', 'status_sync' => 'sudah sync',
        ];
    }

    public function test_salinan_disegarkan_dan_bertahan_saat_feeder_gagal_atau_kosong(): void
    {
        $url = '/api/v1/skala-nilai';
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertOk()->assertJsonPath('total', 0);
        $this->getJson("{$url}?segarkan=1")->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.nilai_huruf', 'A')->assertJsonPath('data.0.tanggal_akhir_efektif', '2026-12-31')
            // Nilai nol tidak boleh dianggap kosong.
            ->assertJsonPath('data.1.nilai_indeks', '0.00')->assertJsonPath('data.1.bobot_nilai_min', '0.00');

        // Yang dihapus di Feeder ikut hilang, yang diperpanjang ikut berubah.
        $this->feeder = [['tanggal_akhir_efektif' => null] + $this->feeder[1]];
        $this->getJson("{$url}?segarkan=1")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.tanggal_akhir_efektif', null);

        $this->rusak = true;
        $this->getJson("{$url}?segarkan=1")->assertStatus(502)->assertDontSee('rahasia');
        $this->rusak = false;
        $asli = $this->feeder[0];
        foreach ([[], [['nilai_huruf' => ' '] + $asli], [['bobot_nilai_min' => 'x'] + $asli], [['tanggal_mulai_efektif' => '2023'] + $asli], [$asli, $asli]] as $isi) {
            $this->feeder = $isi;
            $this->getJson("{$url}?segarkan=1")->assertStatus(502);
        }
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1);
        $this->assertCount(0, Http::recorded(fn (Request $r) => ! in_array($r['act'], ['GetToken', 'GetListSkalaNilaiProdi'], true)));
    }

    public function test_tombol_sinkron_referensi_memakai_layanan_yang_sama(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/admin/reference/sync/skala_nilais')->assertOk()->assertJsonPath('success', true)->assertJsonPath('count', 2);
        array_pop($this->feeder);
        $this->postJson('/admin/reference/sync/skala_nilais')->assertOk()->assertJsonPath('count', 1);
        $this->assertSame(1, SkalaNilai::count());
        $this->get('/admin/skala-nilai')->assertOk()->assertSee('31-12-2026');
    }
}
