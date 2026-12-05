# Progress ledger

The state of each phase of the catalog's plan, updated at every phase exit gate.

| Phase                              | Milestone | State     | Catalog commit     | Tag |
| ---------------------------------- | --------- | --------- | ------------------ | --- |
| P0 Foundation and walking skeleton | M0        | In review | see `catalog.lock` | —   |

## P0 — Foundation and walking skeleton

Decisions: ADR-0015 (versions and containers), ADR-0016 (conventions), ADR-0017 (Vite+ instead of
ESLint and Prettier), ADR-0018 (MIT licence),
ADR-0019 (database provisioning), ADR-0020 (PHP alone), ADR-0021, ADR-0022 and ADR-0026 (release delivery, password sign-in, preflight, settings written by the deploy).

- Starter kit pinned to exact versions; project-owned Compose file (PHP-FPM 8.4, nginx,
  MariaDB 10.11 configured like the target, Mailpit, Playwright).
- Every gate of pipeline stages 1 to 6 runs through `bin/check`; `make selftest` plants a boundary
  violation, an untested `Must` and a surviving mutant, and each fails the build.
- Localisation scaffolding: four catalogues, review and terminology files, the generated Swiss
  German catalogue and the pseudo-locale.
- Design tokens, `components/ui` with a component test and axe check per component, and the design
  gallery checked with axe in light and dark.
- Sign-in renders in all four locales and the pseudo-locale with no axe violation; the milestone
  test `@M0` checks it, and `make gate PHASE=0` requires it.
- Local databases arrive as utf8mb3, as on the hosting, and `platform:provision-database` converts
  each one while empty; migrations run as a separate migration user, the application as runtime
  users that cannot change the schema.
- Release delivery (step 7): `bin/release-build` (no SSR, PLATFORM.json), `bin/deploy` with probe,
  switch, reset, health check and switch back, the `replica` profile with Apache and PHP-FPM, the
  `deploy` workflow and the runbook [deploy.md](deploy.md). CI rehearses a deploy, a second deploy,
  a rollback, a broken release and a release the PHP cannot run against the replica.

Open items:

- French and Italian catalogues are machine drafts waiting for a native reviewer; German waits for
  the owner's review (ADR-0012).
- Not yet run: the M0 checks on the owner's Mac with OrbStack, the first nightly run, and the
  owner's first deploy to the demo site, which answers the hosting's open questions (web server
  extensions, the link as site folder, the cache reset).
- The tag `m0` follows when the exit gate and the nightly run pass on main.
