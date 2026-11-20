<?php

declare(strict_types=1);

namespace App\Application\Sessions\Services;

use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SessionSummaryService
{
    public function updateSummary(Session $session, SessionSummaryData $summaryData): Session
    {
        $normalizedSummary = $this->normalizeOptionalText($summaryData->summary);
        $normalizedNextAction = $this->normalizeOptionalText($summaryData->nextAction);

        $details = [
            'problems_encountered' => $this->normalizeStringList($summaryData->problemsEncountered),
            'decisions_taken' => $this->normalizeStringList($summaryData->decisionsTaken),
            'completed_tasks' => $this->normalizeStringList($summaryData->completedTasks),
            'remaining_tasks' => $this->normalizeStringList($summaryData->remainingTasks),
        ];

        $hasAnyDetail = $details['problems_encountered'] !== []
            || $details['decisions_taken'] !== []
            || $details['completed_tasks'] !== []
            || $details['remaining_tasks'] !== [];

        if ($normalizedSummary === null && $normalizedNextAction === null && ! $hasAnyDetail) {
            throw SessionException::invalidSummary('Session summary update must include at least one non-empty field.');
        }

        return DB::transaction(function () use ($session, $normalizedSummary, $normalizedNextAction, $details, $hasAnyDetail): Session {
            $updates = [
                'last_activity_at' => CarbonImmutable::now(),
            ];

            if ($normalizedSummary !== null) {
                $updates['summary'] = $normalizedSummary;
            }

            if ($normalizedNextAction !== null) {
                $updates['next_action'] = $normalizedNextAction;
            }

            if ($hasAnyDetail) {
                $updates['summary_details'] = $details;
            }

            $session->forceFill($updates)->save();

            return $session->refresh();
        });
    }

    private function normalizeOptionalText(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $trimmed = trim($text);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  list<string>  $entries
     * @return list<string>
     */
    private function normalizeStringList(array $entries): array
    {
        $cleaned = [];

        foreach ($entries as $entry) {
            $trimmed = trim($entry);

            if ($trimmed !== '') {
                $cleaned[] = $trimmed;
            }
        }

        return $cleaned;
    }
}
