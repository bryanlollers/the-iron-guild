SHELL := powershell.exe
.SHELLFLAGS := -NoProfile -NonInteractive -Command

.DEFAULT_GOAL := frontend

.PHONY: frontend deploy deploy-migrate deploy-seed \
        install build image restart \
        services build-app prepare-database-cutover migrate seed restart-all \
        status health logs help

# ==========================================
# Deployment workflows
# ==========================================

frontend:
	$(MAKE) install
	$(MAKE) build
	$(MAKE) image
	$(MAKE) restart
	$(MAKE) status
	$(MAKE) health
	@Write-Host "Frontend deployment completed." -ForegroundColor Green

deploy:
	$(MAKE) services
	$(MAKE) build-app
	$(MAKE) restart-all
	$(MAKE) status
	$(MAKE) health
	@Write-Host "Application deployment completed." -ForegroundColor Green

deploy-migrate:
	$(MAKE) services
	$(MAKE) build-app
	$(MAKE) prepare-database-cutover
	$(MAKE) migrate
	$(MAKE) restart-all
	$(MAKE) status
	$(MAKE) health
	@Write-Host "Deployment with migrations completed." -ForegroundColor Green

deploy-seed:
	$(MAKE) services
	$(MAKE) build-app
	$(MAKE) prepare-database-cutover
	$(MAKE) seed
	$(MAKE) restart-all
	$(MAKE) status
	$(MAKE) health
	@Write-Host "Deployment with migrations and seeding completed." -ForegroundColor Green

# ==========================================
# Frontend
# ==========================================

install:
	@Write-Host "Installing frontend dependencies..." -ForegroundColor Cyan
	npm.cmd ci; exit $$LASTEXITCODE

build:
	@Write-Host "Building frontend assets..." -ForegroundColor Cyan
	npm.cmd run build; exit $$LASTEXITCODE

image:
	@Write-Host "Updating Docker image with frontend assets..." -ForegroundColor Cyan
	@("FROM iron-guild:local", "COPY . /app/public/build/") | docker build --file - --tag iron-guild:local public/build; exit $$LASTEXITCODE

restart:
	@Write-Host "Recreating application container..." -ForegroundColor Cyan
	docker compose up -d --no-deps --wait app; exit $$LASTEXITCODE

# ==========================================
# Backend and Docker
# ==========================================

services:
	@Write-Host "Starting MySQL and Redis..." -ForegroundColor Cyan
	docker compose up -d --wait mysql redis; exit $$LASTEXITCODE

build-app:
	@Write-Host "Building application image..." -ForegroundColor Cyan
	docker compose build app; exit $$LASTEXITCODE

prepare-database-cutover: cutover_command = docker compose run --rm --no-deps -T migrate php artisan deploy:check-legacy-expeditions --no-interaction; if ($$LASTEXITCODE -ne 0) { exit $$LASTEXITCODE }; \
	$$runningServices = @(docker compose ps --status running --services app worker scheduler); if ($$LASTEXITCODE -ne 0) { exit $$LASTEXITCODE }; \
	Write-Host "Stopping app, worker and scheduler before database changes..." -ForegroundColor Cyan; \
	docker compose stop app worker scheduler; \
	if ($$LASTEXITCODE -eq 0) { docker compose run --rm --no-deps -T migrate php artisan deploy:check-legacy-expeditions --no-interaction }; \
	$$cutoverExit = $$LASTEXITCODE; \
	if ($$cutoverExit -ne 0 -and $$runningServices.Count -gt 0) { \
	    Write-Host "Cutover aborted before database changes. Starting previously running containers." -ForegroundColor Yellow; \
	    docker compose start $$runningServices; if ($$LASTEXITCODE -ne 0) { exit $$LASTEXITCODE } \
	}; exit $$cutoverExit

prepare-database-cutover:
	@$(cutover_command)

restart-all:
	@Write-Host "Recreating app, worker and scheduler..." -ForegroundColor Cyan
	docker compose up -d --no-deps --wait app worker scheduler; exit $$LASTEXITCODE

# ==========================================
# Database
# ==========================================

migrate:
	@Write-Host "Applying database migrations..." -ForegroundColor Cyan
	docker compose run --rm --no-deps migrate php artisan migrate --force --no-interaction; exit $$LASTEXITCODE

seed:
	@Write-Host "Applying migrations and database seeders..." -ForegroundColor Cyan
	docker compose run --rm --no-deps migrate php artisan migrate --seed --force --no-interaction; exit $$LASTEXITCODE

# ==========================================
# Monitoring and diagnostics
# ==========================================

status:
	docker compose ps; exit $$LASTEXITCODE

health:
	@Write-Host "Checking application health..." -ForegroundColor Cyan
	@$$appUrl = docker compose config --environment | Where-Object { $$_ -like 'APP_URL=*' } | ForEach-Object { $$_.Substring('APP_URL='.Length) }; if ($$LASTEXITCODE -ne 0) { exit $$LASTEXITCODE }; if (-not $$appUrl) { $$appUrl = 'http://localhost:8000' }; $$healthUrl = $$appUrl.TrimEnd('/') + '/up'; try { $$response = Invoke-WebRequest -UseBasicParsing $$healthUrl -ErrorAction Stop; if ($$response.StatusCode -ne 200) { exit 1 }; Write-Host "Application is healthy (HTTP 200)." -ForegroundColor Green; exit 0 } catch { Write-Host $$_ -ForegroundColor Red; exit 1 }

logs:
	docker compose logs --tail 80 app worker scheduler; exit $$LASTEXITCODE

# ==========================================
# Help
# ==========================================

help:
	@Write-Host ""
	@Write-Host "THE IRON GUILD - Deployment Commands" -ForegroundColor Yellow
	@Write-Host ""
	@Write-Host "Workflow guide: docs/developer/LOCAL_DEPLOYMENT.md"
	@Write-Host "make frontend        Deploy Vite assets using the existing local image (default)"
	@Write-Host "make deploy          Rebuild and deploy the application without database changes"
	@Write-Host "make deploy-migrate  Deploy with database migrations"
	@Write-Host "make deploy-seed     Deploy with migrations and seeders"
	@Write-Host ""
	@Write-Host "make install         Install npm dependencies"
	@Write-Host "make build           Build frontend assets"
	@Write-Host "make image           Update frontend Docker image"
	@Write-Host "make build-app       Build full application image"
	@Write-Host "make services        Start MySQL and Redis"
	@Write-Host "make restart         Recreate app container"
	@Write-Host "make restart-all     Recreate app, worker and scheduler"
	@Write-Host "make migrate         Run database migrations"
	@Write-Host "make seed            Run migrations and seeders"
	@Write-Host "make status          Show container status"
	@Write-Host "make health          Check the /up endpoint at APP_URL"
	@Write-Host "make logs            Show recent application logs"
	@Write-Host "make help            Show available commands"
	@Write-Host ""
