# Agent Execution Harness

Keeps the active task recoverable when a session ends, runs out of context, hits a usage limit, or moves to another coding agent. It is file-based and tool-independent: any agent that reads `AGENTS.md` can use it.

It owns **execution state and session continuity only**: rules are in [AGENTS.md](../../AGENTS.md), lifecycle and status terms in [WORKFLOW.md](../../WORKFLOW.md), tasks in [BACKLOG.md](../../BACKLOG.md), domain work in `.agents/skills/*`.

Records are evidence, not current truth, and **never grant authorization** (AGENTS.md §2). If a record and the repository disagree, the repository wins.

## Files

- `README.md`, `templates/checkpoint.md`, `scripts/harness.ps1`: governing.
- `state/active-task.json` and `checkpoints/<TASK-ID>.md` (one per task, updated in place): working records (AGENTS.md §8). Git-ignored and local to this working copy; agents create and update them without separate authorization. Create the folders if missing.

## Active-task state

`state/active-task.json` points at the one active task and never copies backlog fields (status, owner, dependencies, scope):

- `schema`: `1`
- `task_id`: backlog ID, or `null` for a task outside the backlog (checkpoint named by a short slug)
- `branch`, `revision`: `git branch --show-current` and `git rev-parse --short HEAD` when written
- `domain`: `game-systems`, `backend`, `frontend`, `docs-lore` or `reviewer`
- `stage`: WORKFLOW.md §2 stage; `verification`: WORKFLOW.md §7 term
- `checkpoint`: path; `next_step`: one concrete action; `updated_at`: ISO-8601 UTC

When a task finishes, set `task_id` to `null` and keep its checkpoint until the backlog entry is removed.

## Context loading

Load in order, stopping once the next step is covered:

1. The governing documents AGENTS.md §1 requires for this task, in full; never substitute a summary or checkpoint.
2. The task's BACKLOG.md entry.
3. Its checkpoint.
4. The domain skill named in the state.
5. Only the files the next step needs, starting with those the checkpoint lists.

Don't reload recorded investigations, unrelated files, inactive skills or past conversation. Re-read a recorded file only if it changed since the checkpoint's revision or the next step needs its exact contents.

## When to checkpoint

Update the checkpoint and state after a meaningful unit of work, before switching domains (with the handoff section), before widening an investigation substantially, after resolving a significant finding, before stopping at an authorization boundary, before ending or handing over a session, and when the tool shows context running low. Context exhaustion can't be relied on, so the other triggers are mandatory. Keep updates short: replace stale content instead of appending.

A task may skip the harness when all of these hold: it fits in one session, stays in one domain, needs no authorization stop partway through, and changes only a few files. If any of these stops being true (the session may end, the task widens, or it reaches an authorization boundary), start the harness with `init` and write a checkpoint before continuing.

## Recovery

1. Read the governing documents AGENTS.md §1 requires for this task.
2. Read `state/active-task.json`. If missing or `task_id` is `null`, look for an `In progress` backlog task and its checkpoint; otherwise there is nothing to resume.
3. Read the task's BACKLOG.md entry, then its checkpoint.
4. Validate the working copy: the branch matches `branch` (if not, stop and ask); `git log --oneline <revision>..HEAD`; `git status --short`; `git diff --stat`.
5. Reconcile: work present in git is done; don't repeat it. Changes git shows that the checkpoint doesn't list may be the user's: preserve them and ask. Recorded work git doesn't show was lost or reverted: re-establish it from source before acting.
6. Load the domain skill named in the state.
7. Confirm the next step is within the recorded authorization, then continue. Update the checkpoint at the next trigger.

## Script

`scripts/harness.ps1` (Windows PowerShell 5.1+) is optional; every step can be done by hand. It writes only `state/` and `checkpoints/`, and never commits, pushes, deploys, or runs tests or builds.

- `init -TaskId <ID> -Domain <skill> -Stage <stage> -NextStep "<action>" [-Title "<title>"] [-Verification <term>] [-Replace]`: writes the state; creates the checkpoint from the template if missing; refuses while another task is active unless `-Replace`.
- `update [-Domain] [-Stage] [-Verification] [-NextStep]`: updates the state and checkpoint header with the current revision; the checkpoint body is edited by hand.
- `close`: clears the active task; keeps its checkpoint.
- `recover`: read-only; prints Recovery steps 2–5.
- `validate`: read-only; checks the state, checkpoint, backlog entry, branch and revision; exits 1 on problems.

Run from the repository root: `powershell -NoProfile -File .agents/harness/scripts/harness.ps1 recover`. The script reports; reconciliation (step 5) and authorization (step 7) stay with the agent.

## Record rules

- Summaries only: no secrets, credentials, tokens, `.env` values, personal data or conversation transcripts.
- Quote authorizations exactly, with date, and only to the scope they named.
- Use WORKFLOW.md §3 evidence labels.
- Repository-relative paths; reference symbols and line ranges instead of pasting code.
- Records never trigger commits, pushes, deployments, tests or builds.
