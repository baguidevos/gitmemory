<?php

declare(strict_types=1);

namespace App\Livewire\Proposals;

use App\Application\Proposals\Actions\ExpireAiProposals;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Models\AiProposal;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Propositions IA')]
final class ProposalIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $status = 'pending';

    #[Url]
    public string $type = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function expireOverdue(ExpireAiProposals $expireAiProposals): void
    {
        $this->requireAuthenticatedHumanActor();

        $expired = $expireAiProposals->execute();
        $this->notifyToast(sprintf('%d proposition(s) expirée(s) mise(s) à jour.', $expired), 'info');
    }

    public function render(): View
    {
        $query = AiProposal::query()
            ->with('agentConnection')
            ->orderByDesc('created_at');

        if ($this->status !== '' && $this->status !== 'all' && AiProposalStatus::tryFrom($this->status) !== null) {
            $query->where('status', $this->status);
        }

        if ($this->type !== '' && AiProposalType::tryFrom($this->type) !== null) {
            $query->where('proposal_type', $this->type);
        }

        $statusCounts = [];

        foreach (AiProposalStatus::cases() as $proposalStatus) {
            $statusCounts[$proposalStatus->value] = AiProposal::query()
                ->where('status', $proposalStatus->value)
                ->count();
        }

        return view('livewire.proposals.proposal-index', [
            'proposals' => $query->paginate(15),
            'statuses' => AiProposalStatus::cases(),
            'types' => AiProposalType::cases(),
            'statusCounts' => $statusCounts,
        ]);
    }
}
