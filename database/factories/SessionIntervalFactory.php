<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionInterval>
 */
class SessionIntervalFactory extends Factory
{
    protected $model = SessionInterval::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => Session::factory(),
            'started_at' => CarbonImmutable::now(),
            'ended_at' => null,
        ];
    }
}
