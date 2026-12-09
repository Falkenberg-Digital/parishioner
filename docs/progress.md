# Progress ledger

The state of each phase of the catalog's plan, updated at every phase exit gate.

| Phase                              | Milestone | State | Catalog commit | Tag |
| ---------------------------------- | --------- | ----- | -------------- | --- |
| P0 Foundation and walking skeleton | M0        | Done  | `96a1e7f`      | m0  |
| P1 Platform core                   | M1        | Done  | `f44640e`      | m1  |
| P2 Bookings and resources          | M2        | Done  | `4b65ccf`      | m2  |
| P3 Lists, search and calendars     | M3        | Done  | `c66a8f0`      | m3  |
| P4 People, absences and notices    | M4        | Gate  | `3f1f3fd`      |     |

## P0 — Foundation and walking skeleton

Decisions: ADR-0015 (versions and containers), ADR-0016 (conventions), ADR-0017 (Vite+ instead of
ESLint and Prettier), ADR-0018 (MIT licence),
ADR-0019 (database provisioning), ADR-0020 (PHP alone), ADR-0021, ADR-0022 and ADR-0026 (release delivery, password sign-in, preflight, settings written by the deploy), ADR-0027 (CI scope by changed paths), ADR-0028 (the hosting's site folder as a link to the release), ADR-0029 (logo).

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

Exit gate M0, met on 2026-12-06:

- `make check`, `make selftest`, `make rehearse` and `make gate PHASE=0` pass on main in CI, and the
  nightly pipeline passed on main ([run 47626602963](https://github.com/Falkenberg-Digital/parishioner/actions/runs/47626602963), 1,000 cases per property, started by hand because GitHub dropped the first
  scheduled run).
- On the owner's Mac with OrbStack, from a clean checkout: the README's setup block, `make selftest`
  and `make e2e` pass.
- The owner's first deploy to the demo site (deploy run 47587420051, release
  `20261206T002336Z-b88656d`) answered the hosting's open questions: the probe found the web
  server's PHP extensions; the site folder `~/sites/<host>` is now a link to the current release's
  `public` folder (ADR-0028); the cache reset and the health check passed.

Open items:

- French and Italian catalogues are machine drafts waiting for a native reviewer; German waits for
  the owner's review (ADR-0012). Neither is part of the M0 exit gate.

## P1 — Platform core

Decisions: ADR-0031 (tenancy in Platform), ADR-0032 (accounts, sign-in by username, sessions per
tenant), ADR-0033 (session limits, no remember-me, session list and warning), ADR-0034 (permissions
with parish scope, account administration, second factor for administrators), ADR-0035 (audit
trail), ADR-0036 (drain, outbox and scheduled tasks), ADR-0037 (invitations and deleting
accounts), ADR-0038 (time zones and languages per tenant), ADR-0039 (regions and parishes, proposed),
ADR-0040 (security headers, error pages and structured logs), ADR-0041 (application shell),
ADR-0042 (request rules), ADR-0043 (names), ADR-0044 (contact fields), ADR-0045 (access tokens),
ADR-0046 (token lifetimes, proposed).

- Tenancy (step 1 and 2): the host name selects the tenant, each tenant has its own database and its
  own cache and session files; `platform:tenant-create`, `platform:tenant-status` and
  `platform:migrate` onboard, suspend and migrate tenants, and record what they did; jobs carry their
  tenant. The isolation test tries every entry point of this phase against the other tenant.
- Accounts (step 3, first part): accounts belong to a person, sign in by username, and choose a
  password under the policy of ADR-0032; failed sign-ins meet a growing delay; the second factor is
  Fortify's. The seeded local account is `test` with `parishioner-dev`.
- Sessions (step 3, second part): each tenant's idle period and absolute lifetime end sessions;
  every page warns five minutes before and extends an idle session; users list their sessions and
  end one or all others; a password change ends the others. There is no "remember me".

- Permissions (step 4): the seven permissions are granted per account, for the whole tenant or for
  named parishes, and checked on every request; a change applies to the next request. Holders of
  administer tenant list the accounts under `/admin/accounts`, grant and withdraw permissions,
  deactivate and reactivate accounts, issue a one-time password and end all sessions of an account;
  they must enrol a second factor first. `accounts:create-administrator` creates a tenant's first
  administrator. The seed adds the account `admin` (also `parishioner-dev`) and one parish per tenant.

- Audit trail (step 5, first part): sign-ins, failed sign-ins, sign-outs, password and second-factor
  changes, account changes, ended sessions, permission changes and setting changes are recorded in
  the tenant's `audit_records`, in the transaction of the change, with the actor, the time and the
  source; nothing updates or deletes a record. Administrators read and filter it under
  `/admin/audit`.

- Drain (step 5, second part): every tenant has its own queue, and bulk work a second one; the
  drain takes one job from each in turn under a lock that only one drain holds, after a response
  that queued work, from the task planner's signed address or from `platform:drain`. Failed attempts
  are recorded with their tenant, jobs are tried five times with growing delays, and
  `platform:dead-letters` lists and replays the rest.

- Outbox (step 5, third part): a module adds a message through Platform's `Outbox` in the
  transaction of its change, naming a key, a `MessageHandler` and a payload. Every drain first moves
  each served tenant's new messages into the tenant's queue; the handler runs once per key, and a
  repeated delivery is only counted in `processed_messages`. A request that added a message drains
  after its response.

- Scheduled tasks (step 5, fourth part): a task implements Platform's `ScheduledTask` (name,
  interval, window) and is tagged `platform.scheduled-tasks`. Each drain queues a due task once per
  active tenant, however many intervals were missed, records every run with its start, end and
  outcome, and logs a missed window as critical. The first task, `audit.retention`, removes audit
  records older than `audit.retention_months` (24 by default, at least 6) and records the removal.

