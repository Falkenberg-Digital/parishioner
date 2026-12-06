# Deploy runbook

How a release reaches the hosting, and how to take it back (ADR-0021, ADR-0022, ADR-0026, ADR-0028; NFR-OPS-017). The
same steps run against the container replica in continuous integration (`make rehearse`), so this
runbook is tested on every change.

Only the owner deploys to a real environment. The implementer builds and rehearses.

## What runs where

| Where                             | What                                                                                                              |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| GitHub Actions, workflow `deploy` | Checks everything first (preflight), builds the release, writes the server's settings file, runs `bin/deploy`     |
| The hosting, over SSH             | `rsync` of the release, the probe, `php artisan` for caches, provisioning and migrations, the switch of `current` |
| Each site, over HTTPS             | `/_deploy/reset` (with the deploy token) and `/healthz`                                                           |
| The provider's task planner       | The drain address `/_drain/<signature>`, at its shortest interval                                                 |

Layout on the hosting, outside every site's public folder:

```
~/parishioner/
  releases/<UTC time>-<commit>/   one release; the newest five are kept, plus current and previous
  current -> releases/<name>
  shared/storage/                 Laravel's storage, linked into every release
  shared/.env                     the application's settings, mode 600, linked into every release
  site-backups/                   a site folder the deploy replaced by its link, kept as it was
~/sites/<host name> -> ~/parishioner/current/public   (Infomaniak; made by the deploy)
```

Every tenant site serves `~/parishioner/current/public`: at Infomaniak through a link at
`~/sites/<host name>`, which the deploy makes (ADR-0028).

## First set-up (once per environment)

1. **Sites.** In the provider's console, create each site as an Apache/PHP 8.4 site and leave its
   folder as the console makes it. At Infomaniak that is `~/sites/<host name>`, for example
   `~/sites/parishioner-demo.falkenberg.digital`; the deploy moves that folder aside to
   `~/parishioner/site-backups/` and puts a link to `~/parishioner/current/public` in its place
   (ADR-0028). The preflight says what it will do for each site. A hosting without `~/sites/` needs
   the site's folder set to `~/parishioner/current/public` in its console. Set no environment
   variables there: a variable set in the console overrides the settings file and can be read by
   everyone with console access.
2. **Databases.** Create the central database and its runtime user with the provisioning
   interface, then the migration user (data and DDL rights on the central database and on every
   tenant database). Give the runtime user only `SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY
   TABLES, LOCK TABLES` (ADR-0019). Note the full names, prefix included.
3. **SSH.** The hosting signs in with the SSH user's password only. Note the host, the user and the
   password from the provider's console. Get the host's key line with
   `ssh-keyscan -t ed25519 <host>` and check its fingerprint (`ssh-keygen -lf -` with the line on
   standard input) against the one the provider shows.
4. **GitHub environment.** Everything below is entered on github.com; nobody needs a copy on their
   own machine. The example values are the demo's; a `…` is yours to fill in.

    1. Open **github.com/Falkenberg-Digital/parishioner → Settings** (the tab with the gear) **→
       Environments** (left column, under _Code and automation_) **→ New environment**, name it
       `demo`, **Configure environment**. Tick **Required reviewers**, add yourself, **Save
       protection rules**. (Once it exists: **Environments → demo**.)
    2. On the same page, under **Environment secrets**, press **Add environment secret** once for
       each row. **Name** is the left column exactly, **Value** the right one, pasted without
       quotes around it and without a trailing space.

        | Name                  | Value (example)                                                                               |
        | --------------------- | --------------------------------------------------------------------------------------------- |
        | `DEPLOY_SSH_PASSWORD` | the SSH user's password from the provider's console                                           |
        | `DEPLOY_TOKEN`        | 40 random letters and digits, e.g. from a password manager: `q7Rk2…` (at least 32, no spaces) |
        | `APP_SETTINGS`        | the application's settings, the whole block below, line by line                               |

    3. Under **Environment variables**, press **Add environment variable** once for each row. These
       are not secret; each may also be a secret of the same name, and a secret wins.

        | Name                 | Value (example)                                                                                             |
        | -------------------- | ----------------------------------------------------------------------------------------------------------- |
        | `DEPLOY_HOST`        | `st8nl.ftp.infomaniak.com` (host name only: no user, no `ssh://`)                                           |
        | `DEPLOY_USER`        | `st8nl_parish`                                                                                              |
        | `DEPLOY_KNOWN_HOSTS` | the one line of step 3, e.g. `st8nl.ftp.infomaniak.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA…`               |
        | `DEPLOY_SITES`       | `https://parishioner-demo.falkenberg.digital` (several separated by spaces; without `https://` it is added) |

    `APP_SETTINGS` for the demo. The host names are the provider's; the database and user names
    are examples: copy yours from the console's database page, prefix included.

    ```
    APP_NAME="Parishioner Demo"
    APP_URL=https://parishioner-demo.falkenberg.digital
    DB_HOST=st8nl.myd.infomaniak.com
    DB_PORT=3306
    DB_DATABASE=st8nl_parishioner_central
    DB_USERNAME=st8nl_app
    DB_PASSWORD=…
    DB_MIGRATION_USERNAME=st8nl_migrate
    DB_MIGRATION_PASSWORD=…
    MAIL_MAILER=log
    ```

    With mail sent for real, replace `MAIL_MAILER=log` with:

    ```
    MAIL_MAILER=smtp
    MAIL_HOST=mail.infomaniak.com
    MAIL_PORT=587
    MAIL_USERNAME=demo@falkenberg.digital
    MAIL_PASSWORD=…
    MAIL_FROM_ADDRESS=demo@falkenberg.digital
    MAIL_FROM_NAME="Parishioner Demo"
    ```

    Rules: one `KEY=VALUE` per line; blank lines and lines starting with `#` are ignored; a value
    with a space or `#` goes in double quotes, as `APP_NAME` above. Leave out `APP_KEY`,
    `DEPLOY_TOKEN`, `APP_ENV` and `APP_DEBUG`: the workflow adds them. A host that accepts keys can
    use the secret `DEPLOY_SSH_KEY`, a private key, instead of `DEPLOY_SSH_PASSWORD`.

