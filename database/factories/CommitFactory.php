<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Commits\Models\Commit;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Commit>
 */
class CommitFactory extends Factory
{
    protected $model = Commit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $hash = $this->faker->unique()->sha1();

        return [
            'repository_id' => Repository::factory(),
            'hash' => $hash,
            'short_hash' => substr($hash, 0, 7),
            'message' => $this->faker->sentence(),
            'author_name' => $this->faker->name(),
            'author_email' => $this->faker->safeEmail(),
            'committed_at' => now(),
        ];
    }
}
