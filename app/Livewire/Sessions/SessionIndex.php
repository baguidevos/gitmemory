<?php

declare(strict_types=1);

namespace App\Livewire\Sessions;

use App\Application\Sessions\Actions\StartSession;
use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Sessions de développement')]
final class SessionIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $status = '';

    public string $startWorktreeId = '';

    public string $startObjective = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function startNewSession(StartSession $startSession): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'startWorktreeId' => ['required', 'uuid'],
            'startObjective' => ['nullable', 'string', 'max:1000'],
        ]);

        $worktree = Worktree::query()->whereKey($this->startWorktreeId)->first();

        if ($worktree === null) {
            $this->addError('startWorktreeId', 'Worktree introuvable.');

            return;
        }

        try {
            $session = $startSession->execute(
                worktree: $worktree,
                objective: trim($this->startObjective) !== '' ? trim($this->startObjective) : null,
            );
            $this->notifyToast('Session démarrée.');
            $this->redirectRoute('sessions.show', ['session' => $session->id]);
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(SessionDurationService $durationService): View
    {
        $query = Session::query()
            ->with(['branch.repository.project', 'worktree', 'intervals'])
            ->orderByDesc('started_at');

        if ($this->status !== '' && SessionStatus::tryFrom($this->status) !== null) {
            $query->where('status', $this->status);
        }

        $sessions = $query->paginate(15);
        $durations = [];

        foreach ($sessions as $session) {
            $duration = $durationService->calculate($session);
            $durations[$session->id] = [
                'active' => $duration->activeSeconds,
                'paused' => $duration->pausedSeconds,
            ];
        }

        return view('livewire.sessions.session-index', [
            'sessions' => $sessions,
            'durations' => $durations,
            'worktrees' => Worktree::query()->with(['repository', 'branch'])->orderByDesc('is_primary')->limit(50)->get(),
            'statuses' => SessionStatus::cases(),
        ]);
    }
}
