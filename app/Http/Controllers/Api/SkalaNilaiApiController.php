<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SkalaNilai;
use App\Services\SkalaNilaiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkalaNilaiApiController extends Controller
{
    /** Salinan di konektor. segarkan=1 memperbarui salinan dari Neo Feeder lebih dulu. */
    public function index(Request $request, SkalaNilaiService $layanan): JsonResponse
    {
        if ($request->boolean('segarkan')) {
            try {
                $layanan->segarkan();
            } catch (\Exception $e) {
                report($e);

                return response()->json(['status' => 'error', 'message' => 'Gagal membaca skala nilai dari Neo Feeder.'], 502);
            }
        }

        $data = SkalaNilai::orderBy('nama_program_studi')->orderByDesc('bobot_nilai_min')->orderBy('id_bobot_nilai')->get();

        return response()->json(['status' => 'success', 'total' => $data->count(), 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }
}
