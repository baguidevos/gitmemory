<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

final class UpdateSessionSummaryRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'summary',
            'problems_encountered',
            'decisions_taken',
            'completed_tasks',
            'remaining_tasks',
            'next_action',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'summary' => ['nullable', 'string', 'max:20000'],
            'problems_encountered' => ['sometimes', 'array', 'max:100'],
            'problems_encountered.*' => ['string', 'max:1000'],
            'decisions_taken' => ['sometimes', 'array', 'max:100'],
            'decisions_taken.*' => ['string', 'max:1000'],
            'completed_tasks' => ['sometimes', 'array', 'max:100'],
            'completed_tasks.*' => ['string', 'max:1000'],
            'remaining_tasks' => ['sometimes', 'array', 'max:100'],
            'remaining_tasks.*' => ['string', 'max:1000'],
            'next_action' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
