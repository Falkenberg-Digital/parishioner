# Every target runs inside the containers of compose.yaml (ADR-0011). On the host you need a
# Docker-compatible engine and make, nothing else. `make help` lists the targets.

COMPOSE ?= docker compose
EXEC    := $(COMPOSE) exec -T app
E2E     := $(COMPOSE) --profile e2e run --rm e2e
PHASE   ?= 0

# In a git worktree, .git is a file that points into the main checkout's git folder, which the
# bind mount of the worktree leaves out. compose.yaml mounts that folder at the same path, so the
# gates that read git (the diff base of the mutation runs, D3, the ratchet) work in the container.
export GIT_COMMON_DIR := $(shell [ -f .git ] && git rev-parse --path-format=absolute --git-common-dir)

.DEFAULT_GOAL := help
.PHONY: help setup tenants up down restart shell logs build-assets migrate fresh \
        check static test test-fast test-db mutation e2e e2e-diagnose report generate selftest gate catalog \
        release rehearse deploy-settings hooks

help: ## List the targets
	@grep -hE '^[a-z0-9-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  make %-12s %s\n", $$1, $$2}'

# --- Lifecycle -----------------------------------------------------------------------------------

setup: ## Create .env with random secrets, build the image, install dependencies, build assets
	@bin/setup-env
	$(COMPOSE) build app
	$(COMPOSE) up -d --wait db app
	$(COMPOSE) exec -T db bash /docker-entrypoint-initdb.d/10-databases.sh
	$(EXEC) chmod -R a+rwX storage bootstrap/cache
	$(EXEC) composer install --no-interaction --no-progress
	$(EXEC) npm ci --no-audit --no-fund
	$(EXEC) sh -c 'grep -q "^APP_KEY=base64" .env || php artisan key:generate --no-interaction'
	$(EXEC) npm run build
	$(EXEC) php artisan platform:provision-database
	$(EXEC) php artisan platform:provision-database parishioner_test parishioner_test_a parishioner_test_b tenant_a tenant_b replica
	$(EXEC) php artisan platform:migrate
	$(MAKE) --no-print-directory tenants

tenants: # Registers the two development tenants (ADR-0031 item 9); the password goes through standard input
	$(EXEC) sh -c 'grep "^TENANT_A_DB_PASSWORD=" .env | cut -d= -f2- | php artisan platform:tenant-create tenant-a --host=tenant-a.localhost --database=tenant_a --username=tenant_a --operator=make-setup --password-stdin'
	$(EXEC) sh -c 'grep "^TENANT_B_DB_PASSWORD=" .env | cut -d= -f2- | php artisan platform:tenant-create tenant-b --host=tenant-b.localhost --database=tenant_b --username=tenant_b --operator=make-setup --password-stdin'

up: setup ## Start the whole system (runs setup first; safe to repeat)
	$(COMPOSE) up -d --wait
	@echo "Parishioner runs at http://tenant-a.localhost:$${APP_PORT:-8080} and http://tenant-b.localhost:$${APP_PORT:-8080}  (mail: http://localhost:$${MAILPIT_PORT:-8025})"

down: ## Stop every container (data stays in the volume)
	$(COMPOSE) --profile e2e --profile workers down

restart: down up ## Restart everything

shell: ## Open a shell in the application container
	$(COMPOSE) exec app bash

logs: ## Follow the logs of every container
	$(COMPOSE) logs -f

migrate: ## Migrate the central database and every tenant database as the migration user
	$(EXEC) php artisan platform:migrate

seed: ## Add the development sign-in accounts test and admin (password parishioner-dev) to every tenant
	$(EXEC) php artisan db:seed

fresh: ## Drop and recreate the tables of every development tenant database
	$(EXEC) php artisan platform:migrate --fresh

build-assets: ## Build the frontend assets
	$(EXEC) npm run build

# --- Gates (guardrails.md, pipeline stages 1 to 6) ------------------------------------------------

