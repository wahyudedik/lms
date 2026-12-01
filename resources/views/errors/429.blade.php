@extends('errors.layout')

@section('title', 'Terlalu Banyak Permintaan (429)')
@section('code', '429')
@section('icon-bg', 'from-teal-500 to-emerald-600')
@section('badge-bg', 'bg-teal-50 text-teal-800')

@section('icon')
    <i class="fas fa-hand"></i>
@endsection

@section('message', 'Aktivitas Terlalu Cepat')

@section('description')
    Maaf, sistem menerima terlalu banyak permintaan dari perangkat Anda dalam waktu singkat (rate limit). Silakan tunggu
    beberapa menit sebelum mencoba mengakses kembali.
@endsection

@section('action')
    <a href="{{ route('login') }}"
        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-3 bg-blue-600 text-white font-semibold rounded-xl hover:bg-blue-700 shadow-sm transition-all duration-150 text-sm">
        <i class="fas fa-sign-in-alt"></i>
        Kembali ke Login
    </a>
@endsection
