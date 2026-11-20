<div>
    <x-ui.page-header
        title="Projets"
        subtitle="Découvrez vos dépôts Git locaux et consultez les projets suivis."
    />

    <!-- Formulaire de découverte locale -->
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Découvrir un projet Git local</h2>
        <form wire:submit="discoverProject" class="grid gap-3 sm:grid-cols-12">
            <div class="sm:col-span-6">
                <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Dossier local du projet ou dépôt Git</label>
                <div class="flex gap-2">
                    <button type="button" wire:click="chooseFolder" wire:loading.attr="disabled"
                            class="shrink-0 rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                        Choisir un dossier…
                    </button>
                    <input type="text" wire:model="discoverPath" placeholder="Ou saisir un chemin local..."
                           class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                @error('discoverPath')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>
            <div class="sm:col-span-4">
                <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Nom du projet (optionnel)</label>
                <input type="text" wire:model="discoverName" placeholder="Déduit du dossier"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
            </div>
            <div class="flex items-end sm:col-span-2">
                <button type="submit" wire:loading.attr="disabled"
                        class="w-full rounded-lg bg-slate-900 px-3 py-2 text-xs font-medium text-white transition hover:bg-slate-800 disabled:opacity-50 dark:bg-sky-500 dark:text-slate-950 dark:hover:bg-sky-400">
                    <span wire:loading.remove wire:target="discoverProject">Découvrir</span>
                    <span wire:loading wire:target="discoverProject">Analyse...</span>
                </button>
            </div>
        </form>
    </section>

    <!-- Modale sélecteur de dossier local -->
    @if ($browserModalOpen && $directoryListing !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
            <div class="flex max-h-[82vh] w-full max-w-2xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5 dark:border-slate-800">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Sélectionner un dossier local</h3>
                        <p class="mt-0.5 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                            {{ \App\Support\DisplayPathFormatter::shorten($directoryListing['current']) }}
                            @if ($directoryListing['is_git_repo'])
                                <span class="ml-1.5 rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Dépôt Git</span>
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closeBrowserModal" class="rounded p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
                </div>

                <!-- Barre de navigation rapide (fil d'Ariane + lecteurs + dossier parent) -->
                <div class="space-y-2.5 border-b border-slate-100 bg-slate-50 px-5 py-3 text-xs dark:border-slate-800 dark:bg-slate-950/60">
                    <!-- Fil d'Ariane cliquable -->
                    <div class="flex flex-wrap items-center gap-1 font-mono text-[11px]">
                        @foreach ($directoryListing['breadcrumbs'] as $index => $crumb)
                            @if ($index > 0)
                                <span class="text-slate-400">/</span>
                            @endif
                            <button type="button" wire:key="crumb-{{ md5($crumb['path']) }}"
                                    wire:click="navigateDirectory({{ \Illuminate\Support\Js::from($crumb['path']) }})"
                                    class="rounded px-1.5 py-0.5 text-slate-700 hover:bg-slate-200 dark:text-slate-300 dark:hover:bg-slate-800">
                                {{ $crumb['label'] }}
                            </button>
                        @endforeach
                    </div>

                    <!-- Actions rapides : Parent, Accueil, Lecteurs -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if ($directoryListing['parent'] !== null)
                            <button type="button" wire:click="navigateDirectory({{ \Illuminate\Support\Js::from($directoryListing['parent']) }})"
                                    class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                ↑ Dossier parent
                            </button>
                        @endif

                        <button type="button" wire:click="goHomeDirectory"
                                class="rounded-md border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-600 hover:border-sky-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                            Accueil (~)
                        </button>

                        @foreach ($directoryListing['drives'] as $drive)
                            <button type="button" wire:key="drive-{{ $drive }}" wire:click="navigateDirectory({{ \Illuminate\Support\Js::from($drive) }})"
                                    class="rounded-md border border-slate-200 bg-white px-2 py-1 font-mono text-[11px] text-slate-600 hover:border-sky-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                {{ $drive }}
                            </button>
                        @endforeach
                    </div>

                    <!-- Aller directement à un autre chemin + filtrer le dossier courant -->
                    <div class="grid gap-2 sm:grid-cols-2">
                        <form wire:submit="jumpToDirectory" class="flex gap-1.5">
                            <input type="text" wire:model="browserJumpPath" placeholder="Aller au chemin (ex: D:\Projets)..."
                                   class="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2.5 py-1 font-mono text-[11px] text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                            <button type="submit"
                                    class="rounded-md bg-slate-800 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-slate-700 dark:bg-sky-500 dark:text-slate-950">
                                Aller
                            </button>
                        </form>

                        <input type="search" wire:model.live.debounce.200ms="browserSearch" placeholder="Filtrer les sous-dossiers..."
                               class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-[11px] text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>

                    @error('browserJumpPath')
                        <p class="text-[11px] text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Liste des sous-dossiers -->
                <div class="flex-1 divide-y divide-slate-100 overflow-y-auto px-2 py-1 text-xs dark:divide-slate-800">
                    @forelse ($directoryListing['directories'] as $entry)
                        <div wire:key="dir-{{ md5($entry['path']) }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <button type="button" wire:click="navigateDirectory({{ \Illuminate\Support\Js::from($entry['path']) }})"
                                    class="flex min-w-0 flex-1 items-center gap-2 text-left">
                                <span class="text-slate-400">📁</span>
                                <span class="truncate font-medium text-slate-800 dark:text-slate-200">{{ $entry['name'] }}</span>
                                @if ($entry['is_git_repo'])
                                    <span class="shrink-0 rounded bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Git</span>
                                @endif
                            </button>
                            <button type="button" wire:click="selectBrowsedDirectory({{ \Illuminate\Support\Js::from($entry['path']) }})"
                                    class="shrink-0 rounded-md border border-slate-200 px-2 py-1 text-[11px] font-medium text-slate-600 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300 dark:hover:text-sky-400">
                                Choisir
                            </button>
                        </div>
                    @empty
                        <div class="px-4 py-8 text-center text-slate-500">Aucun sous-dossier dans ce répertoire.</div>
                    @endforelse
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" wire:click="closeBrowserModal"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 dark:border-slate-700 dark:text-slate-300">
                        Annuler
                    </button>
                    <button type="button" wire:click="selectBrowsedDirectory()"
                            class="rounded-lg bg-slate-900 px-4 py-1.5 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950">
                        Sélectionner ce dossier
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Recherche -->
    <div class="mb-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Filtrer les projets..."
               class="w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    </div>

    @if ($projects->isEmpty())
        <x-ui.empty-state title="Aucun projet découvert" description="Cliquez sur « Choisir un dossier… » pour sélectionner un répertoire local contenant un ou plusieurs dépôts Git." />
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($projects as $project)
                <a wire:key="project-{{ $project->id }}" href="{{ route('projects.show', $project) }}"
                   class="group flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-5 transition hover:border-sky-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-sky-500/60">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="truncate text-sm font-semibold text-slate-900 group-hover:text-sky-600 dark:text-white dark:group-hover:text-sky-400">
                                {{ $project->name }}
                            </h3>
                            <x-ui.status-badge :status="$project->status->value" />
                        </div>
                        @if ($project->description)
                            <p class="mt-1.5 line-clamp-2 text-xs text-slate-500 dark:text-slate-400">{{ $project->description }}</p>
                        @endif
                    </div>

                    <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <span>{{ $project->repositories_count }} dépôt(s) · {{ $project->branches_count }} branche(s)</span>
                        <span>{{ $project->updated_at->diffForHumans() }}</span>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-5">
            {{ $projects->links() }}
        </div>
    @endif
</div>
