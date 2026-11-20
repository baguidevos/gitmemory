<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use Illuminate\Validation\Rule;

final class StoreProposalRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'proposal_type',
            'title',
            'description',
            'target_type',
            'target_id',
            'payload',
            'context',
            'expected_version',
            'expires_at',
            'agent_connection_id',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'proposal_type' => ['required', 'string', Rule::enum(AiProposalType::class)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'target_type' => ['required', 'string', Rule::enum(ProposalTargetType::class)],
            'target_id' => ['required', 'uuid'],
            'payload' => ['required', 'array'],
            'context' => ['sometimes', 'nullable', 'array'],
            'expected_version' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'agent_connection_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
