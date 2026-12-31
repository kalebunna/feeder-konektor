<?php

namespace App\Http\Controllers;

use App\Models\MataKuliah;
use App\Services\MataKuliahService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class MataKuliahController extends Controller
{
    public function index(): View
    {
        $mataKuliah = MataKuliah::orderBy('nama_program_studi')->orderBy('nama_mata_kuliah')->get();

        return view('admin.mata_kuliah.index', compact('mataKuliah'));
    }

    public function sync(MataKuliahService $layanan): JsonResponse
    {
        try {
            $jumlah = $layanan->segarkan();
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Gagal membaca mata kuliah dari Neo Feeder.']);
        }

        return response()->json(['success' => true, 'message' => "Berhasil sinkronisasi $jumlah data mata kuliah."]);
    }
}
