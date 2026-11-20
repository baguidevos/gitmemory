<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Prompts\AnalyzeBranchPrompt;
use App\Mcp\Prompts\DocumentTechnicalDecisionPrompt;
use App\Mcp\Prompts\EndDevelopmentSessionPrompt;
use App\Mcp\Prompts\ResumeDevelopmentPrompt;
use App\Mcp\Resources\BranchMemoryResource;
use App\Mcp\Resources\BranchNotesResource;
use App\Mcp\Resources\BranchResumeContextResource;
use App\Mcp\Resources\BranchTasksResource;
use App\Mcp\Resources\ProjectsListResource;
use App\Mcp\Tools\CompleteSessionTool;
use App\Mcp\Tools\CreateNoteTool;
use App\Mcp\Tools\CreateProposalTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\GetBranchMemoryTool;
use App\Mcp\Tools\GetProposalStatusTool;
use App\Mcp\Tools\GetProposalTool;
use App\Mcp\Tools\ListBranchesTool;
use App\Mcp\Tools\ListGitEventsTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListProposalsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\PauseSessionTool;
use App\Mcp\Tools\PrepareBranchResumeTool;
use App\Mcp\Tools\ResumeSessionTool;
use App\Mcp\Tools\SearchMemoryTool;
use App\Mcp\Tools\StartSessionTool;
use App\Mcp\Tools\SyncRepositoryTool;
use App\Mcp\Tools\UpdateBranchMemoryTool;
use App\Mcp\Tools\UpdateSessionSummaryTool;
use App\Mcp\Tools\UpdateTaskTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Git Memory')]
#[Version('1.0.0')]
#[Instructions('Git Memory provides local-first contextual memory over Git repositories. Always distinguish observed Git facts from human decisions, call prepare_branch_resume when resuming work, and respect optimistic version control (expected_version) when updating branch memory.')]
final class GitMemoryServer extends Server
{
    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ListProjectsTool::class,
        ListBranchesTool::class,
        PrepareBranchResumeTool::class,
        GetBranchMemoryTool::class,
        SearchMemoryTool::class,
        ListTasksTool::class,
        CreateNoteTool::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        UpdateBranchMemoryTool::class,
        StartSessionTool::class,
        PauseSessionTool::class,
        ResumeSessionTool::class,
        CompleteSessionTool::class,
        UpdateSessionSummaryTool::class,
        ListGitEventsTool::class,
        SyncRepositoryTool::class,
        CreateProposalTool::class,
        ListProposalsTool::class,
        GetProposalTool::class,
        GetProposalStatusTool::class,
    ];

    /**
     * @var array<int, class-string<Server\Resource>>
     */
    protected array $resources = [
        ProjectsListResource::class,
        BranchResumeContextResource::class,
        BranchMemoryResource::class,
        BranchTasksResource::class,
        BranchNotesResource::class,
    ];

    /**
     * @var array<int, class-string<Server\Prompt>>
     */
    protected array $prompts = [
        ResumeDevelopmentPrompt::class,
        AnalyzeBranchPrompt::class,
        EndDevelopmentSessionPrompt::class,
        DocumentTechnicalDecisionPrompt::class,
    ];
}