- Invitations and deleting accounts (ADR-0037): under **Accounts → Invite a person** an
  administrator enters name, e-mail address and the language of the mail. The drain mails a
  single-use link (only its hash is stored), which works for 7 days by default; the person chooses
  a username and a password and signs in with no permissions until granted. Invitations can be
  withdrawn or sent again. A deactivated account can be deleted; the person stays. Locally the mail
  arrives in Mailpit at <http://localhost:8025>.

- Time and language (step 6, ADR-0038): under **Settings** administrators choose the tenant's
  languages (English always, all four until changed), its country, time zone, date order and first
  day of the week; every change is audited. Each user may pick a language in the profile; a language
  the tenant turned off falls back to English, and without a choice the browser's languages decide
  among the enabled ones. Every page receives a `formatting` context, and dates and times are shown
  in the tenant's zone, never the browser's. Platform's `Zones` converts between instants and wall
  times; a time in the spring gap moves forward, a repeated autumn time is the earlier instant.

- Regions and parishes (step 7, first part, ADR-0039): under **Parishes** administrators add,
  rename, reorder, deactivate and reactivate parishes and regions and put a parish into a region. A
  short code is fixed once the parish exists, and the last active parish stays active. In the grant
  form a region ticks its active parishes; grants always store parishes, and a deactivated parish
  stays on a grant that names it but is never added again. ADR-0039 waits for the owner's acceptance.

- Headers, errors and logs (step 7, second part, ADR-0040): every response carries a strict content
  security policy (own origin only, no inline script) and the frame, sniffing, referrer and
  permissions headers. Every request gets a correlation identifier in `X-Request-Id`; a failure
  shows a plain page in the user's language, and a 500 or 503 page shows the identifier to quote.
  Logs are JSON lines in `storage/logs/laravel.log`, each with the correlation identifier, the
  tenant key and the account id; a database error loses its statement and values. A test drives
  sign-in, password change, invitation and a database error with markers and fails on any marker in
  the log.

- Application shell (step 8, ADR-0041): every signed-in page shows the tenant's name and the
  parishes the account's grants reach; administrators name the tenant under **Settings** (until
  then its key stands in). The account menu switches the interface language. Dialogs, sheets and
  menus are Bits UI primitives, so focus moves in, stays and comes back; the main menu on a phone
  is a sheet. A skip link, landmarks, one level-one heading per page, a focus ring that no utility
  removes, targets of at least 24 pixels (44 for the main menu) and no motion under reduced motion
  are part of the shell. An end-to-end test signs in as an administrator with a second factor and
  checks every signed-in page with axe in both themes, the skip link and focus ring, the target
  sizes and reflow at 320 pixels.

- Request rules (ADR-0042): addresses carry ids and opaque tokens only, and no route serves stored
  files by path. A request with a password, a code or a token in its query string, or the session's
  name in the query or the form, is refused with 400 and audited as `request.refused` with the
  field names only. The session cookie is HttpOnly, SameSite lax and Secure over HTTPS; the
  anti-forgery check is tested enforced. A plain request goes to HTTPS when the system's address
  is HTTPS. Bodies over 1 MB get 413, the audit list stops at page 10,000, and saving several
  settings is one transaction. Every refused permission check is audited as `access.refused`. The
  external origins a tenant may contact are configuration, empty now, and listed under
  **Settings**. `SpreadsheetCell` keeps a cell that starts like a formula as text, for later exports.

- Names, contact data and access tokens (ADR-0043 to ADR-0046): the accounts list is sorted by
  family name with the collation of the interface language and searched by name or username,
  ignoring case, accents and the umlaut spellings (`muller`, `mueller` and `Müller` all find
  Müller). A person's e-mail address reaches a response only for an account with the contact-data
  permission or for the person's own account; otherwise the field is absent. Access tokens for the
  calendar feeds, personal pages and machine clients of later phases are random values stored as
  hashes, bound to a kind and a scope, refused when revoked, expired or when their account is not
  active, and never a permission of their own. Their holder lists, replaces and revokes them under
  **Settings → Access tokens**; an administrator revokes all tokens of an account. A replaced feed
  or machine token keeps working for one day, a personal page token not at all. The lifetimes (12
  months, 90 days, 30 days) are proposed to the owner in ADR-0046.

- Milestone M1 (`tests/e2e/milestone-m1.spec.ts`, `@M1`): tenant A answers in English and tenant B
  in German on their own host names; the administrator of tenant B signs in with a second factor
  and grants a permission; the audit trail shows the change with actor and time; the user's next
  request shows the new reach without a new sign-in; and the sessions of tenant B are not valid on
  tenant A. The isolation of every route and job is proven by the tenancy tests of steps 1 and 2.
  `scope.json` now holds P0 and P1; three Should requirements are deferred with their reasons
  (FR-USR-035, NFR-SEC-010, NFR-SEC-039). `make gate PHASE=1` passes.

Exit gate M1, met on 2026-12-06: `make check` and `make gate PHASE=1` pass, and the tag `m1` is on
the commit of the milestone.

## Phase P2: bookings and resources

- Resource catalog (step 1, ADR-0047, ADR-0048): the Scheduling module holds buildings, room
  groups, rooms, equipment and room couplings. A building belongs to a parish; a room has a short
  code that begins with its parish's short code and is unique in the tenant, a standard room group,
  buffer days before and after, a display colour and whether bookings need approval. Every tenant
  has one equipment group that lists all equipment; a piece of equipment may belong to a room and
  is still booked on its own. A coupling makes one room unavailable while another is in use; a
  mutual one is two couplings. Resources are deactivated and reactivated, never deleted, and moved
  up and down; every change is audited and the audit trail names the resource. The catalog is
  maintained under **Rooms and equipment** by holders of the new permission `resources.maintain`
  for the whole tenant; ADR-0048, which adds it and settles OQ-018, OQ-019, OQ-126 and OQ-127, is
  proposed to the owner.
- Role and service catalogs (step 2, ADR-0049): the Scheduling module holds a catalog of roles
  and one of services per tenant. A new tenant starts with the roles and services of FR-EVT-043
  and FR-EVT-044, which show in each reader's language until an administrator renames them. Holders
  of `tenant.administer` add, rename, reorder, deactivate and reactivate entries under **Roles and
  services**; a name is unique in its catalog, ignoring case, and each service is handed to a team,
  a person or a free text. Every change is audited. ADR-0049, which settles OQ-102, is proposed to
  the owner.
