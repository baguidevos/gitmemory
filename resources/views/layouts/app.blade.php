@php
    $activeSession = \App\Domain\Sessions\Models\Session::query()
        ->with(['branch', 'worktree.repository'])
        ->where('status', \App\Domain\Sessions\Enums\SessionStatus::Active->value)
        ->latest('started_at')
        ->first();

    $pendingProposalsCount = \App\Domain\Proposals\Models\AiProposal::query()
        ->where('status', \App\Domain\Proposals\Enums\AiProposalStatus::Pending->value)
        ->count();

    $currentUser = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' — Git Memory' : 'Git Memory' }}</title>
    <script>
        (function () {
            const stored = localStorage.getItem('git-memory-theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (stored === 'dark' || (!stored && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
      x-data="{
          sidebarOpen: false,
          dark: document.documentElement.classList.contains('dark'),
          toggleTheme() {
              this.dark = !this.dark;
              document.documentElement.classList.toggle('dark', this.dark);
              localStorage.setItem('git-memory-theme', this.dark ? 'dark' : 'light');
          }
      }">

    <div class="flex min-h-screen">
        <!-- Mobile backdrop -->
        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"
             class="fixed inset-0 z-30 bg-slate-950/50 lg:hidden" style="display: none;"></div>

        <!-- Sidebar -->
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
               class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col border-r border-slate-200 bg-white transition-transform duration-200 dark:border-slate-800 dark:bg-slate-900 lg:static lg:translate-x-0">
            <div class="flex h-14 items-center justify-between border-b border-slate-200 px-4 dark:border-slate-800">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <span class="flex h-7 w-7 items-center justify-center rounded-md bg-slate-900 text-xs font-bold text-white dark:bg-sky-500 dark:text-slate-950">GM</span>
                    <span class="text-sm font-semibold tracking-tight">Git Memory</span>
                </a>
                <button type="button" @click="sidebarOpen = false" class="rounded p-1 text-slate-400 hover:text-slate-600 lg:hidden dark:hover:text-slate-200">
                    ✕
                </button>
            </div>

            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4 text-sm">
                <div class="space-y-1">
                    <a href="{{ route('dashboard') }}"
                       class="flex items-center justify-between rounded-lg px-2.5 py-2 font-medium transition {{ request()->routeIs('dashboard') ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                        <span>Dashboard</span>
                    </a>
                </div>

                <div>
                    <p class="mb-1.5 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Workspace</p>
                    <div class="space-y-0.5">
                        @foreach ([
                            ['route' => 'projects.index', 'match' => 'projects.*', 'label' => 'Projets'],
                            ['route' => 'repositories.index', 'match' => 'repositories.*', 'label' => 'Repositories'],
                            ['route' => 'worktrees.index', 'match' => 'worktrees.*', 'label' => 'Worktrees'],
                            ['route' => 'branches.index', 'match' => 'branches.*', 'label' => 'Branches'],
                        ] as $navItem)
                            <a href="{{ route($navItem['route']) }}"
                               class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs($navItem['match']) ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                                <span>{{ $navItem['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Développement</p>
                    <div class="space-y-0.5">
                        @foreach ([
                            ['route' => 'sessions.index', 'match' => 'sessions.*', 'label' => 'Sessions'],
                            ['route' => 'tasks.index', 'match' => 'tasks.*', 'label' => 'Tâches'],
                            ['route' => 'notes.index', 'match' => 'notes.*', 'label' => 'Notes'],
                            ['route' => 'history.index', 'match' => 'history.*', 'label' => 'Historique Git'],
                        ] as $navItem)
                            <a href="{{ route($navItem['route']) }}"
                               class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs($navItem['match']) ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                                <span>{{ $navItem['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Supervision IA</p>
                    <div class="space-y-0.5">
                        <a href="{{ route('proposals.index') }}"
                           class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs('proposals.*') ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                            <span>Propositions IA</span>
                            @if ($pendingProposalsCount > 0)
                                <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-400/20 dark:text-amber-300">
                                    {{ $pendingProposalsCount }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ route('agents.index') }}"
                           class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs('agents.*') ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                            <span>Agents & Activité</span>
                        </a>
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Système</p>
                    <div class="space-y-0.5">
                        <a href="{{ route('search.index') }}"
                           class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs('search.*') ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                            <span>Recherche FTS5</span>
                        </a>
                        <a href="{{ route('settings.index') }}"
                           class="flex items-center justify-between rounded-lg px-2.5 py-1.5 font-medium transition {{ request()->routeIs('settings.*') ? 'bg-slate-900 text-white dark:bg-sky-500/15 dark:text-sky-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}">
                            <span>Paramètres</span>
                        </a>
                    </div>
                </div>
            </nav>

            @if ($currentUser !== null)
                <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $currentUser->name }}</p>
                            <p class="truncate text-[11px] text-slate-500 dark:text-slate-400">{{ $currentUser->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" title="Déconnexion"
                                    class="rounded-md border border-slate-200 px-2 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                Sortir
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </aside>

        <!-- Main content -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex h-14 items-center justify-between gap-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90 lg:px-6">
                <div class="flex items-center gap-3">
                    <button type="button" @click="sidebarOpen = true"
                            class="rounded-md border border-slate-200 p-1.5 text-slate-600 hover:bg-slate-100 lg:hidden dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        ☰
                    </button>
                    @if ($activeSession !== null)
                        <a href="{{ route('sessions.show', $activeSession) }}"
                           class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700 transition hover:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/50 dark:text-emerald-300">
                            <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span>
                            <span>Session active : {{ $activeSession->branch?->name ?? 'Branche' }}</span>
                        </a>
                    @else
                        <span class="text-xs text-slate-400 dark:text-slate-500">Aucune session active</span>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <a href="{{ route('search.index') }}"
                       class="hidden rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-500 transition hover:border-slate-300 hover:text-slate-700 sm:inline-flex dark:border-slate-700 dark:bg-slate-950 dark:text-slate-400 dark:hover:text-slate-200">
                        Rechercher (FTS5)...
                    </a>
                    <button type="button" @click="toggleTheme()"
                            class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        <span x-show="!dark">Sombre</span>
                        <span x-show="dark" style="display: none;">Clair</span>
                    </button>
                </div>
            </header>

            <livewire:desktop.update-banner />

            <main class="flex-1 p-4 lg:p-6">
                <div class="mx-auto max-w-7xl">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    <x-ui.toast-region />

    @livewireScripts
</body>
</html>
