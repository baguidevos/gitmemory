<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CompleteBranchTask;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\DeleteBranchNote;
use App\Application\Memory\Actions\DeleteBranchTask;
use App\Application\Memory\Actions\ReopenBranchTask;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;

it('creates, updates, and deletes branch notes', function (): void {
    $branch = Branch::factory()->create();

    $addNote = app(AddBranchNote::class);
    $updateNote = app(UpdateBranchNote::class);
    $deleteNote = app(DeleteBranchNote::class);

    $note = $addNote->execute(
        branch: $branch,
        content: 'Utiliser des entiers en centimes pour éviter les erreurs de flottants.',
        type: NoteType::TechnicalDecision,
        title: 'Stockage des montants',
        source: MemorySource::Manual,
    );

    expect($note->branch_id)->toBe($branch->id)
        ->and($note->type)->toBe(NoteType::TechnicalDecision)
        ->and($note->title)->toBe('Stockage des montants');

    $updatedNote = $updateNote->execute(
        note: $note,
        content: 'Stocker en centimes + devise ISO 4217.',
        type: NoteType::Solution,
        title: 'Format monétaire retenu',
    );

    expect($updatedNote->content)->toBe('Stocker en centimes + devise ISO 4217.')
        ->and($updatedNote->type)->toBe(NoteType::Solution)
        ->and($updatedNote->title)->toBe('Format monétaire retenu');

    $deleteNote->execute($updatedNote);

    expect(Note::query()->whereKey($note->id)->exists())->toBeFalse();
});

it('creates, updates, completes, reopens, and deletes branch tasks', function (): void {
    $branch = Branch::factory()->create();

    $createTask = app(CreateBranchTask::class);
    $updateTask = app(UpdateBranchTask::class);
    $completeTask = app(CompleteBranchTask::class);
    $reopenTask = app(ReopenBranchTask::class);
    $deleteTask = app(DeleteBranchTask::class);

    $task = $createTask->execute(
        branch: $branch,
        title: 'Valider le montant versé',
        description: 'Refuser un paiement supérieur au solde restant.',
        priority: TaskPriority::High,
    );

    expect($task->branch_id)->toBe($branch->id)
        ->and($task->status)->toBe(TaskStatus::Pending)
        ->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->completed_at)->toBeNull();

    $inProgressTask = $updateTask->execute(
        task: $task,
        title: 'Valider le montant versé et la devise',
        status: TaskStatus::InProgress,
    );

    expect($inProgressTask->status)->toBe(TaskStatus::InProgress)
        ->and($inProgressTask->title)->toBe('Valider le montant versé et la devise')
        ->and($inProgressTask->completed_at)->toBeNull();

    $completedTask = $completeTask->execute($inProgressTask);

    expect($completedTask->status)->toBe(TaskStatus::Completed)
        ->and($completedTask->completed_at)->not->toBeNull();

    $reopenedTask = $reopenTask->execute($completedTask, TaskStatus::InProgress);

    expect($reopenedTask->status)->toBe(TaskStatus::InProgress)
        ->and($reopenedTask->completed_at)->toBeNull();

    $deleteTask->execute($reopenedTask);

    expect(Task::query()->whereKey($task->id)->exists())->toBeFalse();
});

it('rejects empty note content and empty task titles', function (): void {
    $branch = Branch::factory()->create();

    try {
        app(AddBranchNote::class)->execute($branch, '   ');
        $this->fail('Expected InvalidContent for empty note.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidContent);
    }

    try {
        app(CreateBranchTask::class)->execute($branch, '   ');
        $this->fail('Expected InvalidContent for empty task.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidContent);
    }
});
