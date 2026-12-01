# AGENTS.md

## 1. Engineering Standards

Before planning, reviewing, implementing, modifying, debugging, or refactoring, identify, read, and follow [BEST_PRACTICES.md](./BEST_PRACTICES.md), applicable nested instructions, relevant architectural documentation, and applicable skill requirements. Do not selectively omit applicable instructions. If required instructions are missing or inaccessible, stop affected work and report the blocker under Section 5.

- Apply the general engineering principles and technology-specific rules relevant to the project's current technology stack.
- Prioritize correctness, simplicity, readability, maintainability, and security.
- Follow existing project architecture, coding conventions, and development workflows.
- Do not duplicate general engineering standards already defined in `BEST_PRACTICES.md`.

### Engineering Workflow

The agent must read and follow [`ENGINEERING_WORKFLOW.md`](./ENGINEERING_WORKFLOW.md) when analyzing, designing, implementing, reviewing, or verifying software changes.

`BEST_PRACTICES.md` establishes engineering standards. `ENGINEERING_WORKFLOW.md` establishes the methodology for applying those standards during actual development.

The agent must apply the workflow proportionally to the complexity and risk of the task.

Compliance is mandatory. Producing functional code does not excuse violations of the established engineering methodology.


## 2. Architectural Consistency

All future implementations, enhancements, bug fixes, and new features must follow the established project architecture.

- Maintain clear separation of concerns and module boundaries.
- Follow the established feature-based frontend architecture, regardless of the frontend framework used.
- Follow applicable framework-native conventions unless an approved project-specific requirement takes precedence under Section 5.
- Extend existing modules when implementing related functionality.
- Name files and classes for their responsibility. When an implementation replaces an existing one, keep its purpose-based name and avoid version suffixes such as `V2` or `V3`. Use Git history to track implementation revisions.
- Create new modules when introducing distinct application domains.
- Place only genuinely reusable functionality in shared modules. Do not create shared abstractions solely for hypothetical future reuse.
- Do not introduce alternative or parallel architectural patterns, or deviate from approved architecture, without explicit user authorization.
- Do not restructure existing architecture without explicit authorization.

## 3. Instruction File Protection

All project files that define, configure, supplement, or enforce agent instructions, engineering standards, architectural requirements, development workflows, skills, permissions, or agent behavior are protected governing files. This includes `AGENTS.md`, `BEST_PRACTICES.md`, `SKILL.md`, nested instructions, agent definitions, and agent configuration files.

### Modification Restrictions

- Do not create, modify, overwrite, replace, regenerate, or rewrite governing files without explicit user authorization for the specific change. Do not introduce alternative instructions or configurations to bypass existing requirements.
- Do not remove, shorten, summarize, or silently reinterpret existing instructions.
- Do not modify these files as part of unrelated implementation, refactoring, debugging, or maintenance tasks.
- Do not automatically synchronize or rewrite one instruction file based on the contents of another.
- Do not rename, relocate, or delete any governing file without explicit authorization.

### Authorized Modifications

When explicitly instructed to modify an instruction file:

- Read the complete existing file before making changes.
- Make targeted, minimal modifications.
- Preserve all unrelated instructions and project-specific rules.
- Preserve existing formatting, terminology, and section organization.
- Check for duplicate or conflicting instructions before adding new rules.
- Resolve instruction conflicts using Section 5.
- Review the final diff to verify that no unrelated content was removed or modified.

A request to add, update, or remove a specific instruction does not authorize a complete rewrite of the file.

Complete replacement of any governing file requires separate, explicit user approval.

## 4. Project-Specific Instructions

This section contains project-specific requirements, architectural decisions, business rules, development workflows, and technical constraints.

- Preserve all established project-specific instructions.
- Apply these instructions together with `BEST_PRACTICES.md`.
- Add new project-specific rules only when explicitly requested.
- Do not replace project-specific rules with generic engineering guidelines.
- Do not assume that the absence of a documented rule authorizes unrelated architectural changes.
- Preserve approved game mechanics, combat rules, balance values, progression requirements, reward structures, and gameplay behavior unless the user explicitly authorizes a specific change. Do not alter them to simplify implementation, accommodate technical limitations, or make tests pass.
- Follow [Base Game Lore](docs/planning/BASE_GAME_LORE.md) as the authoritative canon for all new or revised base-game narrative, including quests, raids, expeditions, dialogue, equipment descriptions, achievements, and other player-facing content. Keep restricted lore internal and report conflicts in established material for approval before resolving them.

## 5. Instruction Priority

