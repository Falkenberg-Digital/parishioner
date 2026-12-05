# Deploy runbook

How a release reaches the hosting, and how to take it back (ADR-0021, ADR-0022; NFR-OPS-017). The
same steps run against the container replica in continuous integration (`make rehearse`), so this
runbook is tested on every change.

Only the owner deploys to a real environment. The implementer builds and rehearses.

## What runs where

| Where                                      | What                                                                                                              |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| GitHub Actions, workflow `deploy`          | Builds the release from a commit whose `ci` run passed, then runs `bin/deploy`                                    |
| GitHub Actions, workflow `deploy-settings` | Writes the server's settings file from the environment's secrets                                                  |
| The hosting, over SSH                      | `rsync` of the release, the probe, `php artisan` for caches, provisioning and migrations, the switch of `current` |
| Each site, over HTTPS                      | `/_deploy/reset` (with the deploy token) and `/healthz`                                                           |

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
3. **SSH.** The hosting signs in with the SSH user's password only. Note the host, the user and the
   password from the provider's console. Get the host's key line with
   `ssh-keyscan -t ed25519 <host>` and check its fingerprint (`ssh-keygen -lf -` with the line on
   standard input) against the one the provider shows.
4. **GitHub environment.** In the code repository's settings, create the environment `demo` with
   the owner as required reviewer, and add these secrets to it. They live only there: nobody needs
   a copy on their own machine.

    | Secret                       | Value                                                                      |
    | ---------------------------- | -------------------------------------------------------------------------- |
    | `DEPLOY_HOST`, `DEPLOY_USER` | the SSH host and user                                                      |
    | `DEPLOY_SSH_PASSWORD`        | the SSH password                                                           |
    | `DEPLOY_KNOWN_HOSTS`         | the line from step 3                                                       |
    | `DEPLOY_TOKEN`               | a random value of at least 32 characters (a password manager can make one) |
    | `APP_SETTINGS`               | the application's settings, one `KEY=VALUE` per line (below)               |

    and this variable: `DEPLOY_SITES`, the sites' base URLs separated by spaces
    (`https://demo.example.ch`). `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_KNOWN_HOSTS` and
    `DEPLOY_SITES` are not secret: the workflows read each of them as a secret or, if there is
    none, as a variable of the environment. A host that accepts keys can use `DEPLOY_SSH_KEY`, a private key,
    instead of the password.

    `APP_SETTINGS` needs at least:

    ```
    APP_NAME=Parishioner
    APP_URL=https://demo.example.ch
    DB_CONNECTION=mariadb
    DB_HOST=…
    DB_PORT=3306
    DB_DATABASE=…
    DB_USERNAME=…
    DB_PASSWORD=…
    DB_MIGRATION_USERNAME=…
    DB_MIGRATION_PASSWORD=…
    MAIL_MAILER=smtp
    MAIL_HOST=…
    MAIL_PORT=…
    MAIL_USERNAME=…
    MAIL_PASSWORD=…
    MAIL_FROM_ADDRESS=…
    ```

    Blank lines and lines starting with `#` are ignored. A value with spaces or `#` goes in double
    quotes: `APP_NAME="Parishioner Demo"`. The workflow checks every line with the application's
    own dotenv parser before it connects, and names a refused line by its number and key. Leave out `APP_KEY`, `DEPLOY_TOKEN`,
    `APP_ENV` and `APP_DEBUG`: the workflow adds them.

5. **Settings file.** Start the workflow **deploy-settings** in GitHub Actions with the environment,
   and approve it. It writes `~/parishioner/shared/.env` (mode 600) over SSH from `APP_SETTINGS`,
   adds `DEPLOY_TOKEN`, `APP_ENV=production` and `APP_DEBUG=false`, and on the first run generates
   `APP_KEY` on the server, where it stays. No value is printed in the log. To change a value,
   change the secret and run the workflow again; keys that are not in the secret stay as they are,
   and the `APP_KEY` is kept.

    Without GitHub, `make deploy-settings` does the same from the application container on your
    own machine: it asks for the SSH password and the `KEY=VALUE` lines and shows neither.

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

Start the workflow **deploy** with _rollback_ ticked. It switches to the release before the
current one with steps 5 to 7. Without GitHub, `bin/deploy rollback` does the same in the
application container, with the `DEPLOY_*` values set and the password typed at its prompt.
Migrations are not undone: every migration is backward-compatible (NFR-OPS-001), so the previous
release reads the newer schema.

## When something fails

| Message                                                                      | Meaning and what to do                                                                                                                            |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `no settings file shared/.env`                                               | Run the first set-up, step 5.                                                                                                                     |
| `check-settings: line N (KEY): …`                                            | That line of `APP_SETTINGS` cannot be read by the application; nothing was written. Quote a value with spaces: `KEY="two words"`.                 |
| `the environment has no APP_SETTINGS secret`                                 | Add the secret to the environment (first set-up, step 4).                                                                                         |
| `the command line PHP lacks …` or `the web server's PHP: platform missing …` | The hosting lacks an extension or runs another PHP minor version. Nothing changed. Ask the provider, or record a decision to drop the dependency. |
| `… does not reset to <name>`                                                 | The new release does not run on the web server. It was switched back; read the provider's error log (`~/ik-logs/` over SSH).                      |
| `switched back; <name> serves`                                               | The deploy failed and the previous release serves again.                                                                                          |
| `the first release does not answer`                                          | Nothing served before; `current` was removed again.                                                                                               |
| An SSH session ends with status 255 and no message                           | The hosting dropped the session; `bin/deploy` keeps standard input open to avoid this. Re-run.                                                    |
| `Permission denied (password,…)`                                             | The SSH password is wrong, or the user is not allowed to sign in over SSH. Check it in the provider's console and in the `demo` secrets.          |
| `Host key verification failed`                                               | `DEPLOY_KNOWN_HOSTS` does not hold the host's current key. Repeat step 3.                                                                         |

## Rehearsal

`make rehearse` starts the replica (`docker compose --profile replica`), which signs in with a
password like the hosting. It checks that a wrong password is refused, writes the settings, builds a
release and runs: a first deploy, a second deploy, a rollback (signed in with a key, so that path
stays tested), a broken release that is switched back, a release with a missing extension that
stops at the probe, and the reset address without the token. Continuous integration runs it after
`make check`.
