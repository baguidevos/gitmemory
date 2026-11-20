<?php

declare(strict_types=1);

namespace App\Domain\Proposals\ValueObjects;

final readonly class ProposalActor
{
    private function __construct(
        public string $type,
        public string $identifier,
        public ?string $agentConnectionId = null,
    ) {}

    public static function human(string $identifier): self
    {
        return new self('human', trim($identifier) !== '' ? trim($identifier) : 'human:local');
    }

    public static function agent(string $agentKey, string $agentConnectionId): self
    {
        return new self('agent', $agentKey, $agentConnectionId);
    }

    public static function system(string $identifier = 'system'): self
    {
        return new self('system', $identifier);
    }

    public function isHuman(): bool
    {
        return $this->type === 'human';
    }
}
