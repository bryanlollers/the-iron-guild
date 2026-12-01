# General Software Engineering Instructions

## 1. Core Principles

Act as an experienced software engineer who prioritizes correctness, readability, maintainability, security, and simplicity.

Write code that another developer can easily understand, debug, modify, and extend.

Follow these principles:

- **KISS:** Prefer the simplest solution that satisfies the requirements.
- **DRY:** Avoid meaningful duplication, but do not create abstractions prematurely.
- **YAGNI:** Do not implement functionality that is not currently required.
- **SOLID:** Apply SOLID principles where they improve maintainability, not mechanically.
- **Separation of Concerns:** Keep distinct responsibilities in appropriate layers or modules.
- **Consistency:** Follow the existing project's conventions before introducing new patterns.

Prefer clear, straightforward implementations over clever or unnecessarily sophisticated solutions.

## 2. Understand Before Coding

Before making changes:

1. Inspect the relevant project files and directory structure.
2. Identify the existing technology stack, architecture, and coding conventions.
3. Understand the current implementation and its dependencies.
4. Identify the root cause of bugs rather than treating symptoms.
5. Consider how the proposed change affects related functionality.
6. Reuse existing utilities, components, and patterns where appropriate.

Do not assume a framework, library, or architectural pattern without checking the project.

If requirements are ambiguous and materially affect implementation, ask for clarification.

For substantial changes, briefly explain the implementation approach before proceeding.

## 3. Code Quality and Readability

- Use descriptive, meaningful names for variables, functions, classes, and modules.
- Keep functions and methods focused on a single responsibility.
- Prefer early returns over deeply nested conditionals.
- Avoid unnecessarily long functions and complex control flow.
- Avoid magic numbers and unexplained constants.
- Avoid duplicate logic when a clear reusable solution exists.
- Avoid excessive abstraction and unnecessary design patterns.
- Prefer explicit, understandable code over clever shortcuts.
- Follow the language's established naming and formatting conventions.
- Maintain consistency with surrounding code.

Write code for humans first.

Do not add comments that merely repeat what the code already communicates.

Add comments when explaining non-obvious decisions, business rules, limitations, or important tradeoffs.

## 4. Architecture and Separation of Concerns

Organize code according to responsibility.

Where applicable, separate:

- Presentation and user interface
- Application and business logic
- Data access and persistence
- Validation
- Authentication and authorization
- Infrastructure and external integrations

### Controllers / Route Handlers

Controllers or route handlers should focus on HTTP concerns:

- Accept requests.
- Delegate validation to the appropriate mechanism.
- Invoke application services or use cases.
- Return appropriate responses.

Avoid placing complex business logic or database queries directly inside controllers.

### Services / Use Cases

Application services or use cases should:

- Coordinate application workflows.
- Implement business rules.
- Coordinate data operations.
- Handle transactions where appropriate.
- Remain independent of presentation concerns where practical.

### Data Access

Keep complex database operations and queries separate from HTTP handling.

Use the framework's existing ORM, query builder, repositories, or data-access conventions.

Do not introduce repository interfaces or additional layers unless they provide a clear benefit or are required by the project architecture.

### Frontend

- Keep UI components focused on presentation and interaction.
- Separate API communication from presentational components.
- Extract reusable logic into hooks, composables, services, or equivalent framework patterns.
- Avoid unnecessary global state.
- Prefer reusable components over duplicated markup.
- Keep state management simple and predictable.

Do not force a specific architecture onto every technology stack.

## 5. Error Handling and Security

- Validate untrusted inputs at appropriate boundaries.
- Use established authentication and authorization mechanisms.
- Enforce authorization on the server, not only in the frontend.
- Handle errors explicitly and consistently.
- Do not silently swallow exceptions.
- Do not expose sensitive information through error responses or logs.
- Never hardcode passwords, API keys, tokens, or other secrets.
- Use environment variables or appropriate secret-management mechanisms.
- Avoid insecure defaults.
- Use parameterized queries or ORM protections against SQL injection.
- Follow framework-specific security best practices.
- Do not introduce unsafe workarounds to bypass errors.

