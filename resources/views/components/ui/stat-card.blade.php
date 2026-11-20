@props(['label', 'value', 'hint' => null, 'tone' => 'neutral'])

@php
    $accent = match ($tone) {
        'success' => 'text-emerald-600 dark:text-emerald-400',
        'warning' => 'text-amber-600 dark:text-amber-400',
        'danger' => 'text-rose-600 dark:text-rose-400',
        'info' => 'text-sky-600 dark:text-sky-400',
        default => 'text-slate-900 dark:text-white',
    };
@endphp

<div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $label }}</p>
    <p class="mt-1.5 text-2xl font-semibold tracking-tight {{ $accent }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500">{{ $hint }}</p>
    @endif
</div>
