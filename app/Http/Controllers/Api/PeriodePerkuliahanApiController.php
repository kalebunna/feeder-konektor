<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PeriodePerkuliahan;
use App\Services\PeriodePerkuliahanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PeriodePerkuliahanApiController extends Controller
{
    public function __construct(private PeriodePerkuliahanService $periode) {}

    /** Salinan di konektor. segarkan=1 memperbarui salinan dari Neo Feeder lebih dulu. */
    public function index(Request $request): JsonResponse
    {
        if ($request->boolean('segarkan')) {
            try {
                $this->periode->segarkan();
            } catch (\Exception $e) {
                report($e);

                return response()->json(['status' => 'error', 'message' => 'Gagal membaca periode perkuliahan dari Neo Feeder.'], 502);
            }
        }

        $data = PeriodePerkuliahan::orderByDesc('id_semester')->orderBy('id_prodi')->get();

        return response()->json(['status' => 'success', 'total' => $data->count(), 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Menulis ke Neo Feeder. Ditolak (409) kalau isi Feeder sudah berbeda dari "acuan" pengirim. */
    public function kirim(Request $request, string $prodi, string $semester): JsonResponse
    {
        $input = $request->validate([
            'data' => ['required', 'array:'.implode(',', PeriodePerkuliahanService::KOLOM)],
            'data.tanggal_awal_perkuliahan' => ['required', 'date_format:Y-m-d'],
            'data.tanggal_akhir_perkuliahan' => ['required', 'date_format:Y-m-d', 'after:data.tanggal_awal_perkuliahan'],
            'data.jumlah_minggu_pertemuan' => ['required', 'integer', 'between:0,99'],
            'acuan' => ['present', 'nullable', 'array:'.implode(',', PeriodePerkuliahanService::KOLOM)],
            'acuan.tanggal_awal_perkuliahan' => ['required_with:acuan', 'date_format:Y-m-d'],
            'acuan.tanggal_akhir_perkuliahan' => ['required_with:acuan', 'date_format:Y-m-d'],
            'acuan.jumlah_minggu_pertemuan' => ['required_with:acuan', 'integer', 'between:0,99'],
        ]);

        try {
            $hasil = $this->periode->kirim(strtolower($prodi), $semester, $input['data'], $input['acuan']);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => 'Neo Feeder tidak menerima pengiriman periode perkuliahan.'], 502);
        }

        return response()->json([
            'status' => $hasil['hasil'] === 'bentrok' ? 'bentrok' : 'success',
            'hasil' => $hasil['hasil'],
            'data' => $hasil['data'],
        ], $hasil['hasil'] === 'bentrok' ? 409 : 200);
    }
}
