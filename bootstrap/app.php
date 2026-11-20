<?php

use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Proposals\Enums\ProposalErrorCode;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Sessions\Enums\SessionErrorCode;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Http\Api\V1\Middleware\EnsureLocalApiHost;
use App\Http\Api\V1\Middleware\EnsureTokenAbility;
use App\Infrastructure\Git\Enums\GitErrorCode;
use App\Infrastructure\Git\Exceptions\GitException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'api.local' => EnsureLocalApiHost::class,
            'api.ability' => EnsureTokenAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (MemoryException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = match ($exception->errorCode) {
                MemoryErrorCode::MemoryNotFound, MemoryErrorCode::VersionNotFound => 404,
                MemoryErrorCode::MemoryAlreadyExists, MemoryErrorCode::VersionConflict => 409,
                MemoryErrorCode::InvalidContent, MemoryErrorCode::InvalidSearchQuery => 422,
            };

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode->value,
            ], $status);
        });

        $exceptions->render(function (SessionException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = match ($exception->errorCode) {
                SessionErrorCode::ActiveSessionExists, SessionErrorCode::InvalidTransition => 409,
                SessionErrorCode::InvalidWorktree, SessionErrorCode::InvalidSummary => 422,
            };

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode->value,
            ], $status);
        });

        $exceptions->render(function (GitException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = match ($exception->errorCode) {
                GitErrorCode::InvalidPath, GitErrorCode::InvalidReference => 422,
                GitErrorCode::NotARepository => 409,
                GitErrorCode::CommandFailed, GitErrorCode::CommandTimeout => 503,
            };

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode->value,
            ], $status);
        });

        $exceptions->render(function (ProposalException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = match ($exception->errorCode) {
                ProposalErrorCode::NotFound, ProposalErrorCode::TargetNotFound => 404,
                ProposalErrorCode::Unauthorized => 403,
                ProposalErrorCode::PayloadInvalid => 422,
                ProposalErrorCode::AlreadyReviewed,
                ProposalErrorCode::Expired,
                ProposalErrorCode::NotApproved,
                ProposalErrorCode::AlreadyApplied,
                ProposalErrorCode::Conflict => 409,
                ProposalErrorCode::ApplicationFailed => 500,
            };

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode->value,
            ], $status);
        });
    })->create();
