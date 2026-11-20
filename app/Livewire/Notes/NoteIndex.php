<?php

declare(strict_types=1);

namespace App\Livewire\Notes;

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Notes')]
final class NoteIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $source = '';

    public string $createBranchId = '';

    public string $createTitle = '';

    public string $createType = 'observation';

    public string $createContent = '';

    public ?string $editingNoteId = null;

    public string $editTitle = '';

    public string $editContent = '';

    public string $editType = 'observation';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedSource(): void
    {
        $this->resetPage();
    }

    public function createNote(AddBranchNote $addBranchNote): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'createBranchId' => ['required', 'uuid'],
            'createTitle' => ['nullable', 'string', 'max:255'],
            'createType' => ['required', 'string', Rule::enum(NoteType::class)],
            'createContent' => ['required', 'string', 'max:20000'],
        ]);

        $branch = Branch::query()->whereKey($this->createBranchId)->first();

        if ($branch === null) {
            $this->addError('createBranchId', 'Branche introuvable.');

            return;
        }

        $addBranchNote->execute(
            branch: $branch,
            content: trim($this->createContent),
            type: NoteType::from($this->createType),
            title: trim($this->createTitle) !== '' ? trim($this->createTitle) : null,
            source: MemorySource::Manual,
        );

        $this->createTitle = '';
        $this->createContent = '';
        $this->notifyToast('Note enregistrée.');
    }

    public function startEdit(string $noteId): void
    {
        $note = Note::query()->whereKey($noteId)->first();

        if ($note === null) {
            return;
        }

        $this->editingNoteId = $note->id;
        $this->editTitle = $note->title ?? '';
        $this->editContent = $note->content;
        $this->editType = $note->type->value;
    }

    public function cancelEdit(): void
    {
        $this->editingNoteId = null;
    }

    public function saveEdit(UpdateBranchNote $updateBranchNote): void
    {
        $this->requireAuthenticatedHumanActor();

        if ($this->editingNoteId === null) {
            return;
        }

        $this->validate([
            'editTitle' => ['nullable', 'string', 'max:255'],
            'editContent' => ['required', 'string', 'max:20000'],
            'editType' => ['required', 'string', Rule::enum(NoteType::class)],
        ]);

        $note = Note::query()->whereKey($this->editingNoteId)->first();

        if ($note === null) {
            $this->editingNoteId = null;

            return;
        }

        $updateBranchNote->execute(
            note: $note,
            content: trim($this->editContent),
            type: NoteType::from($this->editType),
            title: trim($this->editTitle) !== '' ? trim($this->editTitle) : null,
            clearTitle: trim($this->editTitle) === '',
        );

        $this->editingNoteId = null;
        $this->notifyToast('Note mise à jour (provenance conservée).');
    }

    public function render(): View
    {
        $query = Note::query()
            ->with(['branch.repository', 'session'])
            ->orderByDesc('created_at');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($subQuery) use ($term): void {
                $subQuery->where('title', 'like', $term)
                    ->orWhere('content', 'like', $term);
            });
        }

        if ($this->type !== '' && NoteType::tryFrom($this->type) !== null) {
            $query->where('type', $this->type);
        }

        if ($this->source !== '' && MemorySource::tryFrom($this->source) !== null) {
            $query->where('source', $this->source);
        }

        return view('livewire.notes.note-index', [
            'notes' => $query->paginate(15),
            'branches' => Branch::query()->with('repository')->whereNull('deleted_at')->orderBy('name')->limit(100)->get(),
            'noteTypes' => NoteType::cases(),
            'sources' => MemorySource::cases(),
        ]);
    }
}
