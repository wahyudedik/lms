<x-guest-layout>
    <!-- Header -->
    <div class="text-center mb-8">
        <div
            class="inline-flex items-center justify-center w-16 h-16 bg-gradient-to-br from-blue-500 to-blue-600 rounded-2xl shadow-lg mb-4">
            <i class="fas fa-graduation-cap text-white text-2xl"></i>
        </div>
        <h2 class="text-3xl font-bold text-gray-900 mb-2">
            Selamat Datang Kembali
        </h2>
        <p class="text-gray-600">Masuk ke akun Anda untuk melanjutkan</p>
    </div>

    @php
        // Only show a countdown when the message really is a throttle message
        // (we never guess): look for "detik"/"menit" (id) or "second"/"minute" (en)
        // and use the first number in the message as the remaining seconds.
        $throttleMessage = (string) $errors->first('email');
        $isThrottled =
            $throttleMessage !== '' && preg_match('/detik|menit|seconds?|minutes?/i', $throttleMessage) === 1;
        $throttleSeconds = 60;

        if ($isThrottled && preg_match('/(\d+)/', $throttleMessage, $throttleMatches) === 1) {
            $throttleSeconds = max(1, (int) $throttleMatches[1]);
        }

        // FIX (419): deteksi sesi/token CSRF kedaluwarsa. Jangan salah deteksi
        // pesan throttle login (yang juga berisi angka) sebagai error CSRF.
        $sessionExpired = session('status') === 'session-expired';
        $csrfError = $errors->has('csrf') || $errors->has('_token');
        $looksLikeCsrf =
            !$isThrottled &&
            $throttleMessage !== '' &&
            (stripos($throttleMessage, 'csrf') !== false || stripos($throttleMessage, 'page expired') !== false);
        $showCsrfNotice = $sessionExpired || $csrfError || $looksLikeCsrf;
    @endphp

    @if ($showCsrfNotice)
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4" role="alert">
            <div class="flex items-start gap-3">
                <i class="fas fa-clock-rotate-left text-amber-500 text-lg mt-0.5"></i>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-amber-800">Sesi Anda telah berakhir.</p>
                    <p class="text-sm text-amber-700 mt-1">
                        Silakan muat ulang halaman dan coba lagi.
                    </p>
                    <a href="{{ route('login') }}"
                        class="mt-3 inline-flex items-center gap-2 px-3 py-1.5 bg-amber-600 text-white text-xs font-semibold rounded-lg hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-400 transition-colors">
                        <i class="fas fa-sync-alt"></i>
                        Muat Ulang Halaman Login
                    </a>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="space-y-5" x-data="{
        throttled: {{ $isThrottled ? 'true' : 'false' }},
        remaining: {{ (int) $throttleSeconds }},
        init() {
            if (!this.throttled) {
                return;
            }
    
            const timer = setInterval(() => {
                this.remaining -= 1;
    
                if (this.remaining <= 0) {
                    clearInterval(timer);
                    this.throttled = false;
                }
            }, 1000);
        }
    }">
        @csrf

        <!-- Email Address -->
        <div>
            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                <i class="fas fa-envelope text-gray-400 mr-1"></i>
                Alamat Email
            </label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <i class="fas fa-envelope text-gray-400"></i>
                </div>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                    autocomplete="username" placeholder="anda@example.com"
                    class="block w-full pl-11 pr-4 py-2.5 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-colors" />
            </div>
            @error('email')
                <p class="mt-1 text-sm text-red-600">
                    <i class="fas fa-exclamation-circle"></i>
                    {{ $message }}
                    <template x-if="throttled">
                        <span class="block mt-1 font-semibold" x-text="'Coba lagi dalam ' + remaining + 's'"></span>
                    </template>
                </p>
            @enderror
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                <i class="fas fa-lock text-gray-400 mr-1"></i>
                Password
            </label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <i class="fas fa-lock text-gray-400"></i>
                </div>
                <input id="password" type="password" name="password" required autocomplete="current-password"
                    placeholder="••••••••"
                    class="block w-full pl-11 pr-4 py-2.5 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-colors" />
            </div>
            @error('password')
                <p class="mt-1 text-sm text-red-600">
                    <i class="fas fa-exclamation-circle"></i>
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Remember Me & Forgot Password -->
        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex items-center cursor-pointer group">
                <input id="remember_me" type="checkbox" name="remember"
                    class="rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500 focus:ring-2 transition-all">
                <span class="ml-2 text-sm text-gray-700 font-medium group-hover:text-gray-900 transition-colors">
                    Ingat Saya
                </span>
            </label>

            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}"
                    class="text-sm text-blue-600 hover:text-blue-700 font-semibold transition-colors">
                    Lupa Password?
                </a>
            @endif
        </div>

        <!-- Login Button -->
        <div>
            <button type="submit" x-bind:disabled="throttled"
                x-bind:class="throttled ? 'opacity-60 cursor-not-allowed' : ''"
                class="w-full inline-flex items-center justify-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors font-medium">
                <i class="fas fa-sign-in-alt"></i>
                <span x-show="!throttled">Masuk</span>
                <span x-show="throttled" x-cloak x-text="'Coba lagi dalam ' + remaining + 's'"></span>
            </button>
        </div>

        <!-- Register Link -->
        @if (Route::has('register'))
            <div class="text-center pt-4 border-t border-gray-200">
                <span class="text-sm text-gray-600">Belum punya akun? </span>
                <a href="{{ route('register') }}"
                    class="text-sm text-blue-600 hover:text-blue-700 font-semibold transition-colors">
                    Daftar di sini
                </a>
            </div>
        @endif
    </form>
</x-guest-layout>
