<div>
    <x-ui.page-header
        :title="$proposal->title"
        :subtitle="'Type : '.$proposal->proposal_type->value.' · Cible : '.$proposal->target_type->value.' ('.$proposal->target_id.')'"
    >
        <x-slot:actions>
            <a href="{{ route('proposals.index') }}"
               class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                ← Retour aux propositions
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Alertes d'état critique -->
    @if ($obsolescenceReason !== null)
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
            <strong>Conflit / Obsolescence détectée :</strong> {{ $obsolescenceReason }}
        </div>
    @endif

    @if ($proposal->status === \App\Domain\Proposals\Enums\AiProposalStatus::Failed)
        <div class="mb-5 rounded-xl border border-rose-300 bg-rose-50 p-4 text-xs text-rose-900 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
            <p class="font-semibold">Échec d'application ({{ $proposal->application_error_code ?? 'PROPOSAL_APPLICATION_FAILED' }})</p>
            <p class="mt-1">{{ $proposal->application_error_message ?? 'Une erreur est survenue lors de l’application.' }}</p>
        </div>
    @endif

    @if ($proposal->status === \App\Domain\Proposals\Enums\AiProposalStatus::Rejected && $proposal->rejection_reason)
        <div class="mb-5 rounded-xl border border-slate-300 bg-slate-100 p-4 text-xs text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            <strong>Motif du rejet :</strong> {{ $proposal->rejection_reason }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Comparaison métier (2/3) -->
        <div class="space-y-6 lg:col-span-2">
            @if ($proposal->description)
                <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 text-sm font-semibold">Justification de l'agent</h2>
                    <p class="whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $proposal->description }}</p>
                </section>
            @endif

            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Comparaison : État actuel vs État proposé</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                        <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Champ</th>
                                <th class="px-3 py-2 font-semibold">État actuel</th>
                                <th class="px-3 py-2 font-semibold">État proposé</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($diffRows as $row)
                                <tr wire:key="diff-{{ $row['field'] }}">
                                    <td class="px-3 py-2.5 align-top font-mono font-semibold text-slate-700 dark:text-slate-300">{{ $row['field'] }}</td>
                                    <td class="px-3 py-2.5 align-top whitespace-pre-line text-slate-500 dark:text-slate-400">{{ $row['current'] }}</td>
                                    <td class="px-3 py-2.5 align-top whitespace-pre-line font-medium text-emerald-700 dark:text-emerald-300">{{ $row['proposed'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Zone d'actions humaines -->
            @if ($proposal->status === \App\Domain\Proposals\Enums\AiProposalStatus::Pending)
                <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-3 text-sm font-semibold">Décision humaine</h2>
                    <p class="mb-4 text-xs text-slate-500 dark:text-slate-400">
                        L'approbation valide la proposition sans modifier immédiatement la cible ; l'application s'effectue ensuite de façon atomique.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="$set('confirmApproveOpen', true)"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white hover:bg-emerald-700">
                            Approuver la proposition
                        </button>
                        <button type="button" wire:click="$set('confirmRejectOpen', true)"
                                class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-300">
                            Rejeter
                        </button>
                    </div>

                    @if ($confirmApproveOpen)
                        <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50/70 p-4 text-xs dark:border-emerald-900/60 dark:bg-emerald-950/30">
                            <p class="font-semibold text-emerald-900 dark:text-emerald-200">Confirmer l'approbation humaine ?</p>
                            <div class="mt-3 flex gap-2">
                                <button type="button" wire:click="approve" wire:loading.attr="disabled"
                                        class="rounded-md bg-emerald-600 px-3 py-1.5 font-medium text-white">
                                    Confirmer l'approbation
                                </button>
                                <button type="button" wire:click="$set('confirmApproveOpen', false)"
                                        class="rounded-md border border-slate-300 px-3 py-1.5 dark:border-slate-700">
                                    Annuler
                                </button>
                            </div>
                        </div>
                    @endif

                    @if ($confirmRejectOpen)
                        <form wire:submit="reject" class="mt-4 space-y-3 rounded-lg border border-rose-200 bg-rose-50/70 p-4 text-xs dark:border-rose-900/60 dark:bg-rose-950/30">
                            <label class="block font-semibold text-rose-900 dark:text-rose-200">Motif du rejet (optionnel)</label>
                            <textarea wire:model="rejectionReason" rows="2" placeholder="Expliquer pourquoi cette proposition est rejetée..."
                                      class="w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-xs dark:border-rose-800 dark:bg-slate-950"></textarea>
                            <div class="flex gap-2">
                                <button type="submit" wire:loading.attr="disabled" class="rounded-md bg-rose-600 px-3 py-1.5 font-medium text-white">
                                    Confirmer le rejet
                                </button>
                                <button type="button" wire:click="$set('confirmRejectOpen', false)" class="rounded-md border border-slate-300 px-3 py-1.5 dark:border-slate-700">
                                    Annuler
                                </button>
                            </div>
                        </form>
                    @endif
                </section>
            @elseif ($proposal->status === \App\Domain\Proposals\Enums\AiProposalStatus::Approved)
                <section class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                    <h2 class="mb-2 text-sm font-semibold text-emerald-900 dark:text-emerald-200">Proposition approuvée — Prête à être appliquée</h2>
                    <p class="mb-4 text-xs text-slate-600 dark:text-slate-300">
                        L'application exécute l'Action métier correspondante une seule fois de manière atomique.
                    </p>
                    @if (! $confirmApplyOpen)
                        <button type="button" wire:click="$set('confirmApplyOpen', true)"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950">
                            Appliquer maintenant
                        </button>
                    @else
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="apply" wire:loading.attr="disabled"
                                    class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-medium text-white">
                                Confirmer l'application définitive
                            </button>
                            <button type="button" wire:click="$set('confirmApplyOpen', false)"
                                    class="rounded-lg border border-slate-300 px-3 py-2 text-xs dark:border-slate-700">
                                Annuler
                            </button>
                        </div>
                    @endif
                </section>
            @endif
        </div>

        <!-- Métadonnées & Audit (1/3) -->
        <div class="space-y-5">
            <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Métadonnées</h2>
                <dl class="space-y-2">
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Statut</dt>
                        <dd><x-ui.status-badge :status="$proposal->status->value" /></dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Agent créateur</dt>
                        <dd class="font-mono">{{ $proposal->agentConnection?->agent_key ?? 'local' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Version attendue</dt>
                        <dd>{{ $proposal->expected_version !== null ? 'v'.$proposal->expected_version : 'n/a' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Validé par</dt>
                        <dd class="font-mono">{{ $proposal->reviewed_by ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Appliqué par</dt>
                        <dd class="font-mono">{{ $proposal->applied_by ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Expire</dt>
                        <dd>{{ $proposal->expires_at?->diffForHumans() ?? '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Journal d'audit ({{ $proposal->events->count() }})</h2>
                <div class="space-y-2.5">
                    @foreach ($proposal->events as $event)
                        <div wire:key="pev-{{ $event->id }}" class="border-b border-slate-100 pb-2 last:border-0 dark:border-slate-800">
                            <div class="flex items-center justify-between">
                                <x-ui.status-badge :status="$event->event_type" />
                                <span class="text-[11px] text-slate-400">{{ $event->created_at->format('H:i:s') }}</span>
                            </div>
                            <p class="mt-1 font-mono text-[11px] text-slate-600 dark:text-slate-400">
                                {{ $event->actor_type }} · {{ $event->actor_id ?? 'system' }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</div>
