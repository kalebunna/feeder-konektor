<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FeederService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use UnexpectedValueException;

class DosenApiController extends Controller
{
    public function __construct(private FeederService $feeder) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $response = $this->feeder->proxy('GetListDosen');
            $rows = $response['data'] ?? null;
            if (! in_array($response['error_code'] ?? null, [0, '0'], true)
                || ! is_array($rows) || ! array_is_list($rows)) {
                throw new UnexpectedValueException('Respons GetListDosen tidak valid.');
            }

            $data = collect($rows)->map(function (mixed $row): array {
                if (! is_array($row)) {
                    throw new UnexpectedValueException('Format data dosen tidak valid.');
                }

                return Arr::only($row, [
                    'id_dosen', 'nama_dosen', 'nidn', 'nidk', 'nip', 'jenis_kelamin',
                    'gelar_depan', 'gelar_belakang', 'email', 'nama_status_aktif', 'status',
                ]);
            })->sortBy('nama_dosen')->values();

            return response()->json([
                'status' => 'success',
                'total' => $data->count(),
                'data' => $data,
            ])->header('Cache-Control', 'private, no-store');
        } catch (\Exception $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => 'Gagal membaca data dosen dari Neo Feeder.'], 502);
        }
    }
}
