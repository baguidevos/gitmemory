<?php

declare(strict_types=1);

namespace App\Application\Proposals\Services;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ProposalPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function validate(AiProposalType $type, array $payload): array
    {
        $encoded = json_encode($payload);
        $configuredMax = config('git-memory.proposals.max_payload_bytes', 32768);
        $maxBytes = is_numeric($configuredMax) ? max(1024, (int) $configuredMax) : 32768;

        if (! is_string($encoded) || strlen($encoded) > $maxBytes) {
            throw ProposalException::payloadInvalid(sprintf('Proposal payload exceeds maximum allowed size (%d bytes).', $maxBytes));
        }

        $rules = $this->rulesForType($type);
        $allowedKeys = array_values(array_unique(array_map(
            static fn (string $key): string => explode('.', $key)[0],
            array_keys($rules),
        )));

        $unknownKeys = array_diff(array_keys($payload), $allowedKeys);

        if ($unknownKeys !== []) {
            throw ProposalException::payloadInvalid(sprintf(
                'Unexpected payload field(s) for proposal type "%s": %s.',
                $type->value,
                implode(', ', $unknownKeys),
            ));
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            throw ProposalException::payloadInvalid($validator->errors()->first());
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated();

        if ($validated === []) {
            throw ProposalException::payloadInvalid('Proposal payload must not be empty.');
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function rulesForType(AiProposalType $type): array
    {
        return match ($type) {
            AiProposalType::BranchMemoryUpdate => [
                'objective' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
                'status' => ['sometimes', 'string', Rule::enum(BranchStatus::class)],
                'current_state' => ['sometimes', 'nullable', 'string', 'max:10000'],
                'completed_work' => ['sometimes', 'array', 'max:100'],
                'completed_work.*' => ['string', 'max:1000'],
                'technical_decisions' => ['sometimes', 'array', 'max:100'],
                'technical_decisions.*' => ['string', 'max:1000'],
                'known_issues' => ['sometimes', 'array', 'max:100'],
                'known_issues.*' => ['string', 'max:1000'],
                'remaining_work' => ['sometimes', 'array', 'max:100'],
                'remaining_work.*' => ['string', 'max:1000'],
                'next_action' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'change_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ],
            AiProposalType::TaskCreate => [
                'title' => ['required', 'string', 'max:255'],
                'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
                'priority' => ['sometimes', 'nullable', 'string', Rule::enum(TaskPriority::class)],
            ],
            AiProposalType::TaskUpdate => [
                'title' => ['sometimes', 'string', 'max:255'],
                'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
                'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
                'priority' => ['sometimes', 'nullable', 'string', Rule::enum(TaskPriority::class)],
            ],
            AiProposalType::NoteCreate => [
                'title' => ['sometimes', 'nullable', 'string', 'max:255'],
                'content' => ['required', 'string', 'max:20000'],
                'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
                'session_id' => ['sometimes', 'nullable', 'uuid'],
            ],
            AiProposalType::NoteUpdate => [
                'title' => ['sometimes', 'nullable', 'string', 'max:255'],
                'content' => ['sometimes', 'string', 'max:20000'],
                'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
            ],
            AiProposalType::SessionSummaryUpdate => [
                'summary' => ['sometimes', 'nullable', 'string', 'max:20000'],
                'problems_encountered' => ['sometimes', 'array', 'max:50'],
                'problems_encountered.*' => ['string', 'max:1000'],
                'decisions_taken' => ['sometimes', 'array', 'max:50'],
                'decisions_taken.*' => ['string', 'max:1000'],
                'completed_tasks' => ['sometimes', 'array', 'max:50'],
                'completed_tasks.*' => ['string', 'max:1000'],
                'remaining_tasks' => ['sometimes', 'array', 'max:50'],
                'remaining_tasks.*' => ['string', 'max:1000'],
                'next_action' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ],
            AiProposalType::TechnicalDecision => [
                'title' => ['required', 'string', 'max:255'],
                'content' => ['required', 'string', 'max:20000'],
                'session_id' => ['sometimes', 'nullable', 'uuid'],
            ],
            AiProposalType::NextAction => [
                'next_action' => ['required', 'string', 'max:2000'],
                'change_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ],
        };
    }
}
