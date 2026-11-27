{{--
    Form tambah / ubah area. Satu kartu "Data area", grid 2 kolom mulai md:
    Nama area | Status aktif, lalu Keterangan (lebar penuh).
    Gaya sama dengan form Pengguna & Rotasi Area ASM.
    Variabel: $area (Area), $mode ('create' | 'edit').
--}}
@php
    $isCreate = $mode === 'create';

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';

    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp

<form method="POST" action="{{ $isCreate ? route('master.areas.store') : route('master.areas.update', $area) }}"
      x-data="{ submitting: false }"
      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
      novalidate>
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless

    <section aria-labelledby="area-form-heading" class="{{ $card }}">
        <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
            <h2 id="area-form-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data area</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Nama area harus unik.</p>
        </div>

        <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
            {{-- Nama area --}}
            <div class="min-w-0">
                <x-input-label for="name" value="Nama area" />
                <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full"
                              :value="old('name', $area->name)"
                              required maxlength="100" autocomplete="off" aria-describedby="name-hint" />
                <p id="name-hint" class="{{ $hint }}">Contoh: Kota Mojokerto.</p>
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>

            {{-- Status aktif (toggle sama dengan form Pengguna) --}}
            <div class="min-w-0">
                <p id="status-label" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</p>
                <input type="hidden" name="is_active" value="0">
                <label for="is_active"
                       class="mt-1.5 flex min-h-[44px] cursor-pointer items-center justify-between gap-4 rounded-md border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900">
                    <span class="text-base text-slate-900 lg:text-sm dark:text-slate-100">Area aktif</span>
                    <span class="relative inline-flex shrink-0 items-center">
                        <input type="checkbox" id="is_active" name="is_active" value="1" role="switch" class="peer sr-only"
                               aria-describedby="status-hint" @checked(old('is_active', $area->is_active ?? true))>
                        <span aria-hidden="true" class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-800 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-700 peer-focus-visible:ring-offset-2 motion-reduce:transition-none dark:bg-slate-700 dark:peer-checked:bg-blue-600 dark:peer-focus-visible:ring-blue-500 dark:peer-focus-visible:ring-offset-slate-900"></span>
                        <span aria-hidden="true" class="pointer-events-none absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-5 motion-reduce:transition-none"></span>
                    </span>
                </label>
                <p id="status-hint" class="{{ $hint }}">Area nonaktif tidak bisa dipilih untuk pengguna dan rotasi baru.</p>
                <x-input-error :messages="$errors->get('is_active')" class="mt-1.5" />
            </div>

            {{-- Keterangan --}}
            <div class="min-w-0 md:col-span-2">
                <x-input-label for="description">Keterangan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <textarea id="description" name="description" rows="3" maxlength="500" class="{{ $textarea }}">{{ old('description', $area->description) }}</textarea>
                <p class="{{ $hint }}">Maksimal 500 karakter.</p>
                <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
            </div>
        </div>

        {{-- Footer --}}
        <div class="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:justify-end dark:border-slate-800">
            <a href="{{ route('master.areas.index') }}" class="{{ $btnOutline }}">Batal</a>
            <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
            </button>
        </div>
    </section>
</form>
