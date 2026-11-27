@props(['disabled' => false])

{{--
    - text-base (16px) di bawah lg supaya iOS tidak auto-zoom; lg:text-sm di desktop.
    - Di bawah lg, latar autofill browser (biru muda) ditimpa jadi putih;
      di mode gelap ditimpa jadi slate-900 di semua ukuran.
--}}
<input @disabled($disabled) {{ $attributes->merge(['class' => 'min-h-[44px] rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 max-lg:autofill:shadow-[inset_0_0_0_1000px_#fff] max-lg:autofill:[-webkit-text-fill-color:#0f172a] lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500 dark:disabled:bg-slate-800 dark:disabled:text-slate-400 dark:autofill:shadow-[inset_0_0_0_1000px_#0f172a] dark:autofill:[-webkit-text-fill-color:#f1f5f9]']) }}>