- Booking record, first part (step 3, ADR-0050, ADR-0051): the Scheduling module stores events,
  rentals and blocked periods in one table. A booking has a title, optional short title, topic,
  description and internal remarks, a start and an end entered in the tenant's time zone (or a
  duration instead of the end), its parishes, rooms and equipment, and the fields of its kind: an
  event's status and organizer, a rental's status and renting party, a blocked period's reason.
  Every refused field of a save is reported together. The creator and the organizer edit a booking
  with `bookings.edit-own`; `bookings.edit-all` for the whole tenant edits every booking, and for
  some parishes the events of those parishes. Cancelling keeps the record; the new permission
  `bookings.delete` deletes an entry made in error, which then only the deleting account and
  administrators see. Internal remarks reach only those who may edit and administrators. Pages:
  **Bookings** (`/bookings`), the form, and the detail view at `/bookings/{id}`. ADR-0051 is
  proposed to the owner.
- Booking record, second part (step 3, ADR-0052): an event carries contributors, role
  assignments (a role of the catalog, a person or none, an internal note) and services (a service
  of the catalog, a responsible person or none, an internal note). A collection is the collection
  service, whose note is its purpose; no amounts are recorded. A person holds a role once per
  event. Events and rentals carry the website, local press and notice board flags; print channels,
  advertising channels and publication areas come with their catalogs in the publishing phase.
  Notes reach only those who read the booking's internal data. ADR-0052, which settles OQ-010,
  OQ-135 and OQ-137, is proposed to the owner.
- Booking record, documents (step 3, ADR-0053): those who may edit a booking attach files to it,
  each internal or external with an optional label, and change, replace or remove them; everyone
  who sees the booking downloads them, always as an attachment with the type found in the content.
  Every file is checked before it is stored: its type comes from its content and must be on the
  tenant's list; images must decode; PDFs with scripts, launch actions, attachments, rich media or
  XFA forms and Office or OpenDocument files with macros, controls or embedded objects are refused,
  stored nowhere, and audited. Files lie in the tenant's own storage folder under random names.
  Administrators set the permitted types, the largest file (10 MB by default, at most 20) and the
  tenant's total (2 GB by default) under **Settings**; the two upload routes accept 21 MB bodies.
  ADR-0053, which settles OQ-153 for the hosting without a virus scanner, is proposed to the owner.
- Double-booking guard (step 4, ADR-0054): a confirmed event, a rental of any status and a
  blocked period hold each room and piece of equipment they name for their whole span, in the
  table `booking_slots` with a unique key `WITHOUT OVERLAPS`; planned, cancelled and deleted
  bookings hold nothing. A save that would overlap such a booking on the same resource is refused
  in the same transaction and writes nothing; the refusal names the resource, the booking that
  holds it and its time. Back-to-back spans do not conflict. A room coupling blocks the coupled
  room in both directions, checked under locks on the room rows when the save runs, and the
  refusal names the coupled room and the coupling's reason; two rooms coupled to the same room do
  not block each other. Cancelling, deleting or moving a booking frees its time at once. A test
  runs two overlapping saves in two processes at the same moment and finds exactly one saved.
  Buffers (tight turnarounds) and soft conflicts with planned events follow in step 5. ADR-0054,
  which settles OQ-002, OQ-009, OQ-016 and OQ-021, is proposed to the owner.
- Availability and warnings (step 5, ADR-0055): the Scheduling module answers, for a span, rooms
  and equipment and the kind and status a booking would have, every obstacle per resource: a
  booking that holds it, a booking that holds a coupled room, a soft conflict where a planned event
  is involved, and a tight turnaround where a room's buffer days are not kept. Buffer days are
  calendar days in the tenant's time zone, measured between two bookings in either order; a
  booking on the boundary is free. The answer reads without locks, leaves out the booking being
  edited, cancelled events and deleted bookings, and is the contract the later packages read. A
  save with soft conflicts or tight turnarounds lists them on the form and is written only when it
  is saved again confirming exactly those warnings; the confirmation is audited. An edit that keeps
  the time, status and resources asks nothing. ADR-0055, which settles OQ-005, OQ-006 and OQ-024, is
  proposed to the owner.
- Approvals (step 6, ADR-0056): the permission to approve rooms and equipment is split into
  **Approve rooms** and **Approve equipment**; a migration gives every account that held the old
  permission both, with the same parishes. A booking holds a room approval and an equipment
  approval, each in one of the five states; a group needs approval when one of its rooms or pieces
  of equipment does, never for a blocked period. Room approval needs a grant for the parish of every
  room that needs it; equipment approval needs a grant for all parishes. An approver approves or
  withholds each group with an optional remark of up to 1,000 characters on the booking page.
  Approval is refused while a hard conflict exists, naming the resource and the booking; over a soft
  conflict it is recorded as approved with double booking, over a tight turnaround as approved with
  tight turnaround. A save that changes the start, the end or the rooms sets the room approval back
  to not approved, and the same for the equipment; other changes leave both. Every decision and
  reset is kept in an append-only history that everyone who sees the booking reads, and in the audit
  trail. **Approvals** in the navigation lists the bookings waiting for the account, with the
  conflicts that block them; both states are list columns. Notifications follow with step 9, the
  publication gate with phase P5. ADR-0056, which settles OQ-028, is proposed to the owner.

