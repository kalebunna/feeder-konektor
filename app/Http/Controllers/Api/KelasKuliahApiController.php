<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KelasKuliah;
use App\Services\KelasKuliahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class KelasKuliahApiController extends Controller
{
    /** Kelas satu semester beserta pengajar dan pesertanya. segarkan=1 memperbarui salinan dari Neo Feeder lebih dulu. */
    public function index(Request $request, KelasKuliahService $layanan): JsonResponse
    {
        $semester = $request->validate(['semester' => ['required', 'string', 'regex:/^\d{5}$/D']])['semester'];

        if ($request->boolean('segarkan')) {
            try {
                $layanan->segarkan($semester);
            } catch (\Exception $e) {
                report($e);

                return response()->json(['status' => 'error', 'message' => 'Gagal membaca kelas kuliah dari Neo Feeder.'], 502);
            }
        }

        $data = KelasKuliah::with(['pengajar', 'peserta'])->where('id_semester', $semester)
            ->orderBy('nama_mata_kuliah')->orderBy('id_kelas_kuliah')->get();

        return response()->json(['status' => 'success', 'total' => $data->count(), 'data' => $data])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Membuka kelas baru di Neo Feeder, atau memakai kelas yang sudah ada dengan nama yang sama. */
    public function buka(Request $request, KelasKuliahService $layanan): JsonResponse
    {
        $input = $request->validate([
            'id_prodi' => ['required', 'uuid'],
            'id_semester' => ['required', 'string', 'regex:/^\d{5}$/D'],
            'id_matkul' => ['required', 'uuid'],
            'nama_kelas_kuliah' => ['required', 'string', 'max:5'],
            'tanggal_mulai_efektif' => ['present', 'nullable', 'date_format:Y-m-d'],
            'tanggal_akhir_efektif' => ['present', 'nullable', 'date_format:Y-m-d', 'after:tanggal_mulai_efektif'],
            'kapasitas' => ['present', 'nullable', 'integer', 'between:1,99999'],
            'mode' => ['required', 'in:O,F,M'],
            'lingkup' => ['required', 'integer', 'in:1,2,3'],
        ]);
        $input['id_prodi'] = strtolower($input['id_prodi']);
        $input['id_matkul'] = strtolower($input['id_matkul']);

        return $this->jawab(fn (): array => $layanan->buka($input));
    }

    /** Menambah dan mengeluarkan peserta di Neo Feeder. Yang ditolak Feeder dikirim balik beserta alasannya. */
    public function peserta(Request $request, string $kelas, KelasKuliahService $layanan): JsonResponse
    {
        $input = $request->validate([
            'tambah' => ['present', 'array', 'max:50'],
            'tambah.*' => ['uuid', 'distinct'],
            'keluarkan' => ['present', 'array', 'max:50'],
            'keluarkan.*' => ['uuid', 'distinct'],
        ]);
        [$tambah, $keluarkan] = [array_map(strtolower(...), $input['tambah']), array_map(strtolower(...), $input['keluarkan'])];
        abort_if(array_intersect($tambah, $keluarkan) !== [], 422, 'Mahasiswa yang sama ditambah sekaligus dikeluarkan.');

        return $this->jawab(function () use ($layanan, $kelas, $tambah, $keluarkan): array {
            $hasil = $layanan->kirimPeserta(strtolower($kelas), $tambah, $keluarkan);

            return ['hasil' => $hasil['hasil'], 'data' => ['peserta' => $hasil['peserta'], 'ditolak' => (object) $hasil['ditolak']]];
        });
    }

    /** @param \Closure(): array<string, mixed> $kirim */
    private function jawab(\Closure $kirim): JsonResponse
    {
        try {
            $hasil = $kirim();
        } catch (\Exception $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => 'Neo Feeder tidak menerima data.'], 502);
        }
        $berhasil = in_array($hasil['hasil'], ['dikirim', 'sama'], true);

        return response()->json(['status' => $berhasil ? 'success' : $hasil['hasil']] + $hasil, $berhasil ? 200 : 409);
    }

    /** Menulis ke Neo Feeder. Ditolak (409) kalau isi Feeder berbeda dari "acuan", periodenya tertutup, atau Feeder menolak. */
    public function kirim(Request $request, string $kelas, KelasKuliahService $layanan): JsonResponse
    {
        $kolom = 'array:'.implode(',', KelasKuliahService::KOLOM);
        $input = $request->validate([
            'data' => ['required', $kolom],
            'data.nama_kelas_kuliah' => ['required', 'string', 'max:5'],
            'data.tanggal_mulai_efektif' => ['present', 'nullable', 'date_format:Y-m-d'],
            'data.tanggal_akhir_efektif' => ['present', 'nullable', 'date_format:Y-m-d', 'after:data.tanggal_mulai_efektif'],
            'data.kapasitas' => ['present', 'nullable', 'integer', 'between:1,99999'],
            'acuan' => ['required', $kolom],
            'acuan.nama_kelas_kuliah' => ['required', 'string'],
            'acuan.tanggal_mulai_efektif' => ['present', 'nullable', 'date_format:Y-m-d'],
            'acuan.tanggal_akhir_efektif' => ['present', 'nullable', 'date_format:Y-m-d'],
            'acuan.kapasitas' => ['present', 'nullable', 'integer'],
            'mode' => ['sometimes', 'in:O,F,M'],
            'lingkup' => ['sometimes', 'integer', 'in:1,2,3'],
        ]);

        try {
            $hasil = $layanan->kirim(strtolower($kelas), $input['data'], $input['acuan'], Arr::only($input, ['mode', 'lingkup']));
        } catch (\Exception $e) {
            report($e);

            return response()->json(['status' => 'error', 'message' => 'Neo Feeder tidak menerima perubahan kelas.'], 502);
        }
        $berhasil = in_array($hasil['hasil'], ['dikirim', 'sama'], true);

        return response()->json(['status' => $berhasil ? 'success' : $hasil['hasil']] + $hasil, $berhasil ? 200 : 409);
    }
}
