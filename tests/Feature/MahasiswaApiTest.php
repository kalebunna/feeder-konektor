<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MahasiswaApiTest extends TestCase
{
    use RefreshDatabase;

    private string $prodiPai;
    private string $prodiHes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prodiPai = (string) Str::uuid();
        $this->prodiHes = (string) Str::uuid();

        DB::table('tahun_ajarans')->insert([
            ['id_tahun_ajaran' => '2022', 'nama_tahun_ajaran' => '2022/2023'],
            ['id_tahun_ajaran' => '2023', 'nama_tahun_ajaran' => '2023/2024'],
        ]);
        DB::table('semesters')->insert([
            ['id_semester' => '20221', 'id_tahun_ajaran' => '2022', 'nama_semester' => '2022/2023 Ganjil', 'semester' => '1'],
            ['id_semester' => '20231', 'id_tahun_ajaran' => '2023', 'nama_semester' => '2023/2024 Ganjil', 'semester' => '1'],
        ]);
    }

    private function mahasiswa(array $overrides = []): array
    {
        $idMahasiswa = $overrides['id_mahasiswa'] ?? (string) Str::uuid();

        if (! DB::table('biodata_mahasiswas')->where('id_mahasiswa', $idMahasiswa)->exists()) {
            DB::table('biodata_mahasiswas')->insert([
                'id_mahasiswa' => $idMahasiswa,
                'nama_mahasiswa' => $overrides['nama_mahasiswa'] ?? 'Mahasiswa',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Pamekasan',
                'tanggal_lahir' => '2004-03-12',
                'id_agama' => 1,
                'nama_agama' => 'Islam',
                'nik' => '3528000000000001',
                'id_negara' => 'ID',
                'kewarganegaraan' => 'Indonesia',
                'id_wilayah' => '052800',
                'nama_wilayah' => 'Kab. Pamekasan',
                'nama_ibu_kandung' => 'Ibu',
            ]);
        }

        $row = array_merge([
            'id_registrasi_mahasiswa' => (string) Str::uuid(),
            'id_mahasiswa' => $idMahasiswa,
            'nim' => '2301010001',
            'nama_mahasiswa' => 'Mahasiswa',
            'id_prodi' => $this->prodiPai,
            'nama_program_studi' => 'Pendidikan Agama Islam',
            'id_periode' => '20231',
            'nama_status_mahasiswa' => 'AKTIF',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        DB::table('mahasiswas')->insert($row);

        return $row;
    }

    public function test_butuh_token(): void
    {
        $this->getJson('/api/v1/mahasiswa')->assertUnauthorized();
    }

    public function test_mengembalikan_data_berhalaman_dengan_meta(): void
    {
        Sanctum::actingAs(User::factory()->create());

        foreach (range(1, 5) as $i) {
            $this->mahasiswa(['nim' => '23010100' . $i . '0']);
        }

        $res = $this->getJson('/api/v1/mahasiswa?per_page=2&page=3')->assertOk();

        $res->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.page', 3)
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['id_mahasiswa', 'id_registrasi_mahasiswa', 'nim', 'angkatan', 'tempat_lahir', 'status_mahasiswa']]]);
    }

    public function test_filter_prodi_dan_angkatan(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->mahasiswa(['id_prodi' => $this->prodiPai, 'id_periode' => '20231', 'nim' => 'A']);
        $this->mahasiswa(['id_prodi' => $this->prodiPai, 'id_periode' => '20221', 'nim' => 'B']);
        $this->mahasiswa(['id_prodi' => $this->prodiHes, 'id_periode' => '20231', 'nim' => 'C']);

        $this->getJson("/api/v1/mahasiswa?id_prodi={$this->prodiPai}&angkatan=2023")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nim', 'A')
            ->assertJsonPath('data.0.angkatan', 2023);

        $query = http_build_query(['id_prodi' => [$this->prodiPai, $this->prodiHes], 'angkatan' => 2023]);
        $this->getJson("/api/v1/mahasiswa?{$query}")->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_nim_sama_dua_orang_tetap_terpisah_lewat_uuid(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $a = $this->mahasiswa(['nim' => '2301010045', 'nama_mahasiswa' => 'Ahmad']);
        $b = $this->mahasiswa(['nim' => '2301010045', 'nama_mahasiswa' => 'Budi']);

        $data = $this->getJson('/api/v1/mahasiswa')->assertOk()->json('data');

        $this->assertCount(2, $data);
        $this->assertNotSame($a['id_mahasiswa'], $b['id_mahasiswa']);
        $this->assertEqualsCanonicalizing(
            [$a['id_registrasi_mahasiswa'], $b['id_registrasi_mahasiswa']],
            array_column($data, 'id_registrasi_mahasiswa')
        );
    }

    public function test_parameter_tidak_valid_ditolak(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/mahasiswa?id_prodi=x' OR '1'='1")->assertUnprocessable();
        $this->getJson('/api/v1/mahasiswa?angkatan=23')->assertUnprocessable();
        $this->getJson('/api/v1/mahasiswa?per_page=5000')->assertUnprocessable();
    }

    public function test_nilai_menolak_filter_injeksi(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/nilai-perkuliahan?id_prodi=x' OR '1'='1&id_semester=20231&angkatan=2023")
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error');
    }

    public function test_biodata_lengkap_per_id_mahasiswa(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $row = $this->mahasiswa(['nama_mahasiswa' => 'Ahmad Fauzi']);

        $this->getJson("/api/v1/mahasiswa/{$row['id_mahasiswa']}/biodata")
            ->assertOk()
            ->assertJsonPath('data.nama_mahasiswa', 'Ahmad Fauzi')
            ->assertJsonPath('data.tanggal_lahir', '2004-03-12')
            ->assertJsonPath('data.nama_ibu_kandung', 'Ibu')
            ->assertJsonMissingPath('data.status_sync');

        $this->getJson('/api/v1/mahasiswa/' . Str::uuid() . '/biodata')->assertNotFound();
        $this->getJson('/api/v1/mahasiswa/bukan-uuid/biodata')->assertNotFound();
    }

    public function test_referensi_biodata(): void
    {
        Sanctum::actingAs(User::factory()->create());
        DB::table('agamas')->insert(['id_agama' => 1, 'nama_agama' => 'Islam']);

        $this->getJson('/api/v1/referensi')->assertOk()->assertJsonPath('data.agama.0.nama', 'Islam');
        $this->getJson('/api/v1/referensi/wilayah?search=pr')->assertStatus(422);
    }

    public function test_nilai_berhalaman_dengan_filter_opsional(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $feeder = \Mockery::mock(\App\Services\FeederService::class);
        $feeder->shouldReceive('proxy')
            ->once()
            ->with('GetDetailNilaiPerkuliahanKelas', "id_semester = '20231'", 2, 2, \Mockery::type('string'))
            ->andReturn(['error_code' => 0, 'data' => [
                ['id_registrasi_mahasiswa' => 'r1', 'id_kelas_kuliah' => 'k1', 'nim' => ' 23001 ', 'nilai_angka' => '80', 'nilai_huruf' => 'A ', 'nilai_indeks' => '4'],
                ['id_registrasi_mahasiswa' => 'r2', 'id_kelas_kuliah' => 'k1', 'nim' => '23002', 'nilai_angka' => null, 'nilai_huruf' => null, 'nilai_indeks' => null],
            ]]);
        $this->app->instance(\App\Services\FeederService::class, $feeder);

        $this->getJson('/api/v1/nilai-perkuliahan?id_semester=20231&page=2&per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.has_more', true)
            ->assertJsonPath('data.0.nim', '23001')
            ->assertJsonPath('data.0.nilai_huruf', 'A')
            ->assertJsonPath('data.1.nilai_angka', null);
    }

    public function test_batch_menggabungkan_registrasi_per_orang_dan_sidik_mengikuti_isi(): void
    {
        $this->getJson('/api/v1/mahasiswa/batch')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $a = $this->mahasiswa(['nim' => 'A1', 'nama_status_mahasiswa' => 'Mutasi']);
        $this->mahasiswa(['id_mahasiswa' => $a['id_mahasiswa'], 'nim' => 'A2', 'id_prodi' => $this->prodiHes]);
        $id = $a['id_mahasiswa'];

        $res = $this->getJson("/api/v1/mahasiswa/batch?ids={$id}")->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(2, 'data.0.registrasi')
            ->assertJsonPath('data.0.nama_ibu_kandung', 'Ibu')
            ->assertJsonMissingPath('data.0.status_sync')
            ->assertJsonMissingPath('data.0.updated_at');
        $sidik = $res->json('data.0.sidik');

        $ringkas = fn () => $this->getJson("/api/v1/mahasiswa/batch?ringkas=1&ids={$id}")->assertOk()->json('data.0');
        $this->assertSame(['id_mahasiswa', 'nama_mahasiswa', 'sidik'], array_keys($ringkas()));
        $this->assertSame($sidik, $ringkas()['sidik']);

        DB::table('mahasiswas')->update(['updated_at' => now()->addDay()]);
        DB::table('biodata_mahasiswas')->update(['updated_at' => now()->addDay()]);
        $this->assertSame($sidik, $ringkas()['sidik']);

        DB::table('mahasiswas')->where('nim', 'A2')->update(['nama_status_mahasiswa' => 'Lulus']);
        $sidikLulus = $ringkas()['sidik'];
        $this->assertNotSame($sidik, $sidikLulus);
        DB::table('biodata_mahasiswas')->update(['handphone' => '0811']);
        $this->assertNotSame($sidikLulus, $ringkas()['sidik']);
    }

    public function test_batch_menyaring_status_berjalan_dan_angkatan_pada_registrasi_yang_sama(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $aktif = $this->mahasiswa(['nama_status_mahasiswa' => 'AKTIF']);
        $cuti = $this->mahasiswa(['nama_status_mahasiswa' => 'Cuti ', 'id_periode' => '20221']);
        $this->mahasiswa(['nama_status_mahasiswa' => 'Lulus']);
        $lanjut = $this->mahasiswa(['nama_status_mahasiswa' => 'Lulus', 'id_periode' => '20221']);
        $this->mahasiswa(['id_mahasiswa' => $lanjut['id_mahasiswa'], 'nama_status_mahasiswa' => 'AKTIF']);

        $ids = fn (string $query) => array_column($this->getJson('/api/v1/mahasiswa/batch?ringkas=1&' . $query)->assertOk()->json('data'), 'id_mahasiswa');
        $this->assertCount(4, $ids(''));
        $this->assertEqualsCanonicalizing([$aktif['id_mahasiswa'], $cuti['id_mahasiswa'], $lanjut['id_mahasiswa']], $ids('status=berjalan'));
        $this->assertSame([$cuti['id_mahasiswa']], $ids('status=berjalan&angkatan=2022'));

        $this->getJson('/api/v1/mahasiswa/batch?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/mahasiswa/batch?ringkas=1&per_page=1000')->assertOk();
        $this->getJson('/api/v1/mahasiswa/batch?ids=bukan-uuid')->assertUnprocessable();
        $this->getJson('/api/v1/mahasiswa/batch?status=lulus')->assertUnprocessable();
    }

    public function test_penyegaran_biodata_tidak_menggeser_waktu_dan_tidak_menimpa_registrasi_lain(): void
    {
        $this->withoutMiddleware();
        $lama = $this->mahasiswa(['id_prodi' => $this->prodiHes, 'id_periode' => '20221', 'updated_at' => '2026-01-01 00:00:00']);
        $baru = $this->mahasiswa(['id_mahasiswa' => $lama['id_mahasiswa'], 'updated_at' => '2026-01-01 00:00:00']);
        $feeder = \Mockery::mock(\App\Services\FeederService::class);
        $feeder->shouldReceive('proxy')->twice()->andReturn(['error_code' => 0, 'data' => [[
            'id_mahasiswa' => $lama['id_mahasiswa'], 'id_registrasi_mahasiswa' => $baru['id_registrasi_mahasiswa'],
            'nama_mahasiswa' => 'Mahasiswa', 'id_prodi' => $this->prodiPai, 'id_periode_masuk' => '20231',
        ]]], ['error_code' => 0, 'data' => [[
            'id_mahasiswa' => $lama['id_mahasiswa'], 'id_registrasi_mahasiswa' => $baru['id_registrasi_mahasiswa'],
            'nama_mahasiswa' => 'Mahasiswa', 'id_prodi' => $this->prodiHes, 'id_periode_masuk' => '20231',
        ]]]);
        $this->app->instance(\App\Services\FeederService::class, $feeder);
        $segarkan = fn () => $this->assertTrue(app(\App\Http\Controllers\BiodataMahasiswaController::class)
            ->sync(new \Illuminate\Http\Request(['id_prodi' => $this->prodiPai]))->getData()->success);
        $baris = fn (array $r) => DB::table('mahasiswas')->where('id_registrasi_mahasiswa', $r['id_registrasi_mahasiswa'])->first();

        $segarkan();
        $this->assertSame('2026-01-01 00:00:00', $baris($baru)->updated_at);
        $segarkan();
        $this->assertSame($this->prodiHes, $baris($baru)->id_prodi);
        $this->assertNotSame('2026-01-01 00:00:00', $baris($baru)->updated_at);
        $this->assertSame('20221', $baris($lama)->id_periode);
        $this->assertSame('2026-01-01 00:00:00', $baris($lama)->updated_at);
    }
}