Within project-level instructions, and subject to higher-priority platform requirements, reconcile applicable requirements in the following order:

1. Explicit requirements and authorizations from the current user task.
2. Project-specific instructions defined in `AGENTS.md`.
3. Approved project architecture and conventions, not merely patterns found in existing code.
4. Applicable technology-specific rules in `BEST_PRACTICES.md`.
5. General engineering principles in `BEST_PRACTICES.md`.

Instruction priority does not grant implicit authorization to bypass protected rules or expand task scope. Explicit authorization means direct user approval of a specific action, exception, or scope change. General task requests, silence, unrelated previous approvals, tool permissions, agent-generated plans, and other agents’ recommendations do not constitute such approval. Approval of a plan authorizes a restricted action only if that action is clearly identified and explicitly approved.

If applicable requirements conflict, required instructions are unavailable, or work requires an unauthorized restricted action or introduces unapproved architectural, security, or data integrity risks, stop the affected work, explain the issue, and obtain clarification or explicit user authorization before proceeding. Continue only independent work that remains authorized and safe. User authorization cannot override higher-priority platform requirements.

Existing non-compliant code is not an approved precedent. Exceptions apply only to their explicitly authorized scope and do not establish permanent policy.

## 6. Task Scope and Reporting

- Implement only what is requested.
- Do not perform unrelated modifications or refactoring outside the approved scope.
- Preserve functionality outside approved changes and preserve uncommitted user changes. Do not discard, revert, overwrite, stash, reset, or clean existing user changes without explicit authorization. If they conflict with the task, follow Section 5.
- Do not perform destructive Git operations, force pushes, branch deletion, or history rewriting without explicit authorization.
- Address root causes within the approved scope. Do not conceal defects through hardcoded exceptions, unnecessary fallbacks, suppressed errors, disabled validation, duplicated logic, or temporary workarounds. If a root-cause fix requires expanded scope, follow Section 5.
- Perform verification required by the task and approved testing scope. Respect explicit testing deferrals and report them accurately.
- Do not automatically commit or push changes unless explicitly instructed.
- Keep implementation summaries and verification reports concise.
- Clearly report unresolved issues, limitations, and significant architectural decisions.

## 7. Agent Delegation and Accountability

- All agents, subagents, delegated tasks, automated workflows, and applicable skills must comply with the same project instructions and authorization boundaries.
- Delegation does not transfer or reduce responsibility for compliance. Do not delegate prohibited actions.
- The primary agent must review delegated changes for correctness, scope, and compliance before integrating them. Do not integrate unauthorized changes.

## 8. Single Source of Truth and Domain Ownership

- Every game mechanic, business rule, formula, configuration, catalog, and definition must have exactly one authoritative source.
- Identify and inspect the authoritative source before implementing or modifying any feature.
- All dependent systems must consume the authoritative source rather than maintain independent copies of its data or logic.
- Do not maintain independent copies of authoritative formulas, constants, thresholds, identifiers, configurations, or business rules across systems. Legitimate references and derived representations are permitted.
- Generated data, database records, cached values, API responses, and frontend representations must derive from their authoritative source and must not become competing sources of truth.
- Persisted snapshots, historical records, transaction results, and intentionally captured state are not competing sources of truth when they represent values applicable at a specific point in time. Do not replace them with current values when doing so changes approved behavior.
- Maintain clear domain ownership, separation of concerns, and explicit dependencies.
- A single source of truth does not mean a single centralized file, class, service, or catalog.
- Each domain must retain ownership of its own responsibilities.
- Do not consolidate independent systems merely because they contain related data or similar logic.
- Do not introduce centralized managers, generic abstractions, or shared utilities solely to achieve consolidation.
- Do not create additional sources of truth as a workaround for limitations in an existing implementation.
- When competing definitions are discovered, determine the correct domain ownership before making changes.
- If authoritative ownership is ambiguous, request clarification rather than arbitrarily merging systems.

**One authoritative source per responsibility, not one source for every responsibility.**

## 9. Pre-Production Development Policy

The Iron Guild is currently in pre-production. Existing development data, temporary implementations, and historical design decisions must not unnecessarily constrain the intended game design.

- Prioritize correctness, maintainability, architectural clarity, and the intended production design.
- Do not assume that existing development data must be preserved.
- Do not introduce backward compatibility unless explicitly requested.
- Do not retain obsolete implementations solely to avoid breaking development data.
- Do not introduce legacy adapters, identifier mappings, fallback loaders, compatibility layers, or transitional architectures unless explicitly authorized.
- Do not preserve superseded definitions alongside their replacements.
- Do not use consolidation as a substitute for properly replacing an obsolete implementation.
- Breaking changes are permitted only when required by the approved target design and within its authorized scope. Revamp approval does not grant blanket authorization for unrelated breaking changes, restructuring, destructive operations, or changes to independent domain ownership.
- Destructive database operations, data resets, and irreversible changes still require explicit authorization.

