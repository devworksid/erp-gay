<x-guest-layout illustration="login">
    <x-slot name="title">Masuk ke akun Anda</x-slot>
    <x-slot name="subtitle">Gunakan username dan password yang telah diberikan kepada Anda.</x-slot>
    {{-- Subjudul singkat tidak muat 1 baris di 360px, jadi disembunyikan di bawah sm --}}
    <x-slot name="mobileSubtitle" class="max-sm:hidden">Masuk dengan akun yang diberikan administrator.</x-slot>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4 lg:mb-6" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4 lg:space-y-5"
          x-data="{ loading: false }" x-on:submit="loading = true" x-on:pageshow.window="loading = false">
        @csrf

        <!-- Username -->
        <div>
            <x-input-label for="username" value="Username" />
            <x-text-input id="username" class="mt-1.5 block w-full" type="text" name="username" :value="old('username')"
                          required autofocus autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" />
            <x-input-error :messages="$errors->get('username')" class="mt-1.5" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" value="Password" />
            <div class="mt-1.5">
                <x-password-input id="password" class="block w-full" name="password" required autocomplete="current-password" />
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        <!-- Ingat saya -->
        <div>
            <label for="remember_me" class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5">
                <input id="remember_me" type="checkbox" name="remember"
                       class="h-4 w-4 rounded border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-500 dark:focus:ring-blue-500 dark:focus:ring-offset-slate-900">
                <span class="text-sm text-slate-600 dark:text-slate-400">Ingat saya</span>
            </label>
        </div>

        <div class="pt-2 lg:pt-0">
            <x-primary-button class="w-full" loading-text="Memproses...">
                Masuk
            </x-primary-button>
        </div>
    </form>

    {{-- Pengganti link "Lupa password?" dan teks "Belum punya akun?" (reset password dilakukan administrator) --}}
    <p class="mt-6 text-center text-sm text-slate-500 dark:text-slate-400 lg:mt-8 lg:border-t lg:border-slate-200 lg:pt-6 lg:dark:border-slate-800">
        Lupa password? Hubungi administrator.
    </p>
</x-guest-layout>
