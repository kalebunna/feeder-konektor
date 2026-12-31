<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MataKuliah;
use App\Services\MataKuliahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MataKuliahApiController extends Controller
{
    /** Salinan di konektor. segarkan=1 memperbarui salinan dari Neo Feeder lebih dulu. */
    public function index(Request $request, MataKuliahService $layanan): JsonResponse
    {
        if ($request->boolean('segarkan')) {
            try {
                $layanan->segarkan();
            } catch (\Exception $e) {
                report($e);

                return response()->json(['status' => 'error', 'message' => 'Gagal membaca mata kuliah dari Neo Feeder.'], 502);
            }
        }

        $data = MataKuliah::orderBy('nama_mata_kuliah')->orderBy('id_matkul')->get();

        return response()->json(['status' => 'success', 'total' => $data->count(), 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }
}
