<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BiodataMahasiswa;
use App\Models\Mahasiswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data mahasiswa per registrasi, berhalaman, untuk sinkronisasi di web-stainas.
 *
 * Satu baris = satu registrasi (id_registrasi_mahasiswa). Satu orang (id_mahasiswa)
 * bisa punya lebih dari satu registrasi, misalnya setelah pindah prodi.
 * NIM tidak dijamin unik: penerima data wajib memakai id_mahasiswa / id_registrasi_mahasiswa sebagai kunci.
 */
class MahasiswaApiController extends Controller
{
    public const LAST_SYNCED_CACHE_KEY = 'mahasiswa_last_synced_at';

    /** Status yang masih berjalan. Status lain (Lulus, Mutasi, Putus Studi, dst.) berarti registrasi sudah selesai. */
    private const STATUS_BERJALAN = ['aktif', 'non-aktif', 'cuti', 'sedang double degree', 'kampus merdeka', 'menunggu ujian'];

    public function index(Request $request): JsonResponse
    {
        // id_prodi boleh satu nilai (?id_prodi=uuid) atau banyak (?id_prodi[]=uuid&id_prodi[]=uuid)
        if (is_string($request->input('id_prodi'))) {
            $request->merge(['id_prodi' => [$request->input('id_prodi')]]);
        }

        $validated = $request->validate([
            'id_prodi' => ['nullable', 'array'],
            'id_prodi.*' => ['uuid'],
            'angkatan' => ['nullable', 'digits:4'],
            'updated_since' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $paginator = Mahasiswa::query()
            ->with('biodata:id_mahasiswa,jenis_kelamin,tempat_lahir,tanggal_lahir,nama_agama')
            ->when($validated['id_prodi'] ?? null, fn ($q, $ids) => $q->whereIn('id_prodi', $ids))
            ->when($validated['angkatan'] ?? null, fn ($q, $tahun) => $q->where('id_periode', 'like', $tahun . '%'))
            ->when($validated['updated_since'] ?? null, fn ($q, $since) => $q->where('updated_at', '>=', $since))
            ->orderBy('id') // urutan stabil agar halaman tidak bergeser selama diambil
            ->paginate($validated['per_page'] ?? 500);

        return response()->json([
            'status' => 'success',
            'data' => $paginator->getCollection()->map(fn (Mahasiswa $mhs) => $this->format($mhs))->values(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'synced_at' => Cache::get(self::LAST_SYNCED_CACHE_KEY),
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Biodata lengkap satu orang (id_mahasiswa), dipakai halaman verifikasi biodata di web-stainas.
     * Data dibaca dari mirror konektor; synced_at menunjukkan kapan mirror terakhir diperbarui.
     */
    public function biodata(string $idMahasiswa): JsonResponse
    {
        abort_unless(Str::isUuid($idMahasiswa), 404);

        $bio = BiodataMahasiswa::find($idMahasiswa);

        if (! $bio) {
            return response()->json(['status' => 'error', 'message' => 'Biodata mahasiswa tidak ditemukan.'], 404);
        }

        $data = collect($bio->toArray())
            ->except(['status_sync', 'created_at'])
            ->map(fn ($v, $k) => str_starts_with($k, 'tanggal_lahir') ? $this->date($v) : $v)
            ->all();
        $data['updated_at'] = $bio->updated_at?->toIso8601String();

        return response()->json([
            'status' => 'success',
            'data' => $data,
            'meta' => ['synced_at' => Cache::get(self::LAST_SYNCED_CACHE_KEY)],
        ]);
    }

    /**
     * Biodata beserta seluruh registrasi, satu baris per orang.
     *
     * ringkas=1 hanya mengirim id, nama, dan sidik data, sehingga penerima bisa
     * mencari data yang berubah tanpa mengambil biodata lengkap.
     */
    public function batch(Request $request): JsonResponse
    {
        if (is_string($request->input('ids'))) {
            $request->merge(['ids' => explode(',', $request->input('ids'))]);
        }

        $ringkas = $request->boolean('ringkas');
        $maks = $ringkas ? 1000 : 100;
        $validated = $request->validate([
            'ringkas' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:berjalan'],
            'angkatan' => ['nullable', 'digits:4'],
            'ids' => ['nullable', 'array', 'max:100'],
            'ids.*' => ['uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . $maks],
        ]);

        $paginator = BiodataMahasiswa::query()
            ->with(['registrasi' => fn ($q) => $q->orderBy('id_registrasi_mahasiswa')])
            ->whereHas('registrasi', function ($q) use ($validated) {
                $q->when($validated['angkatan'] ?? null, fn ($q, $tahun) => $q->where('id_periode', 'like', $tahun . '%'))
                    ->when($validated['status'] ?? null, fn ($q) => $q->where(fn ($q) => $q
                        ->whereNull('nama_status_mahasiswa')
                        ->orWhereIn(DB::raw('lower(trim(nama_status_mahasiswa))'), self::STATUS_BERJALAN)));
            })
            ->when($validated['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id_mahasiswa', $ids))
            ->orderBy('id_mahasiswa')
            ->paginate($validated['per_page'] ?? $maks);

        $data = $paginator->getCollection()->map(function (BiodataMahasiswa $bio) use ($ringkas) {
            $isi = $this->isiLengkap($bio);
            $sidik = hash_hmac('sha256', json_encode($isi, JSON_THROW_ON_ERROR), config('app.key'));

            return $ringkas
                ? ['id_mahasiswa' => $bio->id_mahasiswa, 'nama_mahasiswa' => $bio->nama_mahasiswa, 'sidik' => $sidik]
                : $isi + ['sidik' => $sidik];
        });

        return response()->json([
            'status' => 'success',
            'data' => $data->values(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'synced_at' => Cache::get(self::LAST_SYNCED_CACHE_KEY),
            ],
        ]);
    }

    /** Isi yang menentukan sidik data. Kolom waktu tidak disertakan agar penyegaran tanpa perubahan tetap dianggap sama. */
    private function isiLengkap(BiodataMahasiswa $bio): array
    {
        $isi = collect($bio->attributesToArray())
            ->except(['status_sync', 'created_at', 'updated_at'])
            ->map(fn ($v, $k) => str_starts_with($k, 'tanggal_lahir') ? $this->date($v) : $v)
            ->sortKeys()
            ->all();

        $isi['registrasi'] = $bio->registrasi->map(fn (Mahasiswa $mhs) => [
            'id_registrasi_mahasiswa' => $mhs->id_registrasi_mahasiswa,
            'nim' => $mhs->nim,
            'id_prodi' => $mhs->id_prodi,
            'nama_program_studi' => $mhs->nama_program_studi,
            'id_periode_masuk' => $mhs->id_periode,
            'angkatan' => $mhs->id_periode ? (int) substr($mhs->id_periode, 0, 4) : null,
            'status_mahasiswa' => $mhs->nama_status_mahasiswa === null ? null : trim($mhs->nama_status_mahasiswa),
            'id_periode_keluar' => $mhs->id_periode_keluar,
            'tanggal_keluar' => $this->date($mhs->tanggal_keluar),
        ])->values()->all();

        return $isi;
    }

    private function format(Mahasiswa $mhs): array
    {
        $bio = $mhs->biodata;
        $periodeMasuk = $mhs->id_periode;

        return [
            'id_mahasiswa' => $mhs->id_mahasiswa,
            'id_registrasi_mahasiswa' => $mhs->id_registrasi_mahasiswa,
            'nim' => $mhs->nim,
            'nama_mahasiswa' => $mhs->nama_mahasiswa,
            'jenis_kelamin' => $mhs->jenis_kelamin ?? $bio?->jenis_kelamin,
            'tempat_lahir' => $bio?->tempat_lahir,
            'tanggal_lahir' => $this->date($mhs->tanggal_lahir ?? $bio?->tanggal_lahir),
            'agama' => $mhs->nama_agama ?? $bio?->nama_agama,
            'id_prodi' => $mhs->id_prodi,
            'nama_program_studi' => $mhs->nama_program_studi,
            'id_periode_masuk' => $periodeMasuk,
            'nama_periode_masuk' => $mhs->nama_periode_masuk,
            'angkatan' => $periodeMasuk ? (int) substr($periodeMasuk, 0, 4) : null,
            'status_mahasiswa' => $mhs->nama_status_mahasiswa,
            'id_periode_keluar' => $mhs->id_periode_keluar,
            'tanggal_keluar' => $this->date($mhs->tanggal_keluar),
            'updated_at' => $mhs->updated_at?->toIso8601String(),
        ];
    }

    private function date($value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }
}
