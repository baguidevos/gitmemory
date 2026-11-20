<?php

declare(strict_types=1);

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\RestoreMemoryVersion;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Memory\Services\MemoryVersionService;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;

it('creates, updates, versions, and restores branch memory without overwriting history', function (): void {
    $branch = Branch::factory()->create(['status' => BranchStatus::Detected]);

    $createAction = app(CreateBranchMemory::class);
    $updateAction = app(UpdateBranchMemory::class);
    $restoreAction = app(RestoreMemoryVersion::class);
    $memoryService = app(BranchMemoryService::class);
    $versionService = app(MemoryVersionService::class);

    $v1 = $createAction->execute(
        branch: $branch,
        content: [
            'objective' => 'Ajouter les paiements partiels',
            'description' => 'Version initiale du module de paiements.',
            'status' => BranchStatus::Planned->value,
            'next_action' => 'Créer la migration payments',
        ],
        source: MemorySource::Manual,
        changeReason: 'Définition initiale',
    );

    expect($v1->version)->toBe(1)
        ->and($branch->refresh()->purpose)->toBe('Ajouter les paiements partiels')
        ->and($branch->status)->toBe(BranchStatus::Planned);

    $v2 = $updateAction->execute(
        branch: $branch,
        content: [
            'objective' => 'Ajouter les paiements partiels',
            'description' => 'Migration créée et modèle implémenté.',
            'status' => BranchStatus::InProgress->value,
            'completed_work' => ['Migration payments'],
            'next_action' => 'Implémenter la validation des montants',
        ],
        source: MemorySource::Agent,
        changeReason: 'Avancement session 1',
        createdByAgent: 'codex',
        expectedVersion: 1,
    );

    expect($v2->version)->toBe(2)
        ->and($v2->createdByAgent)->toBe('codex')
        ->and($branch->refresh()->status)->toBe(BranchStatus::InProgress);

    $v3 = $restoreAction->execute(
        branch: $branch,
        targetVersion: 1,
        source: MemorySource::Manual,
        reason: 'Retour au cadrage initial',
    );

    $allVersions = $versionService->listVersions($branch);
    $currentSnapshot = $memoryService->getCurrentMemory($branch);

    expect($v3->version)->toBe(3)
        ->and($v3->content->description)->toBe('Version initiale du module de paiements.')
        ->and($v3->changeReason)->toBe('Retour au cadrage initial')
        ->and($allVersions)->toHaveCount(3)
        ->and($allVersions->pluck('version')->all())->toBe([3, 2, 1])
        ->and($currentSnapshot?->version)->toBe(3)
        ->and($branch->refresh()->status)->toBe(BranchStatus::Planned);
});

it('prevents duplicate creation, missing memory updates, and optimistic version conflicts', function (): void {
    $branch = Branch::factory()->create();
    $createAction = app(CreateBranchMemory::class);
    $updateAction = app(UpdateBranchMemory::class);
    $restoreAction = app(RestoreMemoryVersion::class);

    try {
        $updateAction->execute($branch, ['objective' => 'Should fail']);
        $this->fail('Expected MemoryNotFound exception.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::MemoryNotFound);
    }

    $createAction->execute($branch, ['objective' => 'Initial objective']);

    try {
        $createAction->execute($branch, ['objective' => 'Duplicate initial']);
        $this->fail('Expected MemoryAlreadyExists exception.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::MemoryAlreadyExists);
    }

    $updateAction->execute($branch, ['objective' => 'Updated objective'], expectedVersion: 1);

    try {
        $updateAction->execute($branch, ['objective' => 'Stale concurrent write'], expectedVersion: 1);
        $this->fail('Expected VersionConflict exception.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::VersionConflict);
    }

    try {
        $restoreAction->execute($branch, targetVersion: 99);
        $this->fail('Expected VersionNotFound exception.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::VersionNotFound);
    }
});
