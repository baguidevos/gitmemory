<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use Illuminate\Validation\Rule;

final class StoreNoteRequest extends StrictApiFormRequest
{
    /**
     * @return list<string>
     */
    protected function allowedKeys(): array
    {
        return [
            'title',
            'content',
            'type',
            'source',
            'session_id',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:20000'],
            'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
            'source' => ['sometimes', 'string', Rule::enum(MemorySource::class)],
            'session_id' => ['nullable', 'uuid', 'exists:development_sessions,id'],
        ];
    }
}
