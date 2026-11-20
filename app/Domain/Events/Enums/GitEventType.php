<?php

declare(strict_types=1);

namespace App\Domain\Events\Enums;

enum GitEventType: string
{
    case RepositoryDiscovered = 'repository_discovered';
    case BranchCreated = 'branch_created';
    case BranchSwitched = 'branch_switched';
    case BranchDeleted = 'branch_deleted';
    case CommitCreated = 'commit_created';
    case BranchMerged = 'branch_merged';
    case HistoryRewritten = 'history_rewritten';
    case WorktreeCreated = 'worktree_created';
    case WorktreeRemoved = 'worktree_removed';
    case RepositoryChanged = 'repository_changed';
    case RepositoryUnavailable = 'repository_unavailable';
}
