<#
.SYNOPSIS
    Manages the agent execution harness records (see .agents/harness/README.md).

.DESCRIPTION
    Writes only .agents/harness/state/active-task.json and .agents/harness/checkpoints/*.md.
    Never commits, pushes, deploys, runs tests or builds, or changes any other file.
    Records grant no authorization (AGENTS.md section 2).

    Commands:
      init      Start a task: write the state and create its checkpoint from the template if missing.
      update    Update state fields and the checkpoint header after a checkpoint trigger.
      close     Clear the active task (keeps its checkpoint).
      recover   Read-only: report what a fresh session needs to resume (README "Recovery" steps 2-5).
      validate  Read-only: check the state against the schema, BACKLOG.md and git. Exit code 1 on problems.

.EXAMPLE
    powershell -File .agents/harness/scripts/harness.ps1 init -TaskId REVIEW-016 -Domain frontend -Stage Implement -NextStep "Remove the button"
    powershell -File .agents/harness/scripts/harness.ps1 update -Stage Review -NextStep "Review the full diff"
    powershell -File .agents/harness/scripts/harness.ps1 recover
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true, Position = 0)]
    [ValidateSet('init', 'update', 'close', 'recover', 'validate')]
    [string]$Command,

    [string]$TaskId,
    [string]$Title,
    [string]$Domain,
    [string]$Stage,
    [string]$Verification,
    [string]$NextStep,
    [switch]$Replace
)

Set-StrictMode -Version 2.0
$ErrorActionPreference = 'Stop'

# Closed sets come from the governing documents: skills (WORKFLOW.md section 8), stages (section 2), verification terms (section 7).
$Domains = @('game-systems', 'backend', 'frontend', 'docs-lore', 'reviewer')
$Stages = @('Understand', 'Analyze', 'Design', 'Plan', 'Implement', 'Review', 'Verify', 'Write', 'Report')
$VerificationTerms = @('Passed', 'Failed', 'Blocked', 'Not executed', 'Deferred', 'N/A')
$SchemaVersion = 1

$HarnessDir = Split-Path -Parent $PSScriptRoot
$RepoRoot = (Resolve-Path (Join-Path $HarnessDir '..\..')).Path
$StatePath = Join-Path $HarnessDir 'state\active-task.json'
$CheckpointDir = Join-Path $HarnessDir 'checkpoints'
$TemplatePath = Join-Path $HarnessDir 'templates\checkpoint.md'
$BacklogPath = Join-Path $RepoRoot 'BACKLOG.md'

# Windows PowerShell 5.1 turns native stderr into terminating errors under 'Stop'; git warnings must not abort the script.
function Invoke-Git {
    param([string[]]$Arguments, [switch]$AllowFailure)
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & git -C $RepoRoot @Arguments 2>$null
    } finally {
        $ErrorActionPreference = $previous
    }
    if ($LASTEXITCODE -ne 0 -and -not $AllowFailure) { throw "git $($Arguments -join ' ') failed." }
    return $output
}

function Get-GitPosition {
    return [pscustomobject]@{
        Branch   = [string](Invoke-Git @('branch', '--show-current'))
        Revision = [string](Invoke-Git @('rev-parse', '--short', 'HEAD'))
    }
}

function Get-UtcStamp {
    return (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
}

function Write-Utf8File {
    param([string]$Path, [string]$Content)
    $directory = Split-Path -Parent $Path
    if (-not (Test-Path $directory)) { New-Item -ItemType Directory -Path $directory | Out-Null }
    [IO.File]::WriteAllText($Path, $Content, (New-Object Text.UTF8Encoding($false)))
}

function Read-State {
    if (-not (Test-Path $StatePath)) { return $null }
    return Get-Content -Raw -Encoding UTF8 $StatePath | ConvertFrom-Json
}

function Write-State {
    param($State)
    Write-Utf8File $StatePath (($State | ConvertTo-Json) + "`n")
}

function Get-RepoRelative {
    param([string]$Path)
    return $Path.Substring($RepoRoot.Length).TrimStart('\', '/').Replace('\', '/')
}

function Test-BacklogTask {
    param([string]$Id)
    if (-not (Test-Path $BacklogPath)) { return $false }
    $pattern = '^### ' + [regex]::Escape($Id) + '(\s|$)'
    return [bool](Select-String -Path $BacklogPath -Pattern $pattern -Quiet)
}

function Assert-InSet {
    param([string]$Name, [string]$Value, [string[]]$Allowed)
    if ($Value -and ($Allowed -notcontains $Value)) {
        throw "$Name '$Value' is not one of: $($Allowed -join ', ')."
    }
}

function Set-CheckpointHeader {
    param([string]$Path, $State)
    if (-not (Test-Path $Path)) { return }
    $text = Get-Content -Raw -Encoding UTF8 $Path
    # [^\r\n]* keeps CRLF line endings intact.
    $text = $text -replace '(?m)^- \*\*Updated:\*\* [^\r\n]*', "- **Updated:** $($State.updated_at)"
    $text = $text -replace '(?m)^- \*\*Branch / revision:\*\* [^\r\n]*', "- **Branch / revision:** $($State.branch) @ $($State.revision)"
    $text = $text -replace '(?m)^- \*\*Domain / stage:\*\* [^\r\n]*', "- **Domain / stage:** $($State.domain) / $($State.stage)"
    Write-Utf8File $Path $text
}

# Paths listed under "## Modified files" as "- `path` - change".
function Get-CheckpointModifiedFiles {
    param([string]$Path)
    if (-not (Test-Path $Path)) { return @() }
    $inSection = $false
    $files = @()
    foreach ($line in Get-Content -Encoding UTF8 $Path) {
        if ($line -match '^## ') { $inSection = ($line -eq '## Modified files'); continue }
        if ($inSection -and $line -match '^- `([^`]+)`') { $files += $Matches[1] }
    }
    return $files
}

function Get-WorkingTreeFiles {
    $files = @()
    foreach ($line in @(Invoke-Git @('status', '--porcelain', '--untracked-files=all'))) {
        if (-not $line) { continue }
        $path = $line.Substring(3)
        if ($path -match ' -> ') { $path = ($path -split ' -> ')[1] }
        $files += $path.Trim('"')
    }
    return $files
}

function Get-StateProblems {
    param($State)
    $problems = @()
    if ($null -eq $State) { return @('No state file at ' + (Get-RepoRelative $StatePath) + '.') }

    $required = @('schema', 'task_id', 'branch', 'revision', 'domain', 'stage', 'checkpoint', 'verification', 'next_step', 'updated_at')
    $present = @($State.PSObject.Properties.Name)
    foreach ($field in $required) {
        if ($present -notcontains $field) { $problems += "Missing field '$field'." }
    }
    if ($problems.Count -gt 0) { return $problems }

    if ($State.schema -ne $SchemaVersion) { $problems += "Schema $($State.schema) is not $SchemaVersion." }
    if ($null -eq $State.task_id) { return $problems }

    if ($Domains -notcontains $State.domain) { $problems += "Unknown domain '$($State.domain)'." }
    if ($Stages -notcontains $State.stage) { $problems += "Unknown stage '$($State.stage)'." }
    if ($VerificationTerms -notcontains $State.verification) { $problems += "Unknown verification '$($State.verification)'." }
    if (-not $State.next_step) { $problems += 'next_step is empty.' }
    if (-not (Test-Path (Join-Path $RepoRoot $State.checkpoint))) { $problems += "Checkpoint $($State.checkpoint) does not exist." }
    if ($State.task_id -cmatch '^[A-Z]+-\d+$' -and -not (Test-BacklogTask $State.task_id)) {
        $problems += "Task $($State.task_id) is not in BACKLOG.md."
    }

    $position = Get-GitPosition
    if ($position.Branch -ne $State.branch) { $problems += "Branch is '$($position.Branch)', state says '$($State.branch)'." }
    Invoke-Git @('cat-file', '-e', "$($State.revision)^{commit}") -AllowFailure | Out-Null
    if ($LASTEXITCODE -ne 0) { $problems += "Revision $($State.revision) is not in this repository." }
    return $problems
}

switch ($Command) {
    'init' {
        if (-not $TaskId) { throw 'init needs -TaskId (a BACKLOG.md ID, or a short slug for work outside the backlog).' }
        if ($TaskId -notmatch '^[A-Za-z0-9][A-Za-z0-9-]*$') { throw "TaskId '$TaskId' may only contain letters, digits and hyphens." }
        if (-not $Domain -or -not $Stage -or -not $NextStep) { throw 'init needs -Domain, -Stage and -NextStep.' }
        Assert-InSet 'Domain' $Domain $Domains
        Assert-InSet 'Stage' $Stage $Stages
        if (-not $Verification) { $Verification = 'Not executed' }
        Assert-InSet 'Verification' $Verification $VerificationTerms

        $current = Read-State
        if ($null -ne $current -and $null -ne $current.task_id -and $current.task_id -ne $TaskId -and -not $Replace) {
            throw "Task $($current.task_id) is still active. Close it first, or pass -Replace."
        }
        if ($TaskId -cmatch '^[A-Z]+-\d+$' -and -not (Test-BacklogTask $TaskId)) {
            Write-Warning "$TaskId is not in BACKLOG.md. Continue only if the task is meant to be outside the backlog."
        }

        $position = Get-GitPosition
        $checkpointPath = Join-Path $CheckpointDir "$TaskId.md"
        $state = [ordered]@{
            schema       = $SchemaVersion
            task_id      = $TaskId
            branch       = $position.Branch
            revision     = $position.Revision
            domain       = $Domain
            stage        = $Stage
            checkpoint   = Get-RepoRelative $checkpointPath
            verification = $Verification
            next_step    = $NextStep
            updated_at   = Get-UtcStamp
        }

        if (-not (Test-Path $checkpointPath)) {
            $label = if ($Title) { $Title } else { '<short title>' }
            $text = (Get-Content -Raw -Encoding UTF8 $TemplatePath).Replace('<TASK-ID>', $TaskId).Replace('<short title>', $label)
            Write-Utf8File $checkpointPath $text
            Write-Host "Created $(Get-RepoRelative $checkpointPath) from the template."
        } else {
            Write-Host "Kept existing $(Get-RepoRelative $checkpointPath)."
        }
        Write-State $state
        Set-CheckpointHeader $checkpointPath ([pscustomobject]$state)
        Write-Host "Active task: $TaskId ($Domain / $Stage) on $($position.Branch) @ $($position.Revision)."
    }

    'update' {
        $state = Read-State
        if ($null -eq $state -or $null -eq $state.task_id) { throw 'No active task. Use init first.' }
        Assert-InSet 'Domain' $Domain $Domains
        Assert-InSet 'Stage' $Stage $Stages
        Assert-InSet 'Verification' $Verification $VerificationTerms

        $position = Get-GitPosition
        if ($position.Branch -ne $state.branch) {
            throw "Branch is '$($position.Branch)' but the active task is on '$($state.branch)'. Switch back, or close and re-init."
        }
        if ($Domain) { $state.domain = $Domain }
        if ($Stage) { $state.stage = $Stage }
        if ($Verification) { $state.verification = $Verification }
        if ($NextStep) { $state.next_step = $NextStep }
        $state.revision = $position.Revision
        $state.updated_at = Get-UtcStamp

        Write-State $state
        Set-CheckpointHeader (Join-Path $RepoRoot $state.checkpoint) $state
        Write-Host "Updated $($state.task_id): $($state.domain) / $($state.stage), verification $($state.verification)."
        Write-Host 'Now update the checkpoint body (completed work, modified files, next step).'
    }

    'close' {
        $state = Read-State
        if ($null -eq $state -or $null -eq $state.task_id) { Write-Host 'No active task.'; break }
        $closed = $state.task_id
        $state.task_id = $null
        $state.next_step = $null
        $state.updated_at = Get-UtcStamp
        Write-State $state
        Write-Host "Closed $closed. Its checkpoint stays at $($state.checkpoint) until the backlog entry is removed."
    }

    'recover' {
        $state = Read-State
        Write-Host '1. Read the governing documents AGENTS.md section 1 requires for this task (in full) before acting.'
        if ($null -eq $state -or $null -eq $state.task_id) {
            Write-Host '2. No active task in the harness state. Check BACKLOG.md for an In progress task and its checkpoint.'
            break
        }

        Write-Host "2. Active task: $($state.task_id) ($($state.domain) / $($state.stage)), verification $($state.verification)."
        Write-Host "   Next step: $($state.next_step)"
        Write-Host "3. Read its BACKLOG.md entry, then $($state.checkpoint)."

        $position = Get-GitPosition
        Write-Host '4. Working copy:'
        if ($position.Branch -ne $state.branch) {
            Write-Host "   STOP: branch is '$($position.Branch)', the task is on '$($state.branch)'. Ask before continuing."
        } else {
            Write-Host "   Branch $($position.Branch) matches."
        }
        $since = @(Invoke-Git @('log', '--oneline', "$($state.revision)..HEAD"))
        if ($since.Count -gt 0 -and $since[0]) {
            Write-Host "   Commits since $($state.revision):"
            $since | ForEach-Object { Write-Host "     $_" }
        } else {
            Write-Host "   No commits since $($state.revision)."
        }

        $recorded = @(Get-CheckpointModifiedFiles (Join-Path $RepoRoot $state.checkpoint))
        $actual = @(Get-WorkingTreeFiles)
        Write-Host '5. Reconcile the checkpoint with git:'
        $unlisted = @($actual | Where-Object { $recorded -notcontains $_ })
        $missing = @($recorded | Where-Object { $actual -notcontains $_ })
        if ($unlisted.Count -gt 0) {
            Write-Host '   Changed in the working tree but not in the checkpoint (may be user changes: preserve, and ask before touching):'
            $unlisted | ForEach-Object { Write-Host "     $_" }
        }
        if ($missing.Count -gt 0) {
            Write-Host '   In the checkpoint but not changed in the working tree (committed since, or lost: check the commits above and the source):'
            $missing | ForEach-Object { Write-Host "     $_" }
        }
        if ($unlisted.Count -eq 0 -and $missing.Count -eq 0) {
            Write-Host '   Checkpoint modified files match the working tree.'
        }
        Write-Host "6. Load the $($state.domain) skill."
        Write-Host '7. Confirm the next step is within the recorded authorization, then continue.'
    }

    'validate' {
        $problems = @(Get-StateProblems (Read-State))
        if ($problems.Count -eq 0) {
            Write-Host 'Harness state is valid.'
            exit 0
        }
        $problems | ForEach-Object { Write-Host "PROBLEM: $_" }
        exit 1
    }
}
