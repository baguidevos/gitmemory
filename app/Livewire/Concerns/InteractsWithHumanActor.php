<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

trait InteractsWithHumanActor
{
    /**
     * @throws AuthorizationException
     */
    protected function requireAuthenticatedHumanActor(): ProposalActor
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            throw new AuthorizationException('Human authentication is required for this action.');
        }

        return ProposalActor::human(sprintf('web-user:%d', $user->id));
    }

    protected function notifyToast(string $message, string $level = 'success'): void
    {
        $this->dispatch('git-memory-toast', message: $message, level: $level);
    }
}
