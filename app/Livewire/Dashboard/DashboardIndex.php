<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Agents\Models\AgentActivityLog;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
final class DashboardIndex extends Component
{
    public function render(SessionDurationService $durationService): View
    {
        $stats = [
            'projects' => Project::query()->count(),
            'repositories' => Repository::query()->count(),
            'active_branches' => Branch::query()->whereNull('deleted_at')->count(),
            'active_sessions' => Session::query()->where('status', SessionStatus::Active->value)->count(),
            'open_tasks' => Task::query()
                ->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value])
                ->count(),
            'pending_proposals' => AiProposal::query()
                ->where('status', AiProposalStatus::Pending->value)
                ->count(),
        ];

        $activeSessions = Session::query()
            ->with(['branch.repository.project', 'worktree', 'intervals'])
            ->where('status', SessionStatus::Active->value)
            ->orderByDesc('started_at')
            ->limit(5)
            ->get()
            ->map(static fn (Session $session): array => [
                'session' => $session,
                'active_seconds' => $durationService->calculate($session)->activeSeconds,
            ])
            ->values();

        $recentBranches = Branch::query()
            ->with(['repository.project', 'latestMemoryVersion'])
            ->withCount([
                'tasks as open_tasks_count' => static function ($query): void {
                    $query->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value]);
                },
            ])
            ->whereNull('deleted_at')
            ->orderByDesc('last_seen_at')
            ->limit(6)
            ->get();

        $pendingProposals = AiProposal::query()
            ->with('agentConnection')
            ->where('status', AiProposalStatus::Pending->value)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $recentGitEvents = GitEvent::query()
            ->with(['repository', 'branch'])
            ->orderByDesc('occurred_at')
            ->limit(6)
            ->get();

        $recentAgentActivities = AgentActivityLog::query()
            ->with('connection')
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        return view('livewire.dashboard.dashboard-index', [
            'stats' => $stats,
            'activeSessions' => $activeSessions,
            'recentBranches' => $recentBranches,
            'pendingProposals' => $pendingProposals,
            'recentGitEvents' => $recentGitEvents,
            'recentAgentActivities' => $recentAgentActivities,
        ]);
    }
}
