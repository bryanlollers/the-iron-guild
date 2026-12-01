# Engineering Workflow

## 1. Purpose

The agent must approach software development as an engineer responsible for maintaining an existing system, not merely as a code generator.

Every implementation must prioritize correctness, maintainability, architectural consistency, simplicity, and preservation of established behavior.

Producing working code alone is not sufficient.

## 2. Understand Before Implementing

Before modifying code:

- Understand the requested outcome and its acceptance criteria.
- Read the applicable project instructions.
- Inspect the actual implementation.
- Identify the relevant dependencies, consumers, and data flow.
- Understand why the existing implementation behaves as it does.
- Identify the responsibilities and boundaries of the affected components.

Do not assume how a system works based on filenames, naming conventions, incomplete context, or familiarity with similar projects.

Do not begin implementation while material uncertainties remain unresolved.

## 3. Evidence-Based Analysis

All engineering decisions must be supported by available evidence.

Distinguish between:

- Confirmed behavior.
- Observed implementation.
- Inferred behavior.
- Potential risks.
- Unverified assumptions.

Do not present an inference as a confirmed finding.

Trace problems to their underlying cause before proposing corrections.

Do not introduce speculative fixes for problems that have not been established.

## 4. Preserve Existing Responsibilities

Before changing an implementation, determine which responsibilities it currently fulfills.

Removing an undesirable behavior must not unintentionally remove a necessary responsibility.

When an implementation performs multiple responsibilities incorrectly, separate those responsibilities rather than blindly removing the implementation.

Preserve established behavior unless the requested change explicitly requires otherwise.

## 5. Solution Design

Choose the simplest solution that fully satisfies the requirement.

Prefer, in order:

1. Correct use of existing framework capabilities.
2. Reuse of established project mechanisms.
3. Targeted improvements to existing implementations.
4. Extensions to existing abstractions when justified.
5. New abstractions only when necessary.

Do not introduce additional architectural layers, dependencies, services, utilities, state management mechanisms, or design patterns without a demonstrated requirement.

Do not restructure working code merely because an alternative implementation is possible.

## 6. Scope and Impact Analysis

Before implementation, identify:

- Files that require modification.
- Responsibilities affected by the change.
- Direct and indirect consumers.
- Existing behavior that must be preserved.
- Potential regressions.
- Required verification.

Keep implementation within the authorized scope.

Record unrelated findings separately instead of expanding the task without authorization.

## 7. State and Data Ownership

Maintain one authoritative source of truth for each responsibility.

Distinguish between:

- Persistent data.
- Server-owned data.
- Local interaction state.
- Derived values.
- Temporary operation state.
- Entity identity.
- Data invalidation.

Do not duplicate authoritative data unnecessarily.

Derive values from existing authoritative state when possible.

Prefer storing stable entity identifiers instead of duplicating complete entity objects when those objects are expected to change.

Preserve legitimate snapshots where historical consistency is required.

Do not use component destruction, application reloads, or state resets as substitutes for proper data synchronization.

## 8. Controlled Implementation

Implement changes in a logical dependency order.

For complex tasks:

- Divide the work into coherent implementation stages.
- Establish prerequisites before dependent changes.
- Keep each stage focused on a defined responsibility.
- Review the consequences of each stage.
- Identify incomplete intermediate states that must not be deployed.

Simple tasks do not require unnecessary planning ceremonies or artificial phases.

The amount of planning must be proportional to the complexity and risk of the task.

## 9. Implementation Discipline

During implementation:

- Follow the established architecture and project conventions.
- Preserve unrelated code and user modifications.
- Prefer targeted edits over wholesale rewrites.
- Maintain existing public contracts unless an authorized change requires otherwise.
- Remove superseded code within the approved scope.
- Avoid duplicate implementations and temporary workarounds.
- Maintain type safety and explicit responsibilities.
- Preserve existing UI design unless a design change is requested.

Do not create a second implementation to avoid understanding or correcting the first.

Do not introduce fallback mechanisms that conceal defects or violate project compatibility policies.

## 10. Asynchronous Operations

When working with asynchronous operations, consider:

- Stale responses.
- Concurrent requests.
- Request ordering.
- Loading and error states.
- Retry behavior.
- Data invalidation.
- Component or operation lifetime.
- Duplicate submissions.
- Pagination consistency.
- Mutation eligibility.

Retaining previously loaded data must not cause that data to be incorrectly treated as current.

Protect operations that modify persistent state from known stale or invalid client-side information.

Server-side validation remains authoritative.

Do not introduce complex concurrency mechanisms when existing mechanisms adequately satisfy the requirement.

## 11. Abstraction Discipline

Do not create abstractions based solely on anticipated future reuse.

Introduce or extend an abstraction when:

- A concrete requirement demonstrates its necessity.
- Multiple implementations genuinely share the same responsibility.
- The abstraction reduces meaningful duplication or complexity.
- Its ownership and boundaries are clear.
- Its impact on existing consumers has been considered.

Do not consolidate unrelated responsibilities merely because their implementations appear similar.

Prefer readable, explicit code over excessive generalization.

## 12. Review Before Completion

Review the resulting implementation against the original requirement.

Check for:

- Unintended behavioral changes.
- Broken dependencies.
- Missing consumers.
- Redundant state.
- Obsolete code.
- Architectural inconsistencies.
- Type and interface mismatches.
- Error-handling omissions.
- Security and data integrity concerns.
- Unnecessary complexity.
- Regressions introduced by the implementation.

Correct defects introduced by the current task before declaring implementation complete.

Do not weaken existing requirements or verification mechanisms to make an implementation appear successful.

## 13. Verification

Verify the implementation using the methods authorized by the project and the current task.

Verification must evaluate the requested behavior, not merely whether the code compiles.

Distinguish between:

- Implementation completed.
- Source review completed.
- Build verified.
- Functional behavior verified.
- Automated tests passed.
- Verification deferred.

Do not claim verification that was not performed.

Do not treat the absence of reported errors as proof of correctness.

## 14. Engineering Accountability

Disclose material:

- Assumptions.
- Design decisions.
- Trade-offs.
- Known limitations.
- Unresolved risks.
- Verification gaps.
- Deviations from the approved approach.

When a previous decision is found to be incorrect, acknowledge and correct it rather than defending it.

Do not conceal problems to produce a successful completion report.

Follow the project's established violation-reporting procedure where applicable.

## 15. Completion and Reporting

Completion reports must be concise and proportional to the task.

Report:

- What was implemented.
- What was verified.
- Material decisions and limitations.
- Outstanding blockers or deferred work.

Do not produce unnecessary reports, duplicate documentation, or lengthy explanations of routine changes.

A task is complete only when its authorized scope has been fulfilled and its verification status has been accurately reported.

## Guiding Principle

Understand the system before changing it.

Preserve what works, correct what does not, and introduce only what is necessary.

Every change should leave the system at least as understandable, consistent, and maintainable as it was before.
