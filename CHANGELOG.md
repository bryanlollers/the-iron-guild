# Changelog

This changelog records release notes. See the [repository workflow](docs/developer/CONTRIBUTING.md) for versioning and release steps.

# v0.3.11 — Expedition, Workshop and Notification Reliability

Released 2026-12-11.

## Changed

- Retired expedition rulesets no longer appear in expedition history or count toward current progression. Archived records, previously granted rewards, and earned achievements remain stored.
- The guild overview loads the next Workshop job without loading the full recipe catalog. The notification inbox reads saved notices while scheduled tasks refresh recruitment and check Hall upgrade readiness.
- Parchment textures use smaller WebP assets.

## Fixed

- Expedition recovery avoids duplicate queue submissions while a publication lease is active and can retry after a failed enqueue.
- Scheduled Hall, research, and Workshop tasks continue processing other guilds when one guild fails.
- Workshop reloads preserve filters and keep the board visible when refreshes fail. A browser storage error no longer leaves crafting controls stuck.
- Inventory refreshes after equipment changes preserve pagination, and notification popups that exceed the visible limit wait for a slot.
- Marking notifications as read leaves newly arrived notices unread if they were outside the inbox snapshot.
- Reseeding rejects changed mechanics under existing item codes, preserving the definitions referenced by owned gear and expedition rewards.

## Deployment

This release adds no database migrations. Deploy with `make deploy`. The migration and seed workflows now check for unfinished legacy expeditions before and after stopping application services. If the second check fails, the workflow starts the containers that were running before cutover.

# v0.3.10 — Remediation and Rules Consistency

Released 2026-12-03.

This release completes the backend and frontend remediation backlog and aligns raids, sieges, equipment and the Workshop with their authoritative rules.

## Added

- Auto-Fill Party proposes adventurers for empty slots while keeping your selections in place.
- The Gear Sources tab covers item levels up to 75 and lists Siege and Sigil exchange sources.

## Changed

- Raid durations and rewards follow updated level brackets. See the [dungeon boss catalog](docs/player/DUNGEON_BOSSES.md).
- Quest base durations follow eight level brackets, from one minute to three hours.
- Any number of quest expeditions can run at once as long as they share no adventurers.
- Workshop processing supports batches of 1, 2, 4, 8, 16, 32 or 64 outputs.
- Recovery scales with adventurer level, from 5 minutes at level 1 to 60 minutes at level 60. Field Medicine shortens it by 5%, 10% or 15%.
- Defeat grants half the XP recorded at dispatch, rounded down.
- Raid and siege dispatch requires an explicit lineup eligibility check, and contract eligibility refreshes when you select a lineup.
- The Hard raid survival achievement is now Eight Strong.

## Fixed

- Accessory is the equipment slot for charms, signets, foci, brooches and reliquaries again.
- Saving a raid or siege group and recruiting now complete a due Guild Hall upgrade first, so the new Hall level applies immediately.
- Historical siege results display without invented wave totals.
- Historical expeditions keep the combat power recorded at dispatch.

## Removed

- Removed the Refresh Availability button from the dispatch dialog. Reopen the dialog to check again.
- Removed legacy compatibility data and the prior-rules item eligibility flag.
- Removed the named early quest equipment list in favor of per-quest item pools.

## Deployment

This release includes database migrations. Deploy with `make deploy-migrate`.

# v0.3.9 — Stability and Architecture Improvements

This release focuses on application stability, frontend architecture, request efficiency and technical debt remediation.

## Improved

- Optimized paginated data retrieval to avoid repeatedly fetching previously loaded pages.
- Introduced a reusable pagination hook with request protection and retained data during refreshes.
- Improved asynchronous request handling through cancellation of obsolete requests.
- Reduced redundant guild refresh requests during browser lifecycle events and expedition dispatch.
- Improved frontend component organization and separation of responsibilities.
- Refactored Contract Board, Inventory, Combat Journal and Combat Replay into smaller, focused components.
- Improved feature-level API ownership and separation of presentation from data processing.

## Fixed

- Prevented expedition dispatch while relevant contract or party data is refreshing or unavailable.
- Prevented overlapping pagination operations and repeated load-more requests.
- Improved protection against stale asynchronous responses.
- Improved synchronization following failed expedition dispatch attempts.
- Removed redundant guild refresh requests following successful expedition dispatch.

