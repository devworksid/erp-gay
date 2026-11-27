{{--
    Form tambah / ubah rotasi area ASM. Satu kartu "Data rotasi", grid 2 kolom mulai md.
    Variabel: $rotation, $asmOptions, $areaOptions, $asmAreas (JSON: asm_id => [nama area]),
    $areaHolders (JSON: area_id => {asm, since, until, status}), $mode ('create' | 'edit').

    Rotasi berjalan (ubah): ASM, Area, dan Tanggal mulai tampil read-only;
    hanya Tanggal selesai & Catatan yang bisa diubah.
--}}
@php
    use App\Models\AsmAreaRotation;

    $isCreate = $mode === 'create';
    $locked = ! $isCreate && $rotation->isRunning();

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $readonly = 'mt-1.5 flex min-h-[44px] items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-base text-slate-900 lg:text-sm dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-100';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';

    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $selectedAsm = (string) old('asm_id', $rotation->asm_id);
    $selectedArea = (string) old('area_id', $rotation->area_id);
@endphp

<form method="POST" novalidate
      action="{{ $isCreate ? route('master.asm-rotations.store') : route('master.asm-rotations.update', $rotation) }}"
      x-data="{
          asm: @js($selectedAsm),
          area: @js($selectedArea),
          asmAreas: @js($asmAreas),
          holders: @js($areaHolders),
          submitting: false,
          get asmInfo() {
              if (! this.asm) return '';
              const areas = this.asmAreas[this.asm] ?? [];
              return areas.length ? 'Saat ini memegang: ' + areas.join(', ') : 'Belum memegang area';
          },
          get holder() { return this.area ? (this.holders[this.area] ?? null) : null; },
      }"
      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless

    <section aria-labelledby="card-rotation-heading" class="{{ $card }}">
        <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
            <h2 id="card-rotation-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data rotasi</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                @if ($locked)
                    Rotasi sedang berjalan: hanya tanggal selesai dan catatan yang bisa diubah.
                @else
                    Satu area hanya dipegang satu ASM pada periode yang sama.
                @endif
            </p>
        </div>

        @error('rotation')
            <p role="alert" class="mx-5 mt-5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 sm:mx-6 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $message }}</p>
        @enderror

        <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
            {{-- ASM --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">ASM</p>
                    <p class="{{ $readonly }}">{{ $rotation->asm?->name }} <span class="ml-1 text-slate-500 dark:text-slate-400">{{ '@'.$rotation->asm?->username }}</span></p>
                @else
                    <x-input-label for="asm_id" value="ASM" />
                    <x-select-input id="asm_id" name="asm_id" class="mt-1.5 block w-full" x-model="asm" aria-describedby="asm-info">
                        <option value="">Pilih ASM</option>
                        @foreach ($asmOptions as $asm)
                            <option value="{{ $asm->id }}" @selected($selectedAsm === (string) $asm->id)>{{ $asm->name }} ({{ $asm->username }})</option>
                        @endforeach
                    </x-select-input>
                    <p id="asm-info" class="{{ $hint }}" x-show="asm" x-text="asmInfo" x-cloak></p>
                    @if ($asmOptions->isEmpty())
                        <p class="{{ $hint }}">Belum ada ASM aktif yang disetujui.</p>
                    @endif
                    <x-input-error :messages="$errors->get('asm_id')" class="mt-1.5" />
                @endif
            </div>

            {{-- Area --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Area</p>
                    <p class="{{ $readonly }}">{{ $rotation->area?->name }}</p>
                @else
                    <x-input-label for="area_id" value="Area" />
                    <x-select-input id="area_id" name="area_id" class="mt-1.5 block w-full" x-model="area">
                        <option value="">Pilih area</option>
                        @foreach ($areaOptions as $area)
                            <option value="{{ $area->id }}" @selected($selectedArea === (string) $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </x-select-input>
                    <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />

                    {{-- Area sedang/akan dipegang ASM lain --}}
                    <div x-show="holder" x-cloak role="status"
                         class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                        <p>
                            Area ini dipegang <span class="font-semibold" x-text="holder?.asm"></span>
                            <span x-text="holder?.status === 'terjadwal' ? 'mulai' : 'sejak'"></span>
                            <span x-text="holder?.since"></span><span x-text="holder?.until ? ' sampai ' + holder.until : ''"></span>.
                        </p>
                        @if ($isCreate)
                            <label class="mt-2 flex min-h-[44px] cursor-pointer items-start gap-3 sm:min-h-0">
                                <input type="checkbox" name="end_previous" value="1" @checked(old('end_previous'))
                                       class="mt-0.5 h-4 w-4 shrink-0 rounded border-amber-400 text-blue-800 focus:ring-blue-700 dark:border-amber-700 dark:bg-slate-900 dark:text-blue-500">
                                <span>Akhiri rotasi ASM sebelumnya sehari sebelum tanggal mulai</span>
                            </label>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Tanggal mulai --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal mulai</p>
                    <p class="{{ $readonly }}">{{ AsmAreaRotation::formatDate($rotation->start_date) }}</p>
                @else
                    <x-input-label for="start_date" value="Tanggal mulai" />
                    <x-text-input id="start_date" name="start_date" type="date" class="mt-1.5 block w-full"
                                  :value="old('start_date', $rotation->start_date?->toDateString())" required />
                    <x-input-error :messages="$errors->get('start_date')" class="mt-1.5" />
                @endif
            </div>

            {{-- Tanggal selesai --}}
            <div class="min-w-0">
                <x-input-label for="end_date">Tanggal selesai <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="end_date" name="end_date" type="date" class="mt-1.5 block w-full"
                              :value="old('end_date', $rotation->end_date?->toDateString())"
                              :min="$locked ? $rotation->start_date->toDateString() : null"
                              aria-describedby="end-date-hint" />
                <p id="end-date-hint" class="{{ $hint }}">Kosongkan jika belum ditentukan.</p>
                <x-input-error :messages="$errors->get('end_date')" class="mt-1.5" />
            </div>

            {{-- Catatan --}}
            <div class="min-w-0 md:col-span-2">
                <x-input-label for="notes">Catatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <textarea id="notes" name="notes" rows="3" maxlength="500" class="{{ $textarea }}">{{ old('notes', $rotation->notes) }}</textarea>
                <p class="{{ $hint }}">Maksimal 500 karakter.</p>
                <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
            </div>
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:justify-end dark:border-slate-800">
            <a href="{{ route('master.asm-rotations.index') }}" class="{{ $btnOutline }}">Batal</a>
            <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
            </button>
        </div>
    </section>
</form>