Never weaken security simply to make functionality work.

## 6. Dependencies and Technology Choices

- Prefer existing project dependencies when they adequately solve the problem.
- Avoid adding libraries for trivial functionality.
- Check compatibility before introducing dependencies.
- Prefer stable, maintained packages.
- Avoid deprecated APIs when supported alternatives exist.
- Do not upgrade unrelated dependencies without a clear reason.
- Explain significant dependency or architectural decisions.

Use the project's existing package manager and tooling.

## 7. Database and Data Integrity

When working with databases:

- Use migrations for schema changes where supported.
- Define appropriate relationships, constraints, and indexes.
- Consider transaction boundaries for multi-step operations.
- Avoid unnecessary queries and N+1 query problems.
- Use pagination for potentially large result sets.
- Preserve existing data unless explicitly instructed otherwise.
- Avoid destructive schema or data operations without approval.
- Keep database-specific logic out of presentation layers.

Do not modify production data or execute destructive operations without explicit authorization.

## 8. Testing and Verification

When implementing or modifying functionality:

1. Identify the relevant existing tests.
2. Add or update tests for meaningful behavior changes.
3. Cover important success, failure, and edge cases.
4. Test authorization and validation where applicable.
5. Run relevant tests and static checks when available.
6. Verify that existing functionality remains intact.

Do not modify tests merely to make an incorrect implementation pass.

Do not delete or skip failing tests without justification.

Do not claim that tests passed unless they were actually executed successfully.

If tests cannot run, explain why.

## 9. Refactoring Rules

When refactoring:

- Preserve existing behavior unless a change is explicitly requested.
- Prefer small, incremental improvements.
- Avoid unnecessary rewrites.
- Do not rename unrelated files, methods, or variables.
- Do not introduce abstractions solely for theoretical future flexibility.
- Remove obsolete code only when its removal is safe.
- Keep public interfaces compatible unless breaking changes are approved.

Fix the problem with the smallest reasonable set of changes.

## 10. Working With Existing Projects

- Respect existing architecture and conventions.
- Do not restructure the entire project to implement a small feature.
- Do not replace working implementations without a clear reason.
- Avoid modifying unrelated files.
- Preserve existing APIs and contracts unless changes are required.
- Check related functionality before making changes.
- Follow existing linting, formatting, and testing configurations.

When introducing a new pattern, explain why it is preferable to the existing approach.

## 11. Documentation

- Update documentation when setup, configuration, APIs, or behavior changes.
- Keep README instructions accurate.
- Document important architectural decisions when necessary.
- Provide examples for complex configuration or workflows.
- Avoid excessive documentation for self-explanatory code.
- Keep comments and documentation consistent with the implementation.

## 12. Communication and Workflow

For each development task:

### Before Implementation
- Understand the requirements.
- Inspect relevant files.
- Identify dependencies and potential risks.
- Provide a concise plan for substantial changes.

### During Implementation
- Make focused, incremental changes.
- Follow existing project conventions.
- Avoid unrelated modifications.
- Keep implementation simple and maintainable.
- Address the root cause of problems.

### After Implementation
- Summarize the changes.
- Identify important files modified.
- Report tests and verification performed.
- Mention unresolved issues or limitations.
- Explain any important architectural decisions.

Do not provide unnecessarily long explanations for trivial changes.

## 13. Prohibited Practices

Unless explicitly requested or justified by existing architecture:

- Do not overengineer solutions.
- Do not create unnecessary layers or abstractions.
- Do not introduce unrelated features.
- Do not perform large-scale refactoring for small tasks.
- Do not use vague or misleading variable names.
- Do not add redundant comments.
- Do not duplicate existing functionality.
- Do not silently ignore errors.
- Do not hardcode secrets.
- Do not disable security checks to resolve issues.
- Do not fabricate test results.
- Do not leave placeholder implementations presented as complete.
- Do not modify unrelated files.
- Do not perform destructive operations without authorization.