## Removed

- Removed obsolete Workshop operation compatibility for the retired `smelt` operation identifier.
- Removed unused frontend code and redundant helper functions.
- Removed unnecessary component responsibilities from major frontend screens.

## Preserved

- Existing material smelting mechanics.
- Automatic guild synchronization and gameplay notifications.
- Existing expedition, recruitment, research and Workshop behavior.
- Combat Journal and Combat Replay functionality.
- Existing gameplay mechanics, progression and balance.

## v0.3.8 — Stability & SPA Improvements

### Improvements

- Improved SPA data synchronization without unnecessary component remounting.
- Preserved player selections, filters, dialogs, and pagination during background data refreshes.
- Improved expedition history and guild activity pagination consistency.
- Improved dispatch modal synchronization with current contract information and party availability.
- Enhanced the shared data-loading mechanism with loading-state detection and stale-response protection.
- Prevented expedition dispatch while relevant data is being refreshed or when a refresh has failed.
- Improved background refresh error handling while retaining previously loaded data.

### Bug Fixes

- Fixed retired quest catalog entries reappearing after Docker container restarts.
- Removed unintended database seeding from the migration service startup process.
- Cleaned up obsolete quest, equipment, and material records.
- Fixed unnecessary component remounting across:
  - Recruitment
  - Adventurer Roster
  - Adventurer Details
  - Active Timers
  - Expedition History
  - Guild Activity
  - Contract Board
- Fixed background refreshes resetting local interaction state.
- Addressed duplicate records and stale pagination data during history refreshes.

### Technical Changes

- Separated component identity from data invalidation.
- Replaced stored entity objects with stable identifiers where appropriate.
- Preserved intentional component remounts during navigation and entity changes.
- Extended the existing shared data-loading hook without introducing additional dependencies.
- Improved Docker migration and deployment consistency.

# v0.3.7

## Added
- Level-based adventurer recovery duration, scaling from 5 minutes at level 1 to 60 minutes at level 60.
- Individual recovery durations affected by Field Medicine research.
- Automatic selection of the first eligible and available party, raid group, or siege group when opening the dispatch modal.

## Changed
- Revamped the Quest Catalog to use a consistent generation system across all 60 levels.
- Standardized 180 quests across Easy, Normal, and Hard difficulties.
- Updated quest material definitions and their Workshop integrations.
- Preserved independent equipment, raid, and siege generation systems.
- Separated independent React effects for route-driven guild refreshes and browser event subscriptions.

## Fixed
- Guild refresh race conditions that could allow outdated API responses to overwrite newer guild data.
- Outstanding guild refresh requests are now cancelled when superseded or when the guild session changes.

## Removed
- Superseded static quest catalog definitions.
- Obsolete quest-specific enemy formation modifiers.
- Legacy catalog directory and retired data files.
- Obsolete data migration logic associated with retired catalog definitions.

## Quality of Life
- Reduced unnecessary interaction when dispatching expeditions by preselecting the first available eligible group.
- Reduced unnecessary browser event listener registrations during navigation.

## Technical Improvements
- Audited shared `useGuildRead` consumers for unstable dependencies and potential render loops.
- Verified combat replay request cancellation, component lifecycle, and playback timer management through source inspection.
- Reinforced authoritative catalog ownership without introducing legacy compatibility mechanisms.

## Deferred
- Comprehensive combat, economy, and progression balancing.
- Automated regression testing.
- Quest Catalog documentation updates.
- Non-critical frontend performance optimizations.

## v0.3.6 · November 30, 2026

### Added
- Markdown-driven Guild News on the sign-in screen.
- Expanded the adventurer name pool from 978 to 10,018 possible names, providing greater variety among recruitment candidates.

### Changed
- Removed the Guild Hall-based concurrent quest dispatch limit. Guilds can now dispatch eligible parties without a Hall-level dispatch restriction.
- Introduced a more compact recruitment card layout while preserving existing colors, styling and functionality.
- Extracted adventurer name definitions and generation into a dedicated catalog class.
- Updated Guild Hall upgrade information and player documentation to reflect the removal of quest dispatch limits.

