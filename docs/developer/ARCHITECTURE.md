# Architecture

## Runtime

Build one Laravel modular monolith backed by MySQL, with Redis for queue transport. Run the HTTP application, queue worker and scheduler from the same application image in Docker Compose alongside MySQL and Redis. Persist MySQL in a named volume. Use configurable secrets and health checks. Serve Vite-built React, TypeScript and Tailwind assets from the same origin as Laravel. In development, open the Laravel URL and let Vite serve the hot-reloaded assets. API requests stay on Laravel's origin. Use Laravel's web middleware and session guard for the same-origin API, with Sanctum's CSRF cookie endpoint and Laravel session rotation. Store sessions in MySQL so Redis queue downtime does not invalidate sign-in.

## Module responsibilities

| Module | Responsibility |
| --- | --- |
| Accounts | Registration, authentication and session lifecycle |
| Guild | Guild provisioning, gold balance, Hall and roster capacity |
| Roster | Recruiting, class definitions, stat growth and XP |
| Parties | Ordered lineups and dispatch eligibility |
| Inventory | Item catalog, loot instances and equipment swaps |
| Expeditions | Quest catalog, dispatch, recovery, settlement and history |
| Combat | Pure versioned simulation and journal rendering from immutable inputs |

Controllers accept HTTP requests, delegate input shape to Form Requests and ownership to policies, call application actions, and return API Resources. Actions coordinate rules and Eloquent persistence, with transactions owned by the action coordinating the workflow. Expedition settlement calls reward operations inside its transaction. Queue handlers and recovery invoke the same settlement path. Combat has no database, queue or clock dependency. Keep Eloquent queries near the module that owns the data and use focused query objects when reads become complex.

## Expedition lifecycle and recovery

Quests and dungeon raids use turn-based combat. Dispatch saves the ruleset version. The settlement worker supports version 12 for quests and version 13 for raids. Completed journals from earlier versions remain readable. The order is fixed at the start of each numbered turn, and each living combatant has one action. Speed-based readiness and delay effects carry into the next turn. Dungeon raids use the [lane deadlines and boss enrage baseline](../player/DUNGEON_BOSSES.md#turn-based-raid-balancing-baseline).

1. Dispatch checks ownership and party eligibility under a guild row lock, resolves idempotent retries, creates an immutable snapshot and seed, and computes due_at from the server's UTC time plus quest duration. It rejects duplicate destinations and any adventurer already on an expedition, then commits the pending row and the pointer to the next expedition due together. After commit, attempt to enqueue a delayed settlement job keyed by expedition ID. If publishing fails, log the error and return the committed expedition.
2. Settlement reads the pending snapshot and checks authoritative UTC time against due_at. An early or duplicate job may return immediately. Simulate outside a transaction. Two workers may compute the same result.
3. Settlement locks the guild row then the expedition row, rechecks status and due time, and atomically writes the journal, XP, gold, loot, terminal state and the refreshed pointer to the next pending expedition. A completed row makes subsequent jobs no-ops. An exception rolls back all settlement effects.
4. Run a scheduler sweep once per minute. Scan due pending rows in pages ordered by due_at and ID, then enqueue them immediately. Resume from the beginning on the next sweep. Duplicates are safe. Use bounded batches that paginate through eligible rows and isolate per-row publish errors. MySQL's pending rows serve as the durable recovery record after a process crash, missed enqueue, queue loss or exhausted retries.
5. Configure a 30-second worker timeout, 90-second queue retry visibility and three attempts per job with backoff of 5 and 30 seconds. Retry unresolved rows through later sweeps. Log exceptions with expedition ID and log a warning when the oldest pending expedition is more than five minutes overdue. Investigate persistent errors and replay by expedition ID after repair. Affected expeditions remain pending and retain their locks until a successful settlement. A deploy must keep supported rulesets executable until all their in-flight rows settle. Keep replay fixtures for older versions.

## SPA routes and screens

| Route | Screen and primary actions |
| --- | --- |
| /login, /register | Authenticate or create a guild |
| /guild | Overview with gold, Hall level, roster capacity, total roster CP, and ongoing activities |
| /adventurers | Browse hired adventurers by class and descending current CP |
| /adventurers?tab=recruitment | Compare recruitment candidates and hire by offer |
| /roster/:id | Inspect stats and XP, equip or unequip items |
| /parties | Create and browse saved parties |
| /parties/:id | Edit ordered slots, view locked state, delete idle party |
| /contract-board | Browse Quests, Dungeon Raids, and Expedition Logs |
| /contract-board?tab=expeditions | Active expeditions and paginated history |
| /expeditions/:id | Countdown, processing state and completed journal with rewards |
| /expeditions/:id/replay | Standalone replay viewer for journals with recorded replay data |
| /docs | Local-only Markdown reader that keeps the selected document in browser history state |
| /inventory | Browse stash and equipped items |
| /workshop | Process materials, craft equipment, and manage waiting jobs |
| /guild/hall | Hall upgrades, Research, and Achievements |

Redirect unauthenticated users to login and authenticated users from guest screens to /guild. React uses `resources/js/main.tsx` as its entry point. The `app` directory owns routing and the shell, `features` owns domain screens and endpoints, and `shared` owns the HTTP client, reusable UI, layouts, utilities, and hooks. Laravel renders the Blade app shell. Documentation and replay load as separate frontend chunks. Unknown web routes return a themed HTTP 404. Keep form state local. Display loading, empty, error and locked states with keyboard-accessible controls. Derive countdowns from due_at and the server-time response header. Poll active expedition status every five seconds while visible, refetch on focus and on countdown expiry, and show processing until the server confirms completion. Invalidate guild, roster, inventory and expedition queries on completion. Render journal text as escaped plain text.
