{{--
    Multi-kartu form tambah / ubah outlet. Gaya sama dengan form Pengguna.
    Variabel: $outlet (Outlet), $areaOptions (area aktif), $mode ('create' | 'edit').

    Kartu 1: Data outlet (nama, tipe, pemilik, no HP, area, status aktif)
    Kartu 2: Status order (belum order / NOO / ROO)
    Kartu 3: Alamat & lokasi (alamat + <x-location-picker>: peta, latitude, longitude)
    Kartu 4: Foto & catatan
--}}
@php
    use App\Enums\OutletOrderStatus;
    use App\Enums\OutletType;

    $isCreate = $mode === 'create';

    $selectedArea = (string) old('area_id', $outlet->area_id);
    $currentAreaInactive = ! $isCreate && $outlet->area && ! $outlet->area->is_active;
    $selectedType = (string) old('type', $outlet->type?->value ?? OutletType::Toko->value);
    $selectedStatus = (string) old('order_status', $outlet->order_status?->value ?? OutletOrderStatus::BelumOrder->value);

    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $optional = 'font-normal text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $cardBody = 'grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
    $radioCard = 'flex min-h-[44px] cursor-pointer items-start gap-3 rounded-lg border border-slate-300 bg-white p-4 transition-colors hover:bg-slate-50 has-[:checked]:border-blue-800 has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-700 has-[:focus-visible]:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800 dark:has-[:checked]:border-blue-500 dark:has-[:checked]:bg-blue-500/10 dark:has-[:focus-visible]:ring-blue-500 dark:has-[:focus-visible]:ring-offset-slate-900';
    $radio = 'mt-0.5 h-4 w-4 shrink-0 border-slate-300 text-blue-800 focus:ring-0 focus:ring-offset-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
@endphp

