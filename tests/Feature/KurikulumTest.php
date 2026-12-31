<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KurikulumTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<array<string, mixed>>> Isi Neo Feeder tiruan. */
    private array $feeder = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['feeder.url' => 'http://feeder.uji/ws']);
        $id = (string) Str::uuid();
        $this->feeder = [
            'GetListKurikulum' => [[
                'id_kurikulum' => $id, 'id_prodi' => (string) Str::uuid(), 'nama_program_studi' => 'S1 Ekonomi Syariah', 'nama_kurikulum' => 'KURIKULUM ES',
                'id_semester' => '20231', 'semester_mulai_berlaku' => '2023/2024 Ganjil', 'jumlah_sks_lulus' => '146', 'jumlah_sks_wajib' => '146', 'jumlah_sks_pilihan' => '0',
            ]],
            'GetMatkulKurikulum' => [
                ['id_kurikulum' => $id, 'id_matkul' => (string) Str::uuid(), 'semester' => '2', 'apakah_wajib' => '0'],
                ['id_kurikulum' => $id, 'id_matkul' => (string) Str::uuid(), 'semester' => '1', 'apakah_wajib' => '1'],
            ],
        ];
        Http::preventStrayRequests();
        Http::fake(['feeder.uji/*' => fn (Request $request) => $request['act'] === 'GetToken'
            ? Http::response(['error_code' => 0, 'data' => ['token' => 't']])
            : Http::response(['error_code' => 0, 'data' => array_slice($this->feeder[$request['act']], $request->data()['offset'] ?? 0, $request['limit'])])]);
    }

    public function test_kurikulum_dan_isinya_mengikuti_feeder(): void
    {
        $url = '/api/v1/kurikulum?segarkan=1';
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.jumlah_sks_lulus', 146)
            ->assertJsonPath('data.0.mata_kuliah.0', ['id_matkul' => $this->feeder['GetMatkulKurikulum'][1]['id_matkul'], 'semester' => 1, 'apakah_wajib' => true])
            ->assertJsonPath('data.0.mata_kuliah.1.apakah_wajib', false);

        $lengkap = $this->feeder;
        array_pop($this->feeder['GetMatkulKurikulum']);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.0.mata_kuliah');

        // Data kosong, ganda, atau tidak utuh tidak menghapus salinan.
        foreach ([
            ['GetMatkulKurikulum' => []], ['GetListKurikulum' => []],
            ['GetMatkulKurikulum' => [$lengkap['GetMatkulKurikulum'][0], $lengkap['GetMatkulKurikulum'][0]]],
            ['GetMatkulKurikulum' => [['semester' => null] + $lengkap['GetMatkulKurikulum'][0]]],
        ] as $rusak) {
            $this->feeder = $rusak + $lengkap;
            $this->getJson($url)->assertStatus(502);
        }
        $this->getJson('/api/v1/kurikulum')->assertOk()->assertJsonCount(1, 'data.0.mata_kuliah');
        $this->assertCount(0, Http::recorded(fn (Request $r) => ! str_starts_with($r['act'], 'Get')));
    }
}
