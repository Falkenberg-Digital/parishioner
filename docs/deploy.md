# Deploy runbook

How a release reaches the hosting, and how to take it back (ADR-0021, ADR-0022; NFR-OPS-017). The
same steps run against the container replica in continuous integration (`make rehearse`), so this
runbook is tested on every change.

Only the owner deploys to a real environment. The implementer builds and rehearses.

## What runs where

| Where                             | What                                                                                                              |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| GitHub Actions, workflow `deploy` | Builds the release from a commit whose `ci` run passed, then runs `bin/deploy`                                    |
| The hosting, over SSH             | `rsync` of the release, the probe, `php artisan` for caches, provisioning and migrations, the switch of `current` |
| Each site, over HTTPS             | `/_deploy/reset` (with the deploy token) and `/healthz`                                                           |

Layout on the hosting, outside every site's public folder:

```
~/parishioner/
  releases/<UTC time>-<commit>/   one release; the newest five are kept, plus current and previous
  current -> releases/<name>
  shared/storage/                 Laravel's storage, linked into every release
  shared/.env                     the application's settings, mode 600, linked into every release
```

Every tenant site's folder in the provider's console is `~/parishioner/current/public`.

## First set-up (once per environment)

1. **Sites.** In the provider's console, create each site as an Apache/PHP 8.4 site with
   `~/parishioner/current/public` as its folder. Set no environment variables there: a variable set
   in the console overrides the settings file and can be read by everyone with console access.
2. **Databases.** Create the central database and its runtime user with the provisioning
   interface, then the migration user (data and DDL rights on the central database and on every
   tenant database). Give the runtime user only `SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY
   TABLES, LOCK TABLES` (ADR-0019). Note the full names, prefix included.
3. **SSH.** Put the host's key into a `known_hosts` file (`ssh-keyscan -t ed25519 <host>`, checked
   against the provider's fingerprint) and create a deploy key pair. If the PHP environment refuses
   keys, the workflow signs in with the password instead (`SSHPASS`).
4. **GitHub environment.** In the code repository's settings, create the environment `demo` with
   the owner as required reviewer, and add these secrets to it:

    | Secret                                    | Value                                                                      |
    | ----------------------------------------- | -------------------------------------------------------------------------- |
    | `DEPLOY_HOST`, `DEPLOY_USER`              | the SSH host and user                                                      |
    | `DEPLOY_SSH_KEY` or `DEPLOY_SSH_PASSWORD` | the private deploy key, or the password                                    |
    | `DEPLOY_KNOWN_HOSTS`                      | the line from step 3                                                       |
    | `DEPLOY_TOKEN`                            | a random value of at least 32 characters; the same as in the settings file |

    and this variable: `DEPLOY_SITES`, the sites' base URLs separated by spaces
    (`https://demo.example.ch`).

5. **Settings file.** From your own machine, with the same `DEPLOY_*` values in your shell, write
   the settings; the values travel over SSH on standard input and are never printed:

    ```sh
    bin/deploy settings
    ```

    Type one `KEY=VALUE` per line and an empty line to finish. The file needs at least:
    `APP_NAME`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (`base64:` and 32 random bytes),
    `APP_URL`, `DB_CONNECTION=mariadb`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`,
    `DB_PASSWORD`, `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD`, `MAIL_MAILER=smtp` with
    `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, and
    `DEPLOY_TOKEN`. Run it again to change single values; other keys stay.

6. **Task planner** (ADR-0020): from phase P1, when the drain exists.

## Deploy

Start the workflow **deploy** in GitHub Actions with the environment and the commit (default: the
head of `main`), and approve it. It refuses a commit whose `ci` run did not pass. The steps, each of
which stops the deploy when it fails:

1. upload the release with `rsync` into `releases/<name>` and link `shared/`;
2. **probe**: the command line PHP, then the web server's PHP, against the release's
   `PLATFORM.json`; a difference stops the deploy before anything changes;
3. `config:cache`, `route:cache`, `view:cache` in the release;
4. `platform:provision-database` for the central database (converts it on the first deploy only),
   then the migrations as the migration user, while the old release still serves; each tenant
   database follows from phase P1;
5. switch `current` in one rename;
6. for each site: a one-off reset file in every release, then `/_deploy/reset` with the token until
   the new release answers it with `platform ok`, then `/healthz` until it names the new release;
7. if a site does not, within 120 seconds: switch back, reset again, and fail with the name of the
   release that serves;
8. remove all but the newest five releases, current and previous.

The log names each step; the last line says which release serves.

## Rollback

Start the workflow **deploy** with _rollback_ ticked, or run `bin/deploy rollback` with the
`DEPLOY_*` values. It switches to the release before the current one with steps 5 to 7.
Migrations are not undone: every migration is backward-compatible (NFR-OPS-001), so the previous
release reads the newer schema.

## When something fails

| Message                                                                      | Meaning and what to do                                                                                                                            |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `no settings file shared/.env`                                               | Run the first set-up, step 5.                                                                                                                     |
| `the command line PHP lacks …` or `the web server's PHP: platform missing …` | The hosting lacks an extension or runs another PHP minor version. Nothing changed. Ask the provider, or record a decision to drop the dependency. |
| `… does not reset to <name>`                                                 | The new release does not run on the web server. It was switched back; read the provider's error log (`~/ik-logs/` over SSH).                      |
| `switched back; <name> serves`                                               | The deploy failed and the previous release serves again.                                                                                          |
| `the first release does not answer`                                          | Nothing served before; `current` was removed again.                                                                                               |
| An SSH session ends with status 255 and no message                           | The hosting dropped the session; `bin/deploy` keeps standard input open to avoid this. Re-run.                                                    |

## Rehearsal

`make rehearse` starts the replica (`docker compose --profile replica`), writes its settings,
builds a release and runs: a first deploy, a second deploy, a rollback, a broken release that is
switched back, a release with a missing extension that stops at the probe, and the reset address
without the token. Continuous integration runs it after `make check`.
