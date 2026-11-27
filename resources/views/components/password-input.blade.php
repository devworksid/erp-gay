@props(['disabled' => false])

@php
    $inputAttributes = $attributes->merge([
        'type' => 'password',
        'x-bind:type' => "show ? 'text' : 'password'",
        'class' => 'pr-28',
    ]);
@endphp

{{-- Input password dengan tombol teks Tampilkan / Sembunyikan (Alpine.js) --}}
<div x-data="{ show: false }" class="relative">
    <x-text-input :disabled="$disabled" :attributes="$inputAttributes" />

    <button
        type="button"
        x-on:click="show = !show"
        x-bind:aria-pressed="show.toString()"
        @if ($attributes->has('id')) aria-controls="{{ $attributes->get('id') }}" @endif
        class="absolute inset-y-0 right-0 my-1 mr-1 flex items-center rounded px-3 text-sm font-medium text-blue-800 hover:bg-slate-100 hover:text-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-500 dark:hover:bg-slate-800 dark:hover:text-blue-400 dark:focus-visible:ring-blue-500"
    >
        <span x-text="show ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</span>
    </button>
</div>