- Blocked periods and rentals (step 7, ADR-0057): blocked periods belong to the holders of
  **Maintain resources** for the whole tenant; the booking permissions no longer create, change or
  delete them, and the form offers each account only the kinds it may create. A blocked period
  targets one room or one piece of equipment; the form accepts several targets and creates one block
  per target in one transaction, all or none. Block reasons and rental statuses are catalogs of the
  tenant on the **Catalogs** page, shipped with renovation, cleaning, repair and other, and with
  requested, confirmed, released for invoicing and cancelled; a deactivated entry stays on the
  bookings that use it, and released for invoicing cannot be deactivated. A cancelled rental holds
  nothing. Only holders of the new permission **Release rentals for invoicing** set a rental to that
  status or take it back, and the release is audited. A rental names its renter, a person of the
  directory or an external name. List criteria and colours per kind follow with phase P3. ADR-0057,
  which settles OQ-001, OQ-007, OQ-008 and OQ-020, is proposed to the owner.

- Duplicates and series (step 8, ADR-0058): **Duplicate** opens the booking form filled from an
  existing booking: descriptive and resource attributes are copied, and the kept documents the user
  ticks; approval decisions, the series, the history and the audit fields are not. Whoever may create
  the kind for the booking's parishes may duplicate it. **Repeat as series** turns an event into the
  first occurrence of a series: an interval of 1 to 365 days and a last date at most two years ahead
  give at most 200 dates, kept at the same wall time across daylight-saving changes. The user edits
  the list before generation; removed dates are recorded. Generation refuses a date whose hard
  conflict blocks it and names the cause, creates a date with warnings and reports them, and stores
  each outcome for the series view. A series can be extended with further dates. An occurrence
  edited alone keeps its mark and shows as an exception when it moved to another day; **Take out of
  series** detaches it. A change saved for the series reaches the future occurrences only, and
  cancelling the future works the same way. The list shows each booking's place in a series.
  Holidays follow with phase P3. ADR-0058, which settles OQ-011, OQ-012, OQ-014, OQ-025, OQ-026,
  OQ-027 and OQ-122, is proposed to the owner.

- Booking change events (step 9, ADR-0059): every committed change of a booking raises its
  revision and writes one outbox message `booking.changed:<booking>:<revision>` in the same
  transaction: created (also each target of a blocked period and each occurrence of a series),
  changed, cancelled, deleted, approval and documents, with each changed attribute before and after.
  A save that changes nothing, or that is refused, writes none. The drain hands each event once to
  every `BookingChangeListener` registered under the tag `scheduling.booking-change-listeners`; the
  change notices of phase P4 will be one of them.

- Translations of user-entered names (ADR-0060, guardrail U10): a name an administrator types is
  stored once as its original and may carry an optional translation into each enabled language;
  none is required. A reader sees the translation of their language, otherwise the original, and a
  shipped default its built-in translation unless one was entered. Platform keeps the translations
  in `content_translations` with who made each (a person or a machine) and a hash of its original,
  so a renamed entry shows its translations as outdated and a machine never overwrites a person.
  Modules name their translatable fields in Platform's register; the first are the names of roles,
  services, block reasons and rental statuses, edited under **Catalogs**. Resource names follow with
  the pages of step 10. ADR-0060 is proposed to the owner.

- Views of one booking (step 10, ADR-0061): **Check availability** on the detail view opens
  `/bookings/<id>/availability`, which states the time span and, for each room and piece of
  equipment, whether it is available, what stands against it in words with a link to the other
  booking, and the buffer rule of a room. Each room and piece of equipment on the detail view links
  to its place there. **Print view** (`/bookings/<id>/print`) shows the booking without the
  application frame, without internal remarks and internal documents. **Add to calendar** downloads
  `/bookings/<id>/calendar.ics`, one iCalendar entry written by the platform's own writer.
  **Write to the organizer** opens the user's mail program and is offered only to accounts that may
  see the organizer's e-mail address. The links to the week view, the day-by-resource view and the
  person record follow with those views.

- Duplicate warning (step 10, ADR-0065): a save of an event or a rental that has the title, the
  start and a parish of an existing one stores nothing at first. The form lists the bookings it
  resembles, each with a link that opens in a new tab, and the next save confirms it. A series
  confirms its own occurrences. ADR-0065 is proposed to the owner and settles OQ-013.

- Publication areas (step 10, ADR-0063): a holder of administer tenant maintains them under
  **Publication areas**: a read-only list and one form at a time, for a new area or for the area
  being edited. An area belongs to the website or the newsletter layer and may sit under one area
  of its layer. The booking form offers the active areas to events and rentals, the detail view
  names them, and a change is the attribute `publicationAreas` of the booking change event. Names
  per language follow with those of the resources. ADR-0063 is proposed to the owner.

- Filter of the booking list (step 10): the fixed filter of phase P2 was replaced in phase P3 by
  the result view of the main list (ADR-0081); the criteria state their applicable kinds in the
  criteria catalog.

- Holidays (step 11, ADR-0067): a holder of administer tenant maintains public holidays, school
  holidays and the other calendar day entries under **Holidays**: a read-only list and one form at
  a time; a span of days is entered once and stored per day, for all parishes or for one. A series
  may skip public holidays, school holidays or both. The preview and the series page list each
  skipped date with the name of the holiday, a skipped date can be added again as a single date,
  and an extension of the series skips by the same choice. ADR-0067 is proposed to the owner.

- Conflict trace (step 11, ADR-0069): every save keeps one record per conflict between two saved
  bookings: a soft conflict or a tight turnaround, the resource of each booking, the time span,
  when it was detected and through whose save, and later the change that removed it, by whom and
  when. Both bookings list their conflicts, open ones first, with the other booking by its title
  only. Each record opened or resolved is a booking change event of the kind `conflict` for both
  bookings; the notices to the organizers follow with package C. A granted approval refers to the
  conflicts resolved before it. The search and the lists find bookings by open or resolved conflicts of
  their rooms and of their equipment; a holder of administer tenant sets under **Settings** for how
  many days a resolved conflict is found, 365 by default. ADR-0069 is proposed to the owner.

- Colour rule of the booking list (step 11): the three series colours of phase P2 were replaced in
  phase P3 by the colour rule of the result view, which the reader chooses in the address
  (ADR-0081).

- Response times (NFR-PERF-004, NFR-PERF-006, with the default assumptions of OQ-146): two tests
  measure the 95th percentile against 40 rooms, 15 pieces of equipment and 220 bookings while other
  processes save, the availability check within one second and the save within two. A save that
  the database ends as the victim of a deadlock between parallel saves runs again, up to five
  times (ADR-0054).

