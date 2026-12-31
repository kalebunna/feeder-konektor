@extends('templates.layout')

@section('title', 'Mata Kuliah')
@section('page-title', 'Mata Kuliah')

@push('css')
    <link href="{{ asset('templates/assets/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
@endpush

@section('content')
    <div class="card">
        <div class="card-header border-bottom">
            <div class="d-flex justify-content-between align-items-center">
                <h4 class="card-title mb-0">Mata Kuliah</h4>
                <button id="btn-sync" class="btn btn-info btn-sm">
                    <i class="fas fa-sync-alt"></i> Sinkronkan dari Feeder
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered w-100">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kode</th>
                            <th>Mata Kuliah</th>
                            <th>Program Studi</th>
                            <th>Jenis</th>
                            <th>SKS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mataKuliah as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item->kode_mata_kuliah }}</td>
                                <td>{{ $item->nama_mata_kuliah }}</td>
                                <td>{{ $item->nama_program_studi ?? $item->id_prodi }}</td>
                                <td>{{ $item->nama_jenis_mata_kuliah ?? '-' }}</td>
                                <td>{{ (float) $item->sks_mata_kuliah }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center">Belum ada data. Sinkronkan dari Feeder terlebih dahulu.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script src="{{ asset('templates/assets/libs/sweetalert2/sweetalert2.min.js') }}"></script>
    <script>
        $('#btn-sync').on('click', function() {
            var $tombol = $(this).prop('disabled', true);
            $.post("{{ route('mata-kuliah.sync') }}", { _token: "{{ csrf_token() }}" })
                .done(function(respons) {
                    Swal.fire({ title: respons.success ? 'Berhasil!' : 'Gagal', text: respons.message, icon: respons.success ? 'success' : 'error' })
                        .then(function() { if (respons.success) location.reload(); });
                })
                .fail(function() {
                    Swal.fire({ title: 'Gagal', text: 'Sinkronisasi gagal. Muat ulang halaman lalu coba lagi.', icon: 'error' });
                })
                .always(function() { $tombol.prop('disabled', false); });
        });
    </script>
@endpush
