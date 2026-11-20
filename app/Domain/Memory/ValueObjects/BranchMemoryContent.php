<?php

declare(strict_types=1);

namespace App\Domain\Memory\ValueObjects;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Memory\Exceptions\MemoryException;

final readonly class BranchMemoryContent
{
    public const int CURRENT_SCHEMA_VERSION = 1;

    /**
     * @param  list<string>  $completedWork
     * @param  list<string>  $technicalDecisions
     * @param  list<string>  $knownIssues
     * @param  list<string>  $remainingWork
     */
    public function __construct(
        public ?string $objective = null,
        public ?string $description = null,
        public BranchStatus $status = BranchStatus::Detected,
        public ?string $currentState = null,
        public array $completedWork = [],
        public array $technicalDecisions = [],
        public array $knownIssues = [],
        public array $remainingWork = [],
        public ?string $nextAction = null,
        public int $schemaVersion = self::CURRENT_SCHEMA_VERSION,
    ) {
        if ($this->schemaVersion < 1) {
            throw MemoryException::invalidContent('Schema version must be at least 1.', 'schema_version');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $schemaVersion = self::parseSchemaVersion($payload['schema_version'] ?? self::CURRENT_SCHEMA_VERSION);
        $objective = self::parseNullableString($payload['objective'] ?? null, 'objective');
        $description = self::parseNullableString($payload['description'] ?? null, 'description');
        $status = self::parseStatus($payload['status'] ?? BranchStatus::Detected->value);
        $currentState = self::parseNullableString($payload['current_state'] ?? null, 'current_state');
        $completedWork = self::parseStringList($payload['completed_work'] ?? [], 'completed_work');
        $technicalDecisions = self::parseStringList($payload['technical_decisions'] ?? [], 'technical_decisions');
        $knownIssues = self::parseStringList($payload['known_issues'] ?? [], 'known_issues');
        $remainingWork = self::parseStringList($payload['remaining_work'] ?? [], 'remaining_work');
        $nextAction = self::parseNullableString($payload['next_action'] ?? null, 'next_action');

        if (
            $objective === null
            && $description === null
            && $currentState === null
            && $nextAction === null
            && $completedWork === []
            && $technicalDecisions === []
            && $knownIssues === []
            && $remainingWork === []
        ) {
            throw MemoryException::invalidContent(
                'Branch memory content must provide at least one meaningful field (objective, description, current_state, lists, or next_action).',
            );
        }

        return new self(
            objective: $objective,
            description: $description,
            status: $status,
            currentState: $currentState,
            completedWork: $completedWork,
            technicalDecisions: $technicalDecisions,
            knownIssues: $knownIssues,
            remainingWork: $remainingWork,
            nextAction: $nextAction,
            schemaVersion: $schemaVersion,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'objective' => $this->objective,
            'description' => $this->description,
            'status' => $this->status->value,
            'current_state' => $this->currentState,
            'completed_work' => $this->completedWork,
            'technical_decisions' => $this->technicalDecisions,
            'known_issues' => $this->knownIssues,
            'remaining_work' => $this->remainingWork,
            'next_action' => $this->nextAction,
        ];
    }

    public function toSearchableBody(): string
    {
        $segments = array_filter([
            $this->objective,
            $this->description,
            $this->currentState,
            implode("\n", $this->completedWork),
            implode("\n", $this->technicalDecisions),
            implode("\n", $this->knownIssues),
            implode("\n", $this->remainingWork),
            $this->nextAction,
        ], static fn (?string $segment): bool => $segment !== null && trim($segment) !== '');

        return implode("\n\n", $segments);
    }

    private static function parseSchemaVersion(mixed $rawVersion): int
    {
        if (! is_int($rawVersion) || $rawVersion < 1) {
            throw MemoryException::invalidContent('Schema version must be a positive integer.', 'schema_version');
        }

        return $rawVersion;
    }

    private static function parseStatus(mixed $rawStatus): BranchStatus
    {
        if ($rawStatus instanceof BranchStatus) {
            return $rawStatus;
        }

        if (! is_string($rawStatus)) {
            throw MemoryException::invalidContent('Branch memory status must be a valid BranchStatus string.', 'status');
        }

        $parsed = BranchStatus::tryFrom($rawStatus);

        if ($parsed === null) {
            throw MemoryException::invalidContent(sprintf('Unsupported branch status "%s".', $rawStatus), 'status');
        }

        return $parsed;
    }

    private static function parseNullableString(mixed $rawText, string $field): ?string
    {
        if ($rawText === null) {
            return null;
        }

        if (! is_string($rawText)) {
            throw MemoryException::invalidContent(sprintf('Field "%s" must be a string or null.', $field), $field);
        }

        $trimmed = trim($rawText);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return list<string>
     */
    private static function parseStringList(mixed $rawList, string $field): array
    {
        if (! is_array($rawList)) {
            throw MemoryException::invalidContent(sprintf('Field "%s" must be a list of strings.', $field), $field);
        }

        $normalized = [];

        foreach ($rawList as $entry) {
            if (! is_string($entry)) {
                throw MemoryException::invalidContent(sprintf('Every entry in "%s" must be a string.', $field), $field);
            }

            $trimmed = trim($entry);

            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return $normalized;
    }
}
