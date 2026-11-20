<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

final class GitMemoryTokenRevokeCommand extends Command
{
    protected $signature = 'git-memory:token:revoke
        {id : Personal access token ID to revoke}';

    protected $description = 'Revoke an existing Git Memory API personal access token.';

    public function handle(): int
    {
        $tokenId = trim($this->argument('id'));
        $token = PersonalAccessToken::query()->find($tokenId);

        if ($token === null) {
            $this->error(sprintf('Token with ID "%s" was not found.', $tokenId));

            return self::FAILURE;
        }

        $tokenName = $token->name;
        $token->delete();

        $this->info(sprintf('Token "%s" (ID: %s) has been revoked.', $tokenName, $tokenId));

        return self::SUCCESS;
    }
}
