<div>
    <x-ui.page-header title="Notes" subtitle="Notes techniques, observations et décisions distinguées par origine humaine ou agent." />

    <!-- Création -->
    <form wire:submit="createNote" class="mb-5 space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="grid gap-3 sm:grid-cols-3">
            <select wire:model="createBranchId" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                <option value="">Choisir une branche...</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->repository?->name }} / {{ $branch->name }}</option>
                @endforeach
            </select>
            <input type="text" wire:model="createTitle" placeholder="Titre (optionnel)"
                   class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
            <select wire:model="createType" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                @foreach ($noteTypes as $nt)
                    <option value="{{ $nt->value }}">{{ $nt->value }}</option>
                @endforeach
            </select>
        </div>
        <textarea wire:model="createContent" rows="2" placeholder="Contenu de la note..."
                  class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
        <div class="flex justify-end">
            <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-sky-500 dark:text-slate-950">
                Ajouter une note
            </button>
        </div>
    </form>

    <!-- Filtres -->
    <div class="mb-4 flex flex-wrap gap-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Rechercher dans les notes..."
               class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
        <select wire:model.live="type" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les types</option>
            @foreach ($noteTypes as $nt)
                <option value="{{ $nt->value }}">{{ $nt->value }}</option>
            @endforeach
        </select>
        <select wire:model.live="source" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Toutes origines</option>
            @foreach ($sources as $src)
                <option value="{{ $src->value }}">{{ $src->value }}</option>
            @endforeach
        </select>
    </div>

    @if ($notes->isEmpty())
        <x-ui.empty-state title="Aucune note trouvée" />
    @else
        <div class="space-y-3">
            @foreach ($notes as $note)
                <article wire:key="note-{{ $note->id }}" class="rounded-xl border border-slate-200 bg-white p-4 text-xs dark:border-slate-800 dark:bg-slate-900">
                    @if ($editingNoteId === $note->id)
                        <form wire:submit="saveEdit" class="space-y-2.5">
                            <div class="grid gap-2 sm:grid-cols-3">
                                <input type="text" wire:model="editTitle" class="rounded-lg border border-slate-300 px-3 py-1.5 sm:col-span-2 dark:border-slate-700 dark:bg-slate-950">
                                <select wire:model="editType" class="rounded-lg border border-slate-300 px-2 py-1.5 dark:border-slate-700 dark:bg-slate-950">
                                    @foreach ($noteTypes as $nt)
                                        <option value="{{ $nt->value }}">{{ $nt->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <textarea wire:model="editContent" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 dark:border-slate-700 dark:bg-slate-950"></textarea>
                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="cancelEdit" class="rounded-md border border-slate-200 px-3 py-1 dark:border-slate-700">Annuler</button>
                                <button type="submit" class="rounded-md bg-slate-900 px-3 py-1 text-white dark:bg-sky-500 dark:text-slate-950">Enregistrer</button>
                            </div>
                        </form>
                    @else
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-slate-900 dark:text-white">{{ $note->title ?? 'Note sans titre' }}</span>
                                @if ($note->branch)
                                    <a href="{{ route('branches.show', $note->branch) }}" class="font-mono text-[11px] text-sky-600 hover:underline dark:text-sky-400">
                                        {{ $note->branch->name }}
                                    </a>
                                @endif
                            </div>
                            <div class="flex items-center gap-1.5">
                                <x-ui.status-badge :status="$note->type->value" />
                                <x-ui.status-badge :status="$note->source->value" />
                                <button type="button" wire:click="startEdit('{{ $note->id }}')" class="ml-1 text-[11px] text-slate-500 hover:text-slate-900 dark:hover:text-white">Éditer</button>
                            </div>
                        </div>
                        <p class="whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $note->content }}</p>
                        <p class="mt-2 text-[11px] text-slate-400">
                            {{ $note->created_at->diffForHumans() }}
                            @if ($note->session_id)
                                · <a href="{{ route('sessions.show', $note->session_id) }}" class="underline">Session associée</a>
                            @endif
                        </p>
                    @endif
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $notes->links() }}</div>
    @endif
</div>