check: static test-fast test-db mutation e2e report ## Run every gate in pipeline order

static: ## Stage 1: static gates
	$(EXEC) bin/check static

test-fast: ## Stage 2: unit, property and component tests with coverage
	$(EXEC) bin/check fast

test-db: ## Stage 3: integration and adapter tests on MariaDB
	$(EXEC) bin/check db

test: test-fast test-db ## Stages 2 and 3

# A worktree starts without a Stryker result and would run every mutant. As CI does with its cache,
# it starts from the result kept in the main checkout and leaves its own result there.
STRYKER_RESULT := build/cache/stryker-incremental.json
MAIN_CHECKOUT  := $(patsubst %/.git,%,$(GIT_COMMON_DIR))

mutation: ## Stage 4: Infection on changed lines, Stryker on changed lib files
	@if [ -n "$(MAIN_CHECKOUT)" ] && [ ! -f $(STRYKER_RESULT) ] && [ -f "$(MAIN_CHECKOUT)/$(STRYKER_RESULT)" ]; then \
		mkdir -p build/cache && cp "$(MAIN_CHECKOUT)/$(STRYKER_RESULT)" $(STRYKER_RESULT); fi
	@$(EXEC) bin/check mutation; status=$$?; \
	if [ -n "$(MAIN_CHECKOUT)" ] && [ -f $(STRYKER_RESULT) ]; then \
		mkdir -p "$(MAIN_CHECKOUT)/build/cache" && cp $(STRYKER_RESULT) "$(MAIN_CHECKOUT)/$(STRYKER_RESULT)"; fi; \
	exit $$status

e2e: ## Stage 5: Playwright with axe against the running system
	$(EXEC) bin/check e2e-prepare
	@$(COMPOSE) up -d --wait web || { $(MAKE) --no-print-directory e2e-diagnose; exit 1; }
	@$(E2E) sh -c 'npx playwright test' || { $(MAKE) --no-print-directory e2e-diagnose; exit 1; }
	$(EXEC) bin/check e2e-finish

e2e-diagnose: # Shows why the browser could not reach the system: container states and web's log
	-$(COMPOSE) ps -a
	-$(COMPOSE) logs --no-color --tail 50 web app

report: ## Stage 6: traceability, test shape, build summary
	$(EXEC) bin/check report

generate: ## Regenerate every generated file (deptrac.yaml, docs, types, catalogues)
	$(EXEC) bin/generate

selftest: ## Plant a boundary violation, an untested Must and a surviving mutant; each must fail
	$(EXEC) bin/selftest

gate: ## Phase exit gate: make gate PHASE=0
	$(EXEC) bin/gate $(PHASE)

release: ## Build a release folder from HEAD into build/release (ADR-0021)
	$(EXEC) bin/release-build

rehearse: ## Rehearse deploy, rollback and failed releases against the container replica
	$(EXEC) bin/deploy-rehearsal key
	REPLICA_SSH_PASSWORD="$$($(EXEC) cat build/rehearsal/password)" REPLICA_AUTHORIZED_KEY="$$(cat build/rehearsal/key.pub)" \
		$(COMPOSE) --profile replica up -d --force-recreate replica
	$(EXEC) bin/deploy-rehearsal run; status=$$?; $(COMPOSE) --profile replica stop replica >/dev/null; exit $$status

deploy-settings: ## Write the hosting's settings file over SSH (docs/deploy.md, first set-up, step 5, without GitHub)
	$(COMPOSE) exec -it -e DEPLOY_HOST -e DEPLOY_USER -e DEPLOY_PORT -e DEPLOY_KNOWN_HOSTS app bin/deploy settings

hooks: ## Turn on the versioned git hooks in .githooks: the static gates before every push (ADR-0094)
	git config core.hooksPath .githooks

catalog: ## Check out the pinned catalog commit into .catalog (needs read access to the catalog)
	@bin/catalog-fetch
