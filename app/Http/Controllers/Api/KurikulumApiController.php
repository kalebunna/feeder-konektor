<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kurikulum;
use App\Services\KurikulumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KurikulumApiController extends Controller
{
    /** Kurikulum beserta mata kuliahnya. segarkan=1 memperbarui salinan dari Neo Feeder lebih dulu. */
    public function index(Request $request, KurikulumService $layanan): JsonResponse
    {
        if ($request->boolean('segarkan')) {
            try {
                $layanan->segarkan();
            } catch (\Exception $e) {
                report($e);

                return response()->json(['status' => 'error', 'message' => 'Gagal membaca kurikulum dari Neo Feeder.'], 502);
            }
        }

        $data = Kurikulum::with(['mataKuliah' => fn ($query) => $query->orderBy('semester')->orderBy('id_matkul')])
            ->orderByDesc('id_semester')->orderBy('id_kurikulum')->get();

        return response()->json(['status' => 'success', 'total' => $data->count(), 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }
}
