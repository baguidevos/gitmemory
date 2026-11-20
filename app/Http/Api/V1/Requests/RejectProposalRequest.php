<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

final class RejectProposalRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'reason',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
