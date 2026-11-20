<?php

declare(strict_types=1);

namespace App\Livewire\Agents;

use App\Domain\Agents\Models\AgentActivityLog;
use App\Domain\Agents\Models\AgentConnection;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Agents & Activité')]
final class AgentIndex extends Component
{
    use WithPagination;

    #[Url]
    public string $connectionId = '';

    #[Url]
    public string $status = '';

    public function updatedConnectionId(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $connections = AgentConnection::query()
            ->withCount('activityLogs')
            ->orderByDesc('last_seen_at')
            ->get();

        $activityQuery = AgentActivityLog::query()
            ->with('connection')
            ->orderByDesc('created_at');

        if ($this->connectionId !== '') {
            $activityQuery->where('agent_connection_id', $this->connectionId);
        }

        if ($this->status !== '' && in_array($this->status, ['success', 'failure'], true)) {
            $activityQuery->where('status', $this->status);
        }

        return view('livewire.agents.agent-index', [
            'connections' => $connections,
            'activities' => $activityQuery->paginate(20),
        ]);
    }
}
