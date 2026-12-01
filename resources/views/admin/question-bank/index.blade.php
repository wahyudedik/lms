<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:justify-between md:items-center gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    <i class="fas fa-database mr-2"></i>{{ __('Bank Soal') }}
                </h2>
                <p class="text-sm text-gray-600 mt-1">
                    {{ __(':total soal dalam bank soal', ['total' => number_format($totalQuestions)]) }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.question-bank.statistics') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-purple-600 text-white font-semibold rounded-lg hover:bg-purple-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-chart-bar"></i>
                    {{ __('Statistics') }}
                </a>
                <div class="relative inline-block">
                    <button onclick="toggleExportMenu()"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition-all duration-200 shadow-sm hover:shadow-md">
                        <i class="fas fa-file-export"></i>
                        {{ __('Export') }}
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div id="exportMenu"
                        class="hidden absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg z-10 border border-gray-200">
                        <a href="{{ route('admin.question-bank.export', array_merge(request()->all(), ['format' => 'excel'])) }}"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-t-lg">
                            <i class="fas fa-file-excel text-green-600 mr-2"></i>{{ __('Excel') }}
                        </a>
                        <a href="{{ route('admin.question-bank.export', array_merge(request()->all(), ['format' => 'pdf'])) }}"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                            <i class="fas fa-file-pdf text-red-600 mr-2"></i>{{ __('PDF') }}
                        </a>
                        <a href="{{ route('admin.question-bank.export', array_merge(request()->all(), ['format' => 'json'])) }}"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-b-lg">
                            <i class="fas fa-code text-blue-600 mr-2"></i>{{ __('JSON') }}
                        </a>
                    </div>
                </div>
                <button onclick="openImportModal()"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-green-600 text-white font-semibold rounded-lg hover:bg-green-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-file-import"></i>
                    {{ __('Import') }}
                </button>
                <a href="{{ route('admin.question-bank.download-template') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                    <i class="fas fa-download"></i>
                    {{ __('Template') }}
                </a>
                <a href="{{ route('admin.question-bank-categories.index') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                    <i class="fas fa-tags"></i>
                    {{ __('Kelola Kategori') }}
                </a>
                <a href="{{ route('admin.question-bank.index', ['view' => 'list']) }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                    <i class="fas fa-list"></i>
                    {{ __('Semua Soal') }}
                </a>
                <a href="{{ route('admin.question-bank.import-history') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                    <i class="fas fa-history"></i>
                    {{ __('History') }}
                </a>
                <a href="{{ route('admin.question-bank.create') }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-all duration-200 shadow-sm hover:shadow-md">
                    <i class="fas fa-plus"></i>
                    {{ __('Buat Soal') }}
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            @if ($mode === 'cards')
                {{-- ================= MODE CARDS: GRID KATEGORI ================= --}}
                <div class="bg-white overflow-hidden shadow-md rounded-lg mb-6">
                    <div class="p-4 sm:p-6">
                        <form method="GET" action="{{ route('admin.question-bank.index') }}"
                            class="flex flex-col sm:flex-row gap-2">
                            <div class="flex-1">
                                <input type="text" name="search" value="{{ request('search') }}"
                                    placeholder="{{ __('Cari soal...') }}"
                                    class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                            </div>
                            <button type="submit"
                                class="inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition-all duration-200 shadow-sm">
                                <i class="fas fa-search"></i>
                                {{ __('Cari') }}
                            </button>
                        </form>
                    </div>
                </div>

                @if ($categories->isEmpty() && $uncategorizedCount === 0)
                    {{-- Empty state: belum ada kategori & belum ada soal --}}
                    <div class="bg-white overflow-hidden shadow-md rounded-lg">
                        <div class="p-12 text-center">
                            <div
                                class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                <i class="fas fa-layer-group text-gray-400 text-2xl"></i>
                            </div>
                            <h3 class="text-xl font-semibold text-gray-700 mb-2">{{ __('Belum ada kategori') }}</h3>
                            <p class="text-gray-500 mb-6">
                                {{ __('Buat kategori pertama untuk mulai mengelompokkan bank soal.') }}
                            </p>
                            <a href="{{ route('admin.question-bank-categories.create') }}"
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition-all">
                                <i class="fas fa-plus"></i>
                                {{ __('Buat Kategori Pertama') }}
                            </a>
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        @foreach ($categories as $category)
                            <x-category-card :category="$category" :count="$category->questions_count" :breakdown="$typeBreakdown[$category->id] ?? []" :verified-count="$verifiedCounts[$category->id] ?? 0"
                                :shared-count="null" :children="$category->children" :href="route('admin.question-bank.index', ['category_id' => $category->id])" :create-href="route('admin.question-bank.create', ['category_id' => $category->id])"
                                :edit-href="route('admin.question-bank-categories.edit', $category)" :export-href="route('admin.question-bank.export', [
                                    'category_id' => $category->id,
                                    'format' => 'excel',
                                ])" />
                        @endforeach

                        @if ($uncategorizedCount > 0)
                            <x-category-card :count="$uncategorizedCount" :breakdown="$typeBreakdown['none'] ?? []" :verified-count="$verifiedCounts['none'] ?? 0" :shared-count="null"
                                :children="[]" :href="route('admin.question-bank.index', ['category_id' => 'none'])" :create-href="route('admin.question-bank.create')" />
                        @endif
                    </div>
                @endif
            @else
                {{-- ================= MODE LIST: DAFTAR SOAL ================= --}}
                <!-- Breadcrumb -->
                <nav class="mb-4 text-sm">
                    <ol class="flex flex-wrap items-center gap-2 text-gray-500">
                        <li>
                            <a href="{{ route('admin.question-bank.index') }}"
                                class="inline-flex items-center gap-1 text-indigo-600 hover:text-indigo-800 font-semibold">
                                <i class="fas fa-arrow-left"></i>{{ __('Semua Kategori') }}
                            </a>
                        </li>
                        <li class="text-gray-300">/</li>
                        <li class="font-semibold text-gray-800">
                            @if (request('category_id') === 'none')
                                {{ __('Tanpa Kategori') }}
                            @elseif ($activeCategory)
                                {{ $activeCategory->name }}
                            @elseif (request()->filled('search'))
                                {{ __('Hasil pencarian: ":term"', ['term' => request('search')]) }}
                            @else
                                {{ __('Semua Soal') }}
                            @endif
                        </li>
                        <li><span class="text-gray-400">({{ number_format($questions->total()) }} soal)</span></li>
                    </ol>
                </nav>

                @if (request()->filled('category_id') || request()->filled('search'))
                    <div class="flex flex-wrap items-center gap-2 mb-4">
                        @if (request()->filled('category_id'))
                            <span
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-sm font-semibold bg-indigo-100 text-indigo-800">
                                <i class="fas fa-tag"></i>
                                {{ request('category_id') === 'none' ? __('Tanpa Kategori') : $activeCategory->name ?? '-' }}
                                <a href="{{ route('admin.question-bank.index', ['view' => 'list']) }}"
                                    class="text-indigo-600 hover:text-indigo-900" title="{{ __('Hapus filter') }}">
                                    <i class="fas fa-times"></i>
                                </a>
                            </span>
                        @endif
                        @if (request()->filled('search'))
                            <span
                                class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-sm font-semibold bg-gray-100 text-gray-700">
                                <i class="fas fa-search"></i>
                                "{{ request('search') }}"
                                <a href="{{ route('admin.question-bank.index', ['view' => 'list']) }}"
                                    class="text-gray-500 hover:text-gray-800" title="{{ __('Hapus pencarian') }}">
                                    <i class="fas fa-times"></i>
                                </a>
                            </span>
                        @endif
                    </div>
                @endif

                <!-- Filters -->
                <div class="bg-white overflow-hidden shadow-md rounded-lg mb-6">
                    <div class="p-6">
                        <form method="GET" action="{{ route('admin.question-bank.index') }}" class="space-y-4">
                            <input type="hidden" name="view" value="list">
                            @if (request()->filled('category_id'))
                                <input type="hidden" name="category_id" value="{{ request('category_id') }}">
                            @endif
                            <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
                                <!-- Search -->
                                <div class="md:col-span-2">
                                    <input type="text" name="search" value="{{ request('search') }}"
                                        placeholder="{{ __('Search questions...') }}"
                                        class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>

                                <!-- Category -->
                                <div>
                                    <select name="category_id"
                                        class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                        <option value="">{{ __('All Categories') }}</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}"
                                                {{ request('category_id') == $category->id ? 'selected' : '' }}>
                                                {{ $category->full_path }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Type -->
                                <div>
                                    <select name="type"
                                        class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                        <option value="">{{ __('All Types') }}</option>
                                        <option value="mcq_single"
                                            {{ request('type') == 'mcq_single' ? 'selected' : '' }}>
                                            MCQ Single</option>
                                        <option value="mcq_multiple"
                                            {{ request('type') == 'mcq_multiple' ? 'selected' : '' }}>MCQ Multiple
                                        </option>
                                        <option value="matching"
                                            {{ request('type') == 'matching' ? 'selected' : '' }}>
                                            Matching</option>
                                        <option value="essay" {{ request('type') == 'essay' ? 'selected' : '' }}>
                                            Essay
                                        </option>
                                    </select>
                                </div>

                                <!-- Difficulty -->
                                <div>
                                    <select name="difficulty"
                                        class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                        <option value="">All Difficulties</option>
                                        <option value="easy"
                                            {{ request('difficulty') == 'easy' ? 'selected' : '' }}>
                                            {{ __('Easy') }}</option>
                                        <option value="medium"
                                            {{ request('difficulty') == 'medium' ? 'selected' : '' }}>
                                            {{ __('Medium') }}</option>
                                        <option value="hard"
                                            {{ request('difficulty') == 'hard' ? 'selected' : '' }}>
                                            {{ __('Hard') }}</option>
                                    </select>
                                </div>

                                <!-- Status -->
                                <div>
                                    <select name="status"
                                        class="w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                        <option value="">Semua Status</option>
                                        <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>
                                            {{ __('Active') }}</option>
                                        <option value="inactive"
                                            {{ request('status') === 'inactive' ? 'selected' : '' }}>
                                            {{ __('Inactive') }}</option>
                                    </select>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <!-- Verified -->
                                <select name="verified"
                                    class="px-4 py-3 rounded-lg border border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 focus:ring-opacity-50 transition-all duration-150">
                                    <option value="">Semua Verifikasi</option>
                                    <option value="yes" {{ request('verified') === 'yes' ? 'selected' : '' }}>
                                        {{ __('Terverifikasi') }}</option>
                                    <option value="no" {{ request('verified') === 'no' ? 'selected' : '' }}>
                                        {{ __('Belum Terverifikasi') }}</option>
                                </select>
                                <button type="submit"
                                    class="inline-flex items-center gap-2 px-6 py-3 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition-all duration-200 shadow-sm hover:shadow-md">
                                    <i class="fas fa-filter"></i>
                                    {{ __('Filter') }}
                                </button>
                                <a href="{{ route('admin.question-bank.index', ['view' => 'list']) }}"
                                    class="inline-flex items-center gap-2 px-6 py-3 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                                    <i class="fas fa-times"></i>
                                    {{ __('Reset') }}
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Questions List -->
                <div class="bg-white overflow-hidden shadow-md rounded-lg">
                    <div class="p-6">
                        @if ($questions->count() > 0)
                            <div class="space-y-4">
                                @foreach ($questions as $question)
                                    <div
                                        class="border border-gray-200 rounded-lg p-4 hover:shadow-md transition-all duration-200 {{ !$question->is_active ? 'bg-gray-50 opacity-75' : '' }}">
                                        <div class="flex justify-between items-start">
                                            <div class="flex-1">
                                                <!-- Question Text -->
                                                <div class="flex items-start gap-3">
                                                    @if ($question->question_image)
                                                        <img src="{{ Storage::url($question->question_image) }}"
                                                            alt="Question" class="w-16 h-16 object-cover rounded-lg">
                                                    @endif
                                                    <div class="flex-1">
                                                        <h3 class="font-semibold text-lg text-gray-900 mb-2">
                                                            {!! Str::limit(strip_tags($question->question_text), 100) !!}
                                                        </h3>

                                                        <!-- Badges -->
                                                        <div class="flex flex-wrap gap-2 mb-3">
                                                            {!! $question->type_badge !!}
                                                            {!! $question->difficulty_badge !!}
                                                            {!! $question->verification_badge !!}

                                                            @if ($question->category)
                                                                <span
                                                                    class="px-2 py-1 text-xs font-semibold rounded bg-gray-100 text-gray-800">
                                                                    {!! $question->category->color_badge !!}
                                                                    {{ $question->category->name }}
                                                                </span>
                                                            @endif

                                                            @if (!$question->is_active)
                                                                <span
                                                                    class="px-2 py-1 text-xs font-semibold rounded bg-red-100 text-red-800">
                                                                    <i class="fas fa-eye-slash mr-1"></i>Inactive
                                                                </span>
                                                            @endif
                                                        </div>

                                                        <!-- Stats -->
                                                        <div class="flex flex-wrap gap-4 text-sm text-gray-600">
                                                            <span>
                                                                <i class="fas fa-star text-yellow-500 mr-1"></i>
                                                                <strong>{{ $question->default_points }}</strong>
                                                                {{ __('points') }}
                                                            </span>
                                                            <span>
                                                                <i class="fas fa-recycle text-blue-500 mr-1"></i>
                                                                {{ __('Used :count times', ['count' => $question->times_used]) }}
                                                            </span>
                                                            @if ($question->average_score !== null)
                                                                <span>
                                                                    <i
                                                                        class="fas fa-chart-line text-green-500 mr-1"></i>
                                                                    Avg Score:
                                                                    <strong>{{ number_format($question->average_score, 1) }}%</strong>
                                                                </span>
                                                            @endif
                                                            @if ($question->tags)
                                                                <span>
                                                                    <i class="fas fa-tags text-purple-500 mr-1"></i>
                                                                    {{ implode(', ', $question->tags) }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Actions -->
                                            <div class="flex flex-col gap-2 ml-4">
                                                <a href="{{ route('admin.question-bank.show', $question) }}"
                                                    class="text-blue-600 hover:text-blue-800" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="{{ route('admin.question-bank.edit', $question) }}"
                                                    class="text-yellow-600 hover:text-yellow-800" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <form
                                                    action="{{ route('admin.question-bank.toggle-verification', $question) }}"
                                                    method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="text-green-600 hover:text-green-800"
                                                        title="{{ $question->is_verified ? 'Unverify' : 'Verify' }}">
                                                        <i
                                                            class="fas fa-{{ $question->is_verified ? 'check-circle' : 'clock' }}"></i>
                                                    </button>
                                                </form>
                                                <form action="{{ route('admin.question-bank.duplicate', $question) }}"
                                                    method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit"
                                                        class="text-purple-600 hover:text-purple-800"
                                                        title="Duplicate">
                                                        <i class="fas fa-copy"></i>
                                                    </button>
                                                </form>
                                                <form action="{{ route('admin.question-bank.destroy', $question) }}"
                                                    method="POST" class="inline" onsubmit="return confirmDelete()">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-red-600 hover:text-red-800"
                                                        title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- Pagination -->
                            <div class="mt-6">
                                {{ $questions->links() }}
                            </div>
                        @else
                            <!-- Empty State -->
                            <div class="text-center py-12">
                                <i class="fas fa-database text-6xl text-gray-300 mb-4"></i>
                                <h3 class="text-xl font-semibold text-gray-700 mb-2">No Questions in Bank</h3>
                                <p class="text-gray-500 mb-6">
                                    @if (request()->hasAny(['search', 'category_id', 'type', 'difficulty']))
                                        No questions match your filters. Try adjusting your search.
                                    @else
                                        Start building your question bank by adding your first question!
                                    @endif
                                </p>
                                <a href="{{ route('admin.question-bank.create') }}"
                                    class="inline-block bg-blue-500 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg">
                                    <i class="fas fa-plus mr-2"></i>Add Your First Question
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Import Modal -->
    <div id="importModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-2/3 lg:w-1/2 shadow-lg rounded-md bg-white">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-2xl font-bold text-gray-900">
                    <i class="fas fa-file-import text-green-600 mr-2"></i>
                    Import Questions from Excel/CSV
                </h3>
                <button onclick="closeImportModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>

            <div class="mb-6 space-y-3">
                {{-- P0-4: semantik import yang jelas (tidak ada upsert) --}}
                <div class="bg-amber-50 border-l-4 border-amber-500 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-triangle-exclamation text-amber-500"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-sm text-amber-800">
                                <strong>{{ __('Cara kerja import:') }}</strong>
                                {{ __('Import akan MENAMBAH soal baru ke bank. Import ulang file yang sama akan membuat DUPLIKAT. Tidak ada penimpaan otomatis.') }}
                            </p>
                        </div>
                    </div>
                </div>

                {{-- P1-2: peringatan hapus baris contoh --}}
                <div class="bg-red-50 border-l-4 border-red-500 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-trash-can text-red-500"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-sm text-red-700">
                                <strong>{{ __('Penting:') }}</strong>
                                {{ __('Template berisi baris CONTOH. HAPUS semua baris contoh sebelum mengisi data Anda, agar contoh tidak ikut terimport.') }}
                            </p>
                        </div>
                    </div>
                </div>

                {{-- P1-1: panduan faktual dengan chip kolom/nilai --}}
                <div class="bg-blue-50 border-l-4 border-blue-500 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-info-circle text-blue-500"></i>
                        </div>
                        <div class="ml-3 text-sm text-blue-800 space-y-3">
                            <p><strong>{{ __('Panduan format file:') }}</strong></p>

                            <div>
                                <span class="font-semibold">{{ __('Kolom WAJIB:') }}</span>
                                <span class="inline-flex gap-1 flex-wrap mt-1">
                                    @foreach (['type', 'difficulty', 'question_text', 'default_points'] as $col)
                                        <span
                                            class="inline-block px-2 py-0.5 bg-red-100 text-red-700 rounded font-mono text-xs">{{ $col }}</span>
                                    @endforeach
                                </span>
                            </div>

                            <div>
                                <span class="font-semibold">{{ __('Kolom OPSIONAL:') }}</span>
                                <span class="inline-flex gap-1 flex-wrap mt-1">
                                    @foreach (['category', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f', 'correct_answer', 'correct_answers', 'pair1_left', 'pair1_right', 'pair2_left', 'pair2_right', 'pair3_left', 'pair3_right', 'explanation', 'tags', 'image_url', 'is_active', 'is_verified'] as $col)
                                        <span
                                            class="inline-block px-2 py-0.5 bg-gray-100 text-gray-700 rounded font-mono text-xs">{{ $col }}</span>
                                    @endforeach
                                </span>
                            </div>

                            <div>
                                <span class="font-semibold">{{ __('Nilai valid:') }}</span>
                                <span class="inline-flex gap-1 flex-wrap mt-1">
                                    <span
                                        class="inline-block px-2 py-0.5 bg-purple-100 text-purple-700 rounded font-mono text-xs">type
                                        = mcq_single | mcq_multiple | matching | essay</span>
                                    <span
                                        class="inline-block px-2 py-0.5 bg-blue-100 text-blue-700 rounded font-mono text-xs">difficulty
                                        = easy | medium | hard</span>
                                    <span
                                        class="inline-block px-2 py-0.5 bg-green-100 text-green-700 rounded font-mono text-xs">is_active
                                        / is_verified = yes | no (atau 1/0)</span>
                                </span>
                            </div>

                            <ul class="list-disc list-inside space-y-1">
                                <li>{{ __('mcq_single: isi correct_answer dengan satu huruf opsi (mis. A).') }}</li>
                                <li>{{ __('mcq_multiple: isi correct_answers dengan huruf dipisah koma (mis. A,B,C).') }}
                                </li>
                                <li>{{ __('matching: isi pair1_left / pair1_right, pair2_left / pair2_right, dst (minimal 2 pasangan).') }}
                                </li>
                                <li>{{ __('essay: tidak perlu jawaban benar.') }}</li>
                                <li>{{ __('Format file: .xlsx, .xls, .csv (maks. 10MB).') }}</li>
                            </ul>
                        </div>
                    </div>
                </div>

                {{-- P1-3: kategori yang sudah ada --}}
                <div class="bg-white border border-gray-200 rounded-lg p-4">
                    <p class="text-sm font-semibold text-gray-800 mb-2">
                        <i class="fas fa-tags text-gray-500 mr-1"></i>
                        {{ __('Kategori yang sudah ada:') }}
                    </p>
                    @if ($categoryNames->isNotEmpty())
                        <div class="flex flex-wrap gap-1 max-h-32 overflow-y-auto">
                            @foreach ($categoryNames as $categoryName)
                                <span
                                    class="inline-block px-2 py-0.5 bg-white border border-blue-300 text-blue-800 rounded font-mono text-xs">{{ $categoryName }}</span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-gray-500">{{ __('Belum ada kategori.') }}</p>
                    @endif
                    <p class="text-xs text-gray-500 mt-2">
                        <i class="fas fa-circle-info mr-1"></i>
                        {{ __('Kategori yang tidak ada akan dibuat otomatis.') }}
                    </p>
                </div>

                <div class="mb-4">
                    <a href="{{ route('admin.question-bank.download-template') }}"
                        class="inline-flex items-center px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition">
                        <i class="fas fa-download mr-2"></i>
                        {{ __('Download Import Template') }}
                    </a>
                </div>
            </div>

            <form action="{{ route('admin.question-bank.import') }}" method="POST" enctype="multipart/form-data"
                id="importForm">
                @csrf

                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-bold mb-2">
                        {{ __('Select File to Import') }}
                    </label>
                    <div class="relative">
                        <input type="file" name="file" id="importFile" accept=".xlsx,.xls,.csv" required
                            class="block w-full text-sm text-gray-500
                                file:mr-4 file:py-2 file:px-4
                                file:rounded-full file:border-0
                                file:text-sm file:font-semibold
                                file:bg-green-50 file:text-green-700
                                hover:file:bg-green-100
                                cursor-pointer border border-gray-300 rounded-lg">
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ __('Accepted formats: Excel (.xlsx, .xls) or CSV (.csv)') }}
                    </p>
                    @error('file')
                        <p class="text-red-500 text-xs mt-1">
                            <i class="fas fa-exclamation-circle mr-1"></i>{{ $message }}
                        </p>
                    @enderror
                </div>

                <div id="importPreview" class="hidden mb-4 p-4 bg-gray-50 rounded-lg">
                    <p class="text-sm text-gray-700">
                        <i class="fas fa-file-excel text-green-600 mr-2"></i>
                        <span id="fileName"></span>
                        <span id="fileSize" class="text-gray-500"></span>
                    </p>
                </div>

                <div id="validationResult" class="hidden mb-4"></div>

                <div class="mb-4">
                    <label class="flex items-center">
                        <input type="checkbox" name="use_queue" value="1"
                            class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                        <span class="ml-2 text-sm text-gray-700">
                            {{ __('Process in background (recommended for large files > 100 rows)') }}
                        </span>
                    </label>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeImportModal()"
                        class="px-6 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition">
                        <i class="fas fa-times mr-2"></i>{{ __('Cancel') }}
                    </button>
                    <button type="submit" id="importSubmitBtn"
                        class="inline-flex items-center px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition disabled:opacity-60 disabled:cursor-not-allowed">
                        <i class="fas fa-upload mr-2" id="importSubmitIcon"></i>
                        <span id="importSubmitLabel">{{ __('Import Questions') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
        <script>
            function openImportModal() {
                document.getElementById('importModal').classList.remove('hidden');
            }

            function closeImportModal() {
                document.getElementById('importModal').classList.add('hidden');
                document.getElementById('importForm').reset();
                document.getElementById('importPreview').classList.add('hidden');
                document.getElementById('validationResult').classList.add('hidden');
            }

            function toggleExportMenu() {
                const menu = document.getElementById('exportMenu');
                menu.classList.toggle('hidden');
            }

            // Close export menu when clicking outside
            document.addEventListener('click', function(e) {
                const menu = document.getElementById('exportMenu');
                const button = menu.previousElementSibling;
                if (!menu.contains(e.target) && !button.contains(e.target)) {
                    menu.classList.add('hidden');
                }
            });

            // Show file preview and validate
            document.getElementById('importFile').addEventListener('change', async function(e) {
                const file = e.target.files[0];
                if (file) {
                    const preview = document.getElementById('importPreview');
                    const fileName = document.getElementById('fileName');
                    const fileSize = document.getElementById('fileSize');
                    const validationResult = document.getElementById('validationResult');

                    fileName.textContent = file.name;
                    fileSize.textContent = `(${(file.size / 1024).toFixed(2)} KB)`;
                    preview.classList.remove('hidden');

                    // Pre-check (dry-run) — tidak menyimpan data
                    validationResult.innerHTML = `
                        <div class="bg-blue-50 border-l-4 border-blue-500 p-4">
                            <div class="flex items-center">
                                <i class="fas fa-spinner fa-spin text-blue-500 mr-3"></i>
                                <p class="text-sm text-blue-700">Pre-check (tidak menyimpan)...</p>
                            </div>
                        </div>
                    `;
                    validationResult.classList.remove('hidden');

                    // Validate file
                    const formData = new FormData();
                    formData.append('file', file);

                    try {
                        const response = await fetch('{{ route('admin.question-bank.validate-import') }}', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: formData
                        });

                        const result = await response.json();

                        if (result.success) {
                            const validation = result.validation;
                            const successRate = validation.total_rows > 0 ?
                                (validation.valid_rows / validation.total_rows * 100).toFixed(1) :
                                '0.0';

                            validationResult.innerHTML = `
                                <div class="bg-green-50 border-l-4 border-green-500 p-4">
                                    <h4 class="text-sm font-semibold text-green-800 mb-2">
                                        <i class="fas fa-check-circle mr-2"></i>Pre-check Selesai (Data Belum Disimpan)
                                    </h4>
                                    <div class="grid grid-cols-3 gap-4 text-sm text-green-700">
                                        <div>
                                            <span class="font-semibold">Total Rows:</span> ${validation.total_rows}
                                        </div>
                                        <div>
                                            <span class="font-semibold">Valid:</span> ${validation.valid_rows}
                                        </div>
                                        <div>
                                            <span class="font-semibold">Invalid:</span> ${validation.invalid_rows}
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <div class="bg-green-200 rounded-full h-2">
                                            <div class="bg-green-600 h-2 rounded-full" style="width: ${successRate}%"></div>
                                        </div>
                                        <p class="text-xs text-green-600 mt-1">${successRate}% valid</p>
                                    </div>
                                    <p class="mt-3 text-xs font-semibold text-blue-800 bg-blue-100 rounded p-2">
                                        <i class="fas fa-circle-info mr-1"></i>
                                        Pre-check selesai: ${validation.valid_rows} baris valid, ${validation.invalid_rows} baris bermasalah.
                                        Data BELUM disimpan — klik "Import Questions" untuk menyimpan.
                                    </p>
                                    ${validation.errors.length > 0 ? `
                                                                                        <div class="mt-3">
                                                                                            <p class="text-xs font-semibold text-red-700 mb-1">Errors:</p>
                                                                                            <ul class="text-xs text-red-600 list-disc list-inside max-h-32 overflow-y-auto">
                                                                                                ${validation.errors.slice(0, 5).map(err => `<li>${err}</li>`).join('')}
                                                                                                ${validation.errors.length > 5 ? `<li>... dan ${validation.errors.length - 5} lainnya</li>` : ''}
                                                                                            </ul>
                                                                                        </div>
                                                                                    ` : ''}
                                </div>
                            `;
                        } else {
                            validationResult.innerHTML = `
                                <div class="bg-red-50 border-l-4 border-red-500 p-4">
                                    <p class="text-sm text-red-700">
                                        <i class="fas fa-exclamation-circle mr-2"></i>${result.message}
                                    </p>
                                </div>
                            `;
                        }
                    } catch (error) {
                        validationResult.innerHTML = `
                            <div class="bg-yellow-50 border-l-4 border-yellow-500 p-4">
                                <p class="text-sm text-yellow-700">
                                    <i class="fas fa-exclamation-triangle mr-2"></i>
                                    Pre-check dilewati (file tidak terbaca). Anda tetap bisa melanjutkan import.
                                </p>
                            </div>
                        `;
                    }
                }
            });

            // Close modal when clicking outside
            document.getElementById('importModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeImportModal();
                }
            });

            // P1-6: spinner + disable tombol saat submit import
            document.getElementById('importForm').addEventListener('submit', function(e) {
                const fileInput = document.getElementById('importFile');
                const submitBtn = document.getElementById('importSubmitBtn');
                const submitIcon = document.getElementById('importSubmitIcon');
                const submitLabel = document.getElementById('importSubmitLabel');

                if (!fileInput.files || fileInput.files.length === 0) {
                    e.preventDefault();
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'error',
                            title: 'File belum dipilih',
                            text: 'Pilih file Excel/CSV terlebih dahulu.',
                        });
                    }
                    return;
                }

                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-60', 'cursor-not-allowed');
                }
                if (submitIcon) {
                    submitIcon.classList.remove('fa-upload');
                    submitIcon.classList.add('fa-spinner', 'fa-spin');
                }
                if (submitLabel) {
                    submitLabel.textContent = 'Mengimport...';
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: 'Mengimport...',
                        text: 'Mohon tunggu, file sedang diproses.',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        willOpen: () => {
                            Swal.showLoading();
                        }
                    });
                }
            });
        </script>
    @endpush
</x-app-layout>