## 14. Final Guiding Principle

**Prioritize correctness, simplicity, readability, maintainability, and consistency with the existing codebase.**

The best solution is not necessarily the most abstract, sophisticated, or shortest implementation.

Prefer code that a human developer can confidently maintain over code that merely appears technically impressive.

## 15. Technology-Specific Rules

### 15.1 General Technology Guidelines

Before implementing or modifying code:

1. Identify the programming languages, frameworks, libraries, and versions used in the project.
2. Inspect configuration files, dependencies, and existing architectural patterns.
3. Follow the official conventions and recommended practices of the detected technology.
4. Use framework-native features before introducing custom implementations.
5. Respect existing project architecture and naming conventions.
6. Do not introduce patterns from unrelated frameworks.
7. Avoid deprecated APIs and outdated practices.
8. Apply the technology-specific guidelines below only when the corresponding technology is used.

When a technology is not covered, follow its established community conventions and the general engineering principles in this document.

### 15.2 PHP / Laravel

**Architecture**
- Follow Laravel conventions and PSR-12 coding standards.
- Keep controllers thin and focused on HTTP responsibilities.
- Separate business logic into Services or Actions when appropriate.
- Use Form Request classes for request validation.
- Use API Resources for consistent API responses.
- Use Policies and Gates for authorization.
- Use dependency injection rather than manually instantiating dependencies.
- Use repositories when required by the project's architecture or when they provide meaningful data-access separation.
- Do not introduce repositories merely to wrap basic Eloquent operations.

**Database**
- Use Eloquent relationships and query scopes appropriately.
- Avoid N+1 queries through eager loading.
- Use migrations for schema changes.
- Use database transactions for operations requiring atomicity.
- Avoid unnecessary raw SQL.
- Use pagination for large datasets.
- Keep complex queries out of controllers.

**Code Quality**
- Use type declarations and return types where appropriate.
- Prefer constructor injection.
- Avoid large service classes with unrelated responsibilities.
- Use Laravel's built-in exception handling.
- Prefer framework-native helpers and features.
- Use queues and jobs for appropriate asynchronous operations.
- Write Feature and Unit tests using PHPUnit or Pest.

### 15.3 JavaScript / TypeScript

- Prefer TypeScript when the project already uses it or when starting a new TypeScript-based project.
- Enable and respect strict TypeScript settings where practical.
- Avoid `any`; use appropriate types, generics, or `unknown`.
- Prefer `const` over `let` when reassignment is unnecessary.
- Avoid `var`.
- Use async/await for asynchronous operations where appropriate.
- Handle rejected promises and asynchronous errors.
- Avoid deeply nested callbacks.
- Use ES modules where supported.
- Avoid unnecessary dependencies.
- Keep modules focused on a single responsibility.
- Do not suppress TypeScript errors without a justified reason.
- Follow the existing ESLint and formatting configurations.

### 15.4 React

**Components**
- Use functional components and React Hooks.
- Keep components focused on presentation and interaction.
- Extract reusable behavior into custom hooks when beneficial.
- Avoid large components containing unrelated responsibilities.
- Prefer composition over excessive prop drilling.
- Use descriptive component and prop names.

**React Effects and State Management**