### Fixed
- Improved Guild News scrolling to prevent lengthy announcements from expanding the sign-in page.

## v0.3.5 · November 30, 2026

### Added
- Additional material processing batch sizes of 16, 32, and 64.

### Changed
- Reduced Ranger active skill MP costs by approximately 10% across all skill ranks to improve combat endurance.
- Standardized Normal raid durations into five progression tiers ranging from two to four hours, improving expedition scheduling and time management.
- Reduced Normal Iron Sepulchre's duration to four hours, reinforcing its role as equipment farming content in preparation for Hard raids.
- Standardized quest durations into eight level brackets, with distinct durations for Easy, Normal, and Hard difficulties.
- Adjusted quest gold and XP rewards proportionally to their new durations to preserve existing hourly reward rates.
- Adjusted Normal raid gold and XP rewards according to their revised durations.
- Preserved maximum-level quest durations and rewards, six-hour Hard raid durations, and the twelve-hour Siege duration.

## v0.3.4 · November 30, 2026

### Added
- Added possible equipment and Iron Crown Sigil rewards to the Siege of the Iron Crown contract card.
- Added Siege of the Iron Crown equipment to Gear Sources.
- Added Battle-Tested Iron Guild equipment from the Sigil Exchange to Gear Sources.
- Added source information and navigation links for Siege and Sigil Exchange equipment.

### Changed
- Gear Sources now dynamically generates available item level filters based on existing equipment sources.
- Extended Gear Sources to support item level 75 equipment.
- Item level filter options remain available independently of other selected filters.
- Category changed from Endgame to Siege for Crown Fallen, Iron Earned achievement

### Fixed
- Fixed equipment tooltip width in Gear Sources, preventing descriptions from being constrained by equipment name length.
- Resolved missing Gear Sources entries for Siege and Sigil Exchange equipment.

## v0.3.3 · November 29, 2026

### Added
- Targetting System for Adventurers

### Changed
- Combat Replay UI improvements

### Deployment

- Run `make deploy`. This release requires no migration or seeding when upgrading from v0.3.2.

## v0.3.2 · November 28, 2026

### Added

- Guild Hall 30 unlocks **Siege Groups** in Lineups, where you can save six ordered parties for the Siege of the Iron Crown.
- Every cleared Siege wave rolls for Legendary gear at settlement, with a 25% chance on victory and 10% on defeat. Each missed equipment roll awards one **Iron Crown Sigil**, and a full clear awards one additional Sigil.
- At Guild Hall 30, **Workshop → Exchange Sigils** trades five Iron Crown Sigils for a chosen piece from 17 Battle-Tested alternatives with stats matching their Siege drop counterparts.
- Salvage stashed equipment for raw crafting materials. The confirmation previews the exact payout. Epic and Legendary items require typing `SALVAGE` to confirm.

### Changed

- Late-game Guild Hall upgrades cost more gold. The final upgrade costs 300,000 gold, and total base construction time is still 30 days.
- The Player’s Manual follows the in-game screen and tab order. The World of Veyrland guide identifies its continent map as a work in progress.

### Deployment

- Run `make deploy-seed` to migrate existing research data and seed the Siege exchange equipment and Iron Crown Sigil.

## v0.3.1 · November 28, 2026

### Added

- The Siege of the Iron Crown appears on the Contract Board at Guild Hall 30. The eight-wave expedition requires six parties of four level-60 adventurers. The Siege Groups tab in Lineups is currently disabled.
- A full Siege clear awards the **Crown Fallen, Iron Earned** achievement and **The Iron Guild** title.

### Changed

- Base Guild Hall construction from level 1 to 30 now totals 30 days. The first upgrade takes five minutes and the last takes two days, 22 hours, and 45 minutes.
- The Workshop lists owned processing materials from highest to lowest item level.

### Deployment

- Run `make deploy-seed` to apply the migrations and refresh the encounter, equipment, and material catalogs.

## v0.3.0 · November 27, 2026

### Added

- Guildmasters can request a password reset from the sign-in page. Reset links expire after one hour and can be used once.
- Guild News on the sign-in page introduces the game, its early development status, and plans for the Siege.

### Changed

