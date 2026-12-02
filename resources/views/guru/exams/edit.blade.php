<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                <i class="fas fa-edit mr-2"></i>{{ __('Edit Exam: :title', ['title' => $exam->title]) }}
            </h2>
            <a href="{{ route(auth()->user()->getRolePrefix() . '.exams.show', $exam) }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                <i class="fas fa-arrow-left"></i>
                {{ __('Back') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-md rounded-lg">
                <div class="p-6">
                    <form action="{{ route(auth()->user()->getRolePrefix() . '.exams.update', $exam) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <!-- Basic Information -->
                        <div class="mb-8 pb-8 border-b border-gray-200">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                <i class="fas fa-info-circle text-blue-600 mr-2"></i>Informasi Dasar
                            </h3>

                            <div class="mb-6">
                                <label for="course_id" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-book text-gray-400 mr-1"></i>Kursus <span
                                        class="text-red-500">*</span>
                                </label>
                                <select name="course_id" id="course_id" required
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <option value="">Pilih Kursus</option>
                                    @foreach ($courses as $course)
                                        <option value="{{ $course->id }}"
                                            {{ old('course_id', $exam->course_id) == $course->id ? 'selected' : '' }}>
                                            {{ $course->title }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('course_id')
                                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mb-6">
                                <label for="title" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-file-alt text-gray-400 mr-1"></i>{{ __('Exam Title') }} <span
                                        class="text-red-500">*</span>
                                </label>
                                <input type="text" name="title" id="title"
                                    value="{{ old('title', $exam->title) }}" required
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150"
                                    placeholder="{{ __('Enter exam title...') }}">
                                @error('title')
                                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mb-6">
                                <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-align-left text-gray-400 mr-1"></i>Deskripsi
                                </label>
                                <textarea name="description" id="description" rows="3"
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150"
                                    placeholder="{{ __('Enter description...') }}">{{ old('description', $exam->description) }}</textarea>
                            </div>

                            <div class="mb-6">
                                <label for="instructions" class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="fas fa-list-ol text-gray-400 mr-1"></i>Instruksi {{ __('Exam') }}
                                </label>
                                <textarea name="instructions" id="instructions" rows="3" placeholder="Instruksi khusus untuk peserta ujian..."
                                    class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">{{ old('instructions', $exam->instructions) }}</textarea>
                            </div>
                        </div>

                        <!-- Time Settings -->
                        <div class="mb-8 pb-8 border-b border-gray-200">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                <i class="fas fa-clock text-green-600 mr-2"></i>Pengaturan Waktu
                            </h3>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                                <div>
                                    <label for="duration_minutes"
                                        class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-hourglass-half text-gray-400 mr-1"></i>Durasi (menit) <span
                                            class="text-red-500">*</span>
                                    </label>
                                    <input type="number" name="duration_minutes" id="duration_minutes"
                                        value="{{ old('duration_minutes', $exam->duration_minutes) }}" min="1"
                                        required
                                        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>

                                <div>
                                    <label for="start_time" class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-calendar-plus text-gray-400 mr-1"></i>Waktu Mulai
                                    </label>
                                    <input type="datetime-local" name="start_time" id="start_time"
                                        value="{{ old('start_time', $exam->start_time ? $exam->start_time->format('Y-m-d\TH:i') : '') }}"
                                        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>

                                <div>
                                    <label for="end_time" class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-calendar-check text-gray-400 mr-1"></i>Waktu Selesai
                                    </label>
                                    <input type="datetime-local" name="end_time" id="end_time"
                                        value="{{ old('end_time', $exam->end_time ? $exam->end_time->format('Y-m-d\TH:i') : '') }}"
                                        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>
                            </div>
                        </div>

                        <!-- Exam Settings -->
                        <div class="mb-8 pb-8 border-b border-gray-200">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                <i class="fas fa-cog text-purple-600 mr-2"></i>{{ __('Exam Settings') }}
                            </h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="max_attempts" class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-redo text-gray-400 mr-1"></i>Maksimal Percobaan <span
                                            class="text-red-500">*</span>
                                    </label>
                                    <input type="number" name="max_attempts" id="max_attempts"
                                        value="{{ old('max_attempts', $exam->max_attempts) }}" min="1" required
                                        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>

                                <div>
                                    <label for="pass_score" class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-percentage text-gray-400 mr-1"></i>Nilai Lulus (%) <span
                                            class="text-red-500">*</span>
                                    </label>
                                    <input type="number" name="pass_score" id="pass_score"
                                        value="{{ old('pass_score', $exam->pass_score) }}" min="0"
                                        max="100" step="0.01" required
                                        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                                <label
                                    class="flex items-center p-3 bg-blue-50 rounded-lg border border-blue-200 cursor-pointer hover:bg-blue-100 transition-colors">
                                    <input type="checkbox" name="shuffle_questions" value="1"
                                        id="shuffle_questions"
                                        {{ old('shuffle_questions', $exam->shuffle_questions) ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-blue-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Acak Urutan Soal
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-blue-50 rounded-lg border border-blue-200 cursor-pointer hover:bg-blue-100 transition-colors">
                                    <input type="checkbox" name="shuffle_options" value="1"
                                        id="shuffle_options"
                                        {{ old('shuffle_options', $exam->shuffle_options) ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-blue-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Acak Opsi Jawaban
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-green-50 rounded-lg border border-green-200 cursor-pointer hover:bg-green-100 transition-colors">
                                    <input type="checkbox" name="show_results_immediately" value="1"
                                        id="show_results_immediately"
                                        {{ old('show_results_immediately', $exam->show_results_immediately) ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-green-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Tampilkan Hasil Langsung
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-green-50 rounded-lg border border-green-200 cursor-pointer hover:bg-green-100 transition-colors">
                                    <input type="checkbox" name="show_correct_answers" value="1"
                                        id="show_correct_answers"
                                        {{ old('show_correct_answers', $exam->show_correct_answers) ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-green-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Tampilkan Jawaban Benar
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Anti-Cheat Settings -->
                        <div class="mb-8 pb-8 border-b border-gray-200">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                <i class="fas fa-shield-alt text-red-600 mr-2"></i>Pengaturan Anti-Cheat
                            </h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="require_fullscreen" value="1"
                                        id="require_fullscreen"
                                        {{ old('require_fullscreen', $exam->require_fullscreen) ? 'checked' : '' }}
                                        data-anti-cheat-input="require_fullscreen"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Wajib Fullscreen
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="detect_tab_switch" value="1"
                                        id="detect_tab_switch"
                                        {{ old('detect_tab_switch', $exam->detect_tab_switch) ? 'checked' : '' }}
                                        data-anti-cheat-input="detect_tab_switch"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Deteksi Perpindahan Tab
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="detect_window_blur" value="1"
                                        id="detect_window_blur"
                                        {{ old('detect_window_blur', $exam->detect_window_blur) ? 'checked' : '' }}
                                        data-anti-cheat-input="detect_window_blur"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Deteksi Keluar Jendela Aplikasi (Focus Loss)
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="detect_multiple_screens" value="1"
                                        id="detect_multiple_screens"
                                        {{ old('detect_multiple_screens', $exam->detect_multiple_screens) ? 'checked' : '' }}
                                        data-anti-cheat-input="detect_multiple_screens"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Deteksi Layar Ganda (Multiple Monitor)
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="detect_inactivity" value="1"
                                        id="detect_inactivity"
                                        {{ old('detect_inactivity', $exam->detect_inactivity) ? 'checked' : '' }}
                                        data-anti-cheat-input="detect_inactivity"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Deteksi Tidak Merespon (User Inactivity)
                                    </span>
                                </label>

                                <label
                                    class="flex items-center p-3 bg-red-50 rounded-lg border border-red-200 cursor-pointer hover:bg-red-100 transition-colors">
                                    <input type="checkbox" name="block_keys_and_copy" value="1"
                                        id="block_keys_and_copy"
                                        {{ old('block_keys_and_copy', $exam->block_keys_and_copy) ? 'checked' : '' }}
                                        data-anti-cheat-input="block_keys_and_copy"
                                        class="rounded border-gray-300 text-red-600 shadow-sm">
                                    <span class="ml-2 text-sm font-semibold text-gray-700">
                                        Blokir Klik Kanan, Copy-Paste, & Inspect
                                    </span>
                                </label>
                            </div>

                            <div class="space-y-4">
                                <div id="tab_switch_settings"
                                    class="{{ old('detect_tab_switch', $exam->detect_tab_switch) ? '' : 'hidden' }}">
                                    <label for="max_tab_switches"
                                        class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-exclamation-triangle text-gray-400 mr-1"></i>Maksimal
                                        Perpindahan Tab
                                    </label>
                                    <input type="number" name="max_tab_switches" id="max_tab_switches"
                                        value="{{ old('max_tab_switches', $exam->max_tab_switches ?: 3) }}"
                                        min="3" data-anti-cheat-input="max_tab_switches"
                                        class="block w-full md:w-1/2 px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <p class="text-sm text-gray-500 mt-1">
                                        Setelah batas ini terlampaui, ujian akan DIJEDA dan akun diblokir sementara
                                        (minimal 3×).</p>
                                </div>

                                <div id="window_blur_settings"
                                    class="{{ old('detect_window_blur', $exam->detect_window_blur) ? '' : 'hidden' }}">
                                    <label for="max_window_blurs"
                                        class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-window-restore text-gray-400 mr-1"></i>Maksimal Keluar
                                        Aplikasi
                                    </label>
                                    <input type="number" name="max_window_blurs" id="max_window_blurs"
                                        value="{{ old('max_window_blurs', $exam->max_window_blurs ?: 3) }}"
                                        min="3" data-anti-cheat-input="max_window_blurs"
                                        class="block w-full md:w-1/2 px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <p class="text-sm text-gray-500 mt-1">Ujian akan dijeda & akun diblokir sementara
                                        jika keluar aplikasi melebihi batas ini (minimal 3×).</p>
                                </div>

                                <div id="multiple_screen_settings"
                                    class="{{ old('detect_multiple_screens', $exam->detect_multiple_screens) ? '' : 'hidden' }}">
                                    <label for="max_multiple_screens"
                                        class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-desktop text-gray-400 mr-1"></i>Maksimal Deteksi Layar Ganda
                                    </label>
                                    <input type="number" name="max_multiple_screens" id="max_multiple_screens"
                                        value="{{ old('max_multiple_screens', $exam->max_multiple_screens ?: 2) }}"
                                        min="2" max="10" data-anti-cheat-input="max_multiple_screens"
                                        class="block w-full md:w-1/2 px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <p class="text-sm text-gray-500 mt-1">Ujian akan dijeda & akun diblokir sementara
                                        bila monitor tambahan terdeteksi melebihi batas ini (minimal 2×, maksimal 10×).
                                    </p>
                                </div>

                                <div id="inactivity_settings"
                                    class="{{ old('detect_inactivity', $exam->detect_inactivity) ? '' : 'hidden' }}">
                                    <label for="max_inactivity_minutes"
                                        class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-user-clock text-gray-400 mr-1"></i>Batas Waktu Inaktivitas
                                        (menit)
                                    </label>
                                    <input type="number" name="max_inactivity_minutes" id="max_inactivity_minutes"
                                        value="{{ old('max_inactivity_minutes', $exam->max_inactivity_minutes ?: 3) }}"
                                        min="1" data-anti-cheat-input="max_inactivity_minutes"
                                        class="block w-full md:w-1/2 px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150">
                                    <p class="text-sm text-gray-500 mt-1">Ujian akan dijeda & akun diblokir sementara
                                        jika tidak ada aktivitas selama waktu ini.</p>
                                </div>
                            </div>

                            <x-anti-cheat-info :policy="$antiCheatPolicy" :live="true" class="mt-4" />
                        </div>

                        <!-- Publish Settings -->
                        <div class="mb-8">
                            <label
                                class="flex items-center p-4 bg-purple-50 rounded-lg border border-purple-200 cursor-pointer hover:bg-purple-100 transition-colors">
                                <input type="checkbox" name="is_published" value="1" id="is_published"
                                    {{ old('is_published', $exam->is_published) ? 'checked' : '' }}
                                    class="rounded border-gray-300 text-purple-600 shadow-sm">
                                <span class="ml-2 text-sm font-semibold text-gray-700">
                                    {{ __('Publish Exam') }}
                                </span>
                            </label>
                        </div>

                        <!-- Submit Buttons -->
                        <div class="flex items-center justify-end gap-3 mt-8 pt-6 border-t border-gray-200">
                            <a href="{{ route(auth()->user()->getRolePrefix() . '.exams.show', $exam) }}"
                                class="inline-flex items-center gap-2 px-6 py-3 bg-white border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 hover:border-gray-400 transition-all duration-200 shadow-sm">
                                <i class="fas fa-times"></i>
                                Batal
                            </a>
                            <button type="submit"
                                class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-all duration-200 shadow-sm hover:shadow-md">
                                <i class="fas fa-save"></i>
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.getElementById('detect_tab_switch').addEventListener('change', function() {
                const settings = document.getElementById('tab_switch_settings');
                settings.classList.toggle('hidden', !this.checked);
            });

            document.getElementById('detect_window_blur').addEventListener('change', function() {
                const settings = document.getElementById('window_blur_settings');
                settings.classList.toggle('hidden', !this.checked);
            });

            document.getElementById('detect_inactivity').addEventListener('change', function() {
                const settings = document.getElementById('inactivity_settings');
                settings.classList.toggle('hidden', !this.checked);
            });

            const multipleScreenToggle = document.getElementById('detect_multiple_screens');
            if (multipleScreenToggle) {
                multipleScreenToggle.addEventListener('change', function() {
                    document.getElementById('multiple_screen_settings')
                        .classList.toggle('hidden', !this.checked);
                });
            }
        </script>
    @endpush
</x-app-layout>
