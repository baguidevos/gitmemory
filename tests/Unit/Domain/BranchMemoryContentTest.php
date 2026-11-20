<?php

declare(strict_types=1);

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;

it('validates and normalizes a structured branch memory payload', function (): void {
    $content = BranchMemoryContent::fromArray([
        'objective' => '  Gérer les paiements partiels  ',
        'description' => 'Support des acomptes et solde restant.',
        'status' => 'in_progress',
        'current_state' => 'Formulaire créé.',
        'completed_work' => ['  Modèle Payment  ', ''],
        'technical_decisions' => ['Stocker les montants en centimes'],
        'known_issues' => ['Vérifier arrondi TVA'],
        'remaining_work' => ['Ajouter tests'],
        'next_action' => 'Valider le montant versé',
    ]);

    expect($content->schemaVersion)->toBe(BranchMemoryContent::CURRENT_SCHEMA_VERSION)
        ->and($content->objective)->toBe('Gérer les paiements partiels')
        ->and($content->status)->toBe(BranchStatus::InProgress)
        ->and($content->completedWork)->toBe(['Modèle Payment'])
        ->and($content->toArray()['status'])->toBe('in_progress')
        ->and($content->toSearchableBody())->toContain('Gérer les paiements partiels')
        ->and($content->toSearchableBody())->toContain('Valider le montant versé');
});

it('rejects empty payloads, invalid statuses, and malformed lists', function (): void {
    try {
        BranchMemoryContent::fromArray([]);
        $this->fail('Expected MemoryException for empty payload.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidContent);
    }

    try {
        BranchMemoryContent::fromArray([
            'objective' => 'Test',
            'status' => 'unknown_status',
        ]);
        $this->fail('Expected MemoryException for invalid status.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidContent);
    }

    try {
        BranchMemoryContent::fromArray([
            'objective' => 'Test',
            'completed_work' => [123],
        ]);
        $this->fail('Expected MemoryException for non-string list item.');
    } catch (MemoryException $exception) {
        expect($exception->errorCode)->toBe(MemoryErrorCode::InvalidContent);
    }
});
