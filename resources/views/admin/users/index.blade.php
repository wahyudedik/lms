{{-- @var \Illuminate\Pagination\LengthAwarePaginator|\App\Models\User[] $users --}}
{{-- @var \Illuminate\Database\Eloquent\Collection|\App\Models\SchoolClass[] $classes --}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                <i class="fas fa-users mr-2"></i>{{ __('User Management') }}
            </h2>
            <div class="flex gap-2">
                <a href="{{ route('admin.users.export', request()->query()) }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white font-semibold rounded-lg hover:bg-green-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-download"></i>
                    {{ __('Export') }}
                </a>
                <a href="{{ route('admin.users.import') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-purple-600 text-white font-semibold rounded-lg hover:bg-purple-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-upload"></i>
                    {{ __('Import Users') }}
                </a>
                <a href="{{ route('admin.users.create') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-user-plus"></i>
                    {{ __('Add New User') }}
                </a>
            </div>
        </div>
    </x-slot>

    {{-- Kartu status import terkini (sumber data: tabel user_imports via queue) --}}
    @if (!empty($latestUserImport))
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-6"
            @if (in_array($latestUserImport->status, ['pending', 'processing'], true)) x-data x-init="setTimeout(() => location.reload(), 5000)" @endif>
            @if (in_array($latestUserImport->status, ['pending', 'processing'], true))
                {{-- Masih berjalan: indikator progres + auto-refresh tiap 5 detik --}}
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 shadow-sm">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-circle-notch fa-spin text-blue-600 text-lg"></i>
                        <div>
                            <p class="text-sm font-semibold text-blue-800">
                                {{ $latestUserImport->status === 'pending'
                                    ? __('Import user menunggu diproses...')
                                    : __('Import user sedang diproses di background...') }}
                            </p>
                            <p class="text-xs text-blue-600 mt-0.5">
                                {{ $latestUserImport->file_name }} —
                                {{ __('halaman ini diperbarui otomatis setiap 5 detik') }}
                            </p>
                        </div>
                    </div>
                </div>
            @elseif ($latestUserImport->status === 'completed')
                {{-- Selesai: ringkasan + detail baris gagal dari kolom errors --}}
                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <p class="text-sm font-semibold text-gray-800 mb-1">
                        <i class="fas fa-check-circle text-green-600 mr-1"></i>
                        {{ __('Import user selesai') }}
                        <span class="font-normal text-gray-500">({{ $latestUserImport->file_name }})</span>
                    </p>
                    <p class="text-sm text-gray-700">
                        {{ $latestUserImport->created_count ?? 0 }} {{ __('baru') }},
                        {{ $latestUserImport->updated_count ?? 0 }} {{ __('diperbarui') }},
                        {{ $latestUserImport->failed_count ?? 0 }} {{ __('gagal') }}
                        @if ($latestUserImport->finished_at)
                            <span class="text-xs text-gray-400">—
                                {{ $latestUserImport->finished_at->format('d/m/Y H:i') }}</span>
                        @endif
                    </p>
                    @if (($latestUserImport->failed_count ?? 0) > 0 && !empty($latestUserImport->errors))
                        <div class="mt-3 bg-amber-50 border border-amber-200 rounded-lg p-3">
                            <p class="text-sm font-semibold text-amber-800 mb-1">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                {{ __('Detail baris yang gagal diimpor:') }}
                            </p>
                            <ul
                                class="list-disc list-inside text-sm text-amber-700 space-y-0.5 max-h-48 overflow-y-auto">
                                @foreach ($latestUserImport->errors as $detail)
                                    <li>{{ $detail }}</li>
                                @endforeach
                            </ul>
                            <p class="text-xs text-amber-600 mt-2">
                                {{ __('Detail lengkap juga tersedia di storage/logs/laravel.log') }}
                            </p>
                        </div>
                    @endif
                </div>
            @elseif ($latestUserImport->status === 'failed')
                {{-- Gagal: pesan error --}}
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 shadow-sm">
                    <p class="text-sm font-semibold text-red-800 mb-1">
                        <i class="fas fa-times-circle mr-1"></i>
                        {{ __('Import user gagal') }}
                        <span class="font-normal text-red-600">({{ $latestUserImport->file_name }})</span>
                    </p>
                    @if (!empty($latestUserImport->errors))
                        <ul class="list-disc list-inside text-sm text-red-700 space-y-0.5 max-h-32 overflow-y-auto">
                            @foreach ($latestUserImport->errors as $detail)
                                <li>{{ $detail }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Fallback kompatibilitas: detail dari session (jalur sync / tanpa record) --}}
    @if (empty($latestUserImport) && session('import_errors') && count(session('import_errors')) > 0)
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-6">
            <div class="bg-amber-50 border border-amber-200 rounded-lg p-4 shadow-sm">
                <p class="text-sm font-semibold text-amber-800 mb-2">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    {{ __('Detail baris yang gagal diimpor:') }}
                </p>
                <ul class="list-disc list-inside text-sm text-amber-700 space-y-0.5 max-h-48 overflow-y-auto">
                    @foreach (session('import_errors') as $detail)
                        <li>{{ $detail }}</li>
                    @endforeach
                </ul>
                <p class="text-xs text-amber-600 mt-2">
                    {{ __('Detail lengkap juga tersedia di storage/logs/laravel.log') }}
                </p>
            </div>
        </div>
    @endif

    {{-- Detail pengguna yang gagal dihapus saat bulk delete (kegagalan parsial) --}}
    @if (session('bulk_delete_failed') && count(session('bulk_delete_failed')) > 0)
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-6" x-data="{ show: true }" x-show="show" x-transition.opacity>
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex-1">
                        <p class="text-sm font-semibold text-red-800">
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            {{ count(session('bulk_delete_failed')) }} pengguna gagal dihapus
                        </p>
                        <p class="text-xs text-red-600 mt-1">
                            {{ __('Pengguna berikut masih memiliki data terkait atau tidak dapat dihapus.') }}
                        </p>
                    </div>
                    <button type="button" @click="show = false"
                        class="text-red-500 hover:text-red-700 transition-colors cursor-pointer"
                        aria-label="{{ __('Tutup') }}">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <ul class="mt-3 divide-y divide-red-100 max-h-60 overflow-y-auto">
                    @foreach (session('bulk_delete_failed') as $failedUser)
                        <li class="py-2">
                            <p class="text-sm text-gray-800">
                                <span class="font-semibold">{{ $failedUser['name'] ?? '-' }}</span>
                                <span class="text-gray-500">({{ $failedUser['email'] ?? '-' }})</span>
                            </p>
                            <p class="text-xs text-red-700 mt-0.5">
                                {{ $failedUser['reason'] ?? __('Tidak dapat dihapus.') }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="py-12" x-data="{
        selectedIds: [],
        selectedClassId: '',
        get allIds() {
            return Array.from(document.querySelectorAll('.user-checkbox')).map(cb => cb.value);
        },
        toggleAll() {
            if (this.selectedIds.length === this.allIds.length) {
                this.selectedIds = [];
            } else {
                this.selectedIds = this.allIds;
            }
        },
        isAllSelected() {
            return this.allIds.length > 0 && this.selectedIds.length === this.allIds.length;
        },
        submitBulkDelete() {
            Swal.fire({
                title: '{{ __('Hapus Massal Pengguna?') }}',
                text: `Apakah Anda yakin ingin menghapus ${this.selectedIds.length} pengguna terpilih? Tindakan ini tidak dapat dibatalkan!`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#374151',
                confirmButtonText: '{{ __('Ya, Hapus Semua!') }}',
                cancelButtonText: '{{ __('Batal') }}'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.getElementById('bulk-delete-form');
                    const inputsContainer = document.getElementById('bulk-delete-inputs');
                    inputsContainer.innerHTML = '';
    
                    this.selectedIds.forEach(id => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'ids[]';
                        input.value = id;
                        inputsContainer.appendChild(input);
                    });
    
                    form.submit();
                }
            });
        },
        submitBulkEditClass() {
            if (!this.selectedClassId) {
                Swal.fire({
                    title: '{{ __('Pilih Kelas') }}',
                    text: '{{ __('Silakan pilih kelas terlebih dahulu sebelum memperbarui!') }}',
                    icon: 'error',
                    confirmButtonColor: '#2563eb',
                    confirmButtonText: '{{ __('OK') }}'
                });
                return;
            }
    
            const selectEl = document.querySelector('select[x-model=selectedClassId]');
            const className = selectEl && selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex].text : '';
    
            Swal.fire({
                title: '{{ __('Perbarui Kelas Massal?') }}',
                text: `Apakah Anda yakin ingin memindahkan ${this.selectedIds.length} pengguna terpilih ke kelas '${className}'?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#2563eb',
                cancelButtonColor: '#374151',
                confirmButtonText: '{{ __('Ya, Perbarui!') }}',
                cancelButtonText: '{{ __('Batal') }}'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.getElementById('bulk-class-form');
                    const inputsContainer = document.getElementById('bulk-class-inputs');
                    inputsContainer.innerHTML = '';
    
                    this.selectedIds.forEach(id => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'ids[]';
                        input.value = id;
                        inputsContainer.appendChild(input);
                    });
    
                    const classInput = document.createElement('input');
                    classInput.type = 'hidden';
                    classInput.name = 'school_class_id';
                    classInput.value = this.selectedClassId;
                    inputsContainer.appendChild(classInput);
    
                    form.submit();
                }
            });
        }
    }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-md rounded-lg">
                <div class="p-6 text-gray-900">

                    <!-- Search and Filter -->
                    <div class="mb-6">
                        <form method="GET" action="{{ route('admin.users.index') }}"
                            class="flex flex-wrap gap-4 items-end">
                            <div class="flex-1 min-w-64">
                                <label for="search" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-search text-gray-400 mr-1"></i>{{ __('Search') }}
                                </label>
                                <input type="text" id="search" name="search" value="{{ request('search') }}"
                                    placeholder="{{ __('Search by name or email...') }}"
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                            </div>

                            <div class="min-w-40">
                                <label for="role" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-user-tag text-gray-400 mr-1"></i>{{ __('Peran') }}
                                </label>
                                <select id="role" name="role"
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <option value="">{{ __('Semua Peran') }}</option>
                                    <option value="admin" {{ request('role') == 'admin' ? 'selected' : '' }}>
                                        {{ __('Admin') }}
                                    </option>
                                    <option value="guru" {{ request('role') == 'guru' ? 'selected' : '' }}>
                                        {{ __('Guru') }}
                                    </option>
                                    <option value="siswa" {{ request('role') == 'siswa' ? 'selected' : '' }}>
                                        {{ __('Siswa') }}
                                    </option>
                                    <option value="dosen" {{ request('role') == 'dosen' ? 'selected' : '' }}>
                                        {{ __('Dosen') }}
                                    </option>
                                    <option value="mahasiswa" {{ request('role') == 'mahasiswa' ? 'selected' : '' }}>
                                        {{ __('Mahasiswa') }}
                                    </option>
                                </select>
                            </div>

                            <div class="min-w-40">
                                <label for="class_id" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-graduation-cap text-gray-400 mr-1"></i>{{ __('Kelas') }}
                                </label>
                                <select id="class_id" name="class_id"
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <option value="">{{ __('Semua Kelas') }}</option>
                                    <option value="none" {{ request('class_id') === 'none' ? 'selected' : '' }}>
                                        {{ __('Tanpa Kelas') }}
                                    </option>
                                    @foreach ($classes as $class)
                                        <option value="{{ $class->id }}"
                                            {{ (string) request('class_id') === (string) $class->id ? 'selected' : '' }}>
                                            {{ $class->name }}@if ($class->education_level)
                                                ({{ strtoupper($class->education_level) }})
                                            @endif
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="min-w-32">
                                <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-toggle-on text-gray-400 mr-1"></i>{{ __('Status') }}
                                </label>
                                <select id="status" name="status"
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <option value="">{{ __('All Status') }}</option>
                                    <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>
                                        {{ __('Active') }}
                                    </option>
                                    <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>
                                        {{ __('Inactive') }}
                                    </option>
                                </select>
                            </div>

                            <div class="flex gap-2">
                                <button type="submit"
                                    class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-all duration-200 shadow-sm hover:shadow-md">
                                    <i class="fas fa-filter"></i>
                                    {{ __('Filter') }}
                                </button>
                                <a href="{{ route('admin.users.index') }}"
                                    class="inline-flex items-center gap-2 px-6 py-3 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                                    <i class="fas fa-times"></i>
                                    {{ __('Clear') }}
                                </a>
                            </div>
                        </form>
                    </div>

                    <!-- Success/Error Messages will be shown via SweetAlert -->

                    <!-- Users Table -->
                    <div class="overflow-x-auto border border-gray-200 rounded-lg">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left w-12">
                                        <input type="checkbox" @change="toggleAll()" :checked="isAllSelected()"
                                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('User') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Role') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Kelas') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Status') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Login Access') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Created') }}</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                                        {{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse($users as $user)
                                    <tr class="hover:bg-gray-50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap w-12">
                                            @if ($user->id !== auth()->id())
                                                <input type="checkbox" value="{{ $user->id }}"
                                                    x-model="selectedIds"
                                                    class="user-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-10 w-10">
                                                    <img class="h-10 w-10 rounded-full object-cover"
                                                        src="{{ $user->profile_photo_url }}"
                                                        alt="{{ $user->name }}">
                                                </div>
                                                <div class="ml-4">
                                                    <div class="text-sm font-semibold text-gray-900">
                                                        {{ $user->name }}
                                                    </div>
                                                    <div class="text-sm text-gray-500">{{ $user->email }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @php
                                                $roleColor = match ($user->role) {
                                                    'admin' => 'bg-red-100 text-red-800',
                                                    'guru' => 'bg-green-100 text-green-800',
                                                    'dosen' => 'bg-emerald-100 text-emerald-800',
                                                    'siswa' => 'bg-blue-100 text-blue-800',
                                                    'mahasiswa' => 'bg-indigo-100 text-indigo-800',
                                                    default => 'bg-gray-100 text-gray-800',
                                                };
                                            @endphp
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $roleColor }}">
                                                {{ $user->role_display }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if ($user->schoolClass)
                                                <div class="flex items-center gap-2">
                                                    <span class="text-sm font-medium text-gray-900">
                                                        {{ $user->schoolClass->name }}
                                                    </span>
                                                    @if ($user->schoolClass->education_level)
                                                        <span
                                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-700 uppercase">
                                                            {{ $user->schoolClass->education_level }}
                                                        </span>
                                                    @endif
                                                </div>
                                            @else
                                                <span
                                                    class="text-sm text-gray-400 italic">{{ __('Tanpa Kelas') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold
                                                {{ $user->is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                                {{ $user->is_active ? __('Active') : __('Inactive') }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if ($user->is_login_blocked)
                                                <div class="space-y-1">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                                                        <i class="fas fa-ban mr-1"></i>{{ __('Blocked') }}
                                                    </span>
                                                    <p class="text-xs text-red-600">
                                                        {{ $user->login_blocked_reason ?? __('Cheating detected') }}
                                                    </p>
                                                    <p class="text-xs text-gray-500">
                                                        {{ $user->login_blocked_at?->translatedFormat('d M Y H:i') }}
                                                    </p>
                                                    @if ($user->active_cheating_incidents_count ?? 0)
                                                        <p class="text-xs">
                                                            <a href="{{ route('admin.cheating-incidents.index', ['search' => $user->email]) }}"
                                                                class="text-blue-600 hover:text-blue-800 font-semibold">
                                                                {{ trans_choice(':count active incident|:count active incidents', $user->active_cheating_incidents_count, ['count' => $user->active_cheating_incidents_count]) }}
                                                            </a>
                                                        </p>
                                                    @endif
                                                </div>
                                            @else
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                                    <i class="fas fa-check mr-1"></i>{{ __('Allowed') }}
                                                </span>
                                                @if ($user->active_cheating_incidents_count ?? 0)
                                                    <p class="text-xs text-yellow-600 mt-1">
                                                        {{ trans_choice(':count incident under review|:count incidents under review', $user->active_cheating_incidents_count, ['count' => $user->active_cheating_incidents_count]) }}
                                                    </p>
                                                @endif
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            {{ $user->created_at->translatedFormat('d M Y') }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold">
                                            <div class="flex flex-wrap gap-2">
                                                <a href="{{ route('admin.users.show', $user) }}"
                                                    class="text-blue-600 hover:text-blue-800">{{ __('View') }}</a>
                                                <a href="{{ route('admin.users.edit', $user) }}"
                                                    class="text-green-600 hover:text-green-800">{{ __('Edit') }}</a>
                                                @if ($user->active_cheating_incidents_count ?? 0)
                                                    <a href="{{ route('admin.cheating-incidents.index', ['search' => $user->email]) }}"
                                                        class="text-orange-600 hover:text-orange-800">{{ __('Incidents') }}</a>
                                                @endif

                                                @if ($user->id !== auth()->id())
                                                    <form method="POST"
                                                        action="{{ route('admin.users.toggle-status', $user) }}"
                                                        class="inline toggle-status-form">
                                                        @csrf
                                                        <button type="submit"
                                                            class="text-yellow-600 hover:text-yellow-800"
                                                            data-user-name="{{ $user->name }}"
                                                            data-is-active="{{ $user->is_active ? 'true' : 'false' }}">
                                                            {{ $user->is_active ? __('Deactivate') : __('Activate') }}
                                                        </button>
                                                    </form>

                                                    <form method="POST"
                                                        action="{{ route('admin.users.destroy', $user) }}"
                                                        class="inline delete-form">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-red-600 hover:text-red-800"
                                                            data-user-name="{{ $user->name }}">
                                                            {{ __('Delete') }}
                                                        </button>
                                                    </form>
                                                @endif

                                                @if ($user->is_login_blocked)
                                                    <form method="POST"
                                                        action="{{ route('admin.users.reset-login', $user) }}"
                                                        class="inline reset-login-form">
                                                        @csrf
                                                        <button type="submit"
                                                            class="text-teal-600 hover:text-teal-800 font-semibold"
                                                            data-user-name="{{ $user->name }}">
                                                            {{ __('Reset Login') }}
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="px-6 py-8 text-center">
                                            <div class="flex flex-col items-center justify-center text-gray-500">
                                                <i class="fas fa-users text-4xl text-gray-300 mb-3"></i>
                                                <p class="text-sm font-semibold">{{ __('No users found.') }}</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="mt-6">
                        {{ $users->links() }}
                    </div>

                    <!-- Floating Bulk Actions Bar -->
                    <div x-show="selectedIds.length > 0" x-transition:enter="transition ease-out duration-300"
                        x-transition:enter-start="opacity-0 translate-y-10"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-200"
                        x-transition:leave-start="opacity-100 translate-y-0"
                        x-transition:leave-end="opacity-0 translate-y-10"
                        class="fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900/95 backdrop-blur text-white px-6 py-4 rounded-xl flex items-center gap-6 shadow-2xl border border-gray-800"
                        style="display: none;">
                        <div class="flex items-center gap-2">
                            <span class="bg-blue-500 text-white font-bold px-2.5 py-1 rounded-full text-xs"
                                x-text="selectedIds.length"></span>
                            <span
                                class="text-sm font-semibold whitespace-nowrap">{{ __('pengguna terpilih') }}</span>
                        </div>
                        <div class="h-6 w-px bg-gray-800"></div>

                        <!-- Bulk Class Action -->
                        <div class="flex items-center gap-2">
                            <select x-model="selectedClassId"
                                class="bg-gray-800 border border-gray-700 text-white rounded-lg text-sm px-3 py-2 focus:ring-blue-500 focus:border-blue-500 cursor-pointer min-w-44">
                                <option value="">-- {{ __('Pilih Kelas') }} --</option>
                                @foreach ($classes as $class)
                                    <option value="{{ $class->id }}">{{ $class->name }}</option>
                                @endforeach
                            </select>
                            <button @click="submitBulkEditClass()"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer shadow-sm hover:shadow-md whitespace-nowrap">
                                <i class="fas fa-graduation-cap"></i>
                                {{ __('Ubah Kelas') }}
                            </button>
                        </div>

                        <div class="h-6 w-px bg-gray-800"></div>

                        <!-- Bulk Delete Action -->
                        <div class="flex gap-2">
                            <button @click="submitBulkDelete()"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 active:bg-red-800 text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer shadow-sm hover:shadow-md whitespace-nowrap">
                                <i class="fas fa-trash-alt"></i>
                                {{ __('Hapus') }}
                            </button>
                            <button @click="selectedIds = []; selectedClassId = '';"
                                class="px-4 py-2 bg-gray-800 hover:bg-gray-700 text-gray-300 hover:text-white text-sm font-semibold rounded-lg transition-colors cursor-pointer whitespace-nowrap">
                                {{ __('Batal') }}
                            </button>
                        </div>
                    </div>

                    <!-- Hidden Bulk Action Forms -->
                    <form id="bulk-delete-form" action="{{ route('admin.users.bulk-destroy') }}" method="POST"
                        class="hidden">
                        @csrf
                        <div id="bulk-delete-inputs"></div>
                    </form>

                    <form id="bulk-class-form" action="{{ route('admin.users.bulk-update-class') }}" method="POST"
                        class="hidden">
                        @csrf
                        <div id="bulk-class-inputs"></div>
                    </form>

                </div>
            </div>
        </div>
    </div>
    </div>

    @push('scripts')
        <script>
            const usersIndexLocale = {
                deleteConfirm: @json(__('Are you sure you want to delete user ":name"? This action cannot be undone.')),
                exportLoadingTitle: @json(__('Exporting...')),
                exportLoadingText: @json(__('Please wait while we prepare your export file.')),
                exportSuccessTitle: @json(__('Export Completed!')),
                exportSuccessMessage: @json(__('File exported successfully!')),
                passwordNoteTitle: @json(__('Note about passwords:')),
                passwordNoteLine1: @json(__(
                        'The "Password" column in the Excel file is empty because passwords are stored encrypted and cannot be exported.')),
                passwordNoteLine2: @json(__('If you need to reset a user\'s password, use the Edit User feature in the admin panel.')),
                ok: @json(__('OK')),
            };

            // Handle delete confirmation
            document.querySelectorAll('.delete-form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const userName = this.querySelector('button').getAttribute('data-user-name');

                    confirmDelete(
                            usersIndexLocale.deleteConfirm.replace(':name', userName))
                        .then((result) => {
                            if (result.isConfirmed) {
                                this.submit();
                            }
                        });
                });
            });

            // Handle toggle status confirmation
            document.querySelectorAll('.toggle-status-form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const button = this.querySelector('button');
                    const userName = button.getAttribute('data-user-name');
                    const isActive = button.getAttribute('data-is-active') === 'true';

                    confirmToggleStatus(isActive, userName)
                        .then((result) => {
                            if (result.isConfirmed) {
                                this.submit();
                            }
                        });
                });
            });

            // Handle reset login confirmation
            document.querySelectorAll('.reset-login-form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const button = this.querySelector('button');
                    const userName = button.getAttribute('data-user-name');

                    confirmResetLogin(userName)
                        .then((result) => {
                            if (result.isConfirmed) {
                                this.submit();
                            }
                        });
                });
            });

            // Handle export with loading
            document.querySelector('a[href*="export"]').addEventListener('click', function(e) {
                e.preventDefault();
                const exportUrl = this.href;

                Swal.fire({
                    title: usersIndexLocale.exportLoadingTitle,
                    text: usersIndexLocale.exportLoadingText,
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    willOpen: () => {
                        Swal.showLoading();
                    }
                });

                // Create a hidden form to submit the export request
                const form = document.createElement('form');
                form.method = 'GET';
                form.action = exportUrl;
                form.target = '_blank';
                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);

                // Close the loading modal and show success message
                setTimeout(() => {
                    Swal.close();
                    Swal.fire({
                        title: usersIndexLocale.exportSuccessTitle,
                        html: `
                            <div class="text-left">
                                <p class="mb-3"><strong>✅ ${usersIndexLocale.exportSuccessMessage}</strong></p>
                                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 rounded">
                                    <p class="text-sm text-gray-700 mb-2">
                                        <strong>ℹ️ ${usersIndexLocale.passwordNoteTitle}</strong>
                                    </p>
                                    <p class="text-xs text-gray-600 mt-1">
                                        🔒 ${usersIndexLocale.passwordNoteLine1}
                                    </p>
                                    <p class="text-xs text-gray-600 mt-1">
                                        💡 ${usersIndexLocale.passwordNoteLine2}
                                    </p>
                                </div>
                            </div>
                        `,
                        icon: 'success',
                        confirmButtonText: usersIndexLocale.ok,
                        confirmButtonColor: '#10b981',
                        width: '600px'
                    });
                }, 2000);
            });
        </script>
    @endpush
</x-app-layout>
