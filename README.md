# Parishioner

Parish administration for Swiss parishes: people, schedules, lists and communication, in English,
German, French and Italian. Built on Laravel, Inertia and Svelte from the official Laravel Svelte
starter kit.

The requirements and every architecture decision live in the separate catalog repository
(`Falkenberg-Digital/parishioner-catalog`). This repository refers to them by identifier only
(`FR-USR-029`, `ADR-0014`) and pins the catalog version it implements in `catalog.lock`.

Status: phase P0 (foundation and walking skeleton). See [docs/progress.md](docs/progress.md).

## Setup

You need a Docker-compatible engine (OrbStack on macOS, Docker on Linux) and `make`. Nothing else
is installed on the host; every command runs inside the containers of `compose.yaml`.

```setup
make up
```

The first run creates `.env` with random local passwords, builds the image, installs the
dependencies, builds the assets, migrates the central database and registers two development
tenants (ADR-0031). Each tenant is reached by its own host name: tenant A at
<http://tenant-a.localhost:8080>, tenant B at <http://tenant-b.localhost:8080>. A host name that
belongs to no tenant answers 404, `localhost:8080` too.

To sign in the first time, run `make seed`: it adds the accounts `test` (a user) and `admin` (the
tenant's administrator) to both tenants, both with the password `parishioner-dev`. Open
<http://tenant-a.localhost:8080/login> and sign in as `admin`; at the first sign-in the
administrator enrols a second factor with an authenticator app (ADR-0034). A tenant without seed
data gets its first administrator from `php artisan accounts:create-administrator <tenant>`. The mail catcher runs at <http://localhost:8025>. Continuous integration
runs exactly this block on a clean checkout (guardrail D6, `bin/readme-setup`).

To run the gates, also check out the pinned catalog (needs read access to the catalog repository):

```sh
make catalog
make check
```

## Everyday commands

| Command                                                                                     | What it does                                                                                    |
| ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| `make up` / `make down`                                                                     | Start or stop everything; data stays in the database volume                                     |
| `make migrate` / `make fresh`                                                               | Migrate the central and every tenant database; `fresh` empties the tenant databases first       |
| `make seed`                                                                                 | Add the development accounts `test` and `admin` (password `parishioner-dev`) to every tenant    |
| `make shell`                                                                                | A shell in the application container                                                            |
| `make check`                                                                                | Every gate in pipeline order, stages 1 to 6                                                     |
| `make static`, `make test-fast`, `make test-db`, `make mutation`, `make e2e`, `make report` | One stage                                                                                       |
| `make generate`                                                                             | Regenerate `deptrac.yaml`, `docs/`, the Swiss German and pseudo-locale catalogues, the favicons |
| `make hooks`                                                                                | Run the static gates before every `git push` (the hook in `.githooks/pre-push`)                 |
| `make selftest`                                                                             | Plant three defects and check that the gates catch each one                                     |
| `make gate PHASE=0`                                                                         | The exit gate of a phase                                                                        |
| `make release`                                                                              | Build a release folder from HEAD into `build/release`                                           |
| `make rehearse`                                                                             | Rehearse deploy, rollback and failed releases against the container replica                     |

`make help` lists every target.

## Deploy

Releases are built in CI and delivered over SSH by the manually started workflow `deploy`, which
only the owner runs against a real environment. [docs/deploy.md](docs/deploy.md) is the runbook;
`make rehearse` runs it against a container replica of the hosting.

## Layout

| Path                                            | Contents                                                                                            |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| `app/Platform`                                  | Cross-cutting services: tenancy, clock, localisation                                                |
| `app/Modules`                                   | The eight modules of `modules.json` (from phase P1)                                                 |
| `app/Http`, `app/Models`, `app/Actions`, …      | The starter kit's sign-in and settings code, a transitional layer that phase P1 moves into Accounts |
| `resources/js/components/ui`                    | The design system; `/dev/design-gallery` shows every component outside production                   |
| `lang/`                                         | Interface catalogues, review states, terminology                                                    |
| `tools/src`, `bin/`                             | The gates of the guardrails; `bin/release-build` and `bin/deploy` for releases                      |
| `docker/replica`                                | The deploy replica: Apache and PHP-FPM shaped like the hosting                                      |
| `tests/`                                        | Unit, Property, Gates (no database); Integration, Adapter (MariaDB); `e2e` (Playwright)             |
| `guardrails.json`, `modules.json`, `scope.json` | Thresholds, module boundaries, phases in scope                                                      |
| `deprecations.json`                             | Deprecated or abandoned dependencies accepted on purpose (gate D6)                                  |

## Contributing

Read [AGENTS.md](AGENTS.md) first; it applies to people and AI agents alike. Every change names the
decisions it implements (`Decision: ADR-0016` in the commit message), and `make check` passes
before a change is done. Run `make hooks` once per clone, so that the static gates run before every
push and the cheap failures never reach ci (ADR-0094).

## Licence

[MIT](LICENSE) (ADR-0018).
