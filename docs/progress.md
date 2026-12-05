# Progress ledger

The state of each phase of the catalog's plan, updated at every phase exit gate.

| Phase                              | Milestone | State     | Catalog commit     | Tag |
| ---------------------------------- | --------- | --------- | ------------------ | --- |
| P0 Foundation and walking skeleton | M0        | In review | see `catalog.lock` | —   |

## P0 — Foundation and walking skeleton

Decisions: ADR-0015 (versions and containers), ADR-0016 (conventions), ADR-0017 (proposed: Vite+
instead of ESLint and Prettier, awaiting the owner).

- Starter kit pinned to exact versions; project-owned Compose file (PHP-FPM 8.4, nginx,
  MariaDB 10.11 configured like the target, Mailpit, Playwright).
- Every gate of pipeline stages 1 to 6 runs through `bin/check`; `make selftest` plants a boundary
  violation, an untested `Must` and a surviving mutant, and each fails the build.
- Localisation scaffolding: four catalogues, review and terminology files, the generated Swiss
  German catalogue and the pseudo-locale.
- Design tokens, `components/ui` with a component test and axe check per component, and the design
  gallery checked with axe in light and dark.
- Sign-in renders in all four locales and the pseudo-locale with no axe violation.

Open items:

- Licence not chosen yet.
- French and Italian catalogues are machine drafts waiting for a native reviewer; German waits for
  the owner's review (ADR-0012).
- Not yet run: the M0 checks on the owner's Mac with OrbStack and the first nightly run.
- The milestone test tagged `@M0` and the tag `m0` follow when the exit gate passes on main.
