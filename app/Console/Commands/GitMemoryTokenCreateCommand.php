<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class GitMemoryTokenCreateCommand extends Command
{
    /** @var list<string> */
    private const array ALLOWED_ABILITIES = ['read', 'write', 'sync', 'approve'];

    protected $signature = 'git-memory:token:create
        {name : Human-readable token name (e.g. local-mcp, cli-script)}
        {--abilities=read,write,sync : Comma-separated token abilities (read,write,sync,approve)}';

    protected $description = 'Create a local Sanctum personal access token for the Git Memory REST API.';

    public function handle(): int
    {
        $tokenName = trim($this->argument('name'));

        if ($tokenName === '') {
            $this->error('Token name must not be empty.');

            return self::FAILURE;
        }

        $abilitiesOption = $this->option('abilities');
        $rawAbilities = is_string($abilitiesOption) ? explode(',', $abilitiesOption) : self::ALLOWED_ABILITIES;
        $abilities = [];

        foreach ($rawAbilities as $ability) {
            $trimmed = strtolower(trim($ability));

            if ($trimmed === '') {
                continue;
            }

            if (! in_array($trimmed, self::ALLOWED_ABILITIES, true)) {
                $this->error(sprintf('Unsupported ability "%s". Allowed: read, write, sync.', $trimmed));

                return self::FAILURE;
            }

            $abilities[] = $trimmed;
        }

        if ($abilities === []) {
            $this->error('At least one valid ability must be specified.');

            return self::FAILURE;
        }

        $configuredEmail = config('git-memory.api.local_user_email', 'local@git-memory.local');
        $email = is_string($configuredEmail) && trim($configuredEmail) !== '' ? trim($configuredEmail) : 'local@git-memory.local';

        $localUser = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Git Memory Local Owner',
                'password' => Hash::make(Str::random(40)),
            ],
        );

        $newToken = $localUser->createToken($tokenName, array_values(array_unique($abilities)));

        $this->info(sprintf('Token "%s" created (ID: %s, abilities: %s).', $tokenName, (string) $newToken->accessToken->getKey(), implode(', ', $abilities)));
        $this->warn('Store this plain-text token securely now; it will never be shown again:');
        $this->line($newToken->plainTextToken);

        return self::SUCCESS;
    }
}