- Milestone M2 (`tests/e2e/milestone-m2.spec.ts`, `@M2`): a booking with a room is created and
  seen in the list; a second booking of the room at the same time is refused and names the first;
  two overlapping planned bookings are confirmed at the same moment from two sessions and exactly
  one succeeds; the first booking is cancelled, stays in the list, and its room can be booked
  again. The booking form keeps what was entered when it asks to confirm a warning.

- Phase P2 is in scope of the traceability gate (`scope.json`). Three Should requirements are
  deferred there with their reasons: FR-ADM-016, FR-BKG-027 and FR-EVT-035.

- List pages of the resources (ADR-0066, ADR-0068, with the names of ADR-0060 and ADR-0062): the
  publication areas and the page **Rooms and equipment** show one kind at a time as read-only rows
  that are reordered by dragging or with the arrow keys. One dialog adds and edits an entry, with
  the optional names per language in both cases and deactivate or reactivate apart from Save;
  deactivated entries are hidden until a switch shows them, last and labelled. Buildings, room
  groups, rooms and equipment carry names per language like the catalogs; the booking pages show
  each reader the name in their language (`ResourceNames`), and the audit trail keeps the entered
  name.

Exit gate M2, met on 2026-12-06: `make check` and `make gate PHASE=2` pass, the nightly pipeline is
green on main with the milestone's commit, and the tag `m2` is on that commit. The list pages of the
resources above were finished after the tag.

## Phase P3: lists, search and calendars

- Criteria catalog and list groups (step 1, ADR-0076): the module `Lists` starts. The shipped
  criteria catalog (FR-SRC-023) with the operator sets of each type (FR-SRC-003) and its sections is
  code of its domain; a tenant's changes are stored per entry. On **Search criteria** an
  administrator labels an entry per language, narrows its operators and booking kinds, and
  deactivates it; nothing can be widened or added (default assumption of OQ-046), and a stored
  criterion keeps its meaning when its entry is deactivated. On **List groups** the shipped groups
  are renamed with names per language, reordered and deactivated; the group for lists without a
  group stays active. Both pages follow the list pattern of ADR-0066 and ADR-0068. Names with
  translations are resolved in one place for the catalogs, the resources and the list groups
  (`TranslatedNames`).
- List definitions and the one evaluation (step 2, ADR-0077): a list definition is a JSON document
  of version 1 with booking kinds and rows of criteria; a document of another version or shape is
  refused, and a definition written and read back is equal (FR-LST-081). The four linkages combine
  the rows into priority groups and then from left to right. Date values are local days, wall times
  or days relative to today. `Lists` checks a definition (at most 50 rows, 200 values in a row and
  200 characters in a text) and compiles it into the booking query that `Scheduling` publishes in
  its contracts; `Scheduling` answers a count and a page with one statement each, so no list reads
  the whole history. Results, hit counts, exports, feeds and traffic lights will all ask
  `ListEvaluation`; nothing is cached. Twelve shipped attributes wait for the feature that stores
  their values and are not offered yet; the full text takes "contains" and "does not contain" only.
  No screen uses the evaluation yet: the search form is step 3.
- Ad-hoc search (step 3, ADR-0078): every signed-in account finds bookings under **Search**. A
  search is the booking kinds it covers and rows of criteria, each with an attribute, an operator,
  its values and "and" or "or" to the row before; rows are added from the frequently used criteria
  or from the collapsible sections of the catalog, inserted between others and removed. The value
  field follows the type: text, a date (fixed or relative to today), minutes, or a choice among
  the allowed values or the existing records. Running a search is a visit to the address that names
  it (`kinds`, `c`, `page`, `size`), so reload, back, a bookmark and a shared link reproduce it, and
  nothing is stored. A row that does not fit is refused by its position, an attribute the tenant
  does not offer is named and returns nothing, and a search without a row says that no criterion
  was given. Above the result the criteria of the search stand as removable chips with the number
  of bookings found; the result shows start, title, kind, state and rooms in pages of 25, 50, 100
  or 200. Columns, sorting and exports come with the result view (step 5); saving a search as a
  list is step 4. ADR-0078 is proposed to the owner.
- Saved lists (step 4, ADR-0079): every signed-in account finds the saved lists under **Lists**,
  each under its list group, the groups foldable with "expand all" and "collapse all" (remembered
  for the browser session), narrowed by a search on the names of lists and groups. A row shows the
  name, the short description, the booking kinds, how many bookings the list returns now, the last
  change, the owner, and whether it is the user's main list or a favourite. A list has a
  visibility: all users, private (its owner only, an administrator neither) or administrators
  only; a list somebody may not see is answered as one that does not exist. The owner or an
  administrator changes, archives and deletes a list; only an administrator moves it to another
  owner. Archived lists wait behind "Show archived". The system writes the built-in lists
  (everything current, current events, rentals and blocked periods, my bookings, and the current
  bookings of each parish): they are fixed, cannot be deleted, and an administrator may hide them
  from other users. In a criterion that takes a person, "Me" stands for whoever reads the list. A
  user marks favourites, which join their navigation, and one main list; without one their views
  use "everything current". Selected lists are added to or removed from the favourites or deleted
  together, with a report of each list skipped. A list is made in an editor of its own, with the
  rows of the search and all four linkages; the rows of a priority group stand in a numbered frame
  "evaluated first". **Save as list** on the search page opens the editor with the search, and a
  list saved that way or made by duplicating starts private. Opening a list shows its definition
  in words and its result. Feeds, traffic lights and the weekly agenda come with later steps.
  ADR-0079 is proposed to the owner.
