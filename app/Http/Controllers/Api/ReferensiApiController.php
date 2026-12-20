<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agama;
use App\Models\JenisTinggal;
use App\Models\JenjangDidik;
use App\Models\Pekerjaan;
use App\Models\Penghasilan;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Data referensi Feeder untuk pilihan (dropdown) di form pengajuan perbaikan biodata.
 */
class ReferensiApiController extends Controller
{
    public function index(): JsonResponse
    {
        $data = Cache::remember('api_referensi_biodata', now()->addHour(), function () {
            $pick = fn ($rows, string $id, string $nama) => $rows
                ->map(fn ($r) => ['id' => (string) $r->{$id}, 'nama' => $r->{$nama}])
                ->values();

            return [
                'agama' => $pick(Agama::orderBy('id_agama')->get(), 'id_agama', 'nama_agama'),
                'pekerjaan' => $pick(Pekerjaan::orderBy('id_pekerjaan')->get(), 'id_pekerjaan', 'nama_pekerjaan'),
                'penghasilan' => $pick(Penghasilan::orderBy('id_penghasilan')->get(), 'id_penghasilan', 'nama_penghasilan'),
                'pendidikan' => $pick(JenjangDidik::orderBy('id_jenjang_didik')->get(), 'id_jenjang_didik', 'nama_jenjang_didik'),
                'jenis_tinggal' => $pick(JenisTinggal::orderBy('id_jenis_tinggal')->get(), 'id_jenis_tinggal', 'nama_jenis_tinggal'),
            ];
        });

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    /** Cari kecamatan (level 3) beserta kabupatennya, untuk alamat. */
    public function wilayah(Request $request): JsonResponse
    {
        $validated = $request->validate(['search' => ['required', 'string', 'min:3', 'max:60']]);
        $term = '%' . mb_strtolower($validated['search']) . '%';

        $rows = Wilayah::query()
            ->from('wilayah as kec')
            ->leftJoin('wilayah as kab', 'kab.id_wilayah', '=', 'kec.id_induk_wilayah')
            ->where('kec.id_level_wilayah', 3)
            ->whereRaw('LOWER(kec.nama_wilayah) LIKE ?', [$term])
            ->orderBy('kec.nama_wilayah')
            ->limit(20)
            ->get(['kec.id_wilayah', 'kec.nama_wilayah', 'kab.nama_wilayah as nama_kabupaten']);

        return response()->json([
            'status' => 'success',
            'data' => $rows->map(fn ($r) => [
                'id' => trim((string) $r->id_wilayah),
                'nama' => trim($r->nama_wilayah),
                'kabupaten' => $r->nama_kabupaten ? trim($r->nama_kabupaten) : null,
            ]),
        ]);
    }
}
