<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Proposals\Models\AiProposal;
use Illuminate\Console\Command;

final class GitMemoryProposalsShowCommand extends Command
{
    protected $signature = 'git-memory:proposals:show {proposal : Proposal UUID}';

    protected $description = 'Display full details, payload, and audit events of an AI proposal.';

    public function handle(): int
    {
        $proposalId = $this->argument('proposal');

        if ($proposalId === '') {
            $this->error('Proposal UUID is required.');

            return self::FAILURE;
        }

        $proposal = AiProposal::query()
            ->with(['events' => static function ($query): void {
                $query->orderBy('created_at');
            }])
            ->whereKey($proposalId)
            ->first();

        if ($proposal === null) {
            $this->error(sprintf('Proposal "%s" was not found.', $proposalId));

            return self::FAILURE;
        }

        $this->line(sprintf('ID: %s', $proposal->id));
        $this->line(sprintf('Title: %s', $proposal->title));
        $this->line(sprintf('Type: %s', $proposal->proposal_type->value));
        $this->line(sprintf('Status: %s', $proposal->status->value));
        $this->line(sprintf('Target: %s (%s)', $proposal->target_type->value, $proposal->target_id));
        $this->line(sprintf('Expected Version: %s', $proposal->expected_version !== null ? (string) $proposal->expected_version : 'n/a'));
        $this->line(sprintf('Reviewed By: %s', $proposal->reviewed_by ?? 'n/a'));
        $this->line(sprintf('Applied By: %s', $proposal->applied_by ?? 'n/a'));

        if ($proposal->description !== null) {
            $this->line(sprintf('Description: %s', $proposal->description));
        }

        if ($proposal->rejection_reason !== null) {
            $this->line(sprintf('Rejection Reason: %s', $proposal->rejection_reason));
        }

        $encodedPayload = json_encode($proposal->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->line('Payload:');
        $this->line(is_string($encodedPayload) ? $encodedPayload : '{}');

        if ($proposal->events->isNotEmpty()) {
            $this->line('Audit Events:');
            $this->table(
                ['Event', 'Actor Type', 'Actor ID', 'At'],
                $proposal->events->map(static fn ($event): array => [
                    $event->event_type,
                    $event->actor_type,
                    $event->actor_id ?? 'n/a',
                    $event->created_at->toDateTimeString(),
                ])->all(),
            );
        }

        return self::SUCCESS;
    }
}
