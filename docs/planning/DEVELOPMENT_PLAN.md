# Development plan

See [The Iron Guild](../player/THE_IRON_GUILD.md) for the playable game. The [Siege of the Iron Crown](ENDGAME.md) opens at Guild Hall level 30. Cleared waves award Legendary equipment or Iron Crown Sigils, which can be traded for equivalent gear in the Workshop.

[Base Game Lore](BASE_GAME_LORE.md) is the internal authority for base-game narrative and its boundaries. Keep it within internal project guidance. Player references may describe only lore cleared for the base game.

## Verification and planned coverage

- Laravel unit tests cover combat golden fixtures, class growth, XP thresholds and caps, reward calculations and Hall capacity.
- Laravel feature tests cover status codes and response shapes, resource scoping, invalid input, state conflicts, failed transactions and journal availability. Use a controlled server clock to test just before, exactly at and after due_at without real-time sleeps.
- Planned integration coverage uses real MySQL and Redis for migrations, FK and unique constraints, simultaneous dispatch or settlement, missed publication, a flushed queue, late delivery and rollback on injected settlement failure. Verify one journal, one loot instance and one balance credit. Include retry after party deletion using the original dispatch key.
- Planned frontend coverage includes checks for form validation, countdown-to-processing transition, journal rendering as text, and empty and error states. Add end-to-end coverage for registration through expedition completion, equipping rewards and revisiting a journal after logout and login. Use test fixtures and a controllable clock for expedition timing.
- Run PHP tests and formatting checks, TypeScript type checking, the production build and a Compose smoke test before release. Record results during implementation.

## Decisions to confirm

| Decision | Proposed baseline or review point |
| --- | --- |
| Gameplay tuning | Start with the documented numbers. Check that opening parties have a viable first quest and that advancement and Hall upgrades have reasonable pacing. |
| Narrative direction | Quest briefings and deterministic narrative events with named adventurers. Confirm tone and desired text variety. |
| Account lifecycle | Password reset is implemented. Approve scope for email verification, deletion and history retention before a public release. |
| Toolchain and hosting | Confirm deployment target, mail provider if needed, backups and alert delivery before release. |
| Operational limits | Confirm expedition processing latency target, recovery alert thresholds and expected load. |