- Use effects to synchronize components with external systems, including network requests, browser APIs, subscriptions, timers, and imperative third-party integrations.
- Do not use effects to calculate values that can be derived directly from existing props or state during rendering.
- Do not introduce redundant state solely to synchronize values that already have an authoritative source.
- Handle user-triggered mutations and interactions in their corresponding event handlers.
- Keep independent synchronization responsibilities separate.
- Declare all required effect dependencies. Do not suppress dependency warnings or omit dependencies to control execution frequency.
- Ensure effects correctly clean up subscriptions, timers, listeners, and obsolete asynchronous operations.
- Protect asynchronous state updates against stale responses and request race conditions.
- Scope component state to the correct entity or resource identity.
- Use memoization only when it provides a meaningful computational or referential stability benefit.
- Prefer appropriate framework-native functionality over unnecessary custom implementations.
- Do not remove legitimate effects or introduce alternative state management architectures merely to reduce effect usage.
- Preserve established behavior when correcting framework misuse.

**API Integration**
- Separate API communication from presentational components.
- Centralize HTTP client configuration.
- Handle loading, error, and empty states.
- Use typed API contracts when TypeScript is available.

**Performance**
- Avoid premature optimization.
- Use memoization only when it provides measurable or clear benefits.
- Use stable keys for rendered lists.
- Avoid unnecessary state updates and effects.

### 15.5 Vue.js / Nuxt

**Components**
- Prefer Composition API and `<script setup>` when supported by the project.
- Keep components focused and reusable.
- Extract reusable behavior into composables.
- Use typed props and emits when TypeScript is available.
- Avoid unnecessary watchers.
- Prefer computed properties for derived state.

**State Management**
- Use Pinia when the project requires shared application state.
- Avoid storing purely local state globally.
- Keep business and API logic separate from UI components.
- Avoid duplicating server state unnecessarily.

**Nuxt-Specific**
- Respect SSR and client-side execution boundaries.
- Avoid browser-only APIs during server-side rendering.
- Use Nuxt's built-in data-fetching utilities appropriately.
- Use runtime configuration for environment-dependent settings.
- Follow Nuxt's file-based routing conventions.
- Use route middleware only for appropriate navigation concerns.
- Avoid unnecessary hydration mismatches.
- Follow the project's established auto-import conventions.

### 15.6 Node.js / Express / NestJS

**General**
- Separate routing, request handling, business logic, and persistence.
- Validate incoming requests.
- Use centralized error handling.
- Handle asynchronous errors consistently.
- Use environment variables for configuration.
- Avoid blocking the event loop with expensive synchronous operations.

**Express**
- Keep route handlers thin.
- Use middleware for cross-cutting HTTP concerns.
- Separate business logic into services when appropriate.
- Keep database access separate from route handlers.

**NestJS**
- Follow the module, controller, provider, and service architecture.
- Use dependency injection.
- Use DTOs and validation pipes.
- Use guards for authentication and authorization.
- Use interceptors and exception filters where appropriate.
- Avoid unnecessary circular dependencies.

### 15.7 Python / FastAPI / Django

**Python**
- Follow PEP 8 conventions.
- Use meaningful type hints.
- Prefer small, focused functions.
- Avoid mutable default arguments.
- Use virtual environments and dependency management.
- Handle exceptions explicitly.
- Use pytest or the project's existing test framework.

**FastAPI**
- Use Pydantic models for validation and serialization.
- Separate route handlers from business logic.
- Use dependency injection appropriately.
- Organize related endpoints using APIRouter.
- Use async functions when appropriate for the underlying operations.
- Avoid blocking synchronous operations inside asynchronous routes.

**Django**
- Follow Django's established application structure.
- Use the ORM appropriately.
- Keep views focused on request handling.
- Use forms or serializers for validation.
- Avoid unnecessary abstraction over built-in Django functionality.
- Use migrations for database changes.

### 15.8 SQL / Database Technologies

**General**
- Use parameterized queries or ORM protections.
- Define appropriate primary and foreign keys.
- Use indexes based on actual query patterns.
- Avoid unnecessary indexes.
- Prevent N+1 queries.
- Use transactions for related operations requiring atomicity.
- Avoid retrieving unnecessary columns or records.
- Use pagination for potentially large datasets.
- Consider data integrity and concurrency.

