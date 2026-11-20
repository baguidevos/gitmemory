<?php

declare(strict_types=1);

namespace App\Livewire\Sessions;

use App\Application\Sessions\Actions\CompleteSession;
use App\Application\Sessions\Actions\PauseSession;
use App\Application\Sessions\Actions\ResumeSession;
use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Application\Sessions\Services\SessionDurationService;
use App\Application\Sessions\Services\SessionSummaryService;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Détail de session')]
final class SessionShow extends Component
{
    use InteractsWithHumanActor;

    public Session $session;

    public string $summaryText = '';

    public string $nextAction = '';

    public string $decisionsText = '';

    public string $problemsText = '';

    public function mount(Session $session): void
    {
        $this->session = $session;
        $this->hydrateSummaryFields();
    }

    public function pause(PauseSession $pauseSession): void
    {
        $this->requireAuthenticatedHumanActor();

        try {
            $this->session = $pauseSession->execute($this->session);
            $this->notifyToast('Session mise en pause.');
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function resume(ResumeSession $resumeSession): void
    {
        $this->requireAuthenticatedHumanActor();

        try {
            $this->session = $resumeSession->execute($this->session);
            $this->notifyToast('Session reprise.');
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function complete(CompleteSession $completeSession): void
    {
        $this->requireAuthenticatedHumanActor();

        try {
            $this->session = $completeSession->execute($this->session);
            $this->notifyToast('Session terminée.');
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function saveSummary(SessionSummaryService $summaryService): void
    {
        $this->requireAuthenticatedHumanActor();

        try {
            $this->session = $summaryService->updateSummary($this->session, new SessionSummaryData(
                summary: trim($this->summaryText) !== '' ? trim($this->summaryText) : null,
                problemsEncountered: $this->linesToList($this->problemsText),
                decisionsTaken: $this->linesToList($this->decisionsText),
                nextAction: trim($this->nextAction) !== '' ? trim($this->nextAction) : null,
            ));
            $this->notifyToast('Résumé de session enregistré.');
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(SessionDurationService $durationService): View
    {
        $session = $this->session->load(['branch.repository.project', 'worktree', 'intervals', 'notes']);

        $duration = $durationService->calculate($session);

        return view('livewire.sessions.session-show', [
            'session' => $session,
            'activeSeconds' => $duration->activeSeconds,
            'pausedSeconds' => $duration->pausedSeconds,
        ]);
    }

    private function hydrateSummaryFields(): void
    {
        $this->summaryText = $this->session->summary ?? '';
        $this->nextAction = $this->session->next_action ?? '';
        $details = $this->session->summary_details ?? [];
        $decisions = is_array($details['decisions_taken'] ?? null) ? $details['decisions_taken'] : [];
        $problems = is_array($details['problems_encountered'] ?? null) ? $details['problems_encountered'] : [];
        $this->decisionsText = implode("\n", array_filter($decisions, 'is_string'));
        $this->problemsText = implode("\n", array_filter($problems, 'is_string'));
    }

    /**
     * @return list<string>
     */
    private function linesToList(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $list = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed !== '') {
                $list[] = $trimmed;
            }
        }

        return $list;
    }
}
