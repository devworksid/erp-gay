{{--
    Route register dinonaktifkan di routes/auth.php karena akun dibuat oleh role Master.
    View ini dipertahankan (dengan gaya yang sama) jika suatu saat route diaktifkan kembali.
--}}
<x-guest-layout>
    <x-slot name="title">Buat akun</x-slot>
    <x-slot name="subtitle">Lengkapi data berikut untuk membuat akun baru.</x-slot>

    <form method="POST" action="{{ url('register') }}" class="space-y-5"
          x-data="{ loading: false }" x-on:submit="loading = true" x-on:pageshow.window="loading = false">
        @csrf

        <!-- Nama -->
        <div>
            <x-input-label for="name" value="Nama" />
            <x-text-input id="name" class="mt-1.5 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
        </div>

        <!-- Username -->
        <div>
            <x-input-label for="username" value="Username" />
            <x-text-input id="username" class="mt-1.5 block w-full" type="text" name="username" :value="old('username')"
                          required autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" />
            <x-input-error :messages="$errors->get('username')" class="mt-1.5" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" value="Password" />
            <div class="mt-1.5">
                <x-password-input id="password" class="block w-full" name="password" required autocomplete="new-password" />
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        <!-- Konfirmasi password -->
        <div>
            <x-input-label for="password_confirmation" value="Konfirmasi password" />
            <div class="mt-1.5">
                <x-password-input id="password_confirmation" class="block w-full" name="password_confirmation" required autocomplete="new-password" />
            </div>
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5" />
        </div>

        <x-primary-button class="w-full" loading-text="Memproses...">
            Buat akun
        </x-primary-button>
    </form>
</x-guest-layout>