- Result view, first part (step 5, ADR-0080): a list is saved with its columns (one to twenty, each
  with an optional heading and width) and one to three sort criteria; a list stored before has the
  default columns, by start. The result of a list and of a search is one view: the count with the
  range of rows shown, the columns of the list, and a heading that sorts by its column, ascending
  and then descending, with a way back to the stored order. Texts, instants and yes/no sort by
  value, a fixed set in its declared order, and records such as rooms, parishes or persons by
  their names in the reader's language; a booking without a value comes last. The persons
  involved, the role assignments and the weekday offer no sorting, and the view says so. Above
  the result a reader narrows it by text, parish and a period of start days, and includes past
  bookings: a saved list leaves out what ended before today, a search does not. Page, page size,
  order and narrowing are in the address, so a link reproduces the result; a page beyond the last
  shows the last, and a field goes to a page. A booking that ended is labelled "past", a
  cancelled one "cancelled". A column whose attribute an administrator deactivated is left out
  and named. A cell shows internal remarks and an internal contact only to who reads them on the
  booking page. ADR-0080 is proposed to the owner.
- Result view, second part (step 5, ADR-0080): a list names a colour rule, one of the sixteen
  attributes of the requirement or the list default, which colours by booking kind. Each row
  shows a marker in the colour of its value with the value written beside it, and a legend names
  the values on the page; the eight value colours and the neutral one are design tokens that a
  gate holds to 3:1 against the page in both themes, and only the `ValueMarker` component uses
  them. A rule an administrator deactivated is kept, and the result says that it is shown
  without colours. Each column offers **Count**: the micro statistic lists every value with the
  number of bookings and the number of days with bookings, over the whole narrowed result, and
  says that scope. Starts and ends are counted by day; an organizer who is an internal contact
  only counts as no value, and internal remarks are not counted. While the result is ordered by
  start, a reader separates weeks, months or both; a row names each before its first booking.
  The open statistic and the separators are in the address.
- Result view, third part (step 5, ADR-0080): the title of a row opens the booking with the
  address of the result, and the booking page offers **Back to the result**; only a list, the
  search and the booking list of this application are accepted as that address. A row with rooms
  or equipment leads to their availability, a row of a series to the series. The states of the
  room and the equipment conflicts, the document types and the place in a series are columns: a
  conflict is shown as labelled badges, the gravest first, and a booking counts in the statistic
  for each state it has open conflicts of. The document type can be ordered by; the other three
  cannot. Export and calendar subscription are named as not yet available.
- Result view, fourth part (step 5, ADR-0081): `/bookings` shows the result view of the reader's
  main list, or of "everything current" for a reader who chose none, says which list it shows and
  links to it. Its address holds the view and nothing else. The filter and the three series
  colours of phase P2 are removed with their code. Every result offers **Colour by**: the reader's
  rule is in the address (`colour`) and replaces the one of the list; `series_member` gives each
  series its own colour. A row offers to duplicate its booking to who may create one of its kind.
  The conflict criteria take the value "resolved", which finds a booking with a conflict resolved
  within the tenant's period.
- Result view, fifth part (step 5, ADR-0080 item 13): above every result **Choose columns** opens
  one dialog with the columns in their order. For a list, and for the booking list, the choice is
  kept per account and list and shown instead of the list's own until **Reset columns** takes it
  back; the list is not changed, a column of the list keeps its heading and width, and the choice
  goes with the list or the account. For a search the columns are in the address. A cell the
  reader may not read stays empty in their own columns too.
- Quick search (ADR-0082): every page has a search field in its top bar, which stays in place
  while the page scrolls; the key "/" leads into it. `/search` takes one text and finds bookings,
  people, resources, lists and parishes whose words begin with the words of the text; a booking is
  also found by the names of its rooms and of the persons assigned to it. The overview shows the
  first five hits of each kind, the kinds with a match by name first; a kind shows all its hits,
  25 to a page. Bookings are ordered by match in the title, then the ones that have not ended from
  the nearest on, then the ended from the latest back. Booking hits can be narrowed by kind,
  period, parish, room and person, each value with its number of hits, and are carried over into
  the criteria search, which moved to `/search/advanced`; its old addresses are redirected. The
  navigation entry "Search" is gone. Each kind is a `SearchSource` in the HTTP adapter, so a new
  kind of content joins the search with one class.
- Traffic lights (step 6, first part, ADR-0083): the catalogue and the page of a list offer
  **Traffic light**, one dialog with one to five conditions (a lower boundary on the number of
  bookings, a colour or none, a label) and the setting to hide the light while the list finds
  nothing. A new light is proposed with three conditions: from 0 green, from 1 amber, from 4 red.
  A light is kept only when no boundary is used twice and one condition starts at 0; the refusal
  names the conditions or the range. The light belongs to one account and one list, is counted
  with the count of the catalogue when a page is built, and goes with its list or its account. It
  stands in the row of its list and in a bar of the header on every page, where it links to its
  list; a condition without a colour and a light hidden at zero stay out of the bar. A light on a
  list its account may no longer see says so and can be removed there. An account has at most
  twenty lights. The e-mail on a colour change follows with the notification package.
- Personal pages (step 6, second part, ADR-0084): `/personal/{token}` shows one person their
  assignments without a sign-in: the bookings of the current month and the three after it in which
  the person is organizer, contributor, holder of a role or responsible for a service, each with
  title, date, time, rooms and the person's own part, and nothing else. Cancelled events are left
  out. The page states the period and the day up to which the address works, and offers nothing
  to change or to follow. The address is a personal page token (ADR-0045) with the scope of the
  person. A user issues, replaces and revokes the address of their own page under **Settings →
  Personal page**; an administrator does so for any person under **Personal pages**, where the
  addresses in use are listed. A person has one working address: a new one ends the previous one
  at once, and the address is shown only when it is issued. An address works for the tenant's
  number of days, 90 until an administrator sets 1 to 365. An unknown, revoked or expired address,
  and one whose issuer is no longer active, answers 404 without saying why. The page is not
  cached and not indexed, and the address is throttled.
