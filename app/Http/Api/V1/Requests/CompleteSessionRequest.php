<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

final class CompleteSessionRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'summary',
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
            'next_action' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
