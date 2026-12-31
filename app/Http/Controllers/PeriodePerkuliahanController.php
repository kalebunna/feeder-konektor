<?php

namespace App\Http\Controllers;

use App\Models\PeriodePerkuliahan;
use App\Services\PeriodePerkuliahanService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class PeriodePerkuliahanController extends Controller
{
    public function index(): View
    {
        $periode = PeriodePerkuliahan::orderByDesc('id_semester')->orderBy('nama_program_studi')->get();

        return view('admin.periode_perkuliahan.index', compact('periode'));
    }

    public function sync(PeriodePerkuliahanService $layanan): JsonResponse
    {
        try {
            $jumlah = $layanan->segarkan();
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Gagal membaca periode perkuliahan dari Neo Feeder.']);
        }

        return response()->json(['success' => true, 'message' => "Berhasil sinkronisasi $jumlah data periode perkuliahan."]);
    }
}
