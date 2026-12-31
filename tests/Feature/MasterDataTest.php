<?php

namespace Tests\Feature;

use App\Models\Prodi;
use App\Models\ProfilPT;
use App\Models\User;
use App\Services\FeederService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_requires_token(): void
    {
        foreach (['profil-pt', 'jurusans', 'dosen'] as $endpoint) {
            $this->getJson('/api/v1/'.$endpoint)->assertUnauthorized();
        }
    }

    public function test_existing_jurusans_endpoint_is_the_only_prodi_source(): void
    {
        Sanctum::actingAs(User::factory()->make(['id' => 1]));
        $prodi = Prodi::create(['id_prodi' => (string) Str::uuid(), 'kode_program_studi' => '001', 'nama_program_studi' => 'Ekonomi']);
        $this->getJson('/api/v1/jurusans')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id_prodi', $prodi->id_prodi);
        $this->getJson('/api/v1/master-data/prodi')->assertNotFound();
    }

    public function test_profil_pt_reads_local_reference_without_bank_details(): void
    {
        Sanctum::actingAs(User::factory()->make(['id' => 1]));
        $pt = ProfilPT::create(['id_perguruan_tinggi' => (string) Str::uuid(), 'nama_perguruan_tinggi' => 'STAINAS', 'nomor_rekening' => 'rahasia']);
        $this->getJson('/api/v1/profil-pt')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id_perguruan_tinggi', $pt->id_perguruan_tinggi)->assertDontSee('rahasia');
    }

    public function test_dosen_only_returns_allowed_columns(): void
    {
        Sanctum::actingAs(User::factory()->make(['id' => 1]));
        $this->mock(FeederService::class)->shouldReceive('proxy')->once()->with('GetListDosen')
            ->andReturn(['error_code' => 0, 'data' => [['id_dosen' => 'id', 'nama_dosen' => 'Ani', 'nik' => 'rahasia']]]);
        $this->getJson('/api/v1/dosen')->assertOk()->assertExactJson([
            'status' => 'success', 'total' => 1, 'data' => [['id_dosen' => 'id', 'nama_dosen' => 'Ani']],
        ]);
    }

    public function test_feeder_error_is_not_treated_as_empty_data(): void
    {
        Sanctum::actingAs(User::factory()->make(['id' => 1]));
        $this->mock(FeederService::class)->shouldReceive('proxy')->once()->with('GetListDosen')->andReturn(['error_code' => 100, 'error_desc' => 'rahasia']);
        $this->getJson('/api/v1/dosen')->assertStatus(502)->assertDontSee('rahasia');
    }
}
