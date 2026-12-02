<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ __('Ujian Dijeda') }} - {{ $exam->title }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body class="font-sans antialiased bg-gray-50">
    @php
        $remaining = $attempt->getTimeRemaining();
        $remainingLabel =
            $remaining === null
                ? '--:--'
                : sprintf('%02d:%02d', intdiv(max(0, $remaining), 60), max(0, $remaining) % 60);
    @endphp

    <div class="min-h-screen py-12 px-4">
        <div class="mx-auto max-w-2xl">
            <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-xl">
                <div class="p-8 text-center">
                    <div
                        class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-shield-halved text-3xl"></i>
                    </div>

                    <h1 class="text-2xl font-bold text-gray-900">{{ __('Ujian Dijeda') }}</h1>
                    <p class="mt-1 text-sm text-gray-500">{{ $exam->title }}</p>

                    <div class="mt-4">
                        <span
                            class="inline-flex items-center rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
                            <i class="fas fa-triangle-exclamation mr-1"></i>
                            {{ __('Ujian dihentikan karena pelanggaran berulang') }}
                        </span>
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase text-gray-500">{{ __('Waktu Tersisa') }}</p>
                            <p class="mt-1 font-mono text-xl font-bold text-gray-900">{{ $remainingLabel }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase text-gray-500">{{ __('Waktu Dijeda') }}</p>
                            <p class="mt-1 text-sm font-bold text-gray-900">
                                {{ optional($attempt->paused_at)->format('d M Y H:i') ?? '—' }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-left">
                        <p class="text-sm text-amber-900">
                            <i class="fas fa-circle-info mr-1"></i>
                            <strong>{{ __('Ujian Anda TIDAK dihanguskan.') }}</strong>
                            {{ __('Sisa waktu berhenti selama dijeda. Hubungi pengawas untuk melanjutkan ujian. Setelah blokir dibuka, muat ulang halaman ini agar ujian dilanjutkan dari sisa waktu tersebut.') }}
                        </p>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                        <button type="button" onclick="window.location.reload()"
                            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 font-semibold text-white hover:bg-blue-700">
                            <i class="fas fa-rotate-right"></i>{{ __('Muat Ulang Halaman') }}
                        </button>

                        <a href="{{ route('guest.exams.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-5 py-2.5 font-semibold text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-arrow-left"></i>{{ __('Kembali ke Halaman Token') }}
                        </a>
                    </div>

                    <p class="mt-4 text-xs text-gray-500">
                        <i class="fas fa-hourglass-half mr-1"></i>
                        {{ __('Menunggu pengawas membuka blokir ujian.') }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
