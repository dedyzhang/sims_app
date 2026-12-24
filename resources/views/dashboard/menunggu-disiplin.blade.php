{{-- Baris pengajuan poin/P3 seluruh siswa. Dipakai pemegang izin Mengelola Kedisiplinan. --}}
@php $mdPoin = \App\Models\Setting::get('jenis_aturan', 'p3') === 'poin'; @endphp
@include('dashboard.baris-menunggu', [
    'bmJudul' => 'Pengajuan ' . ($mdPoin ? 'poin' : 'P3'), 'bmKet' => 'Menunggu persetujuan', 'bmIkon' => 'inbox', 'bmTaut' => 'Tinjau',
    'bmJumlah' => ($mdPoin ? \App\Models\PoinTemp::query() : \App\Models\P3Temp::query())->where('status', 'belum')->count(),
    'bmUrl' => route($mdPoin ? 'poin.temp.index' : 'p3.temp.index'),
])
