{{--
    Select dengan gaya yang sama seperti <x-text-input>: tinggi min 44px, teks 16px di bawah lg.
    Contoh: <x-select-input name="role" id="role"> <option ...> </x-select-input>
--}}
@props(['disabled' => false])

<select @disabled($disabled) {{ $attributes->merge(['class' => 'min-h-[44px] rounded-md border-slate-300 bg-white py-2 pl-3 pr-10 text-base text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500 dark:disabled:bg-slate-800 dark:disabled:text-slate-400']) }}>
    {{ $slot }}
</select>
