<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProfilPT;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfilPTApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = ProfilPT::orderBy('nama_perguruan_tinggi')->get([
            'id_perguruan_tinggi', 'kode_perguruan_tinggi', 'nama_perguruan_tinggi',
            'jalan', 'telepon', 'email', 'website',
        ]);

        return response()->json([
            'status' => 'success',
            'total' => $data->count(),
            'data' => $data,
        ]);
    }
}
