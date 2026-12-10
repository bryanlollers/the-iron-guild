# Deploy changes to the local Docker app

Use Make or the manual PowerShell commands below to deploy the saved files in your workspace. A Git push is only needed if you also want to publish commits to a remote repository.

## Deploy with Make

Start Docker Desktop and run these commands from the project directory in PowerShell. You’ll need GNU Make on your `PATH`. For a new installation, complete the one-time setup in the [README](../../README.md) first.

Choose one deployment command for your changes.

- `make frontend` builds and deploys Vite assets using the existing `iron-guild:local` image. This is also what plain `make` runs. It requires Node.js and npm on your host.
- `make deploy` rebuilds the application image and recreates the app, worker, and scheduler. Use it for PHP, Laravel routes, or other source changes that require no database migration or seeding.
- `make deploy-migrate` rebuilds the image and applies pending migrations before recreating the application services.
- `make deploy-seed` rebuilds the image, applies pending migrations, and runs seeders before recreating the application services. Use it when seeded quest, raid, item, or material definitions change.

Both database deployment workflows check for unfinished legacy expeditions before stopping the app, worker, and scheduler, and again after they stop. If either check reports pending legacy expeditions, let the previous build settle them before retrying. If the second check fails, Make starts the containers that were running before cutover.

If the migration or seeder fails after database changes begin, inspect the failure and the resulting schema before deciding which build to start. The workflow leaves the application services stopped at that point.

Each deployment shows container status and checks the `/up` endpoint using `APP_URL` from `.env`. You can also run these checks separately.

```powershell
make status
make health
make logs
make help
```

## Deploy source changes

Password reset links use `APP_URL`, so set it to the address you open in your browser. With the default `log` mailer, a local reset email appears in `docker compose logs app`. For production, set `APP_URL` to the public HTTPS address and configure a delivery mailer such as `MAIL_MAILER=smtp` with your provider’s SMTP and sender settings.

1. Start Docker Desktop and open PowerShell in the project directory. For a new installation, follow the one-time setup in the [README](../../README.md) first.

   ```powershell
   Set-Location 'C:\path\to\the-iron-guild'
   docker compose ps
   ```

2. If MySQL or Redis is stopped, start both and wait for them to be ready.

   ```powershell
   docker compose up -d --wait mysql redis
   ```

3. Build the application image. Docker compiles the frontend and installs PHP dependencies during this step. Continue once the build succeeds.

   ```powershell
   docker compose build app
   ```

4. If the change includes a database migration or updated seed data, run the preflight and stop the application services. Continue once this command succeeds. Skip this step for changes that only affect code or assets.

   ```powershell
   make prepare-database-cutover
   ```

   Apply migrations using the new image.

   ```powershell
   docker compose run --rm --no-deps migrate php artisan migrate --force --no-interaction
   ```

   If the change updates seeded quest, raid, item, or material definitions, use this command for step 4 instead. It also applies pending migrations.

   ```powershell
   docker compose run --rm --no-deps migrate php artisan migrate --seed --force --no-interaction
   ```

5. Recreate the app, worker, and scheduler from the rebuilt image. MySQL and Redis stay running, and the MySQL volume retains existing guild data.

   ```powershell
   docker compose up -d --no-deps --wait app worker scheduler
   ```

6. Check the services, then reload the page you changed. If you customized the port, use the address from `APP_URL` in `.env` for the health check.

   ```powershell
   docker compose ps
   (Invoke-WebRequest -UseBasicParsing 'http://localhost:8000/up').StatusCode
   ```

   Expect HTTP `200`. If a service fails to start, check its latest logs.

   ```powershell
   docker compose logs --tail 80 app worker scheduler
   ```

## Deploy frontend assets only

Use this when your changes are limited to the Vite frontend, such as React, CSS, or imported images. It builds the frontend locally and layers the compiled assets onto the existing `iron-guild:local` image. This also works when a fresh Docker build is blocked by a Composer download rate limit. Use the full workflow for PHP, Laravel routes, or database changes.

```powershell
npm ci
if ($LASTEXITCODE -ne 0) { throw 'npm ci failed' }

npm run build
if ($LASTEXITCODE -ne 0) { throw 'Frontend build failed' }

@'
FROM iron-guild:local
COPY . /app/public/build/
'@ | docker build --file - --tag iron-guild:local public/build
if ($LASTEXITCODE -ne 0) { throw 'Docker image build failed' }

docker compose up -d --no-deps --wait app
if ($LASTEXITCODE -ne 0) { throw 'The app did not start' }
```
