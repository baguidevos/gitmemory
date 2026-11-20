<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    protected $model = Note::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'title' => $this->faker->optional()->sentence(3),
            'content' => $this->faker->paragraph(),
            'type' => NoteType::General,
            'source' => MemorySource::Manual,
        ];
    }

    public function technicalDecision(): static
    {
        return $this->state(fn (): array => [
            'type' => NoteType::TechnicalDecision,
        ]);
    }
}
