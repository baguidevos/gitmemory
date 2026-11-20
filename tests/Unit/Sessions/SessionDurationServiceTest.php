<?php

declare(strict_types=1);

use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

uses(TestCase::class);

it('calculates calendar, active, and paused durations excluding pause intervals', function (): void {
    $service = new SessionDurationService;

    $startedAt = CarbonImmutable::parse('2026-11-20T09:00:00Z');
    $endedAt = CarbonImmutable::parse('2026-11-20T11:00:00Z'); // 7200s calendar

    $session = new Session([
        'status' => SessionStatus::Completed,
        'started_at' => $startedAt,
        'ended_at' => $endedAt,
    ]);

    // Active 09:00 -> 09:30 (1800s), paused 09:30 -> 10:15 (2700s), active 10:15 -> 11:00 (2700s)
    $session->setRelation('intervals', new Collection([
        new SessionInterval([
            'started_at' => CarbonImmutable::parse('2026-11-20T09:00:00Z'),
            'ended_at' => CarbonImmutable::parse('2026-11-20T09:30:00Z'),
        ]),
        new SessionInterval([
            'started_at' => CarbonImmutable::parse('2026-11-20T10:15:00Z'),
            'ended_at' => CarbonImmutable::parse('2026-11-20T11:00:00Z'),
        ]),
    ]));

    $duration = $service->calculate($session);

    expect($duration->calendarSeconds)->toBe(7200)
        ->and($duration->activeSeconds)->toBe(4500)
        ->and($duration->pausedSeconds)->toBe(2700)
        ->and($duration->intervalCount)->toBe(2);
});

it('calculates duration for an ongoing active session using a controlled reference time', function (): void {
    $service = new SessionDurationService;

    $session = new Session([
        'status' => SessionStatus::Active,
        'started_at' => CarbonImmutable::parse('2026-11-20T08:00:00Z'),
        'ended_at' => null,
    ]);

    $session->setRelation('intervals', new Collection([
        new SessionInterval([
            'started_at' => CarbonImmutable::parse('2026-11-20T08:00:00Z'),
            'ended_at' => CarbonImmutable::parse('2026-11-20T08:20:00Z'), // 1200s
        ]),
        new SessionInterval([
            'started_at' => CarbonImmutable::parse('2026-11-20T08:50:00Z'),
            'ended_at' => null, // +600s until 09:00
        ]),
    ]));

    $duration = $service->calculate($session, CarbonImmutable::parse('2026-11-20T09:00:00Z'));

    expect($duration->calendarSeconds)->toBe(3600)
        ->and($duration->activeSeconds)->toBe(1800)
        ->and($duration->pausedSeconds)->toBe(1800);
});

it('clamps negative or inverted boundary timestamps safely to zero', function (): void {
    $service = new SessionDurationService;

    $session = new Session([
        'status' => SessionStatus::Active,
        'started_at' => CarbonImmutable::parse('2026-11-20T12:00:00Z'),
        'ended_at' => null,
    ]);
    $session->setRelation('intervals', new Collection);

    $duration = $service->calculate($session, CarbonImmutable::parse('2026-11-20T11:55:00Z'));

    expect($duration->calendarSeconds)->toBe(0)
        ->and($duration->activeSeconds)->toBe(0)
        ->and($duration->pausedSeconds)->toBe(0);
});
