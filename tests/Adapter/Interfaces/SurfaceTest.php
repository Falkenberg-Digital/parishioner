<?php

declare(strict_types=1);

namespace Tests\Adapter\Interfaces;

use App\Adapters\Interfaces\CalendarFeed\CalendarFeedController;
use App\Adapters\Interfaces\PublicWeb\PublicWebController;
use App\Adapters\Interfaces\PublicWeb\PublishedFields;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\BlockDraft;
use App\Modules\Communication\Contracts\BlockType;
use App\Modules\Communication\Contracts\CropRegion;
use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\FileUpload;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use Tooling\Json;
use Tooling\Surface;

/**
 * The shapes of the external routes against the fingerprints of `docs/interfaces/surface.json`
 * (gate D4, ADR-0105 item 3). The answers come from fixed data: it is 1 March 2027 in Zurich, one
 * published event with an external document and a shown organizer, a post with every kind of block
 * and an image, its event post, and a saved list with a feed in each format.
 */
#[CoversClass(PublicWebController::class)]
#[CoversClass(CalendarFeedController::class)]
final class SurfaceTest extends TestCase
{
    use TenantDatabases;

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        Storage::disk('local')->deleteDirectory('posts');
        parent::tearDown();
    }

    #[Requirement('NFR-MNT-010')]
    #[Requirement('NFR-MNT-011')]
    #[Requirement('INT-WEB-008')]
    public function test_every_structured_answer_has_the_shape_its_fingerprint_names(): void
    {
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC')));
        $ids = $this->app->make(PublicIdentifiers::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $eva = $this->app->make(People::class)->register('Eva', 'Muster', 'eva@example.ch');
        DB::table('people')->where('id', $eva)->update(['show_on_website' => true, 'published_profession' => 'Katechetin']);
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::ManageNews)]);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $room = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($room);
        $areas = $this->app->make(BookingCatalogs::class);
        $pfarrei = $areas->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($pfarrei);
        self::assertIsInt($areas->addArea('Jugend', AreaLayer::Website, $pfarrei));
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(
            kind: BookingKind::Event,
            title: 'Chorkonzert',
            start: '2027-03-20 19:00',
            end: '2027-03-20 21:00',
            description: 'Alle sind willkommen.',
            status: EventStatus::Confirmed,
            organizer: $eva,
            parishes: [$parish],
            rooms: [$room],
            shortTitle: 'Konzert',
            topic: 'Musik',
            publishWebsite: true,
            publicationAreas: [$pfarrei],
        ), $account->id);
        self::assertIsInt($booking);
        self::assertIsInt($this->app->make(BookingDocuments::class)->add($booking, SampleFiles::pdf(), 'Programm.pdf', DocumentAudience::External, 'Programm', $account->id));
        $posts = $this->app->make(NewsPosts::class);
        $post = $posts->add(new PostDraft('Pfarreifest', 'Alle sind eingeladen.', 'Eva', new PostMoment('2027-02-01', null), null, areas: [$pfarrei], image: new ImageUpload(SampleFiles::image('png', 2000, 1000), 'fest.png', CropRegion::whole()), imageCredit: 'Foto: Pfarrei', blocks: [
            new BlockDraft(BlockType::Paragraph, text: '<p>Alle</p>'),
            new BlockDraft(BlockType::RawHtml, text: '<div>Spende</div>'),
            new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'Programm.pdf'), label: 'Programm'),
            new BlockDraft(BlockType::Image, image: new ImageUpload(SampleFiles::image('png', 600, 300), 'klein.png', CropRegion::whole()), credit: 'Foto: Max'),
        ], rawHtmlAllowed: true), $account->id);
        self::assertIsInt($post);
        self::assertNull($posts->setStatus($post, PostStatus::Finished, $account->id));
        $event = $posts->addEventPost($booking, new PostDraft('', '', null, new PostMoment('2000-01-01', null), null, areas: [$pfarrei], timing: new EventTiming(EventStartMode::Immediate, EventEndMode::BookingStart)), $account->id);
        self::assertIsInt($event);
        self::assertNull($posts->setStatus($event, PostStatus::Finished, $account->id));
        $this->app->make(Drain::class)->run();

        $area = $ids->of(PublishedFields::AREA, $pfarrei);
        $answers = [
            'public.areas' => 'areas',
            'public.area-bookings' => 'areas/'.$area.'/bookings',
            'public.area-posts' => 'areas/'.$area.'/posts',
            'public.booking' => 'bookings/'.$ids->of(PublishedFields::BOOKING, $booking),
            'public.home' => 'home',
            'public.post' => 'posts/'.$ids->of(PublishedFields::POST, $event),
        ];
        $computed = [];
        foreach ($answers as $name => $path) {
            $computed[$name] = Surface::jsonFingerprint($this->get('/public/v1/'.$path)->assertOk()->json());
        }

        // A feed of a saved list in every format: one route, the property names of all of them.
        $this->actingAs($account);
        $saved = $this->post(route('lists.store'), ['name' => 'Anlässe', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => []])->assertSessionHasNoErrors();
        $list = (int) basename((string) $saved->headers->get('Location'));
        $calendars = '';
        foreach (FeedFormat::cases() as $format) {
            $url = '';
            $this->post(route('lists.feeds.store', ['list' => $list]), ['format' => $format->value])->assertOk()
                ->assertInertia(function (Assert $page) use (&$url): void {
                    $url = $page->toArray()['props']['issued']['url'] ?? '';
                });
            self::assertIsString($url);
            $calendars .= (string) $this->get((string) parse_url($url, PHP_URL_PATH))->assertOk()->getContent()."\r\n";
        }
        $computed['feeds.show'] = Surface::calendarFingerprint($calendars);

        $listed = [];
        foreach (Json::list(Json::read(base_path(Surface::FILE)), 'routes') as $entry) {
            $listed[Json::string($entry, 'name')] = $entry['fingerprint'] ?? null;
        }
        self::assertSame($computed, array_intersect_key($listed, $computed), 'A changed shape changes its fingerprint in '.Surface::FILE.' and needs a higher version there (ADR-0105).');
        self::assertEqualsCanonicalizing(array_keys($computed), array_keys(array_filter($listed, is_string(...))), 'Every route with a fingerprint has its shape computed here.');
    }
}
