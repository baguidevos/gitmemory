import fs from 'node:fs';
import path from 'node:path';

function parseArgs(argv) {
    let targetsPath = null;
    let debounceMs = 150;

    for (const arg of argv) {
        if (arg.startsWith('--targets=')) {
            targetsPath = arg.slice('--targets='.length);
        } else if (arg.startsWith('--debounce=')) {
            const parsed = Number.parseInt(arg.slice('--debounce='.length), 10);
            if (!Number.isNaN(parsed) && parsed >= 0) {
                debounceMs = parsed;
            }
        }
    }

    return { targetsPath, debounceMs };
}

function isRelevantGitPath(relativePath) {
    if (!relativePath) {
        return false;
    }

    const normalized = relativePath.replaceAll('\\', '/').replace(/^\/+/, '');

    if (normalized.endsWith('.lock')) {
        return false;
    }

    return (
        normalized === 'HEAD' ||
        normalized === 'packed-refs' ||
        normalized.startsWith('refs/heads') ||
        normalized.startsWith('refs/remotes') ||
        normalized.startsWith('worktrees')
    );
}

function emit(payload) {
    process.stdout.write(`${JSON.stringify(payload)}\n`);
}

const { targetsPath, debounceMs } = parseArgs(process.argv.slice(2));

if (!targetsPath || !fs.existsSync(targetsPath)) {
    emit({ type: 'error', message: 'Missing or unreadable targets file.' });
    process.exit(1);
}

let targets = [];
try {
    targets = JSON.parse(fs.readFileSync(targetsPath, 'utf8'));
} catch (error) {
    emit({ type: 'error', message: `Invalid targets JSON: ${error.message}` });
    process.exit(1);
}

const watchers = [];
const debounceTimers = new Map();

function scheduleEmit(target, relativePath) {
    const normalizedPath = relativePath.replaceAll('\\', '/');
    const key = `${target.repository_id}:${normalizedPath}`;

    if (debounceTimers.has(key)) {
        clearTimeout(debounceTimers.get(key));
    }

    const timer = setTimeout(() => {
        debounceTimers.delete(key);
        emit({
            type: 'change',
            repository_id: target.repository_id,
            repository_path: target.repository_path,
            path: normalizedPath,
            occurred_at: new Date().toISOString(),
        });
    }, debounceMs);

    debounceTimers.set(key, timer);
}

function attachWatchersForTarget(target) {
    if (!fs.existsSync(target.git_directory)) {
        emit({
            type: 'unavailable',
            repository_id: target.repository_id,
            repository_path: target.repository_path,
        });
        return;
    }

    try {
        const watcher = fs.watch(target.git_directory, { recursive: true }, (_eventType, filename) => {
            if (typeof filename === 'string' && isRelevantGitPath(filename)) {
                scheduleEmit(target, filename);
            }
        });
        watcher.on('error', (err) => {
            emit({ type: 'error', repository_id: target.repository_id, message: err.message });
        });
        watchers.push(watcher);
    } catch {
        const subPaths = ['', 'refs/heads', 'refs/remotes', 'worktrees'];
        for (const sub of subPaths) {
            const fullDir = sub === '' ? target.git_directory : path.join(target.git_directory, sub);
            if (!fs.existsSync(fullDir)) {
                continue;
            }
            const watcher = fs.watch(fullDir, (_eventType, filename) => {
                if (typeof filename !== 'string') {
                    return;
                }
                const rel = sub === '' ? filename : `${sub}/${filename}`;
                if (isRelevantGitPath(rel)) {
                    scheduleEmit(target, rel);
                }
            });
            watcher.on('error', (err) => {
                emit({ type: 'error', repository_id: target.repository_id, message: err.message });
            });
            watchers.push(watcher);
        }
    }
}

for (const target of targets) {
    attachWatchersForTarget(target);
}

emit({ type: 'ready', watched: targets.length });

function shutdown() {
    for (const timer of debounceTimers.values()) {
        clearTimeout(timer);
    }
    debounceTimers.clear();
    for (const watcher of watchers) {
        try {
            watcher.close();
        } catch {
            // ignore close error
        }
    }
    process.exit(0);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
