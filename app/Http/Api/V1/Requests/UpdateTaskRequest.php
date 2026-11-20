<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use Illuminate\Validation\Rule;

final class UpdateTaskRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'title',
            'description',
            'status',
            'priority',
            'position',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'nullable', 'string', Rule::enum(TaskPriority::class)],
            'position' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
