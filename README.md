# The Iron Guild

A single-player guild-management RPG. Register a guild, recruit adventurers from four classes, upgrade the Guild Hall, research improvements, and send saved parties on 180 repeatable quests, ten dungeon raids (Normal and Hard), and the endgame Siege of the Iron Crown. Expeditions resolve on the server and produce combat journals and replays you can watch. Rewards include equipment, materials, and gold, and the Workshop turns materials into gear.

**Version:** 0.3.9 · **Status:** pre-production

> "The Iron Guild" is a working title. The project claims no trademark rights in the name, and any similarity to an existing title, brand, or trademark is coincidental.

## Stack

Laravel 13 (PHP 8.3+) · MySQL 8.4 · Redis 7.4 · React 19 + TypeScript · React Router 7 · Tailwind CSS 4 · Vite 8 · Docker Compose

## Quick start

Requirements: Docker with Compose, and Node.js 22.12+ (22.x).

1. Create `.env` with generated secrets. This step won't overwrite an existing file.

   ```sh
   node -e "const fs=require('node:fs'), c=require('node:crypto'); const env=fs.readFileSync('.env.example','utf8').replace('APP_KEY=','APP_KEY=base64:'+c.randomBytes(32).toString('base64')).replace('DB_PASSWORD=','DB_PASSWORD='+c.randomBytes(24).toString('hex')).replace('MYSQL_ROOT_PASSWORD=','MYSQL_ROOT_PASSWORD='+c.randomBytes(24).toString('hex')); fs.writeFileSync('.env',env,{flag:'wx'})"
   ```

2. Start the stack, then seed the quest catalog once.

   ```sh
   docker compose up --build --wait
   docker compose run --rm --no-deps migrate php artisan db:seed --force
   ```

3. Open <http://localhost:8000> and create a guild.

If port 8000 is taken, change `APP_PORT` and `APP_URL` together in `.env`. Keep the generated database passwords: the MySQL volume depends on them. `docker compose down` stops the stack and keeps your data.

The stack runs the app, a one-shot migration service, a Redis queue worker, and the scheduler. MySQL is the durable record; Redis only carries jobs. To trigger the expedition recovery sweep by hand: `docker compose exec app php artisan expeditions:recover`.

For deploying changes (`make frontend`, `make deploy`, `make deploy-migrate`, `make deploy-seed`), see [Local deployment](docs/developer/LOCAL_DEPLOYMENT.md). The Makefile runs its recipes in PowerShell, (`powershell.exe`), so it needs Windows and GNU Make.

## Development

- **Frontend hot reload:** `npm run dev`, then open Laravel's URL (not Vite's) so API calls stay same-origin.
- **In-app docs:** with `APP_ENV=local`, `/docs` shows the player guides and changelog.

### Verification

| Check | Command |
|---|---|
| Backend tests (in-memory SQLite) | `docker compose exec app vendor/bin/phpunit` |
| PHP formatting | `docker compose exec app vendor/bin/pint --format agent` |
| Type check | `npm run typecheck` |
| Frontend formatting | `npm run format:check` |
| Production build | `npm ci && npm run build` |

## Documentation

| For | Read |
|---|---|
| Players | [The Iron Guild](docs/player/THE_IRON_GUILD.md) · [World](docs/player/WORLD.md) · [Combat & stats](docs/player/COMBAT_AND_STATS.md) · [Quests](docs/player/QUEST.md) · [Dungeon bosses](docs/player/DUNGEON_BOSSES.md) · [Equipment](docs/player/EQUIPMENT.md) · [Materials](docs/player/MATERIALS.md) |
| Developers | [Architecture](docs/developer/ARCHITECTURE.md) · [API](docs/developer/API.md) · [Database](docs/developer/DATABASE.md) · [Local deployment](docs/developer/LOCAL_DEPLOYMENT.md) · [Contributing](docs/developer/CONTRIBUTING.md) |
| Planning | [Development plan](docs/planning/DEVELOPMENT_PLAN.md) · [Endgame](docs/planning/ENDGAME.md) · [Weekly PvP league](docs/planning/WEEKLY_PVP_LEAGUE_PLAN.md) |
| Releases | [Changelog](CHANGELOG.md) |

## Working with AI agents

Agents must follow [AGENTS.md](AGENTS.md) (rules and authorization), [WORKFLOW.md](WORKFLOW.md) (process and classifications), and [BEST_PRACTICES.md](BEST_PRACTICES.md) (technical standards). Domain skills in `.agents/skills/` (`game-systems-specialist`, `backend-specialist`, `frontend-specialist`, `docs-lore-specialist`, `reviewer`) are used one domain at a time, in the order set in WORKFLOW.md §8. Confirmed rule breaches are logged in [VIOLATIONS.md](VIOLATIONS.md).
