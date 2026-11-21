<div>
    @if ($updateState['status'] === 'ready' && ! $updateState['dismissed'])
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-sky-200 bg-sky-50 px-4 py-2 text-xs text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/60 dark:text-sky-200 lg:px-6">
            <span>
                Mise à jour <strong>v{{ $updateState['version'] ?? '' }}</strong> téléchargée en arrière-plan. Redémarrez quand vous êtes prêt (ou elle s'appliquera automatiquement à la fermeture).
            </span>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="installAndRestart" wire:loading.attr="disabled"
                        class="rounded-md bg-sky-600 px-2.5 py-1 font-medium text-white hover:bg-sky-700 disabled:opacity-50">
                    Redémarrer maintenant
                </button>
                <button type="button" wire:click="dismiss"
                        class="rounded-md border border-sky-300 px-2.5 py-1 font-medium text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:text-sky-300 dark:hover:bg-sky-900/40">
                    Plus tard
                </button>
            </div>
        </div>
    @endif
</div>
