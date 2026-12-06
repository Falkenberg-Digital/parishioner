# Working in this repository

This is the code repository of the parish administration platform. The requirements, the
guardrails and the decision log live in the catalog repository,
`Falkenberg-Digital/parishioner-catalog`, at the commit pinned in `catalog.lock`; `make catalog`
checks it out into `.catalog/`. The catalog's rules apply here, to people and AI agents alike:
read `.catalog/AGENTS.md`, `.catalog/requirements/architecture/guardrails.md` and
`.catalog/plan/phases.md` before changing anything.

## Rules

1. **Refer to the catalog by identifier only.** Requirements (`FR-…`, `NFR-…`), open questions and
   decisions (`ADR-NNNN`) are named, never copied.
2. **Name the decisions.** Every commit names the decisions it implements or depends on with a
   trailer, `Decision: ADR-0016`. A commit that changes `composer.json`, `package.json`,
   `modules.json`, `guardrails.json`, `scope.json` or `tools/src/Modules.php` fails gate D3
   without one.
3. **Record new decisions in the catalog first.** A choice that meets a trigger of the catalog's
   decision rules goes into `decisions/` of the catalog, in a pull request there, before or
   together with the code change. Then bump `catalog.lock` to a commit that contains it.
4. **Tag tests with requirements.** PHP tests use `#[Requirement('ID')]`; Vitest and Playwright
   tests put `@ID` in the test title. Gate D1 traces every `Must` of the phases in `scope.json`.
5. **Every interface text is a translation key**, added to all four catalogues in the same change
   with its review state and an English context note (NFR-I18N-017).
6. **Thresholds only tighten.** Exclusion lists in `guardrails.json` only shrink, unless a newer
   decision says otherwise.
7. **Done means green.** Run `make check` before declaring a task done; a task is not done while a
   gate is red. Never skip, disable or weaken a test or a gate to get green.
8. **Run everything in the containers.** Use the `make` targets; install nothing on the host.

## Where things are

See the layout table in [README.md](README.md). Generated files (`deptrac.yaml`,
`docs/architecture/modules.md`, `docs/traceability.md`, `lang/de_CH.json`, `lang/en_XA.json`, and the
favicons `public/favicon.svg`, `public/favicon.ico`, `public/apple-touch-icon.png`) are rewritten by
`make generate`; edit their sources instead. The logo's source is
`resources/js/components/ui/logo/shapes.json` with the `--logo-*` tokens (ADR-0029).