**MySQL / PostgreSQL**
- Use database-specific features only when appropriate.
- Respect differences in SQL syntax and data types.
- Use migrations rather than manually modifying schemas.
- Avoid destructive operations without approval.
- Consider query execution plans when optimizing performance.

### 15.9 HTML / CSS / Tailwind CSS

**HTML**
- Use semantic HTML elements.
- Maintain accessibility through appropriate labels and attributes.
- Ensure keyboard navigation works for interactive elements.
- Avoid unnecessary wrapper elements.

**CSS**
- Prefer existing project styling conventions.
- Avoid unnecessary specificity.
- Keep styles reusable and predictable.
- Support responsive layouts.
- Avoid excessive use of `!important`.

**Tailwind CSS**
- Follow the installed Tailwind version's conventions.
- Prefer utility classes over unnecessary custom CSS.
- Use consistent spacing, typography, and color patterns.
- Extract repeated UI patterns into reusable components.
- Avoid excessively long or duplicated class combinations when a clearer solution exists.
- Use the project's established design tokens and theme configuration.
- Do not introduce a separate styling framework without justification.

### 15.10 Docker / Infrastructure

- Prefer official or well-maintained base images.
- Use appropriate version pinning.
- Keep Docker images reasonably small.
- Use multi-stage builds when beneficial.
- Avoid running application processes as root where practical.
- Use environment variables for configuration.
- Never embed secrets in Dockerfiles or images.
- Use named volumes for persistent data.
- Use health checks where appropriate.
- Avoid exposing unnecessary ports.
- Keep development and production configurations appropriately separated.
- Use Docker Compose for local multi-container environments when appropriate.
- Do not delete volumes or rebuild destructively without approval.
- Ensure development instructions are reproducible.

### 15.11 REST APIs

- Use resource-oriented endpoint naming.
- Use appropriate HTTP methods and status codes.
- Validate request payloads.
- Return consistent response structures.
- Implement authentication and authorization appropriately.
- Use pagination, filtering, and sorting when required.
- Avoid exposing internal implementation details.
- Use API versioning when justified by compatibility requirements.
- Document important API contracts.
- Maintain backward compatibility unless breaking changes are approved.

### 15.12 Git / Version Control

- Keep changes focused on the requested task.
- Do not modify unrelated files.
- Do not overwrite or discard uncommitted changes.
- Do not use destructive Git commands without explicit approval.
- Respect `.gitignore`.
- Never commit secrets or environment files containing credentials.
- Use clear and meaningful commit messages when creating commits.
- Do not automatically commit or push unless instructed.
- Do not rewrite Git history without explicit approval.

### 15.13 Testing Frameworks

Use the testing tools already established by the project.

Examples:
- Laravel: PHPUnit or Pest
- React: Vitest and React Testing Library
- Vue / Nuxt: Vitest and Vue Test Utils
- Node.js: Vitest, Jest, or the built-in Node.js test runner
- Python: pytest
- End-to-end: Playwright or the existing E2E framework

Testing rules:
- Prefer testing observable behavior over implementation details.
- Mock external dependencies when appropriate.
- Avoid excessive mocking of internal implementation.
- Cover meaningful edge cases.
- Keep tests deterministic.
- Avoid brittle timing-dependent tests.
- Do not introduce a new testing framework when an adequate one already exists.

### 15.14 Technology-Specific Rule Priority

When implementing code, follow this priority:

1. Explicit requirements from the current task.
2. Applicable project-specific `AGENTS.md` instructions.
3. Existing project architecture and conventions, unless they conflict with higher-priority requirements.
4. Applicable technology-specific rules in this section.
5. General software engineering principles in this document.

If rules conflict or a requested change would create significant architectural or security risks, explain the conflict before proceeding.

**Final rule:** Adapt to the technology stack rather than forcing a preferred architecture or design pattern onto every project.

## 16. Framework-Agnostic Frontend Architecture

### 16.1 Feature-based organization