- Week view (step 7, first part, ADR-0085): **Calendar** in the navigation opens
  `/calendar/week`: seven day columns over 48 half-hour rows of the tenant's wall time, from the
  tenant's first day of the week, opened at 07:00 or at the first booking before it. The address
  holds the whole state: the date, the list, the parish, the colour rule, cancelled bookings, the
  kinds of day entry, the staff groups and the toggles of the week; a parameter the calendar does
  not know, or a malformed value, is refused with 400, and a date outside 2000 to 2099 is moved to
  the nearest day and the view says so. Without a list in the address the week shows the reader's
  weekly agenda, chosen under **Settings → Weekly agenda** (all bookings, the main list or one
  list), then the main list, then "everything current"; the view says which. It shows the
  bookings of that list that occupy its days, at most 1,000, and says up to which day it is
  complete when there are more. A block names its title, times, rooms, kind and status as text,
  its colour with the value's label and the legend, and links to the booking; with **One block per
  day** off a booking over several days is one bar above the grid. **Mark mine** and **Show
  approvals** add those as text. Each day is a labelled region with its bookings as a list of
  links. Public and school holidays stand in the head of their day. The hour the clocks skip is
  marked as not existing, a time in the repeated hour states its offset. The heading names the
  ISO week. The absence layer reads staff groups through a contract of People, which knows none
  until phase P4, and says so. The view prints without the application frame; export follows in
  phase P5.
- Month view (step 7, second part, ADR-0085): `/calendar/month`, reached from the view
  switcher, has one column per day of the month with its day number, weekday, "Today" and the day
  entries; weekends are shaded and drawn with a dashed border, and a solid line opens each week at
  the tenant's first day. Each booking is one bar from its first to its last day in the month, in
  the first lane free, so that none hides another; a bar that began before the month or goes on
  after it is cut there and says so. The rows are lists: the first holds the list of the address
  (falling back to the main list), and **Add a row** adds up to ten, each with its own list
  selector, **Hide** (restored from **Hidden rows**) and, after the first, **Remove**; with every
  row hidden the view says so. **Rows: one per resource** shows the bookings of the first row's list
  in one row per room, ordered by room group and name, and per piece of equipment, plus a row for
  bookings without a resource; an inactive room or piece of equipment has a row only while it has
  bookings. **Titles on bars** off leaves the title only as the bar's name and tooltip. The view
  moves by a month and a year and to this month. Rows, hidden rows, titles and the mode are in the
  address (`rows`, `hidden`, `titles`, `by`).
- Day by resource (step 7, third part, ADR-0085): `/calendar/day` has one column per room of a
  room group, or per piece of equipment, over the 48 half-hour rows of one day; the group is in
  the address (`group`), and an unknown group shows the first and says so. Bookings stand in the
  column of each resource they occupy, overlapping ones side by side, with their open conflicts
  named (double booking, coupled room taken, soft conflict, tight turnaround) and a blocked
  period's reason. Time taken by a booking the reader does not see, or through a coupled room,
  stands as "not available"; a day in a room's buffer is named as a tight turnaround. The free
  time of each column is listed below it and, for readers who may create bookings, each run and
  each free half hour opens the new-booking form with the resource, start and end filled in. The
  view moves by a day, a week, a month and a year, and to today.
- Year view (step 7, fourth part, ADR-0085 item 21): `/calendar/year` shows twelve months of
  thirty-one positions; each date names its day number and weekday, the number of bookings of the
  list that occupy it, its calendar day entries and absences, and with **Labels in days** its first
  two bookings. The **Heat map** mode shades a day by the bookings that start on it, highlighted
  from the threshold on (default 3, inclusive), with a heavy border and a bold count besides the
  shade. A date is a link that selects it for the summary below the grid, which lists its bookings
  with times, rooms and status. Mode, threshold and labels are in the address (`mode`,
  `threshold`, `labels`); the view moves by a year and to this year.
- Compact calendar controls (ADR-0085 item 22), week view first: two narrow rows above the grid.
  The first has the title with its period on one baseline, ‹ Today ›, a date field, **Jump** with
  the larger steps and the legend on the right; the second has the view switcher, the list, the
  parish, **Display** with every switch and the colour rule, and **Print**. Only what needs notice
  stands below them. The day heads stay at the top of the scrolled grid, which fills the window.
  The month, day and year views follow with the same two rows: their own switches (rows by list or
  resource, titles on bars, labels in days) are in **Display**; the day view's group and the year
  view's mode and threshold stand in the second row.
- Calendar and value colours (step 7, fifth part, ADR-0088): **Colours** under Set-up
  (`/admin/colours`, administrators only) shows one attribute at a time, the booking kinds, the
  calendar days or a colour rule, with each value in its colour; one dialog sets each value to
  automatic or one of the eight colours. Two values of one attribute in one colour are refused, and
  so is a calendar day in a booking kind's colour. Automatic values take the free colours in order,
  so nothing changes without an assignment: booking kinds 1 to 3, public holidays 4, school
  holidays 5. Lists, the traffic lights' rows and the four calendar views use the assignments; day
  entries are drawn with their colour and name, with a legend of the calendar days in every view.
- Response-time targets (step 8): `Tests\Support\ReferenceTenant` generates a tenant at the reference
  scale (5 parishes, 6 buildings, 40 rooms, 30 pieces of equipment, 350 directory entries, about 70
  saved lists and 20,000 bookings, 1,500 of them current and about 200 in the month measured).
  `ListResponseTimeTest` holds the 95th percentile of a 200-row page with 20 columns over the whole
  history, the list catalogue, the month, day-by-resource, year heat map and week views, and three
  searches (many criteria, none found, more than a page) to the default targets of OQ-146. It runs
  in stage 3 of every pipeline run, the nightly included, so that a slower change is seen at once.
- Tracing phase P3: every built requirement of P3 has a passing test. New with it: a page holds at
  most 200 rows, and an address that asks for more is shown 200 with a note (NFR-PERF-012); the
  title, or else the first cell, heads its row of a result table (NFR-A11Y-007); the year legend is
  its own component and prints with its heading (FR-CAL-019); a calendar view prints with its list
  and parish as text and without controls, and a list result without its filter, paging and
  actions (FR-CAL-022, NFR-A11Y-012); the address of a booking that the reader may not open, or
  that is deleted or never was, gives the same statement and no booking data (FR-CAL-058). The
  calendar export, the list feed with its entry points and print channel dates (P5) and the person
  link from a row (P4) wait for what they need (ADR-0090); the remaining Shoulds of P3 are
  deferred in `scope.json` with their reasons.

