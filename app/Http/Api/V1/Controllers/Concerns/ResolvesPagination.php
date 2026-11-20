<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers\Concerns;

use Illuminate\Http\Request;

trait ResolvesPagination
{
    protected function resolvePerPage(Request $request): int
    {
        $configuredMax = config('git-memory.api.max_per_page', 100);
        $maxPerPage = is_numeric($configuredMax) ? max(1, (int) $configuredMax) : 100;

        $configuredDefault = config('git-memory.api.default_per_page', 15);
        $defaultPerPage = is_numeric($configuredDefault) ? max(1, min($maxPerPage, (int) $configuredDefault)) : 15;

        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.$maxPerPage],
        ]);

        if (isset($validated['per_page']) && is_numeric($validated['per_page'])) {
            return (int) $validated['per_page'];
        }

        return $defaultPerPage;
    }
}
