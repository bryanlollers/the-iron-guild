# Changelog

This changelog records published releases. Pull requests capture player-facing changes before release. See the [repository workflow](docs/developer/CONTRIBUTING.md) for versioning and release steps.

## v0.3.1 · November 28, 2026

### Added

- The Siege of the Iron Crown appears on the Contract Board at Guild Hall 30. The eight-wave expedition requires six parties of four level-60 adventurers. The Siege Groups tab in Lineups is currently disabled.
- A full Siege clear awards the **Crown Fallen, Iron Earned** achievement and **The Iron Guild** title.

### Changed

- Base Guild Hall construction from level 1 to 30 now totals 30 days before Supply Routes bonuses. The first upgrade takes five minutes and the last takes two days, 22 hours, and 45 minutes.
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