5. **First deploy.** Start the workflow as in _Deploy_ below. Its preflight checks every value of
   step 4 before anything is built or changed, and lists every problem at once with what to fix.
   The deploy then writes `~/parishioner/shared/.env` (mode 600) and generates `APP_KEY` on the
   server, where it stays. Every later deploy rewrites the settings file from `APP_SETTINGS`, so a
   changed secret takes effect with the next deploy; keys that are not in the secret stay, and the
   `APP_KEY` is kept.

    Without GitHub, `make deploy-settings` writes the settings file from the application container
    on your own machine: it asks for the SSH password and the `KEY=VALUE` lines and shows neither.

6. **Task planner** (ADR-0020, ADR-0036). Background work runs in a drain: after any request that
   queued work, and when the provider's task planner calls the drain address. Print the address on
   the hosting with `php artisan platform:drain --address` (it is signed by `APP_KEY`, so it changes
   only with the key), then, in the provider's console, add a task on one site that calls
   `https://<host name><address>` at the shortest interval the plan allows (15 minutes on shared
   hosting). A wrong address answers 404. `php artisan platform:drain` runs a drain by hand, and
   `php artisan platform:dead-letters` lists the jobs that used up their five attempts
   (`--replay=<identifier>` queues one again).

    Each drain also runs the scheduled tasks that are due, for every active tenant, and records each
    run in the central table `platform_schedule_runs`. A task that has not succeeded within its
    interval plus its window is logged as critical, once per window. The only task so far is
    `audit.retention`: once a day it removes the audit records older than the tenant setting
    `audit.retention_months`, which is **24 months by default** and never less than 6, and records
    the removal in the audit trail.

7. **Tenants.** Onboard each tenant as in _Onboarding a tenant_ below. Until then every site
   answers 404, except `/healthz`, `/_deploy/reset` and the drain address.

## Onboarding a tenant

A tenant is one parish or church community with its own database (ADR-0002, ADR-0031). The
`DB_*` values of the settings file name the central database, which holds only the registry of the
tenants and the platform's queue.

1. In the provider's console, create the tenant's database and its runtime user with the rights of
   step 2 above, and give the migration user data and DDL rights on it. Create the site for each
   of the tenant's host names as in step 1, add each host name to `DEPLOY_SITES` and deploy once,
   so the site links to `current/public`.
2. On the hosting, over SSH, register the tenant. The command converts the empty database to
   `utf8mb4`, migrates it, registers the host names and records who did it; it reads the runtime
   user's password from standard input, so it never appears on the command line or in the shell's
   history:

    ```sh
    cd ~/parishioner/current
    read -rs password && printf '%s' "$password" | php artisan platform:tenant-create baden \
        --host=pfarrei-baden.example.ch --database=st8nl_baden --username=st8nl_baden_app \
        --operator=<your name> --password-stdin; unset password
    ```

    The key (`baden`) is 2 to 40 lower case letters, digits and inner hyphens; it names the
    tenant's folders and cannot change. Running the command again for a registered key changes
    nothing. Every later deploy migrates the tenant's database with the central one.

