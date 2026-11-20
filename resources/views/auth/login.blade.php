@component('layouts.guest', ['title' => $needsInitialSetup ? 'Configuration initiale' : 'Connexion'])
    <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-6 flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-900 text-sm font-semibold text-white dark:bg-sky-500 dark:text-slate-950">
                GM
            </div>
            <div>
                <h1 class="text-lg font-semibold tracking-tight">Git Memory</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    {{ $needsInitialSetup ? 'Création du compte développeur local' : 'Authentification humaine locale' }}
                </p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-sm text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/50 dark:text-rose-300">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($needsInitialSetup)
            <p class="mb-5 text-sm text-slate-600 dark:text-slate-300">
                Créez votre compte développeur local. Cette identité authentifiée est requise pour valider et appliquer les propositions des agents IA.
            </p>
            <form method="POST" action="{{ route('setup.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="name" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Nom</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <div>
                    <label for="email" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Email local</label>
                    <input id="email" name="email" type="email" value="{{ old('email', config('git-memory.api.local_user_email')) }}" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Mot de passe (8 caractères min.)</label>
                    <input id="password" name="password" type="password" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <div>
                    <label for="password_confirmation" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Confirmer le mot de passe</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <button type="submit"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950 dark:hover:bg-sky-400">
                    Initialiser l'espace local
                </button>
            </form>
        @else
            <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-xs font-medium text-slate-700 dark:text-slate-300">Mot de passe</label>
                    <input id="password" name="password" type="password" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
                    <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-slate-700 dark:bg-slate-950">
                    Rester connecté sur cette machine
                </label>
                <button type="submit"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950 dark:hover:bg-sky-400">
                    Se connecter
                </button>
            </form>
        @endif
    </div>
@endcomponent
