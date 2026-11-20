<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Memory\Enums\MemorySource;
use Illuminate\Validation\Rule;

final class UpdateBranchMemoryRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'objective',
            'description',
            'status',
            'current_state',
            'completed_work',
            'technical_decisions',
            'known_issues',
            'remaining_work',
            'next_action',
            'source',
            'change_reason',
            'created_by_agent',
            'expected_version',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'objective' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['sometimes', 'string', Rule::enum(BranchStatus::class)],
            'current_state' => ['nullable', 'string', 'max:10000'],
            'completed_work' => ['sometimes', 'array', 'max:100'],
            'completed_work.*' => ['string', 'max:1000'],
            'technical_decisions' => ['sometimes', 'array', 'max:100'],
            'technical_decisions.*' => ['string', 'max:1000'],
            'known_issues' => ['sometimes', 'array', 'max:100'],
            'known_issues.*' => ['string', 'max:1000'],
            'remaining_work' => ['sometimes', 'array', 'max:100'],
            'remaining_work.*' => ['string', 'max:1000'],
            'next_action' => ['nullable', 'string', 'max:2000'],
            'source' => ['sometimes', 'string', Rule::enum(MemorySource::class)],
            'change_reason' => ['nullable', 'string', 'max:1000'],
            'created_by_agent' => ['nullable', 'string', 'max:120'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
