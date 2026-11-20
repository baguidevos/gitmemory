<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\DeleteBranchNote;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Sessions\Models\Session;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Requests\StoreNoteRequest;
use App\Http\Api\V1\Requests\UpdateNoteRequest;
use App\Http\Api\V1\Resources\NoteResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class NoteController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
            'session_id' => ['sometimes', 'uuid'],
        ]);

        $query = $branch->notes();

        if (isset($validated['type']) && is_string($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['session_id']) && is_string($validated['session_id'])) {
            $query->where('session_id', $validated['session_id']);
        }

        return NoteResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function store(StoreNoteRequest $request, Branch $branch, AddBranchNote $addBranchNote): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $session = isset($validated['session_id']) && is_string($validated['session_id'])
            ? Session::query()->find($validated['session_id'])
            : null;

        $note = $addBranchNote->execute(
            branch: $branch,
            content: is_string($validated['content'] ?? null) ? $validated['content'] : '',
            type: is_string($validated['type'] ?? null) ? NoteType::from($validated['type']) : NoteType::General,
            title: is_string($validated['title'] ?? null) ? $validated['title'] : null,
            source: is_string($validated['source'] ?? null) ? MemorySource::from($validated['source']) : MemorySource::Manual,
            session: $session,
        );

        return (new NoteResource($note))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Note $note): NoteResource
    {
        return new NoteResource($note);
    }

    public function update(UpdateNoteRequest $request, Note $note, UpdateBranchNote $updateBranchNote): NoteResource
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $session = isset($validated['session_id']) && is_string($validated['session_id'])
            ? Session::query()->find($validated['session_id'])
            : null;

        $updated = $updateBranchNote->execute(
            note: $note,
            content: is_string($validated['content'] ?? null) ? $validated['content'] : null,
            type: is_string($validated['type'] ?? null) ? NoteType::from($validated['type']) : null,
            title: is_string($validated['title'] ?? null) ? $validated['title'] : null,
            clearTitle: array_key_exists('title', $validated) && $validated['title'] === null,
            session: $session,
            clearSession: array_key_exists('session_id', $validated) && $validated['session_id'] === null,
        );

        return new NoteResource($updated);
    }

    public function destroy(Note $note, DeleteBranchNote $deleteBranchNote): Response
    {
        $deleteBranchNote->execute($note);

        return response()->noContent();
    }
}
