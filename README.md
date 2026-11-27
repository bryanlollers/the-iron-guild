# The Iron Guild

A single-player adventurer guild management RPG. You can register a guild, recruit from four classes, view adventurer stats, upgrade the Guild Hall, manage saved parties, and send parties on 180 repeatable quests or raid groups into ten dungeons with Normal and Hard modes. Completed expeditions show rewards and combat journals. Recent rulesets also record downloadable replays that can be played in a separate window. Open Inventory to view quest equipment and crafting materials. Use the Workshop to process materials and craft equipment.

See [The Iron Guild](docs/player/THE_IRON_GUILD.md) for gameplay, [Veyrland](docs/player/WORLD.md) for regions and content catalogs, and the [development plan](docs/planning/DEVELOPMENT_PLAN.md) for upcoming work. Developer references include [architecture](docs/developer/ARCHITECTURE.md), the [API](docs/developer/API.md), and the [database](docs/developer/DATABASE.md).

See the [repository workflow](docs/developer/CONTRIBUTING.md) for branching, pull requests, and releases.

## Working title

“The Iron Guild” is a placeholder title for this project. The project claims no trademark rights in the name. Any similarity to an existing title, brand, or trademark is coincidental.

## Local setup

Install Docker with Compose and Node.js 22.12 or newer in the 22.x line. Run this once to create a local environment with generated credentials. It refuses to overwrite an existing .env.

```sh
node -e "const fs=require('node:fs'), c=require('node:crypto'); const env=fs.readFileSync('.env.example','utf8').replace('APP_KEY=','APP_KEY=base64:'+c.randomBytes(32).toString('base64')).replace('DB_PASSWORD=','DB_PASSWORD='+c.randomBytes(24).toString('hex')).replace('MYSQL_ROOT_PASSWORD=','MYSQL_ROOT_PASSWORD='+c.randomBytes(24).toString('hex')); fs.writeFileSync('.env',env,{flag:'wx'})"
docker compose up --build --wait
```

Open [localhost:8000](http://localhost:8000) and create a guild. If port 8000 is occupied, change APP_PORT and APP_URL together in .env before starting Compose. MySQL data persists in a named volume. Keep the generated database passwords for that volume.

Compose runs a local Laravel HTTP process, a migration service that seeds the quest catalog, a Redis queue worker, and the scheduler. The HTTP port is bound to loopback for local use. Run `docker compose down` to stop the stack while preserving data.

Open `/docs` when `APP_ENV=local` to read the player guides and changelog in the browser. See the [local deployment guide](docs/developer/LOCAL_DEPLOYMENT.md) for Make targets and manual Docker commands.

Redis delivers delayed jobs. MySQL stores pending expeditions so the scheduler can queue overdue work again. To trigger the recovery sweep locally, run `docker compose exec app php artisan expeditions:recover`.

## Verification

```sh
npm ci
npm run build
docker compose exec app vendor/bin/phpunit
docker compose exec app vendor/bin/pint --format agent
```

Feature tests use an isolated in-memory SQLite database. The running Compose stack uses MySQL. For a local Vite development session, run `npm run dev` with Laravel running on the host and open Laravel's URL so API requests stay same-origin.
