<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureLocalApiHost
{
    /** @var list<string> */
    private const array LOOPBACK_IPS = ['127.0.0.1', '::1', 'localhost'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ((bool) config('git-memory.api.allow_remote', false)) {
            return $next($request);
        }

        $clientIp = $request->ip();

        if (! is_string($clientIp) || ! in_array($clientIp, self::LOOPBACK_IPS, true)) {
            return response()->json([
                'message' => 'Remote API access is disabled by default. Only localhost requests are allowed.',
                'error_code' => 'API_REMOTE_ACCESS_DISABLED',
            ], 403);
        }

        return $next($request);
    }
}
