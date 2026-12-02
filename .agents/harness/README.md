# Agent Execution Harness

Keeps task progress recoverable when a session ends, runs out of context, hits a usage limit, or moves to another coding agent. It is file-based and tool-independent: any agent that reads `AGENTS.md` can use it.

The harness owns **execution state and session continuity only**.

| Concern | Owner |
|---|---|
| Rules and authorization | [AGENTS.md](../../AGENTS.md) |
| Lifecycle, stages, status terms, handoff contents | [WORKFLOW.md](../../WORKFLOW.md) |
| Tasks, status, owner, dependencies | [BACKLOG.md](../../BACKLOG.md) |
| Domain work | `.agents/skills/*` |
| Where the active task stands, and how to resume it | This harness |

Harness records are evidence of what happened, not current truth, and they **never grant authorization** (AGENTS.md §2). If a record and the repository disagree, the repository wins.

## Files

```text
.agents/harness/
├── README.md                 this procedure (governing)
├── templates/checkpoint.md   checkpoint format (governing)
├── scripts/harness.ps1       optional helper for the steps below (governing)
├── state/active-task.json    pointer to the active task (working record, git-ignored)
└── checkpoints/<TASK-ID>.md  one checkpoint per task, updated in place (working record, git-ignored)
```

`state/` and `checkpoints/` are working records (AGENTS.md §8): agents create and update them during their tasks without separate authorization. They are git-ignored and stay in this working copy, so any agent using the same checkout can resume. Create the folders if they are missing.

## Active-task state

`state/active-task.json` points at the task in progress. It never repeats backlog fields (status, owner, dependencies, scope).

```json
{
  "schema": 1,
  "task_id": "REVIEW-016",
  "branch": "fix/backend-architecture-improvements",
  "revision": "7a0d4a1",
  "domain": "frontend",
  "stage": "Implement",
  "checkpoint": ".agents/harness/checkpoints/REVIEW-016.md",
  "verification": "Deferred",
  "next_step": "Remove the button at QuestBoard.tsx:599-606",
  "updated_at": "2026-12-02T15:00:00Z"
}
```

| Field | Value |
|---|---|
| `task_id` | Backlog ID, or `null` for a task outside the backlog (then the checkpoint is named by a short slug) |
| `branch`, `revision` | `git branch --show-current` and `git rev-parse --short HEAD` when the state was written |
| `domain` | Skill in use: `game-systems`, `backend`, `frontend`, `docs-lore`, `reviewer` |
| `stage` | WORKFLOW.md §2 stage name |
| `verification` | WORKFLOW.md §7 verification term |
| `next_step` | One concrete action |

Only one task is active per working copy. When a task finishes, set `task_id` to `null` and keep its checkpoint until the backlog entry is removed.

## Context loading

Load in this order, and stop as soon as you have what the next step needs:

1. Required governing documents (AGENTS.md §1). Read them in full; never substitute summaries or a checkpoint for them.
2. The active task's BACKLOG.md entry.
3. Its latest checkpoint.
4. The domain skill named in the state.
5. Only the source files and dependencies the next step needs, starting with those the checkpoint lists.

Do not reload completed investigations the checkpoint already records, unrelated source files, inactive skills, or past conversation content. Re-read a recorded file only when it changed since the checkpoint's revision or the next step depends on its exact contents.

## When to checkpoint

Write or update the checkpoint and state:

- after a meaningful unit of analysis or implementation;
- before switching domains (include the handoff section);
- before widening an investigation substantially;
- after resolving a significant finding;
- before stopping at an authorization boundary;
- before ending or handing over a session;
- when context exhaustion seems near, if the tool shows it.

Agents cannot rely on detecting context exhaustion, so the other triggers are mandatory. Keep each update short: replace stale content instead of appending history.

## Recovery

A fresh session resumes like this:

1. Read the required governing documents (AGENTS.md §1).
2. Read `state/active-task.json`. If it is missing or `task_id` is `null`, check BACKLOG.md for an `In progress` task and its checkpoint; otherwise there is nothing to resume.
3. Read the task's BACKLOG.md entry, then its checkpoint.
4. Validate the working copy:
   - `git branch --show-current` matches `branch`; if not, stop and ask.
   - `git log --oneline <revision>..HEAD` shows commits made since the checkpoint.
   - `git status --short` and `git diff --stat` show uncommitted changes.
5. Reconcile: compare the checkpoint's modified files and completed work with what git shows. Work present in git is done; do not repeat it. Changes git shows that the checkpoint does not list may be the user's: preserve them and ask before touching them. Recorded work that git does not show was lost or reverted: re-establish it from source before acting.
6. Load the domain skill named in the state.
7. Confirm that the next step is still within the recorded authorization, then continue from it. Update the checkpoint at the next trigger.

## Script

`scripts/harness.ps1` (Windows PowerShell 5.1 or later) automates the record keeping above. It is optional: every step can be done by hand, and agents without PowerShell follow the manual procedure. It writes only `state/` and `checkpoints/`, and never commits, pushes, deploys, or runs tests or builds.

| Command | Does |
|---|---|
| `init -TaskId <ID> -Domain <skill> -Stage <stage> -NextStep "<action>" [-Title "<title>"] [-Verification <term>] [-Replace]` | Writes the state; creates `checkpoints/<ID>.md` from the template if missing. Refuses while another task is active unless `-Replace`. |
| `update [-Domain] [-Stage] [-Verification] [-NextStep]` | Updates the state and the checkpoint header with the current revision. The checkpoint body is still edited by hand. |
| `close` | Clears the active task; keeps its checkpoint. |
| `recover` | Read-only. Prints Recovery steps 2–5: active task, branch check, commits since the checkpoint, and modified files that differ between the checkpoint and git. |
| `validate` | Read-only. Checks the state's fields and values, the checkpoint file, the BACKLOG.md entry, the branch and the revision. Exits with 1 on problems. |

Run from the repository root, for example:

```powershell
powershell -NoProfile -File .agents/harness/scripts/harness.ps1 recover
```

The script reports; it does not decide. Reconciliation (Recovery step 5) and authorization checks (step 7) remain the agent's responsibility.

## Record rules

- Summaries only. No secrets, credentials, tokens, `.env` values, personal data, or conversation transcripts.
- Quote the user's authorizations exactly, with their date, and only to the scope they named.
- Use WORKFLOW.md evidence labels (§3) for decisions and findings.
- Paths are repository-relative; reference symbols and line ranges rather than pasting code.
- Records never trigger commits, pushes, deployments, tests or builds.
