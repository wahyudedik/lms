@props([
    'category' => null, // QuestionBankCategory|null (null = card "Tanpa Kategori")
    'count' => 0,
    'breakdown' => [], // ['mcq_single'=>7, 'mcq_multiple'=>2, 'essay'=>1, 'matching'=>0, ...]
    'verifiedCount' => 0,
    'sharedCount' => null, // null = jangan tampilkan (admin)
    'children' => [], // sub-kategori untuk chip
    'href' => '#',
    'createHref' => null,
    'editHref' => null, // null = jangan tampilkan (guru)
    'exportHref' => null,
])

@php
    $isUncategorized = $category === null;
    $color = $isUncategorized ? '#9CA3AF' : ($category->color ?: '#3B82F6');
    $name = $isUncategorized ? __('Tanpa Kategori') : $category->name;
    $description = $isUncategorized ? __('Soal yang belum dimasukkan ke kategori mana pun.') : $category->description;
    $inactive = !$isUncategorized && !$category->is_active;
    $count = (int) $count;

    $typeLabels = [
        'mcq_single' => 'MCQ-S',
        'mcq_multiple' => 'MCQ-M',
        'matching' => 'Matching',
        'essay' => 'Essay',
    ];
    $visibleBreakdown = collect($typeLabels)
        ->mapWithKeys(fn($label, $type) => [$label => (int) ($breakdown[$type] ?? 0)])
        ->filter(fn($total) => $total > 0);

    $children = is_array($children) ? $children : $children->all();
    $childrenShown = array_slice($children, 0, 3);
    $childrenExtra = max(0, count($children) - 3);
    $hasMenu = $editHref !== null || $exportHref !== null;
@endphp

<div class="relative flex flex-col bg-white rounded-xl border border-gray-100 shadow-sm border-l-4 hover:shadow-xl transition-all duration-200 {{ $inactive ? 'opacity-60' : '' }}"
    style="border-left-color: {{ $color }}">

    <div class="p-5 flex-1">
        <!-- Header: dot warna + nama + badge jumlah -->
        <div class="flex items-start justify-between gap-3 mb-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="inline-block w-3 h-3 rounded-full flex-shrink-0"
                    style="background-color: {{ $color }}"></span>
                <h3 class="text-base font-bold text-gray-900 truncate" title="{{ $name }}">
                    @if ($isUncategorized)
                        <i class="fas fa-question-circle mr-1" style="color: {{ $color }}"></i>
                    @endif
                    {{ $name }}
                </h3>
            </div>
            <span
                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 flex-shrink-0">
                {{ $count }} {{ __('soal') }}
            </span>
        </div>

        <!-- Badge nonaktif -->
        @if ($inactive)
            <span
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-red-100 text-red-800 mb-2">
                <i class="fas fa-eye-slash"></i>{{ __('Nonaktif') }}
            </span>
        @endif

        <!-- Deskripsi -->
        <p class="text-sm text-gray-600 line-clamp-2 mb-3">
            {{ $description ?: __('Belum ada deskripsi') }}
        </p>

        <!-- Breakdown tipe -->
        @if ($visibleBreakdown->isNotEmpty())
            <p class="text-xs text-gray-500 mb-3">
                @foreach ($visibleBreakdown as $label => $total)
                    <span class="whitespace-nowrap">{{ $label }} <strong
                            class="text-gray-700">{{ $total }}</strong></span>
                    @if (!$loop->last)
                        <span class="text-gray-300 mx-1">·</span>
                    @endif
                @endforeach
            </p>
        @endif

        <!-- Badge verifikasi & dibagikan -->
        @if ($verifiedCount > 0 || ($sharedCount !== null && $sharedCount > 0))
            <div class="flex flex-wrap gap-2 mb-3">
                @if ($verifiedCount > 0)
                    <span
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-green-100 text-green-800">
                        <i class="fas fa-check"></i>{{ $verifiedCount }} {{ __('terverifikasi') }}
                    </span>
                @endif
                @if ($sharedCount !== null && $sharedCount > 0)
                    <span
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-indigo-100 text-indigo-800">
                        <i class="fas fa-right-left"></i>{{ $sharedCount }} {{ __('dibagikan') }}
                    </span>
                @endif
            </div>
        @endif

        <!-- Chip sub-kategori (maks 3 + N) -->
        @if (count($childrenShown) > 0)
            <div class="flex flex-wrap gap-1 mb-1">
                @foreach ($childrenShown as $child)
                    <span
                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-50 border border-gray-200 text-gray-600">
                        {{ $child->name }}
                    </span>
                @endforeach
                @if ($childrenExtra > 0)
                    <span
                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs bg-gray-50 border border-gray-200 text-gray-500">
                        +{{ $childrenExtra }}
                    </span>
                @endif
            </div>
        @endif
    </div>

    <!-- Footer aksi -->
    <div class="px-5 py-4 border-t border-gray-100 flex items-center gap-2">
        @if ($count > 0)
            <a href="{{ $href }}" class="btn-primary flex-1 justify-center">
                {{ __('Lihat Soal') }}
                <i class="fas fa-arrow-right"></i>
            </a>
            @if ($createHref)
                <a href="{{ $createHref }}" class="btn-secondary" title="{{ __('Tambah Soal') }}">
                    <i class="fas fa-plus"></i>
                </a>
            @endif
        @else
            <a href="{{ $createHref ?? $href }}" class="btn-primary flex-1 justify-center">
                <i class="fas fa-plus"></i>
                {{ __('Tambah Soal Pertama') }}
            </a>
            @if ($createHref)
                <a href="{{ $href }}" class="btn-secondary" title="{{ __('Lihat Soal') }}">
                    <i class="fas fa-arrow-right"></i>
                </a>
            @endif
        @endif

        @if ($hasMenu)
            <details class="relative">
                <summary class="btn-secondary cursor-pointer list-none [&::-webkit-details-marker]:hidden"
                    title="{{ __('Aksi lainnya') }}">
                    <i class="fas fa-ellipsis-vertical"></i>
                </summary>
                <div
                    class="absolute right-0 bottom-full mb-1 w-44 bg-white rounded-lg shadow-lg border border-gray-200 z-20 py-1">
                    @if ($exportHref)
                        <a href="{{ $exportHref }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-file-export text-indigo-600 mr-2"></i>{{ __('Export') }}
                        </a>
                    @endif
                    @if ($editHref)
                        <a href="{{ $editHref }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-edit text-yellow-600 mr-2"></i>{{ __('Edit Kategori') }}
                        </a>
                    @endif
                </div>
            </details>
        @endif
    </div>
</div>
