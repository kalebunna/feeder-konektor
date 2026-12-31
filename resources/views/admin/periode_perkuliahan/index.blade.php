@extends('templates.layout')

@section('title', 'Periode Perkuliahan')
@section('page-title', 'Periode Perkuliahan')

@push('css')
    <link href="{{ asset('templates/assets/libs/sweetalert2/sweetalert2.min.css') }}" rel="stylesheet" type="text/css" />
@endpush

@section('content')
    <div class="card">
        <div class="card-header border-bottom">
            <div class="d-flex justify-content-between align-items-center">
                <h4 class="card-title mb-0">Periode Perkuliahan</h4>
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
                            <th>Semester</th>
                            <th>Program Studi</th>
                            <th>Awal Kuliah</th>
                            <th>Akhir Kuliah</th>
                            <th>Minggu Pertemuan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($periode as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item->nama_semester ?? $item->id_semester }}</td>
                                <td>{{ $item->nama_program_studi ?? $item->id_prodi }}</td>
                                <td>{{ $item->tanggal_awal_perkuliahan->format('d-m-Y') }}</td>
                                <td>{{ $item->tanggal_akhir_perkuliahan->format('d-m-Y') }}</td>
                                <td>{{ $item->jumlah_minggu_pertemuan ?: '-' }}</td>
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
            $.post("{{ route('periode-perkuliahan.sync') }}", { _token: "{{ csrf_token() }}" })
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
