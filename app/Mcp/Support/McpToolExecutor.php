<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Agents\Enums\AgentActivityStatus;
use App\Domain\Agents\Enums\AgentActivityType;
use App\Domain\Agents\Enums\AgentTransport;
use App\Domain\Agents\Models\AgentActivityLog;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Infrastructure\Git\Exceptions\GitException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

final class McpToolExecutor
{
    /** @var list<string> */
    private const array KNOWN_ABILITIES = ['read', 'write', 'sync'];

    /**
     * @param  callable(McpExecutionContext): (Response|ResponseFactory)  $operation
     */
    public function executeTool(
        Request $request,
        string $toolName,
        string $requiredAbility,
        callable $operation,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): Response|ResponseFactory {
        return $this->runWithGuard(
            request: $request,
            activityType: AgentActivityType::ToolCall,
            targetName: $toolName,
            requiredAbility: $requiredAbility,
            operation: $operation,
            subjectType: $subjectType,
            subjectId: $subjectId,
        );
    }

    /**
     * @param  callable(McpExecutionContext): Response  $operation
     */
    public function executeResource(
        Request $request,
        string $resourceUri,
        callable $operation,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): Response {
        $result = $this->runWithGuard(
            request: $request,
            activityType: AgentActivityType::ResourceRead,
            targetName: $resourceUri,
            requiredAbility: 'read',
            operation: $operation,
            subjectType: $subjectType,
            subjectId: $subjectId,
        );

        return $result instanceof Response ? $result : Response::error('[MCP_INTERNAL_ERROR] Invalid resource response.');
    }

    /**
     * @param  callable(McpExecutionContext): (Response|ResponseFactory)  $operation
     */
    private function runWithGuard(
        Request $request,
        AgentActivityType $activityType,
        string $targetName,
        string $requiredAbility,
        callable $operation,
        ?string $subjectType,
        ?string $subjectId,
    ): Response|ResponseFactory {
        $startedAtNs = hrtime(true);
        $context = $this->resolveContext($request);

        if (! $context->can($requiredAbility)) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: 'MCP_FORBIDDEN_ABILITY',
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error(sprintf(
                '[MCP_FORBIDDEN_ABILITY] Missing required "%s" permission for "%s".',
                $requiredAbility,
                $targetName,
            ));
        }

