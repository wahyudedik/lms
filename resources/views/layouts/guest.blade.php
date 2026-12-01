<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        $school = \App\Models\School::active()->first();
        $faviconUrl = $school ? $school->favicon_url : asset('favicon.png');
        $appName = $school ? $school->name : config('app.name');
    @endphp

    <title>{{ $appName }}</title>
    <link rel="icon" type="image/x-icon" href="{{ $faviconUrl }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans text-gray-900 antialiased bg-gray-50">
    <div class="min-h-screen flex flex-col sm:justify-center items-center pt-10 sm:pt-0 px-4">

        <div class="w-full sm:max-w-md bg-white shadow-md rounded-lg overflow-hidden border border-gray-200">
            <div class="px-8 py-8 sm:px-10">
                {{-- Flash messages shared by every guest page (login, register, ...) --}}
                @if (session('error'))
                    <div
                        class="mb-4 flex items-start gap-2 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                        <i class="fas fa-exclamation-circle mt-0.5"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                @php
                    // Some pages use session('status') as a machine-readable code
                    // (e.g. "verification-link-sent") and render their own block.
                    // Only surface plain human-readable status messages here.
                    $guestStatus = session('status');
                @endphp

                @if (is_string($guestStatus) && $guestStatus !== '' && $guestStatus !== 'verification-link-sent')
                    <div
                        class="mb-4 flex items-start gap-2 px-4 py-3 rounded-lg bg-green-50 border border-green-200 text-green-700 text-sm">
                        <i class="fas fa-check-circle mt-0.5"></i>
                        <span>{{ $guestStatus }}</span>
                    </div>
                @endif

                {{ $slot }}
            </div>
        </div>

        <div class="mt-6 text-center text-sm text-gray-600">
            <p>&copy; {{ date('Y') }} Learning Management System. {{ __('All rights reserved.') }}</p>
        </div>
    </div>
</body>

</html>
