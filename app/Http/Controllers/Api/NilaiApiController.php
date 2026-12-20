<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FeederService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NilaiApiController extends Controller
{
    protected $feeder;

    public function __construct(FeederService $feeder)
    {
        $this->feeder = $feeder;
    }

    /**
     * Nilai perkuliahan per kelas dari Neo Feeder (live), berhalaman.
     *
     * Parameter:
     * - id_semester (wajib, 5 digit, contoh 20241)
     * - id_prodi (opsional, UUID) · angkatan (opsional, 4 digit)
     * - page (default 1) · per_page (default 1000, maks 2000)
     *
     * Satu baris = nilai satu registrasi mahasiswa di satu kelas: kuncinya
     * (id_registrasi_mahasiswa, id_kelas_kuliah). NIM tidak unik, jangan dipakai sebagai kunci.
     * Total tidak diketahui tanpa query tambahan ke Feeder, jadi meta.has_more menandai halaman berikutnya.
     */
    public function index(Request $request): JsonResponse
    {
        // Nilai parameter disisipkan ke filter Neo Feeder, jadi formatnya wajib divalidasi ketat.
        $validator = validator($request->all(), [
            'id_semester' => ['required', 'digits:5'],
            'id_prodi' => ['nullable', 'uuid'],
            'angkatan' => ['nullable', 'digits:4'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter tidak valid. "id_semester" (5 digit) wajib; "id_prodi" (UUID) dan "angkatan" (4 digit) opsional.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 1000);

        $filter = collect([
            "id_semester = '{$validated['id_semester']}'",
            ! empty($validated['id_prodi']) ? "id_prodi = '{$validated['id_prodi']}'" : null,
            ! empty($validated['angkatan']) ? "angkatan = '{$validated['angkatan']}'" : null,
        ])->filter()->implode(' AND ');

        try {
            // Urutan stabil agar halaman tidak bergeser selama diambil.
            $response = $this->feeder->proxy(
                'GetDetailNilaiPerkuliahanKelas', $filter, ($page - 1) * $perPage, $perPage,
                'id_kelas_kuliah, id_registrasi_mahasiswa'
            );

            if (isset($response['error_code']) && $response['error_code'] != 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => $response['error_desc'] ?? 'Gagal mengambil data nilai dari Feeder.',
                ], 502);
            }

            $rows = collect($response['data'] ?? [])->map(fn (array $item) => [
                'id_prodi' => $item['id_prodi'] ?? null,
                'nama_program_studi' => $item['nama_program_studi'] ?? null,
                'id_semester' => $item['id_semester'] ?? null,
                'nama_semester' => $item['nama_semester'] ?? null,
                'id_matkul' => $item['id_matkul'] ?? null,
                'kode_mata_kuliah' => isset($item['kode_mata_kuliah']) ? trim($item['kode_mata_kuliah']) : null,
                'nama_mata_kuliah' => isset($item['nama_mata_kuliah']) ? trim($item['nama_mata_kuliah']) : null,
                'sks_mata_kuliah' => (float) ($item['sks_mata_kuliah'] ?? 0),
                'id_kelas_kuliah' => $item['id_kelas_kuliah'] ?? null,
                'nama_kelas_kuliah' => $item['nama_kelas_kuliah'] ?? null,
                'id_registrasi_mahasiswa' => $item['id_registrasi_mahasiswa'] ?? null,
                'id_mahasiswa' => $item['id_mahasiswa'] ?? null,
                'nim' => isset($item['nim']) ? trim($item['nim']) : null,
                'nama_mahasiswa' => $item['nama_mahasiswa'] ?? null,
                'angkatan' => $item['angkatan'] ?? null,
                'nilai_angka' => isset($item['nilai_angka']) ? (float) $item['nilai_angka'] : null,
                'nilai_huruf' => isset($item['nilai_huruf']) ? trim($item['nilai_huruf']) : null,
                'nilai_indeks' => isset($item['nilai_indeks']) ? (float) $item['nilai_indeks'] : null,
            ])->values();

            return response()->json([
                'status' => 'success',
                'data' => $rows,
                'meta' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'count' => $rows->count(),
                    'has_more' => $rows->count() === $perPage,
                    'server_time' => now()->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => 'Feeder tidak dapat dihubungi.'], 502);
        }
    }
}
