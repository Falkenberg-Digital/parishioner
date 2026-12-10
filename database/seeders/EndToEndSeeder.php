<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Localisation\RegionalPreferences;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One sign-in account per end-to-end journey in every registered tenant, so parallel journeys do
 * not share the sign-in delays of one account; and administrators, `e2e-admin` and one per journey
 * that administers, whose second factor is enrolled with a key the end-to-end suite knows
 * (`tests/e2e/totp.ts`); `e2e-admin` holds one access token and maintains the resource catalog, which holds one of each kind of resource.
 * Tenant B speaks German for milestone M1. Seeding twice changes nothing.
 */
final class EndToEndSeeder extends Seeder
{
    /** A development value in base32, shared with `tests/e2e/totp.ts`; never used outside the end-to-end suite. */
    public const string TOTP_KEY = 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5CQ';

    /**
     * The administrators of the journeys (`tests/e2e/administrator.ts`) by last name, each with a
     * second factor of its own (`tests/e2e/totp.ts`): Fortify remembers a used code by the code
     * alone, so accounts that shared a key would take each other's codes when they sign in at once.
     */
    public const array ADMINISTRATORS = [
        'Administrator' => ['e2e-admin', self::TOTP_KEY],
        'Documents' => ['e2e-admin-documents', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AA'],
        'Lists' => ['e2e-admin-lists', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AB'],
        'Lights' => ['e2e-admin-lights', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AC'],
        'Personal' => ['e2e-admin-personal', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AD'],
        'Calendar' => ['e2e-admin-calendar', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AE'],
        'Calendar copy' => ['e2e-admin-calendar-copy', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AF'],
        'Shell' => ['e2e-admin-shell', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AG'],
        'Calendar month' => ['e2e-admin-calendar-month', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AH'],
        'Calendar day' => ['e2e-admin-calendar-day', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AI'],
        'Calendar year' => ['e2e-admin-calendar-year', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AJ'],
        'Colours' => ['e2e-admin-colours', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AK'],
        'Print' => ['e2e-admin-print', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AL'],
        'Milestone three' => ['e2e-admin-m3', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AM'],
        'Milestone four' => ['e2e-admin-m4', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AN'],
        'Shell third' => ['e2e-admin-shell-third', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AO'],
        'Milestone five' => ['e2e-admin-m5', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AP'],
        'Shell fourth' => ['e2e-admin-shell-fourth', 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AQ'],
    ];

    public function run(TenantRegistry $registry, Tenancy $tenancy, People $people, Accounts $accounts, Permissions $permissions, AccessTokens $tokens, TenantSettings $settings, Parishes $parishes, ResourceCatalog $resources, Bookings $bookings): void
    {
        foreach ($registry->all() as $tenant) {
            $tenancy->run($tenant, static function () use ($tenant, $people, $accounts, $permissions, $tokens, $settings, $parishes, $resources, $bookings): void {
                foreach (['en', 'de_CH', 'fr', 'it', 'en_XA', 'sessions', 'headers', 'dialogs', 'm1'] as $journey) {
                    DatabaseSeeder::account($people, $accounts, 'e2e-'.strtolower(str_replace('_', '-', $journey)), 'E2E', $journey);
                }
                // The milestone grants this account a permission; every run starts without one.
                $permissions->replace((int) $accounts->findByUsername('e2e-m1')?->id, []);
                // Milestone M2: two sessions of one account book the same room at the same moment.
                $permissions->replace(DatabaseSeeder::account($people, $accounts, 'e2e-m2', 'E2E', 'm2'), [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
                // Milestone M1: tenant A speaks English, tenant B German.
                if ($tenant->key === 'tenant-b') {
                    $settings->putMany([RegionalPreferences::ENABLED => 'de']);
                }
                // Every journey that administers signs in with an account and a key of its own: a code is
                // accepted once, and the attempts are limited per account.
                foreach (self::ADMINISTRATORS as $journey => [$username, $key]) {
                    $administrator = DatabaseSeeder::account($people, $accounts, $username, 'E2E', $journey);
                    $permissions->replace($administrator, [new Grant(Permission::AdministerTenant), new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::MaintainDirectory), new Grant(Permission::ViewContactData)]);
                    DB::table('accounts')->where('id', $administrator)->update(['two_factor_secret' => encrypt($key)]);
                    DB::table('accounts')->where('id', $administrator)->whereNull('two_factor_confirmed_at')->update([
                        'two_factor_recovery_codes' => encrypt((string) json_encode(['e2e-recovery-code'])),
                        'two_factor_confirmed_at' => now(),
                    ]);
                }
                $admin = (int) $accounts->findByUsername('e2e-admin')?->id;
                // One token, so the access tokens page shows a list; its value is never needed.
                if ($tokens->of($admin) === []) {
                    $tokens->issue($admin, TokenKind::Feed, 'list:e2e', 'E2E calendar');
                }
                self::resources($parishes, $resources);
                self::booking($bookings, app(BookingCatalogs::class), $resources, $parishes, $admin, (int) $accounts->find($admin)?->personId);
                // The administrators whose journeys open the absence form keep the group.
                self::absences($admin, (int) $accounts->find($admin)?->personId, [$admin, (int) $accounts->findByUsername('e2e-admin-shell')?->id, (int) $accounts->findByUsername('e2e-admin-shell-third')?->id, (int) $accounts->findByUsername('e2e-admin-shell-fourth')?->id]);
                self::milestoneFour($people, $accounts, $permissions, $bookings, $parishes);
                self::milestoneFive($people, $accounts, $permissions, $bookings, $parishes);
            });
        }
    }

    /** One event in the hall with a role, an unfilled role and a service, so the detail view and the form show every section (`/bookings/1`). */
    private static function booking(Bookings $bookings, BookingCatalogs $catalogs, ResourceCatalog $resources, Parishes $parishes, int $admin, int $person): void
    {
        if ($bookings->all() !== [] || $resources->rooms() === []) {
            return;
        }
        $booking = $bookings->create(new BookingDraft(
            BookingKind::Event,
            'E2E Concert',
            '2026-12-20 17:00',
            '2026-12-20 19:00',
            description: 'With the choir.',
            internalRemarks: 'Key at the sacristy.',
            organizer: $person,
            parishes: [$parishes->all()[0]->id],
            rooms: [$resources->rooms()[0]->id],
            equipment: [$resources->equipment()[0]->id],
            roles: [new BookingAssignment($catalogs->entries(CatalogKind::Role)[0]->id, $person, 'First reading'), new BookingAssignment($catalogs->entries(CatalogKind::Role)[0]->id)],
            services: [new BookingAssignment($catalogs->entries(CatalogKind::Service)[0]->id, $person, 'Apéro')],
            publishWebsite: true,
        ), $admin);
        if (is_int($booking)) {
            // One small document, so the detail view shows its forms (ADR-0053).
            $path = (string) tempnam(sys_get_temp_dir(), 'e2e');
            file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
            app(BookingDocuments::class)->add($booking, $path, 'programme.pdf', DocumentAudience::External, 'Programme', $admin);
            unlink($path);
        }
    }

    /**
     * The administrators keep the first staff group and the first is a member with one absence in
     * the current month, so the absence view and the form show their content (ADR-0093).
     *
     * @param  list<int>  $keepers
     */
    private static function absences(int $admin, int $person, array $keepers): void
    {
        $setup = app(AbsenceSetup::class);
        $group = $setup->entries(SetupKind::StaffGroup)[0]->id;
        // The keepers follow the list on every run, so an administrator added later keeps the group too.
        $setup->setKeepers($group, $keepers, $admin);
        if ($setup->members($group) !== []) {
            return;
        }
        $setup->setMembers($group, [$person], $admin);
        $first = date('Y-m-01');
        app(AbsenceBook::class)->record(new AbsenceDraft($person, $group, $setup->entries(SetupKind::AbsenceType)[0]->id, [[$first, date('Y-m-d', (int) strtotime($first.' +2 days'))]]), $admin);
    }

    /** One parish, building, room group, two rooms, a piece of equipment and a coupling, so the catalog page shows every form. */
    private static function resources(Parishes $parishes, ResourceCatalog $resources): void
    {
        if ($resources->rooms() !== []) {
            return;
        }
        if ($parishes->all() === []) {
            $parishes->add('E2E Parish', 'E2E');
        }
        $parish = $parishes->all()[0];
        $building = $resources->addBuilding(new BuildingDetails($parish->id, 'E2E Centre', 'Church Square 1', '#336699'));
        $group = $resources->addGroup('E2E Rooms');
        if (! is_int($building) || ! is_int($group)) {
            return;
        }
        $hall = $resources->addRoom(new RoomDetails($building, $group, $parish->shortCode.'-HALL', 'Hall', 1, 1, '#ffcc00', true));
        $foyer = $resources->addRoom(new RoomDetails($building, $group, $parish->shortCode.'-FOYER', 'Foyer'));
        if (is_int($hall) && is_int($foyer)) {
            $resources->addEquipment(new EquipmentDetails('Projector', $hall));
            $resources->couple($hall, $foyer, 'Shared entrance');
        }
    }

    /**
     * Milestone M4: a person with contact data, absent for three days in a staff group the milestone's
     * administrator keeps, and a booking on one of those days that the person organizes and the
     * German-speaking account `e2e-m4`, without any permission, contributes to.
     */
    private static function milestoneFour(People $people, Accounts $accounts, Permissions $permissions, Bookings $bookings, Parishes $parishes): void
    {
        $admin = (int) $accounts->findByUsername('e2e-admin-m4')?->id;
        $user = DatabaseSeeder::account($people, $accounts, 'e2e-m4', 'E2E', 'm4');
        $permissions->replace($user, []);
        $accounts->changeLanguage($user, 'de');
        $found = DB::table('people')->where('last_name', 'Viermeier')->value('id');
        $mira = is_numeric($found) ? (int) $found : $people->register('Mira', 'Viermeier', 'mira.viermeier@example.org');
        $setup = app(AbsenceSetup::class);
        $group = $setup->entries(SetupKind::StaffGroup)[1]->id;
        if ($setup->members($group) === []) {
            // The administrator is a member too, so the week view shows the group without a choice.
            $setup->setMembers($group, [$mira, (int) $accounts->find($admin)?->personId], $admin);
            $setup->setKeepers($group, [$admin], $admin);
            app(AbsenceBook::class)->record(new AbsenceDraft($mira, $group, $setup->entries(SetupKind::AbsenceType)[0]->id, [['2030-06-03', '2030-06-05']]), $admin);
        }
        if (DB::table('bookings')->where('title', 'like', 'M4 rehearsal%')->exists()) {
            return;
        }
        $bookings->create(new BookingDraft(
            BookingKind::Event,
            'M4 rehearsal',
            '2030-06-04 10:00',
            '2030-06-04 11:00',
            internalRemarks: 'M4 internal remark',
            organizer: $mira,
            contributors: [(int) $accounts->find($user)?->personId],
            parishes: [$parishes->all()[0]->id],
        ), $admin);
    }

    /**
     * Milestone M5: a website area with two published events and their event posts, one whose period
     * runs now and one whose period starts in 2099; their organizer has contact data. A list of the
     * milestone's events is open to every user, among them `e2e-m5`, who holds no permission.
     */
    private static function milestoneFive(People $people, Accounts $accounts, Permissions $permissions, Bookings $bookings, Parishes $parishes): void
    {
        $admin = (int) $accounts->findByUsername('e2e-admin-m5')?->id;
        $permissions->replace(DatabaseSeeder::account($people, $accounts, 'e2e-m5', 'E2E', 'm5'), []);
        if (DB::table('bookings')->where('title', 'M5 concert')->exists()) {
            return;
        }
        $fenja = $people->register('Fenja', 'Fünfer', 'fenja.fuenfer@example.org');
        DB::table('people')->where('id', $fenja)->update(['business_phone' => '+41 56 555 05 05']);
        $catalogs = app(BookingCatalogs::class);
        $area = $catalogs->addArea('M5 Website', AreaLayer::Website, null);
        if (! is_int($area)) {
            return;
        }
        $posts = app(NewsPosts::class);
        foreach ([['M5 concert', '2030-07-10', '2026-01-01'], ['M5 festival', '2100-06-01', '2099-01-01']] as [$title, $day, $from]) {
            $booking = $bookings->create(new BookingDraft(
                BookingKind::Event,
                $title,
                $day.' 19:00',
                $day.' 21:00',
                description: 'Everyone is welcome.',
                internalRemarks: 'M5 internal remark',
                status: EventStatus::Confirmed,
                organizer: $fenja,
                parishes: [$parishes->all()[0]->id],
                publishWebsite: true,
                publicationAreas: [$area],
            ), $admin);
            if (! is_int($booking)) {
                continue;
            }
            $post = $posts->addEventPost($booking, new PostDraft('', '', null, new PostMoment($from, null), null, areas: [$area], timing: new EventTiming(EventStartMode::Fixed, EventEndMode::BookingStart, new PostMoment($from, null))), $admin);
            if (is_int($post)) {
                $posts->setStatus($post, PostStatus::Finished, $admin);
            }
        }
        app(SavedLists::class)->add(new ListReader($admin, (int) $accounts->find($admin)?->personId, true), new ListDetails(
            'M5 events',
            null,
            null,
            ListVisibility::AllUsers,
            new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::StartsWith, ['M5 '])], [new ListColumn('title'), new ListColumn('start'), new ListColumn('organizer')]),
        ));
        // What saving queued (the publication state among it) is done before the browser asks.
        app(Drain::class)->run();
    }
}