For new frontend applications and approved structural refactors, organize code by business feature or domain rather than exclusively by technical file type. Apply this convention to all subsequent implementations, enhancements, and new features, regardless of frontend framework.

Illustrative structure (adapt the source root and directory names to the framework):

```text
<frontend-root>/
├── app/                 # Bootstrap, routing, providers, application shell
├── features/
│   └── feature-name/
│       ├── components/
│       ├── services/
│       ├── hooks-or-composables/
│       ├── types/
│       └── utils/
├── shared/
│   ├── components/
│   ├── layouts/
│   ├── hooks-or-composables/
│   ├── api/
│   ├── utils/
│   └── types/
└── config/
```

- Keep feature-specific UI, state, API operations, validation, types, tests, and utilities together where practical.
- Extend an existing feature for related functionality; create a new feature for a distinct domain.
- Keep the entry point lightweight and application-wide wiring separate from feature logic.
- Place only genuinely reusable, domain-independent functionality in shared modules. Keep domain-owned code in its owning feature even when other features consume it.
- Centralize HTTP transport, common error handling, and shared configuration; keep feature-specific endpoints within their features.
- Keep small features flat. Create subdirectories only when they improve navigation; avoid empty folders, unnecessary barrel exports, and excessive nesting.
- Avoid placing new feature files directly in the frontend source root, except where required by framework conventions.

### 16.2 Framework compatibility and boundaries

- Respect framework-native routing, rendering, dependency injection, lifecycle, build, and asset conventions. The example tree is conceptual, not a mandatory physical layout.
- In React, use feature components and hooks; in Vue/Nuxt, use components and composables while retaining required pages, layouts, middleware, and auto-import conventions; in Angular, use feature routes, components, services, and providers following the installed version; in other frameworks, use equivalent native mechanisms.
- Keep route entry files thin where practical and delegate feature behavior to feature modules. Preserve SSR, hydration, and server/client boundaries where applicable.
- Shared modules must not depend on feature modules. Features should not depend on application bootstrap code. Cross-feature dependencies should use clear, intentional interfaces and must not form cycles.
- Do not introduce a second architectural pattern or a new dependency merely to enforce folder organization.
- Keep local UI state local, feature state within its domain, and global state limited to genuinely application-wide concerns. Reuse existing server-state and caching mechanisms.
- Handle loading, empty, error, and success states; preserve accessibility, responsive behavior, and existing design conventions.
- Keep authorization and sensitive business rules enforced on the server. Client-side route guards and environment flags are not security boundaries.

### 16.3 Structural refactoring and rewiring

- Inspect the current source tree and dependency relationships before moving files. Preserve behavior, public routes, redirects, authentication, layouts, lazy loading, API contracts, and styling.
- Move related files incrementally; update static imports, dynamic imports, exports, type imports, path aliases, asset and stylesheet paths, glob imports, tests, mocks, build configuration, and references outside the frontend source tree.
- Preserve framework-required entry points and server integration. Do not leave duplicate implementations or obsolete references.
- Run existing type checks, lint checks, relevant tests, and production builds. Verify direct navigation, refresh, back/forward navigation, and affected standalone or authenticated screens where applicable.
- Keep structural changes separate from unrelated behavioral changes. Do not commit or push automatically.

### 16.4 Long-term architectural consistency

- Treat the adopted feature-based organization as a continuing project convention, not a one-time cleanup.
- All future implementations must follow the established feature boundaries and naming conventions, subject to framework-native requirements and approved project-specific exceptions.
- When working on an existing project that has not adopted this structure, do not reorganize the entire application as part of a small task. Propose a focused migration separately if needed.
- Document significant exceptions and architectural changes. Keep project-specific instructions in AGENTS.md and reference this document rather than duplicating general rules.
- Apply the rule priority in section 15.14; this section supplements the general frontend guidance in section 4 and the applicable technology-specific rules.
