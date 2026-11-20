<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

final class StartSessionRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'branch_id',
            'objective',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'objective' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
