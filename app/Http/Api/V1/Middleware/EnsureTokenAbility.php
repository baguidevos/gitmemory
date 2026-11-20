<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTokenAbility
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->tokenCan($ability)) {
            return response()->json([
                'message' => sprintf('The API token does not have the required "%s" ability.', $ability),
                'error_code' => 'API_FORBIDDEN_ABILITY',
            ], 403);
        }

        return $next($request);
    }
}
