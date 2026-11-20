@props(['status', 'label' => null])

@php
    $rawStatus = $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    $normalized = strtolower($rawStatus);
    $classes = match ($normalized) {
        'active', 'completed', 'applied', 'approved', 'success', 'merged', 'human', 'manual' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/50 dark:text-emerald-300',
        'pending', 'paused', 'in_progress', 'planned', 'high', 'medium' => 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/60 dark:bg-amber-950/50 dark:text-amber-300',
        'rejected', 'failed', 'error', 'failure', 'abandoned', 'cancelled', 'expired', 'superseded', 'critical' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/50 dark:text-rose-300',
        'agent', 'technical_decision', 'info' => 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900/60 dark:bg-sky-950/50 dark:text-sky-300',
        default => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium '.$classes]) }}>
    {{ $label ?? str_replace('_', ' ', $normalized) }}
</span>