<form method="POST" action="{{ $isCreate ? route('master.outlets.store') : route('master.outlets.update', $outlet) }}"
      enctype="multipart/form-data"
      x-data="{
          submitting: false,
          preview: null,
          photoBroken: false,
          pickPhoto(e) {
              const file = e.target.files[0];
              if (this.preview) URL.revokeObjectURL(this.preview);
              this.preview = file ? URL.createObjectURL(file) : null;
          },
      }"
      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
      novalidate
      class="flex flex-col gap-6">
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless

    {{-- ============================================================
         Kartu 1: Data outlet
    ============================================================ --}}
    <section aria-labelledby="card-outlet-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-outlet-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data outlet</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Identitas toko, pemilik, dan wilayahnya.</p>
        </div>
        <div class="{{ $cardBody }}">
            @unless ($isCreate)
                {{-- Kode outlet: read-only --}}
                <div class="min-w-0">
                    <x-input-label for="code" value="Kode outlet" />
                    <x-text-input id="code" type="text" class="mt-1.5 block w-full" :value="$outlet->code" disabled aria-describedby="code-hint" />
                    <p id="code-hint" class="{{ $hint }}">Dibuat otomatis dan tidak bisa diubah.</p>
                </div>
                <div class="hidden md:block" aria-hidden="true"></div>
            @endunless

            {{-- Nama outlet --}}
            <div class="min-w-0">
                <x-input-label for="name" value="Nama outlet" />
                <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full"
                              :value="old('name', $outlet->name)"
                              required maxlength="100" autocomplete="off" placeholder="Mis. Toko Sumber Rejeki" />
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>

            {{-- Tipe --}}
            <div class="min-w-0">
                <x-input-label for="type" value="Tipe" />
                <x-select-input id="type" name="type" class="mt-1.5 block w-full" required>
                    @foreach (OutletType::cases() as $t)
                        <option value="{{ $t->value }}" @selected($selectedType === $t->value)>{{ $t->label() }}</option>
                    @endforeach
                </x-select-input>
                <x-input-error :messages="$errors->get('type')" class="mt-1.5" />
            </div>

            {{-- Pemilik --}}
            <div class="min-w-0">
                <x-input-label for="owner_name">Pemilik <span class="{{ $optional }}">(opsional)</span></x-input-label>
                <x-text-input id="owner_name" name="owner_name" type="text" class="mt-1.5 block w-full"
                              :value="old('owner_name', $outlet->owner_name)"
                              maxlength="100" autocomplete="off" />
                <x-input-error :messages="$errors->get('owner_name')" class="mt-1.5" />
            </div>

            {{-- No HP (WhatsApp) --}}
            <div class="min-w-0">
                <x-input-label for="phone">No HP (WhatsApp) <span class="{{ $optional }}">(opsional)</span></x-input-label>
                <x-text-input id="phone" name="phone" type="tel" inputmode="tel" class="mt-1.5 block w-full"
                              :value="old('phone', $outlet->phone)"
                              autocomplete="off" aria-describedby="phone-hint" />
                <p id="phone-hint" class="{{ $hint }}">Nomor WhatsApp pemilik. Contoh: 081234567890.</p>
                <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
            </div>

            {{-- Area --}}
            <div class="min-w-0">
                <x-input-label for="area_id" value="Area" />
                <x-select-input id="area_id" name="area_id" class="mt-1.5 block w-full" required>
                    <option value="">Pilih area</option>
                    @foreach ($areaOptions as $areaOpt)
                        <option value="{{ $areaOpt->id }}" @selected($selectedArea === (string) $areaOpt->id)>{{ $areaOpt->name }}</option>
                    @endforeach
                </x-select-input>
                @if ($areaOptions->isEmpty())
                    <p class="{{ $hint }}">Belum ada area aktif. Tambahkan atau aktifkan area dulu di menu Area.</p>
                @else
                    <p class="{{ $hint }}">Hanya area aktif yang bisa dipilih.</p>
                @endif
                @if ($currentAreaInactive)
                    <p class="{{ $hint }}">Area saat ini ({{ $outlet->area->name }}) sudah nonaktif. Pilih area yang aktif.</p>
                @endif
                <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />
            </div>

            {{-- Status aktif --}}
            <div class="min-w-0">
                <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status aktif</p>
                <input type="hidden" name="is_active" value="0">
                <label for="is_active"
                       class="mt-1.5 flex min-h-[44px] cursor-pointer items-center justify-between gap-4 rounded-md border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900">
                    <span class="text-base text-slate-900 lg:text-sm dark:text-slate-100">Outlet aktif</span>
                    <span class="relative inline-flex shrink-0 items-center">
                        <input type="checkbox" id="is_active" name="is_active" value="1" role="switch" class="peer sr-only"
                               aria-describedby="status-hint" @checked(old('is_active', $outlet->is_active ?? true))>
                        <span aria-hidden="true" class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-800 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-700 peer-focus-visible:ring-offset-2 motion-reduce:transition-none dark:bg-slate-700 dark:peer-checked:bg-blue-600 dark:peer-focus-visible:ring-blue-500 dark:peer-focus-visible:ring-offset-slate-900"></span>
                        <span aria-hidden="true" class="pointer-events-none absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-5 motion-reduce:transition-none"></span>
                    </span>
                </label>
                <p id="status-hint" class="{{ $hint }}">Outlet nonaktif tidak muncul di pilihan kunjungan dan order.</p>
                <x-input-error :messages="$errors->get('is_active')" class="mt-1.5" />
            </div>
        </div>
    </section>

    {{-- ============================================================
         Kartu 2: Status order
    ============================================================ --}}
    <section aria-labelledby="card-order-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-order-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Status order</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">NOO dan ROO dihitung sebagai EC (Effective Call).</p>
        </div>
        <div class="p-5 sm:p-6">
            <fieldset class="min-w-0" aria-describedby="order-status-hint">
                <legend class="sr-only">Status order</legend>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    @foreach (OutletOrderStatus::cases() as $st)
                        <label class="{{ $radioCard }}">
                            <input type="radio" name="order_status" value="{{ $st->value }}" class="{{ $radio }}" required @checked($selectedStatus === $st->value)>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $st->label() }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ $st->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <p id="order-status-hint" class="{{ $hint }}">Nanti status ini berubah otomatis dari data order.</p>
                <x-input-error :messages="$errors->get('order_status')" class="mt-1.5" />
            </fieldset>
        </div>
    </section>

    {{-- ============================================================
         Kartu 3: Alamat & lokasi
    ============================================================ --}}
    <section aria-labelledby="card-lokasi-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-lokasi-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Alamat &amp; lokasi</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Alamat toko dan titik lokasinya di peta.</p>
        </div>
        <div class="{{ $cardBody }}">
            {{-- Alamat --}}
            <div class="min-w-0 md:col-span-2">
                <x-input-label for="address" value="Alamat" />
                <textarea id="address" name="address" rows="3" maxlength="500" required class="{{ $textarea }}">{{ old('address', $outlet->address) }}</textarea>
                <x-input-error :messages="$errors->get('address')" class="mt-1.5" />
            </div>

            {{-- Peta pemilih lokasi + latitude/longitude --}}
            <x-location-picker class="md:col-span-2" name-lat="latitude" name-lng="longitude"
                               :lat="old('latitude', $outlet->latitude)" :lng="old('longitude', $outlet->longitude)" />
        </div>
    </section>

    {{-- ============================================================
         Kartu 4: Foto & catatan
    ============================================================ --}}
    <section aria-labelledby="card-foto-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-foto-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto &amp; catatan</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Foto tampak depan memudahkan sales mengenali toko.</p>
        </div>
        <div class="{{ $cardBody }}">
            {{-- Foto tampak depan --}}
            <div class="min-w-0">
                <x-input-label for="photo">Foto tampak depan <span class="{{ $optional }}">(opsional)</span></x-input-label>
                <div class="mt-1.5 flex items-start gap-4">
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800">
                        <img x-cloak x-show="preview" x-bind:src="preview" alt="Pratinjau foto baru" class="h-full w-full object-cover">
                        @if ($outlet->photo_url)
                            {{-- Gagal dimuat -> kotak huruf awal nama, bukan gambar rusak. --}}
                            <img x-show="! preview && ! photoBroken" src="{{ $outlet->photo_url }}" alt="Foto {{ $outlet->name }} saat ini"
                                 onerror="this.style.display='none'; this.dataset.broken = '1';"
                                 x-init="if ($el.dataset.broken || ($el.complete && $el.naturalWidth === 0)) photoBroken = true"
                                 x-on:error="photoBroken = true"
                                 class="h-full w-full object-cover">
                            <span x-cloak x-show="! preview && photoBroken" class="flex h-full w-full items-center justify-center bg-blue-100 text-2xl font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $outlet->initial() }}</span>
                        @elseif ($outlet->exists && filled($outlet->name))
                            <span x-show="! preview" class="flex h-full w-full items-center justify-center bg-blue-100 text-2xl font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $outlet->initial() }}</span>
                        @else
                            <span x-show="! preview" class="px-2 text-center text-xs text-slate-500 dark:text-slate-400">Belum ada foto</span>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"
                               x-on:change="pickPhoto($event)" aria-describedby="photo-hint"
                               class="block w-full text-base text-slate-700 file:mr-3 file:min-h-[44px] file:cursor-pointer file:rounded-md file:border file:border-slate-300 file:bg-white file:px-4 file:text-sm file:font-medium file:text-slate-900 hover:file:bg-slate-50 lg:text-sm lg:file:min-h-0 lg:file:py-2 dark:text-slate-300 dark:file:border-slate-700 dark:file:bg-slate-900 dark:file:text-slate-100 dark:hover:file:bg-slate-800">
                        <p id="photo-hint" class="{{ $hint }}">
                            JPG, PNG, atau WEBP, maksimal 2 MB.
                            @if ($outlet->photo_url)
                                Kosongkan jika foto tidak diganti.
                            @endif
                        </p>
                    </div>
                </div>
                <x-input-error :messages="$errors->get('photo')" class="mt-1.5" />
            </div>

            {{-- Catatan --}}
            <div class="min-w-0">
                <x-input-label for="notes">Catatan <span class="{{ $optional }}">(opsional)</span></x-input-label>
                <textarea id="notes" name="notes" rows="4" maxlength="500" class="{{ $textarea }}"
                          placeholder="Mis. patokan lokasi, jam buka">{{ old('notes', $outlet->notes) }}</textarea>
                <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
            </div>
        </div>
    </section>

    {{-- Tombol aksi --}}
    <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
        <a href="{{ route('master.outlets.index') }}"
           class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            Batal
        </a>
        <button type="submit"
                x-bind:disabled="submitting"
                class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
        </button>
    </div>
</form>
