<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use Illuminate\Validation\Rule;

final class StoreTaskRequest extends StrictApiFormRequest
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
            'source',
            'position',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', 'string', Rule::enum(TaskPriority::class)],
            'source' => ['sometimes', 'string', Rule::enum(MemorySource::class)],
            'position' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
