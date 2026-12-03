<x-app-layout>
    @php
        $hasNameFilter = filled(request('name'));
        $hasScoreFilter = filled(request('min_score')) || filled(request('max_score'));
        $hasResultFilter = filled(request('result'));
        $hasDateFilter = filled(request('from')) || filled(request('to'));
    @endphp

    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <p class="text-sm text-gray-500 uppercase tracking-wide font-semibold">Laporan Ujian</p>
                <h2 class="font-semibold text-2xl text-gray-800 leading-tight flex items-center gap-2">
                    <i class="fas fa-chart-line text-indigo-600"></i>
                    {{ $exam->title }}
                </h2>
                <p class="text-gray-600 text-sm mt-1">Kursus: {{ $exam->course->title }}</p>
            </div>
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-3">
                    <form action="" method="GET" id="exportForm" class="flex items-center gap-2">
                        <select name="class_id" id="export_class_id"
                            class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 py-2 pl-3 pr-8">
                            <option value="">Semua Kelas</option>
                            @foreach ($classes as $class)
                                <option value="{{ $class->id }}"
                                    {{ request('class_id') == $class->id ? 'selected' : '' }}>
                                    {{ $class->name }}
                                </option>
                            @endforeach
                        </select>
                        <button type="button" onclick="submitExport('excel')"
                            title="Nilai terbaik dari maksimal 3 percobaan, diurutkan Kelas A-Z lalu Nama A-Z, dan sudah dilengkapi filter otomatis (Data → Filter)."
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white font-semibold rounded-lg hover:bg-green-700 transition-all duration-200 shadow-sm hover:shadow-md whitespace-nowrap">
                            <i class="fas fa-file-excel"></i>
                            Export Excel (Nilai Terbaik)
                        </button>
                        <button type="button" onclick="submitExport('pdf')"
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-red-600 text-white font-semibold rounded-lg hover:bg-red-700 transition-all duration-200 shadow-sm hover:shadow-md whitespace-nowrap">
                            <i class="fas fa-file-pdf"></i>
                            Export PDF
                        </button>
                    </form>
                    <a href="{{ route('admin.exams.show', $exam) }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm whitespace-nowrap">
                        <i class="fas fa-arrow-left"></i>
                        Kembali
                    </a>
                </div>
                <p class="text-xs text-gray-500 md:text-right md:pr-1">
                    <i class="fas fa-info-circle mr-1"></i>
                    File Excel berisi nilai terbaik dari maksimal 3 percobaan, diurutkan Kelas A-Z lalu Nama A-Z,
                    dan sudah dilengkapi filter otomatis (Data → Filter).
                </p>
            </div>

            <script>
                function submitExport(type) {
                    // Salin seluruh filter tabel yang sedang aktif, lalu override class_id
                    // dengan pilihan pada form export (jika ada).
                    const params = new URLSearchParams(window.location.search);
                    params.delete('page');
                    params.delete('tab');

                    const classId = document.getElementById('export_class_id')?.value ?? '';
                    if (classId) {
                        params.set('class_id', classId);
                    } else {
                        params.delete('class_id');
                    }

                    const baseUrl = type === 'excel' ?
                        "{{ route('admin.reports.export-grades-excel', $exam) }}" :
                        "{{ route('admin.reports.export-grades-pdf', $exam) }}";

                    const query = params.toString();
                    window.location.href = baseUrl + (query ? '?' + query : '');
                }
            </script>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Statistics -->
            <div class="bg-white overflow-hidden shadow-md rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">
                        <i class="fas fa-chart-bar text-indigo-600 mr-2"></i>Statistik Ujian
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Total Attempts -->
                        <div class="bg-white rounded-lg p-4 shadow-md border-l-4 border-blue-600">
                            <div class="flex items-center">
                                <div class="p-3 bg-blue-100 rounded-lg mr-3">
                                    <i class="fas fa-clipboard-list text-blue-600 text-2xl"></i>
                                </div>
                                <div>
                                    <div class="text-blue-600 text-xs font-semibold mb-1">Total Percobaan</div>
                                    <div class="text-2xl font-bold text-blue-900">
                                        {{ number_format($statistics['total_attempts']) }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Completed -->
                        <div class="bg-white rounded-lg p-4 shadow-md border-l-4 border-green-600">
                            <div class="flex items-center">
                                <div class="p-3 bg-green-100 rounded-lg mr-3">
                                    <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                                </div>
                                <div>
                                    <div class="text-green-600 text-xs font-semibold mb-1">Selesai Dinilai</div>
                                    <div class="text-2xl font-bold text-green-900">
                                        {{ number_format($statistics['completed_attempts']) }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Average Score -->
                        <div class="bg-white rounded-lg p-4 shadow-md border-l-4 border-indigo-600">
                            <div class="flex items-center">
                                <div class="p-3 bg-indigo-100 rounded-lg mr-3">
                                    <i class="fas fa-chart-line text-indigo-600 text-2xl"></i>
                                </div>
                                <div>
                                    <div class="text-indigo-600 text-xs font-semibold mb-1">Rata-rata Nilai</div>
                                    <div class="text-2xl font-bold text-indigo-900">
                                        {{ $statistics['average_score'] !== null ? number_format($statistics['average_score'], 2) . '%' : '-' }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pass Rate -->
                        <div class="bg-white rounded-lg p-4 shadow-md border-l-4 border-teal-600">
                            <div class="flex items-center">
                                <div class="p-3 bg-teal-100 rounded-lg mr-3">
                                    <i class="fas fa-percentage text-teal-600 text-2xl"></i>
                                </div>
                                <div>
                                    <div class="text-teal-600 text-xs font-semibold mb-1">Tingkat Kelulusan</div>
                                    <div class="text-2xl font-bold text-teal-900">
                                        {{ number_format($statistics['pass_rate'], 1) }}%</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-6">
                        <div class="p-3 bg-green-50 rounded-lg border border-green-100">
                            <dt class="text-xs font-semibold text-green-700 mb-1">Nilai Tertinggi</dt>
                            <dd class="text-2xl font-bold text-green-900">
                                {{ $statistics['highest_score'] !== null ? number_format($statistics['highest_score'], 2) . '%' : '-' }}
                            </dd>
                        </div>
                        <div class="p-3 bg-red-50 rounded-lg border border-red-100">
                            <dt class="text-xs font-semibold text-red-700 mb-1">Nilai Terendah</dt>
                            <dd class="text-2xl font-bold text-red-900">
                                {{ $statistics['lowest_score'] !== null ? number_format($statistics['lowest_score'], 2) . '%' : '-' }}
                            </dd>
                        </div>
                        <div class="p-3 bg-blue-50 rounded-lg border border-blue-100">
                            <dt class="text-xs font-semibold text-blue-700 mb-1">Nilai Minimal Kelulusan</dt>
                            <dd class="text-2xl font-bold text-blue-900">{{ $exam->pass_score }}%</dd>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Attempts Table -->
            <div class="bg-white overflow-hidden shadow-md rounded-lg">
                <div class="p-6">
                    <!-- Tabs Navigation -->
                    <div
                        class="mb-6 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <nav class="-mb-px flex space-x-6" aria-label="Tabs">
                            <a href="{{ request()->fullUrlWithQuery(['tab' => 'attempts', 'page' => null]) }}"
                                class="flex items-center gap-2 pb-4 px-1 border-b-2 text-sm font-semibold transition-all duration-200 {{ $activeTab === 'attempts' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                <i class="fas fa-list-ol"></i>
                                {{ __('Sudah Mengerjakan') }}
                                <span
                                    class="inline-flex items-center justify-center px-2 py-0.5 ml-1 text-xs font-bold leading-none rounded-full {{ $activeTab === 'attempts' ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $statistics['total_attempts'] }}
                                </span>
                            </a>
                            <a href="{{ request()->fullUrlWithQuery(['tab' => 'unattempted', 'page' => null]) }}"
                                class="flex items-center gap-2 pb-4 px-1 border-b-2 text-sm font-semibold transition-all duration-200 {{ $activeTab === 'unattempted' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                <i class="fas fa-user-slash"></i>
                                {{ __('Belum Mengerjakan') }}
                                <span
                                    class="inline-flex items-center justify-center px-2 py-0.5 ml-1 text-xs font-bold leading-none rounded-full {{ $activeTab === 'unattempted' ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $unattemptedCount }}
                                </span>
                            </a>
                        </nav>

                        @if ($activeTab === 'unattempted')
                            <form action="{{ request()->url() }}" method="GET"
                                class="pb-4 sm:pb-3 flex flex-wrap items-center gap-4" id="unattemptedFilter">
                                <input type="hidden" name="tab" value="unattempted">
                                <div class="flex items-center gap-2">
                                    <label for="class_id" class="text-sm font-semibold text-gray-700">Kelas:</label>
                                    <select name="class_id" id="class_id" onchange="this.form.submit()"
                                        class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 py-1.5 pl-3 pr-8">
                                        <option value="">Semua Kelas</option>
                                        @foreach ($classes as $class)
                                            <option value="{{ $class->id }}"
                                                {{ request('class_id') == $class->id ? 'selected' : '' }}>
                                                {{ $class->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </form>
                        @endif
                    </div>

                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">
                                @if ($activeTab === 'unattempted')
                                    <i class="fas fa-user-slash text-indigo-600 mr-2"></i>Daftar Siswa Belum
                                    Mengerjakan
                                    Ujian
                                @else
                                    <i class="fas fa-list text-indigo-600 mr-2"></i>Daftar Percobaan Ujian
                                @endif
                            </h3>
                            <p class="text-sm text-gray-500 mt-1">
                                @if ($activeTab === 'unattempted')
                                    Menampilkan {{ $unattemptedUsers->total() }} siswa (diurutkan sesuai abjad)
                                @else
                                    Menampilkan {{ $attempts->total() }} percobaan (status selesai, diurutkan sesuai
                                    abjad)
                                @endif
                            </p>
                        </div>
                        <div class="text-sm text-gray-500">
                            <i class="fas fa-clock text-gray-400 mr-1"></i>Durasi: {{ $exam->duration_minutes }} menit
                            •
                            <i class="fas fa-list text-gray-400 mr-1"></i>Total Soal: {{ $exam->questions->count() }}
                        </div>
                    </div>

                    @if ($activeTab === 'unattempted')
                        @if ($unattemptedUsers->count() > 0)
                            <div class="overflow-x-auto border border-gray-200 rounded-lg">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th scope="col"
                                                class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Siswa
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Kelas
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        @foreach ($unattemptedUsers as $student)
                                            <tr class="hover:bg-gray-50 transition-colors">
                                                <td class="px-6 py-4">
                                                    <div class="flex items-center">
                                                        <div class="flex-shrink-0 h-10 w-10">
                                                            <img class="h-10 w-10 rounded-full object-cover"
                                                                src="{{ $student->profile_photo_url }}"
                                                                alt="{{ $student->name }}">
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-semibold text-gray-900">
                                                                {{ $student->name }}
                                                            </div>
                                                            <div class="text-sm text-gray-500">
                                                                {{ $student->email }}
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                                    <div class="text-sm text-gray-900">
                                                        {{ $student->schoolClass->name ?? 'Tidak ada kelas' }}
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                                    <span
                                                        class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                                        <i class="fas fa-exclamation-circle mr-1"></i>Belum Mengerjakan
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-6">
                                {{ $unattemptedUsers->links() }}
                            </div>
                        @else
                            <div class="flex flex-col items-center justify-center text-gray-500 py-12">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                                    <i class="fas fa-check-double text-gray-400 text-2xl"></i>
                                </div>
                                <p class="text-sm font-semibold">Semua siswa sudah mengerjakan ujian ini.</p>
                            </div>
                        @endif
                    @else
                        <form id="resultsFilter" method="GET" action="{{ request()->url() }}"
                            x-data="{ filterOpen: null }" @click.outside="filterOpen = null">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <input type="hidden" name="class_id" value="{{ request('class_id') }}">
                            <input type="hidden" name="filter"
                                value="{{ request('filter') === 'best' ? 'best' : 'all' }}">

                            <div class="mb-4 flex flex-wrap items-center gap-4">
                                <div class="flex items-center gap-2">
                                    <label for="results_class_id"
                                        class="text-sm font-semibold text-gray-700">Kelas:</label>
                                    <select name="class_id" id="results_class_id" onchange="this.form.submit()"
                                        class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 py-1.5 pl-3 pr-8">
                                        <option value="">Semua Kelas</option>
                                        @foreach ($classes as $class)
                                            <option value="{{ $class->id }}"
                                                {{ request('class_id') == $class->id ? 'selected' : '' }}>
                                                {{ $class->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="flex items-center gap-2">
                                    <label for="results_filter"
                                        class="text-sm font-semibold text-gray-700">Filter:</label>
                                    <select name="filter" id="results_filter" onchange="this.form.submit()"
                                        class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 py-1.5 pl-3 pr-8">
                                        <option value="all" {{ request('filter') !== 'best' ? 'selected' : '' }}>
                                            Semua Percobaan</option>
                                        <option value="best" {{ request('filter') === 'best' ? 'selected' : '' }}>
                                            Nilai Terbaik</option>
                                    </select>
                                </div>

                                @if ($hasNameFilter || $hasScoreFilter || $hasResultFilter || $hasDateFilter)
                                    <a href="{{ request()->url() . '?tab=' . $activeTab }}"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg hover:bg-indigo-100 transition">
                                        <i class="fas fa-eraser"></i>
                                        Hapus semua filter kolom
                                    </a>
                                @endif
                            </div>

                            <div class="overflow-x-auto border border-gray-200 rounded-lg">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th scope="col"
                                                class="relative px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center gap-1">
                                                    <span>Peserta</span>
                                                    <span class="relative inline-flex">
                                                        <button type="button"
                                                            @click="filterOpen = filterOpen === 'name' ? null : 'name'"
                                                            class="inline-flex items-center justify-center rounded-full p-1 transition hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-indigo-400"
                                                            aria-label="Filter nama peserta"
                                                            title="Filter nama peserta">
                                                            <i
                                                                class="fas fa-filter text-[10px] {{ $hasNameFilter ? 'text-indigo-600' : 'text-gray-400' }}"></i>
                                                        </button>
                                                        <span x-show="{{ $hasNameFilter ? 'true' : 'false' }}"
                                                            class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-indigo-600"></span>
                                                    </span>
                                                </div>
                                                <div x-show="filterOpen === 'name'" x-cloak x-transition
                                                    class="absolute z-50 mt-2 w-64 rounded-lg border border-gray-200 bg-white p-3 text-left normal-case tracking-normal shadow-xl font-normal">
                                                    <label for="filter_name"
                                                        class="block text-xs font-semibold text-gray-700 mb-1">Nama
                                                        siswa / tamu</label>
                                                    <input type="text" name="name" id="filter_name"
                                                        value="{{ request('name') }}" placeholder="Cari nama..."
                                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                    <div class="mt-3 flex items-center gap-2">
                                                        <button type="submit"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition">
                                                            <i class="fas fa-check"></i> Terapkan
                                                        </button>
                                                        <a href="{{ request()->url() . '?tab=' . $activeTab }}"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition">
                                                            Reset
                                                        </a>
                                                    </div>
                                                </div>
                                            </th>
                                            <th scope="col"
                                                class="relative px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center gap-1">
                                                    <span>Nilai</span>
                                                    <span class="relative inline-flex">
                                                        <button type="button"
                                                            @click="filterOpen = filterOpen === 'score' ? null : 'score'"
                                                            class="inline-flex items-center justify-center rounded-full p-1 transition hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-indigo-400"
                                                            aria-label="Filter nilai" title="Filter rentang nilai">
                                                            <i
                                                                class="fas fa-filter text-[10px] {{ $hasScoreFilter ? 'text-indigo-600' : 'text-gray-400' }}"></i>
                                                        </button>
                                                        <span x-show="{{ $hasScoreFilter ? 'true' : 'false' }}"
                                                            class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-indigo-600"></span>
                                                    </span>
                                                </div>
                                                <div x-show="filterOpen === 'score'" x-cloak x-transition
                                                    class="absolute z-50 mt-2 w-64 rounded-lg border border-gray-200 bg-white p-3 text-left normal-case tracking-normal shadow-xl font-normal">
                                                    <div class="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <label for="filter_min_score"
                                                                class="block text-xs font-semibold text-gray-700 mb-1">Min</label>
                                                            <input type="number" name="min_score"
                                                                id="filter_min_score" min="0" max="100"
                                                                step="0.01" value="{{ request('min_score') }}"
                                                                placeholder="0"
                                                                class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                        </div>
                                                        <div>
                                                            <label for="filter_max_score"
                                                                class="block text-xs font-semibold text-gray-700 mb-1">Maks</label>
                                                            <input type="number" name="max_score"
                                                                id="filter_max_score" min="0" max="100"
                                                                step="0.01" value="{{ request('max_score') }}"
                                                                placeholder="100"
                                                                class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                        </div>
                                                    </div>
                                                    <div class="mt-3 flex items-center gap-2">
                                                        <button type="submit"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition">
                                                            <i class="fas fa-check"></i> Terapkan
                                                        </button>
                                                        <a href="{{ request()->url() . '?tab=' . $activeTab }}"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition">
                                                            Reset
                                                        </a>
                                                    </div>
                                                </div>
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Poin
                                            </th>
                                            <th scope="col"
                                                class="relative px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center gap-1">
                                                    <span>Status</span>
                                                    <span class="relative inline-flex">
                                                        <button type="button"
                                                            @click="filterOpen = filterOpen === 'result' ? null : 'result'"
                                                            class="inline-flex items-center justify-center rounded-full p-1 transition hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-indigo-400"
                                                            aria-label="Filter status"
                                                            title="Filter status kelulusan">
                                                            <i
                                                                class="fas fa-filter text-[10px] {{ $hasResultFilter ? 'text-indigo-600' : 'text-gray-400' }}"></i>
                                                        </button>
                                                        <span x-show="{{ $hasResultFilter ? 'true' : 'false' }}"
                                                            class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-indigo-600"></span>
                                                    </span>
                                                </div>
                                                <div x-show="filterOpen === 'result'" x-cloak x-transition
                                                    class="absolute z-50 mt-2 w-64 rounded-lg border border-gray-200 bg-white p-3 text-left normal-case tracking-normal shadow-xl font-normal">
                                                    <label for="filter_result"
                                                        class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
                                                    <select name="result" id="filter_result"
                                                        class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                        <option value="">Semua</option>
                                                        <option value="passed"
                                                            {{ request('result') === 'passed' ? 'selected' : '' }}>
                                                            Lulus</option>
                                                        <option value="failed"
                                                            {{ request('result') === 'failed' ? 'selected' : '' }}>
                                                            Tidak Lulus</option>
                                                        <option value="pending"
                                                            {{ request('result') === 'pending' ? 'selected' : '' }}>
                                                            Belum Dinilai</option>
                                                    </select>
                                                    <div class="mt-3 flex items-center gap-2">
                                                        <button type="submit"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition">
                                                            <i class="fas fa-check"></i> Terapkan
                                                        </button>
                                                        <a href="{{ request()->url() . '?tab=' . $activeTab }}"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition">
                                                            Reset
                                                        </a>
                                                    </div>
                                                </div>
                                            </th>
                                            <th scope="col"
                                                class="relative px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                <div class="flex items-center gap-1">
                                                    <span>Waktu Submit</span>
                                                    <span class="relative inline-flex">
                                                        <button type="button"
                                                            @click="filterOpen = filterOpen === 'date' ? null : 'date'"
                                                            class="inline-flex items-center justify-center rounded-full p-1 transition hover:bg-indigo-100 focus:outline-none focus:ring-2 focus:ring-indigo-400"
                                                            aria-label="Filter tanggal submit"
                                                            title="Filter rentang tanggal submit">
                                                            <i
                                                                class="fas fa-filter text-[10px] {{ $hasDateFilter ? 'text-indigo-600' : 'text-gray-400' }}"></i>
                                                        </button>
                                                        <span x-show="{{ $hasDateFilter ? 'true' : 'false' }}"
                                                            class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-indigo-600"></span>
                                                    </span>
                                                </div>
                                                <div x-show="filterOpen === 'date'" x-cloak x-transition
                                                    class="absolute right-0 z-50 mt-2 w-72 rounded-lg border border-gray-200 bg-white p-3 text-left normal-case tracking-normal shadow-xl font-normal">
                                                    <div class="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <label for="filter_from"
                                                                class="block text-xs font-semibold text-gray-700 mb-1">Dari</label>
                                                            <input type="date" name="from" id="filter_from"
                                                                value="{{ request('from') }}"
                                                                class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                        </div>
                                                        <div>
                                                            <label for="filter_to"
                                                                class="block text-xs font-semibold text-gray-700 mb-1">Sampai</label>
                                                            <input type="date" name="to" id="filter_to"
                                                                value="{{ request('to') }}"
                                                                class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                        </div>
                                                    </div>
                                                    <div class="mt-3 flex items-center gap-2">
                                                        <button type="submit"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition">
                                                            <i class="fas fa-check"></i> Terapkan
                                                        </button>
                                                        <a href="{{ request()->url() . '?tab=' . $activeTab }}"
                                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition">
                                                            Reset
                                                        </a>
                                                    </div>
                                                </div>
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Durasi
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Pelanggaran
                                            </th>
                                            <th scope="col"
                                                class="px-6 py-3 text-right text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        @forelse ($attempts as $attempt)
                                            <tr class="hover:bg-gray-50 transition-colors">
                                                <td class="px-6 py-4">
                                                    @php
                                                        $attemptUser = $attempt->user;
                                                        $isGuest = $attempt->is_guest;
                                                        $displayName = $isGuest
                                                            ? $attempt->guest_name ?? 'Tamu'
                                                            : $attemptUser->name ?? 'Tidak diketahui';
                                                        $displayEmail = $isGuest
                                                            ? $attempt->guest_email ?? '-'
                                                            : $attemptUser->email ?? '-';
                                                        $avatarUrl =
                                                            $attemptUser?->profile_photo_url ??
                                                            asset('images/avatars/default-avatar.png');
                                                    @endphp
                                                    <div class="flex items-center">
                                                        <div class="flex-shrink-0 h-10 w-10">
                                                            <img class="h-10 w-10 rounded-full object-cover"
                                                                src="{{ $avatarUrl }}" alt="{{ $displayName }}">
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-semibold text-gray-900">
                                                                {{ $displayName }}
                                                            </div>
                                                            <div class="text-sm text-gray-500">
                                                                {{ $displayEmail }}
                                                            </div>
                                                            @if (!$isGuest && $attemptUser?->schoolClass)
                                                                <div
                                                                    class="text-xs text-indigo-600 font-semibold mt-0.5">
                                                                    <i
                                                                        class="fas fa-school mr-1"></i>{{ $attemptUser->schoolClass->name }}
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    @if (!is_null($attempt->score))
                                                        <span
                                                            class="font-bold">{{ number_format($attempt->score, 2) }}%</span>
                                                    @else
                                                        <span class="text-gray-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    @if ($attempt->total_points_possible)
                                                        {{ number_format($attempt->total_points_earned, 2) }} /
                                                        {{ number_format($attempt->total_points_possible, 2) }}
                                                    @else
                                                        <span class="text-gray-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    {!! $attempt->status_badge !!}
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-500 whitespace-nowrap">
                                                    {{ $attempt->submitted_at ? $attempt->submitted_at->format('d M Y H:i') : '-' }}
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-500 whitespace-nowrap">
                                                    @if ($attempt->time_spent)
                                                        {{ gmdate('H:i:s', $attempt->time_spent) }}
                                                    @else
                                                        -
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                                    @if ($attempt->tab_switches > 0 || $attempt->fullscreen_exits > 0)
                                                        <div class="text-sm text-red-600">
                                                            @if ($attempt->tab_switches > 0)
                                                                <div><i class="fas fa-window-restore mr-1"></i>Tab:
                                                                    {{ $attempt->tab_switches }}x</div>
                                                            @endif
                                                            @if ($attempt->fullscreen_exits > 0)
                                                                <div><i class="fas fa-expand mr-1"></i>FS:
                                                                    {{ $attempt->fullscreen_exits }}x</div>
                                                            @endif
                                                        </div>
                                                    @else
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                                            <i class="fas fa-check mr-1"></i>Bersih
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="px-6 py-4 text-right text-sm font-medium whitespace-nowrap">
                                                    @if ($exam->questions->where('type', 'essay')->count() > 0)
                                                        <a href="{{ route('admin.exams.review-essays', $exam) }}"
                                                            class="text-indigo-600 hover:text-indigo-800 font-semibold">
                                                            Review Essay
                                                        </a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="px-6 py-12 text-center">
                                                    <div
                                                        class="flex flex-col items-center justify-center text-gray-500">
                                                        <div
                                                            class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                                                            <i class="fas fa-inbox text-gray-400 text-2xl"></i>
                                                        </div>
                                                        <p class="text-sm font-semibold">Belum ada percobaan ujian yang
                                                            selesai.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-6">
                                {{ $attempts->links() }}
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
