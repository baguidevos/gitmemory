<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\Adapters;

use App\Infrastructure\Process\ProcessLifecycleService;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use App\Infrastructure\Watcher\DTOs\FilesystemChangeSignal;
use Carbon\CarbonImmutable;
use RuntimeException;
use Symfony\Component\Process\Process;

final class NodeFsRepositoryWatcher implements RepositoryWatcherInterface
{
    /**
     * @var array<string, array{repository_id: string, repository_path: string, git_directory: string}>
     */
    private array $watchedTargets = [];

    private ?Process $watcherProcess = null;

    private ?string $targetsFilePath = null;

    private string $stdoutBuffer = '';

    private bool $shouldRun = false;

    private int $restartCount = 0;

    public function __construct(
        private readonly ProcessLifecycleService $processLifecycle,
        private readonly string $nodeBinary = 'node',
        private readonly int $debounceMs = 150,
    ) {}

    public function engineName(): string
    {
        return 'node-fs-watch';
    }

    public function isAvailable(): bool
    {
        $scriptPath = $this->scriptPath();

        if (! is_file($scriptPath)) {
            return false;
        }

        $probe = new Process([$this->nodeBinary, '--version'], timeout: 5);
        $probe->run();

        return $probe->isSuccessful();
    }

    public function isRunning(): bool
    {
        return $this->watcherProcess !== null && $this->watcherProcess->isRunning();
    }

    public function watch(string $repositoryId, string $repositoryPath, string $gitDirectory): void
    {
        $this->watchedTargets[$repositoryId] = [
            'repository_id' => $repositoryId,
            'repository_path' => $repositoryPath,
            'git_directory' => $gitDirectory,
        ];

        if ($this->shouldRun) {
            $this->restartChildProcess();
        }
    }

    public function unwatch(string $repositoryId): void
    {
        unset($this->watchedTargets[$repositoryId]);

        if ($this->shouldRun) {
            if ($this->watchedTargets === []) {
                $this->stopChildProcess();
            } else {
                $this->restartChildProcess();
            }
        }
    }

    public function start(): void
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException('Node.js filesystem watcher engine is not available.');
        }

        $this->shouldRun = true;

        if ($this->watchedTargets === []) {
            return;
        }

        $this->startChildProcess();
    }

    public function stop(): void
    {
        $this->shouldRun = false;
        $this->stopChildProcess();
    }

    /**
     * @return list<FilesystemChangeSignal>
     */
    public function poll(): array
    {
        if (! $this->shouldRun || $this->watchedTargets === []) {
            return [];
        }

        if ($this->watcherProcess === null || ! $this->watcherProcess->isRunning()) {
            if ($this->restartCount < 5) {
                $this->restartCount++;
                $this->startChildProcess();
            }

            return [];
        }

        $chunk = $this->watcherProcess->getIncrementalOutput();

        if ($chunk === '') {
            return [];
        }

        $this->stdoutBuffer .= $chunk;
        $signals = [];

        while (($newlinePosition = strpos($this->stdoutBuffer, "\n")) !== false) {
            $rawLine = trim(substr($this->stdoutBuffer, 0, $newlinePosition));
            $this->stdoutBuffer = substr($this->stdoutBuffer, $newlinePosition + 1);

            if ($rawLine === '') {
                continue;
            }

            $decoded = json_decode($rawLine, true);

            if (! is_array($decoded) || ($decoded['type'] ?? null) !== 'change') {
                continue;
            }

            $repoId = $decoded['repository_id'] ?? null;
            $repoPath = $decoded['repository_path'] ?? null;
            $changedPath = $decoded['path'] ?? null;
            $occurredAtRaw = $decoded['occurred_at'] ?? null;

            if (! is_string($repoId) || ! is_string($repoPath) || ! is_string($changedPath)) {
                continue;
            }

            $signals[] = new FilesystemChangeSignal(
                repositoryId: $repoId,
                repositoryPath: $repoPath,
                changedRelativePath: $changedPath,
                occurredAt: is_string($occurredAtRaw) ? CarbonImmutable::parse($occurredAtRaw) : CarbonImmutable::now(),
            );
        }

        return $signals;
    }

    private function startChildProcess(): void
    {
        $this->stopChildProcess();

        $targetsFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'git-memory-watch-'.bin2hex(random_bytes(6)).'.json';
        file_put_contents($targetsFile, json_encode(array_values($this->watchedTargets), JSON_THROW_ON_ERROR));
        $this->targetsFilePath = $targetsFile;
        $this->stdoutBuffer = '';

        $childProcess = new Process(
            command: [
                $this->nodeBinary,
                $this->scriptPath(),
                '--targets='.$targetsFile,
                '--debounce='.(string) $this->debounceMs,
            ],
            cwd: base_path(),
            timeout: null,
        );

        $childProcess->start();
        $this->watcherProcess = $childProcess;

        $pid = $childProcess->getPid();

        if ($pid !== null) {
            $this->processLifecycle->registerProcess('watcher-child', $pid);
        }
    }

    private function restartChildProcess(): void
    {
        $this->restartCount = 0;
        $this->startChildProcess();
    }

    private function stopChildProcess(): void
    {
        if ($this->watcherProcess !== null) {
            $pid = $this->watcherProcess->getPid();

            if ($this->watcherProcess->isRunning()) {
                $this->watcherProcess->stop(1);
            }

            if ($pid !== null && $this->processLifecycle->isProcessAlive($pid)) {
                $this->processLifecycle->terminatePid($pid);
            }

            $this->processLifecycle->clearRegistration('watcher-child');
            $this->watcherProcess = null;
        }

        if ($this->targetsFilePath !== null && is_file($this->targetsFilePath)) {
            @unlink($this->targetsFilePath);
            $this->targetsFilePath = null;
        }

        $this->stdoutBuffer = '';
    }

    private function scriptPath(): string
    {
        return base_path('resources/watcher/git-fs-watcher.mjs');
    }

    public function __destruct()
    {
        $this->stopChildProcess();
    }
}
