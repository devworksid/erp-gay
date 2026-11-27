<x-guest-layout>
    <x-slot name="title">Konfirmasi password</x-slot>
    <x-slot name="subtitle">Ini adalah area aman. Masukkan password Anda untuk melanjutkan.</x-slot>
    <x-slot name="mobileSubtitle">Masukkan password Anda untuk melanjutkan.</x-slot>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-4 lg:space-y-5"
          x-data="{ loading: false }" x-on:submit="loading = true" x-on:pageshow.window="loading = false">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" value="Password" />
            <div class="mt-1.5">
                <x-password-input id="password" class="block w-full" name="password" required autofocus autocomplete="current-password" />
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        <div class="pt-2 lg:pt-0">
            <x-primary-button class="w-full" loading-text="Memproses...">
                Konfirmasi
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