        try {
            $response = $operation($context);
            $isError = $response instanceof Response && $response->isError();

            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: $isError ? AgentActivityStatus::Failure : AgentActivityStatus::Success,
                errorCode: $isError ? 'MCP_TOOL_ERROR' : null,
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return $response;
        } catch (ValidationException $exception) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: 'MCP_VALIDATION_ERROR',
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error('[MCP_VALIDATION_ERROR] '.$exception->getMessage());
        } catch (MemoryException $exception) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: $exception->errorCode->value,
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));
        } catch (SessionException $exception) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: $exception->errorCode->value,
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));
        } catch (GitException $exception) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: $exception->errorCode->value,
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));
        } catch (ProposalException $exception) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: $exception->errorCode->value,
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));
        } catch (Throwable) {
            $this->recordActivity(
                connection: $context->connection,
                activityType: $activityType,
                targetName: $targetName,
                status: AgentActivityStatus::Failure,
                errorCode: 'MCP_INTERNAL_ERROR',
                durationMs: $this->elapsedMs($startedAtNs),
                subjectType: $subjectType,
                subjectId: $subjectId,
            );

            return Response::error('[MCP_INTERNAL_ERROR] An unexpected internal error occurred.');
        }
    }

    public function resolveContext(Request $request): McpExecutionContext
    {
        $user = $request->user();

        if ($user instanceof User) {
            $abilities = [];

            foreach (self::KNOWN_ABILITIES as $ability) {
                if ($user->tokenCan($ability)) {
                    $abilities[] = $ability;
                }
            }

            $tokenKey = $user->currentAccessToken()->getKey();
            $tokenId = is_scalar($tokenKey) ? (string) $tokenKey : null;
            $clientName = $user->name;
            $agentKey = $tokenId !== null ? 'token-'.$tokenId : 'user-'.$user->id;
            $transport = AgentTransport::StreamableHttp;

            $connection = $this->upsertConnection(
                agentKey: $agentKey,
                clientName: $clientName,
                transport: $transport,
                tokenId: $tokenId,
            );

            return new McpExecutionContext($connection, $transport, $abilities);
        }

        // STDIO transport (no authenticated HTTP user)
        $stdioTokenPlain = config('git-memory.mcp.stdio_token');

        if (is_string($stdioTokenPlain) && trim($stdioTokenPlain) !== '') {
            $tokenModel = PersonalAccessToken::findToken(trim($stdioTokenPlain));

            if ($tokenModel !== null) {
                $abilities = [];

                foreach (self::KNOWN_ABILITIES as $ability) {
                    if ($tokenModel->can($ability)) {
                        $abilities[] = $ability;
                    }
                }

                $tokenId = (string) $tokenModel->getKey();
                $connection = $this->upsertConnection(
                    agentKey: 'token-'.$tokenId,
                    clientName: $tokenModel->name,
                    transport: AgentTransport::Stdio,
                    tokenId: $tokenId,
                );

                return new McpExecutionContext($connection, AgentTransport::Stdio, $abilities);
            }

            $connection = $this->upsertConnection(
                agentKey: 'stdio-invalid-token',
                clientName: 'Unauthorized STDIO Client',
                transport: AgentTransport::Stdio,
                tokenId: null,
            );

            return new McpExecutionContext($connection, AgentTransport::Stdio, []);
        }

        $configuredName = config('git-memory.mcp.default_agent_name', 'local-mcp-agent');
        $agentName = is_string($configuredName) && trim($configuredName) !== '' ? trim($configuredName) : 'local-mcp-agent';
        $abilities = $this->parseStdioAbilities();

        $connection = $this->upsertConnection(
            agentKey: 'stdio-'.Str::slug($agentName),
            clientName: $agentName,
            transport: AgentTransport::Stdio,
            tokenId: null,
        );

        return new McpExecutionContext($connection, AgentTransport::Stdio, $abilities);
    }

    /**
     * @return list<string>
     */
    private function parseStdioAbilities(): array
    {
        $configured = config('git-memory.mcp.stdio_abilities', 'read,write');

        if (! is_string($configured) || trim($configured) === '') {
            return [];
        }

        $abilities = [];

        foreach (explode(',', $configured) as $part) {
            $trimmed = strtolower(trim($part));

            if ($trimmed !== '') {
                $abilities[] = $trimmed;
            }
        }

        return array_values(array_unique($abilities));
    }

    private function upsertConnection(
        string $agentKey,
        string $clientName,
        AgentTransport $transport,
        ?string $tokenId,
    ): AgentConnection {
        $now = CarbonImmutable::now();

        $existing = AgentConnection::query()
            ->where('agent_key', $agentKey)
            ->where('transport', $transport->value)
            ->first();

        if ($existing !== null) {
            $existing->forceFill([
                'client_name' => $clientName,
                'last_activity_at' => $now,
            ])->save();

            return $existing;
        }

        return AgentConnection::query()->create([
            'agent_key' => $agentKey,
            'client_name' => $clientName,
            'client_type' => 'mcp_client',
            'transport' => $transport,
            'token_id' => $tokenId,
            'status' => 'active',
            'first_connected_at' => $now,
            'last_activity_at' => $now,
        ]);
    }

    private function recordActivity(
        AgentConnection $connection,
        AgentActivityType $activityType,
        string $targetName,
        AgentActivityStatus $status,
        ?string $errorCode,
        int $durationMs,
        ?string $subjectType,
        ?string $subjectId,
    ): void {
        try {
            AgentActivityLog::query()->create([
                'agent_connection_id' => $connection->id,
                'activity_type' => $activityType,
                'target_name' => $targetName,
                'status' => $status,
                'error_code' => $errorCode,
                'duration_ms' => max(0, $durationMs),
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'created_at' => CarbonImmutable::now(),
            ]);
        } catch (Throwable) {
            // Secondary audit logging must not break primary business operations.
        }
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) round((hrtime(true) - $startedAtNs) / 1_000_000);
    }
}