3. Create the tenant's first administrator. The command prints a one-time password once; hand it
   over in person or by phone. At the first sign-in the administrator chooses a password and enrols
   a second factor, and can then grant permissions to others under **Accounts** (ADR-0034):

    ```sh
    php artisan accounts:create-administrator baden --first-name=Anna --last-name=Muster \
        --email=anna.muster@example.ch --username=anna.muster --operator=<your name>
    ```

4. To stop serving a tenant, run
   `php artisan platform:tenant-status baden suspended --operator=<your name>`; this ends every
   session of the tenant at once. `active` serves it again; `closed` marks
   it as ended and serves nothing. Each change is recorded with the operator and the time in the
   central table `platform_operations`.

## Deploy

Open **github.com/Falkenberg-Digital/parishioner → Actions → deploy** (left column) **→ Run
workflow** (right, above the list), keep _Use workflow from: main_, environment `demo`, commit
`main` (or a commit, branch or tag), _rollback_ unticked, **Run workflow**. Open the run and press
**Review deployments → demo → Approve and deploy**.

First the **preflight** checks, and lists every problem at once (each also as an annotation on the
run's summary page); nothing is built or changed while one remains:

- every value of the first set-up, step 4, is there and has the right form;
- every line of `APP_SETTINGS`, with the application's own dotenv parser, and the keys the
  application needs;
- the commit's `ci` run passed;
- each site answers over HTTPS;
- the SSH sign-in works, the server has PHP on the command line, and `~/parishioner` can be written.

Then the release is built, the settings file is written, and the steps run, each of which stops the
deploy when it fails:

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

Start the workflow **deploy** as above with _rollback_ ticked; the preflight checks the SSH values
and the sites. It switches to the release before the
current one with steps 5 to 7. Without GitHub, `bin/deploy rollback` does the same in the
application container, with the `DEPLOY_*` values set and the password typed at its prompt.
Migrations are not undone: every migration is backward-compatible (NFR-OPS-001), so the previous
release reads the newer schema.

## When something fails

| Message                                                                      | Meaning and what to do                                                                                                                            |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `preflight: N problem(s); nothing was built or changed`                      | Each numbered line names a value and what is wrong with it. Correct them all (first set-up, step 4) and run the workflow again.                   |
| `APP_SETTINGS line N (KEY): …`                                               | That line cannot be read by the application. Quote a value with spaces: `KEY="two words"`.                                                        |
| `SSH sign-in as … failed`                                                    | Check `DEPLOY_USER` and `DEPLOY_SSH_PASSWORD` against the provider's console.                                                                     |
| `… does not answer`                                                          | The site does not exist yet in the provider's console, or its domain does not point to it.                                                        |
| `the ci run of this commit did not pass`                                     | Deploy a commit whose `ci` run is green (Actions → ci).                                                                                           |
| `the server's settings file (shared/.env) is refused`                        | A line on the server cannot be read (named above). Correct `APP_SETTINGS`; the next deploy rewrites the file.                                     |
| `no settings file shared/.env`                                               | The settings were not written; run the workflow **deploy**, which writes them first.                                                              |
| `the command line PHP lacks …` or `the web server's PHP: platform missing …` | The hosting lacks an extension or runs another PHP minor version. Nothing changed. Ask the provider, or record a decision to drop the dependency. |
| `… does not reset to <name>`                                                 | The new release does not run on the web server. It was switched back; read the provider's error log (`~/ik-logs/` over SSH).                      |
| `switched back; <name> serves`                                               | The deploy failed and the previous release serves again.                                                                                          |
| `the first release does not answer`                                          | Nothing served before, so it stays as `current`; the message above it says why.                                                                   |
| `… does not serve the deploy folder`                                         | The site's folder in the console is not the path named. Set it (first set-up, step 1) and deploy again.                                           |
| An SSH session ends with status 255 and no message                           | The hosting dropped the session; `bin/deploy` keeps standard input open to avoid this. Re-run.                                                    |
| `Permission denied (password,…)`                                             | The SSH password is wrong, or the user is not allowed to sign in over SSH. Check it in the provider's console and in the `demo` secrets.          |
| `Host key verification failed`                                               | `DEPLOY_KNOWN_HOSTS` does not hold the host's current key. Repeat step 3.                                                                         |

## Rehearsal

`make rehearse` starts the replica (`docker compose --profile replica`), which signs in with a
password like the hosting. It checks that a wrong password is refused, writes the settings, builds a
release and runs: a first deploy, the onboarding of a tenant, a second deploy, a rollback (signed in with a key, so that path
stays tested), a broken release that is switched back, a release with a missing extension that
stops at the probe, and the reset address without the token. Continuous integration runs it after
`make check`.
