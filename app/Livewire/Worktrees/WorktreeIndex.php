<?php

declare(strict_types=1);

namespace App\Livewire\Worktrees;

use App\Application\Sessions\Actions\StartSession;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Worktrees\Models\Worktree;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Worktrees')]
final class WorktreeIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    public function startSessionForWorktree(string $worktreeId, StartSession $startSession): void
    {
        $this->requireAuthenticatedHumanActor();

        $worktree = Worktree::query()->whereKey($worktreeId)->first();

        if ($worktree === null) {
            $this->notifyToast('Worktree introuvable.', 'error');

            return;
        }

        try {
            $session = $startSession->execute($worktree);
            $this->notifyToast('Session de développement démarrée.');
            $this->redirectRoute('sessions.show', ['session' => $session->id]);
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(): View
    {
        $worktrees = Worktree::query()
            ->with([
                'repository.project',
                'branch',
                'sessions' => static function ($query): void {
                    $query->where('status', SessionStatus::Active->value)->latest('started_at');
                },
            ])
            ->orderByDesc('is_primary')
            ->orderByDesc('last_scanned_at')
            ->paginate(15);

        return view('livewire.worktrees.worktree-index', [
            'worktrees' => $worktrees,
        ]);
    }
}
