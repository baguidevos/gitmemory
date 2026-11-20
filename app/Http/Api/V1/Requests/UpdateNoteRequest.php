<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Requests;

use App\Domain\Notes\Enums\NoteType;
use Illuminate\Validation\Rule;

final class UpdateNoteRequest extends StrictApiFormRequest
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
            'session_id',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'content' => ['sometimes', 'required', 'string', 'max:20000'],
            'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
            'session_id' => ['sometimes', 'nullable', 'uuid', 'exists:development_sessions,id'],
        ];
    }
}
