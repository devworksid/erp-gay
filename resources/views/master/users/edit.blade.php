<x-master-layout title="Ubah Pengguna" :breadcrumbs="[
    ['label' => 'Pengguna', 'url' => route('master.users.index')],
    ['label' => 'Ubah'],
]" :flash="false">
    <x-page-header title="Ubah Pengguna" :subtitle="$user->username.' · '.$user->roleLabel()">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.users.index')">Kembali ke daftar</x-page-header-button>
            <x-page-header-button variant="outline" :href="route('master.users.show', $user)">Lihat detail</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Alert + form + reset password: kartu pertama naik menimpa header band. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @include('master.users._form', ['mode' => 'edit'])

        {{-- Reset password --}}
        <section id="reset-password" aria-labelledby="reset-password-heading" class="scroll-mt-24 rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="reset-password-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Reset password</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Berikan password baru ini langsung kepada pengguna.</p>
            </div>

            <form method="POST" action="{{ route('master.users.password', $user) }}" novalidate
                  x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
                    <div class="min-w-0">
                        <x-input-label for="new_password" value="Password baru" />
                        <div class="mt-1.5">
                            <x-password-input id="new_password" name="password" class="block w-full" required minlength="8" autocomplete="new-password" aria-describedby="new-password-hint" />
                        </div>
                        <p id="new-password-hint" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Minimal 8 karakter.</p>
                        <x-input-error :messages="$errors->resetPassword->get('password')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="new_password_confirmation" value="Konfirmasi password" />
                        <div class="mt-1.5">
                            <x-password-input id="new_password_confirmation" name="password_confirmation" class="block w-full" required autocomplete="new-password" />
                        </div>
                    </div>
                </div>

                <div class="flex border-t border-slate-200 px-5 py-4 sm:px-6 md:justify-end dark:border-slate-800">
                    <button type="submit" x-bind:disabled="submitting"
                            class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                        <span x-text="submitting ? 'Menyimpan...' : 'Reset password'">Reset password</span>
                    </button>
                </div>
            </form>
        </section>
    </x-page-overlap>
</x-master-layout>
