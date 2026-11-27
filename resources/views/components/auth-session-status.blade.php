@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'rounded-md border border-green-200 bg-green-50 px-3 py-2.5 text-sm text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-300', 'role' => 'status']) }}>
        {{ $status }}
    </div>
@endif