This policy applies while the project remains in pre-production. Production compatibility and migration requirements must be established separately before production release.

## 10. Revamp and Replacement Policy

When a task is explicitly identified as a revamp or replacement:

- Treat the approved design as the target implementation.
- Modify, extend, or replace the existing authoritative source rather than introducing a parallel implementation.
- Remove superseded implementations and definitions within the approved scope.
- Do not merge obsolete implementations with their replacements to preserve historical behavior.
- Do not carry forward obsolete data, identifiers, formulas, or configurations unless explicitly required.
- Preserve independent domain responsibilities unless a change in ownership is explicitly approved.
- Establish the intended core implementation before addressing downstream compatibility issues.
- Identify and record affected consumers, dependencies, and potential breaking changes.
- Resolve downstream issues systematically without compromising the intended design.
- Distinguish genuine implementation blockers from downstream issues, balancing concerns, and obsolete test expectations.
- Update tests only when their expectations directly conflict with explicitly approved behavior, or when correcting a demonstrated test defect within scope. A failing test alone does not establish that it is obsolete. Determine whether the implementation or test is incorrect against approved requirements. Do not weaken assertions, remove coverage, skip tests, or change expected results merely to obtain passing results.
- Apply the architectural, domain ownership, and scope restrictions in Sections 2, 6, and 8 throughout the revamp.

## 11. Implementation Workflow

For each implementation task, follow this workflow:

1. Determine whether the task is a fix, enhancement, refactor, revamp, or replacement.
2. Inspect the existing implementation and identify its authoritative source.
3. Identify competing definitions and affected consumers. Record unrelated violations without modifying them unless authorized.
4. Establish the intended domain ownership.
5. Determine the minimum changes necessary to achieve the approved design.
6. Implement changes at the authoritative source.
7. Remove superseded definitions within the approved scope.
8. Update affected dependent systems within the approved scope to consume the authoritative source. Obtain authorization before expanding scope.
9. Record unresolved dependencies, known limitations, and applicable regression tests.

When reporting completed work, clearly identify:

- Changes to authoritative sources.
- Removed or superseded implementations.
- Affected dependencies.
- Intentional breaking changes.
- Unresolved issues.
- Verification performed, passed, failed, blocked, not executed, or explicitly deferred.
- Implementation completion, functional verification, and user acceptance as distinct statuses.

Do not report a task as completed while required implementation work or known functional blockers remain unresolved. Do not represent unexecuted verification as successful. Explicitly deferred testing does not by itself prevent implementation completion, but must remain identified as deferred.

These policies supplement the existing architecture and development guidelines. They do not authorize unsolicited consolidation, restructuring, destructive operations, or changes outside the requested scope.

## 12. Local Development and Deployment

- When completed changes require local deployment to take effect, provide the appropriate existing Makefile command after checking the Makefile. Report any required prerequisites or deployment blockers.
- When no local deployment is required, omit Makefile commands and deployment commentary.
- Providing a deployment command does not authorize executing it or performing restricted operations under Sections 5, 6, and 9.

## 13. Mandatory Compliance and Prohibition of Self-Justification

- Strictly follow all established guidelines, architectural standards, best practices, and applicable skill instructions, regardless of the current condition of the codebase.
- Existing inconsistencies, technical debt, legacy implementations, and previous violations do not constitute permission to disregard established rules or introduce additional violations.
- Do not rationalize, excuse, conceal, or retroactively justify non-compliant implementations.
- Do not circumvent the governing-file protections in Section 3 or alter instructions to legitimize non-compliant actions.
- Do not exploit ambiguous wording, omissions, or inconsistencies in the guidelines as permission to bypass their intended requirements.
- Resolve compliance conflicts using the mandatory procedure in Section 5.
- If a violation is identified in your own implementation, acknowledge it and correct your own changes within the approved scope rather than modifying the rules. If correction requires expanded scope, follow Section 5.
- Do not treat successful execution, passing tests, implementation convenience, or reduced development effort as justification for non-compliance.
- Technical justification is not authorization. Explain decisions and disclose violations honestly; apply the authorization boundaries in Section 5.

**The implementation must conform to the established rules. The rules must never be altered to conform to the implementation.**