## Phase P4: people, absences and notices

- Directory (step 1, ADR-0092): persons, person groups, functions, the archive, duplicates,
  field-level visibility and publication flags. A person card shows contact data only to accounts
  with the contact-data permission (and the person themself). The group's mail address list follows
  the same rule.
- Staff groups and absences (step 2, ADR-0093, ADR-0095): staff groups with keepers and members,
  absence types, absences with several ranges and overlap handling, the absence view by month and
  year. The calendar views show an absence layer for the chosen groups. The list column and the
  criterion "assigned person absent" name the absent persons with the absence type. Saving a
  booking warns, without refusing the save, when an assigned person is absent.
- Change notices (step 3, ADR-0096, proposed): the module `Communication` turns each booking change
  event into one notice per recipient and revision. A notice keeps only what that recipient may read:
  no internal remarks, assignment notes, internal documents or hidden contact. The inbox
  (`/inbox`) groups the notices by booking. The unread count shows as text in the navigation and
  disappears at zero. A user can read a notice, delete it alone or with the rest of its booking,
  and restore the last 30 days. **Notices** under Settings switches the inbox and the daily digest
  and sets an alternative address. The digest goes once a day from the tenant's time, in the
  recipient's language, and an optional maximum age removes old notices. Release notes
  (`/release-notes`) ship with the code and mark what a user has not seen.
- Personal settings (step 4, ADR-0097, proposed): **Start page** under Settings offers the seven
  views of the catalog. The home address resolves the start page on every visit, so a change applies
  from the next request. The tenant's default view is set in the tenant settings and ships as the
  home page. A weekly agenda whose list can no longer be read now shows all bookings. Personal
  pages behind revocable tokens have existed since P3.
- Tracing phase P4: every Must of P4 has a passing test. FR-DIR-032 is traced through the one
  outward list of contact data that exists so far, the group's mail addresses. The file exports and
  feeds of P5 must extend that test. FR-ABS-025 (export of an absence calendar) waits for the export
  interface of P5. In-place editing (FR-EVT-035, FR-LST-055) and the traffic-light message
  (FR-LST-070) stay deferred in `scope.json` with updated reasons. FR-USR-035 is traced.
- Milestone M4 (`tests/e2e/milestone-m4.spec.ts`): an administrator sees a person's address that a
  user without the permission does not, finds a staff group's absence in the week view and changes
  a booking. The German-speaking user involved in it finds the notice in German in the inbox, with
  the new title and without the internal remark. The digest of the same notice is held by the
  database test of the digest, since the browser cannot read a mail.

## Phase P5: publishing and external interfaces

- Print channels, advertising channels and room approval (step 1, ADR-0098, proposed): channels as
  catalogs with their dates and columns, the local press and notice board flags, and the website
  publication state of a booking. A booking whose room needs approval reaches the website only once
  it is approved, unless the tenant turns the rule off.
- News posts (step 2, ADR-0099, proposed): posts with an image, content blocks with sanitised rich
  text, files, videos, maps, galleries and raw HTML for those allowed it, publication periods, the
  home-page slots and archiving. An event post is written from a booking and follows its changes.
- Public output (step 3, ADR-0100, ADR-0101, proposed): `public/v1` serves the published bookings,
  posts, areas and the home page through one serializer of published fields, with validators, a
  short lifetime, allowed origins and rate limits per client and tenant. The website is told of each
  change. An info monitor shows a saved list behind a token.
- Calendar feeds (step 4, ADR-0102, proposed): a feed per saved list and format behind a revocable
  token, computed at most once per refresh interval, with the formats of the catalog and export
  profiles that choose them.
- File exports (step 5, ADR-0103, proposed): a list as PDF, CSV or Excel with permission-aware
  columns, large exports in the background with their file lifecycle, the year overview, a calendar
  period, a staff group's absences, a booking's print view and the audit trail.
- Event registration (step 6, ADR-0104): a module the tenant switches on, a deadline and a
  registration contact on events, and the requests per event with their status. The owner settled
  OQ-100 without a capacity limit; the deadline in public output is a deferred Should.
- Interface surface (step 7, ADR-0105, ADR-0106): `docs/interfaces/surface.json` lists every route
  outside the staff application with its version, authentication, interface and the fingerprint of
  its shape. Gate D4 (`bin/check-routes`, stage 3) fails a route without a session that is not listed,
  a listed route that is gone or moved, and against the base branch a changed shape without a higher
  version or a removed route. `tests/Adapter/Interfaces/SurfaceTest.php` computes the fingerprints.
  The interface documents in `docs/interfaces/` describe each interface and its support period of
  three months after a successor. Editors preview a booking or post exactly as public output would
  write it (`bookings/{booking}/preview`, `posts/{post}/preview`). A year of published bookings is
  served within the response times of NFR-PERF-007 on the CI machine; reading the documents of all
  bookings in one query brought the uncached answer from about 650 to 360 ms.
- Tracing phase P5: every Must of P5 has a passing test. FR-ABS-025, FR-LST-065 and NFR-SEC-039 are
  traced and no longer deferred. Criterion 1 of FR-DIR-032 is now also held by the export test of
  NFR-PRIV-019: an export names a person but holds no contact data. Lists offer no contact column,
  so no export holds contact data for any account. The Shoulds without a test are deferred in
  `scope.json` with their reasons, most of them Open or Proposed in the catalog.
- Milestone M5 (`tests/e2e/milestone-m5.spec.ts`): public output shows the event post whose period
  runs and not the one whose period starts in 2099, with only published fields. A feed of a saved
  list holds the bookings the list shows. A user without the contact-data permission exports the list
  and the file names the organizer without her address or number.
