<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\DeleteBranchNote;
use App\Application\Memory\Actions\DeleteBranchTask;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use Illuminate\Support\Facades\DB;

it('searches memories, notes, and tasks with SQLite FTS5 and keeps the index synchronized', function (): void {
    $branch = Branch::factory()->create(['name' => 'feature/partial-payments']);
    $searchService = app(MemorySearchService::class);

    app(CreateBranchMemory::class)->execute($branch, [
        'objective' => 'Système de paiements partiels',
        'description' => 'Permettre plusieurs versements échelonnés sur une facture.',
    ]);

    $note = app(AddBranchNote::class)->execute(
        branch: $branch,
        content: 'Décision technique : conserver les montants en centimes.',
        type: NoteType::TechnicalDecision,
        title: 'Précision monétaire',
    );

    $task = app(CreateBranchTask::class)->execute(
        branch: $branch,
        title: 'Calculer le solde restant',
        description: 'Vérifier la somme des versements validés.',
    );

    // Diacritic-insensitive search ("eche..." matches "échelonnés")
    $memoryHits = $searchService->search('echelonnes');
    expect($memoryHits)->toHaveCount(1)
        ->and($memoryHits[0]->entityType)->toBe(SearchEntityType::Memory)
        ->and($memoryHits[0]->branchId)->toBe($branch->id);

    $noteHits = $searchService->search('decision centimes');
    expect($noteHits)->toHaveCount(1)
        ->and($noteHits[0]->entityType)->toBe(SearchEntityType::Note)
        ->and($noteHits[0]->entityId)->toBe($note->id);

    $taskHits = $searchService->search('solde restant');
    expect($taskHits)->toHaveCount(1)
        ->and($taskHits[0]->entityType)->toBe(SearchEntityType::Task)
        ->and($taskHits[0]->entityId)->toBe($task->id);

    // Update memory, note, and task -> old terms must no longer match, new terms must match
    app(UpdateBranchMemory::class)->execute($branch, [
        'objective' => 'Système de facturation récurrente',
        'description' => 'Abonnements mensuels automatisés.',
    ]);

    app(UpdateBranchNote::class)->execute($note, content: 'Utilisation de webhooks Stripe sécurisés.');
    app(UpdateBranchTask::class)->execute($task, title: 'Gérer les relances automatiques');

    expect($searchService->search('echelonnes'))->toBeEmpty()
        ->and($searchService->search('abonnements'))->toHaveCount(1)
        ->and($searchService->search('centimes'))->toBeEmpty()
        ->and($searchService->search('webhooks'))->toHaveCount(1)
        ->and($searchService->search('solde'))->toBeEmpty()
        ->and($searchService->search('relances'))->toHaveCount(1);

    // Deleting entities removes them from the FTS5 index
    app(DeleteBranchNote::class)->execute($note);
    app(DeleteBranchTask::class)->execute($task);

    expect($searchService->search('webhooks'))->toBeEmpty()
        ->and($searchService->search('relances'))->toBeEmpty();
});

it('excludes deleted branches by default and rebuilds the FTS5 index cleanly', function (): void {
    $activeBranch = Branch::factory()->create(['name' => 'feature/active-search']);
    $deletedBranch = Branch::factory()->deleted()->create(['name' => 'feature/deleted-search']);
    $searchService = app(MemorySearchService::class);

    app(CreateBranchMemory::class)->execute($activeBranch, [
        'objective' => 'Refactoring authentification OAuth',
    ]);

    app(CreateBranchMemory::class)->execute($deletedBranch, [
        'objective' => 'Ancien prototype OAuth abandonné',
    ]);

    $defaultHits = $searchService->search('OAuth');
    expect($defaultHits)->toHaveCount(1)
        ->and($defaultHits[0]->branchId)->toBe($activeBranch->id);

    $withDeletedHits = $searchService->search('OAuth', includeDeletedBranches: true);
    expect($withDeletedHits)->toHaveCount(2);

    // Simulate cleared/corrupted FTS5 table, then rebuild
    DB::delete('DELETE FROM memory_search_index');
    expect($searchService->search('OAuth', includeDeletedBranches: true))->toBeEmpty();

    $rebuiltCount = $searchService->rebuildIndex();

    expect($rebuiltCount)->toBe(2)
        ->and($searchService->search('OAuth'))->toHaveCount(1)
        ->and($searchService->search('OAuth', includeDeletedBranches: true))->toHaveCount(2);
});

it('rejects empty search queries with a typed error code', function (): void {
    try {
        app(MemorySearchService::class)->search('   ');
        $this->fail('Expected InvalidSearchQuery exception.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidSearchQuery);
    }
});