- New account and guild names accept letters, numbers, and spaces.
- Guild Hall upgrades require a Normal and a Hard quest clear from the current tier. Higher tiers can require a second distinct Hard clear, and raid unlock milestones from Hall 6 onward require the previous tier’s Normal raid. Existing victories count, and the Hall links to eligible encounters.

### Deployment

- Run `make deploy`. This release requires no migration or seeding when upgrading from v0.2.0.
- Configure outgoing mail and set `APP_URL` to the public HTTPS address for password reset links.

## v0.2.0 · November 27, 2026

### Added

- Easy quests at levels 20–59 can award Epic accessories at the quest's item level. The Epic chance is 2% on victory, matching the existing level 60 pool.

### Changed

- Raid replay Areas show enemies above each party's 2×2 grid. Shared raid battles show both parties in separate 2×2 grids, with slots numbered 1–4 in each party. The wider boss card is labeled **Boss**.
- The local docs reader displays player references and the changelog. Developer guides and planning documents are organized separately in the repository.
- “The Iron Guild” is identified as a working title in the README. The contributor guide documents the `develop` branch and release workflow.

### Removed

- Retired the legacy combat engines. New expeditions use the current turn-based rules, and completed journals remain readable.
- Hid the Siege preview and its placeholder achievement while the design is being finalized. Old Siege links redirect to Quests.

### Deployment

- Run `make deploy-seed` to apply the migration and refresh quest loot tables. If the migration finds unfinished legacy expeditions, let them settle on the previous build before retrying.

## v0.1.0 · November 27, 2026

Initial repository release.

### Added

- The core guild-management game includes recruitment, equipment, saved parties and raid groups, Guild Hall upgrades, research, achievements, a Workshop, 180 quests, and ten dungeons with Normal and Hard modes.
- New quest and raid journals can download Replay JSON with turn order, actions, damage, healing, and raid objective results.
- **Watch Replay** opens an interactive window sized to the available screen. It uses the guild parchment, shows combatant stats and raid checkpoints, and can close its window when returning to the journal.
- Every displayed combat stat has a tooltip explaining its effect, including how Attack drives Cleric healing.
- Guild Overview shows the combined Combat Power of the roster.
- Dungeon raid bosses use Marked Strike. They target one adventurer every three turns before enrage, with damage scaling from 100% to 125% to 150% by raid tier.
- A transparent, borderless footer sits just below the parchment and shows the build version on the right. It stays at the bottom of the viewport on short pages.
- The local docs reader keeps navigation at `/docs` and provides copy buttons on themed code blocks.
- The Makefile and local deployment guide cover frontend and full Docker deploys, migrations, seeding, and diagnostics. The contributor guide defines branching and release versioning.

### Changed

- Combat Replay uses name badges for turn order and highlights the acting combatant. It keeps one row available when the order is empty.
- Replay cards use compact layouts with wrapped status overlays. Lane battles use one column per side, and shared battles use two per side on large screens. Normal playback gives players more time to read each action, and Recent Events expands on demand.
- The construction card shows the Guild Hall level being built.
- Adventurers start with 100 base HP and 50 base MP before attributes, gain both directly from levels, and spend fixed MP by skill rank.
- Quest enemies gain flat Attack by quest level. Normal raid enemies use the quest Attack bonus for their suggested level, and Hard raid enemies gain +7 Attack.
- Raid previews and journals label each stage as an Area or Boss. Split areas group combatants and entries by lane and turn. Shared fights appear in one section, and cross-lane actions identify the target’s lane.
- Roster class headings use the same divider as the Achievements page.
- Combat stat and locked-feature tooltips use the weapon tooltip style.
- Raid groups use **Delete Raid Group** in the edit screen and confirmation dialog.
- The frontend uses feature-based modules, with application routing and shared infrastructure in their own directories.
- Gameplay, API, equipment, and catalog references reflect the current implementation.

### Removed

- Removed the standalone Bestiary, the remaining Quarry recipes, and the combat model label from the Contract Board.

### Compatibility

- Replay downloads and lane grouping require recorded replay data. Older journals keep their original layout.
- Existing local databases need the Quarry retirement migration. Run `make deploy-migrate` to convert stored ore and pending job materials to their regular equivalents.
