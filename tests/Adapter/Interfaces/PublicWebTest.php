<?php

declare(strict_types=1);

namespace Tests\Adapter\Interfaces;

use App\Adapters\Http\Administration\PublishingSettingsController;
use App\Adapters\Interfaces\PublicWeb\PublicWebController;
use App\Adapters\Interfaces\PublicWeb\PublishedFields;
use App\Adapters\Interfaces\PublicWeb\PublishedRecords;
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
use App\Platform\Http\PublicOutput;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Publication\PublicAccess;
use App\Platform\Publication\PublicationVersion;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Public web output (ADR-0100). It is 1 March 2027 in Zurich. The area "Pfarrei" has the sub-area
 * "Jugend"; "Chor" is another area. Eva organizes and is shown on the website; Max is not.
 */
#[CoversClass(PublicWebController::class)]
#[CoversClass(PublishedFields::class)]
#[CoversClass(PublishedRecords::class)]
#[CoversClass(PublicOutput::class)]
#[CoversClass(PublicIdentifiers::class)]
#[CoversClass(PublicAccess::class)]
#[CoversClass(PublicationVersion::class)]
#[CoversClass(PublishingSettingsController::class)]
final class PublicWebTest extends TestCase
{
    use TenantDatabases;

    private Bookings $bookings;

    private NewsPosts $posts;

    private PublicIdentifiers $ids;

    private int $account;

    private int $parish;

    private int $room;

    private int $eva;

    private int $max;

    private int $pfarrei;

    private int $jugend;

    private int $chor;

    protected function setUp(): void
    {
        parent::setUp();
        // As in production: responses, the publication version and the budgets outlive a request.
        config(['cache.default' => 'database']);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->posts = $this->app->make(NewsPosts::class);
        $this->ids = $this->app->make(PublicIdentifiers::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $people = $this->app->make(People::class);
        $this->eva = $people->register('Eva', 'Muster', 'eva@example.ch');
        $this->max = $people->register('Max', 'Meier', 'max@example.ch');
        DB::table('people')->where('id', $this->eva)->update(['show_on_website' => true, 'published_profession' => 'Katechetin']);
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::ManageNews), new Grant(Permission::AdministerTenant)]);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $room = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($room);
        $this->room = $room;
        $areas = $this->app->make(BookingCatalogs::class);
        $pfarrei = $areas->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($pfarrei);
        $jugend = $areas->addArea('Jugend', AreaLayer::Website, $pfarrei);
        $chor = $areas->addArea('Chor', AreaLayer::Newsletter, null);
        self::assertIsInt($jugend);
        self::assertIsInt($chor);
        [$this->pfarrei, $this->jugend, $this->chor] = [$pfarrei, $jugend, $chor];
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        Storage::disk('local')->deleteDirectory('posts');
        parent::tearDown();
    }

    /** @param array<string, mixed> $values */
    private function addBooking(string $title, array $values = []): int
    {
        $id = $this->bookings->create(new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => $title,
            'start' => '2027-03-20 10:00',
            'end' => '2027-03-20 12:00',
            'description' => 'Alle sind willkommen.',
            'internalRemarks' => 'Schlüssel beim Sakristan',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->eva,
            'parishes' => [$this->parish],
            'publishWebsite' => true,
            'publicationAreas' => [$this->jugend],
            ...$values,
        ]), $this->account);
        self::assertIsInt($id);
        $this->app->make(Drain::class)->run();

        return $id;
    }

    /** @param list<BlockDraft>|null $blocks */
    private function newsPost(string $title, array $areas, ?array $blocks = null, ?ImageUpload $image = null, string $start = '2027-02-01'): int
    {
        $id = $this->posts->add(new PostDraft($title, 'Alle sind eingeladen.', 'Eva', new PostMoment($start, null), null, areas: $areas, image: $image, imageCredit: $image === null ? null : 'Foto: Pfarrei', blocks: $blocks, rawHtmlAllowed: true), $this->account);
        self::assertIsInt($id);
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->account));

        return $id;
    }

    /** @param array<string, string> $headers */
    private function read(string $path, array $headers = []): TestResponse
    {
        return $this->withHeaders($headers)->get('/public/v1/'.$path);
    }

    /** @return array<string, mixed> */
    private function data(TestResponse $response): array
    {
        $data = $response->assertOk()->json('data');
        self::assertIsArray($data);

        return $data;
    }

    private function area(int $area): string
    {
        return $this->ids->of(PublishedFields::AREA, $area);
    }

    #[Requirement('INT-WEB-001')]
    #[Requirement('INT-WEB-003')]
    #[Requirement('INT-WEB-009')]
    #[Requirement('INT-WEB-010')]
    #[Requirement('INT-WEB-011')]
    #[Requirement('NFR-I18N-012')]
    public function test_a_published_booking_shows_its_published_fields_and_nothing_else(): void
    {
        $id = $this->addBooking('Chorkonzert', ['shortTitle' => 'Konzert', 'topic' => 'Musik', 'rooms' => [$this->room]]);
        $documents = $this->app->make(BookingDocuments::class);
        self::assertIsInt($documents->add($id, SampleFiles::pdf(), 'Programm.pdf', DocumentAudience::External, 'Programm', $this->account));
        self::assertIsInt($documents->add($id, SampleFiles::pdf(), 'Intern.pdf', DocumentAudience::Internal, 'Ablauf', $this->account));

        $list = $this->data($this->read('areas/'.$this->area($this->jugend).'/bookings'));
        self::assertCount(1, $list);
        $booking = $list[0];
        self::assertIsArray($booking);
        self::assertSame(['id', 'title', 'shortTitle', 'topic', 'description', 'start', 'end', 'location', 'areas', 'organizer', 'documents'], array_keys($booking));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{20}$/', $booking['id']);
        self::assertSame($this->ids->of(PublishedFields::BOOKING, $id), $booking['id']);
        self::assertSame(['Chorkonzert', 'Konzert', 'Musik', 'Alle sind willkommen.'], [$booking['title'], $booking['shortTitle'], $booking['topic'], $booking['description']]);
        self::assertSame(['2027-03-20T10:00:00+01:00', '2027-03-20T12:00:00+01:00'], [$booking['start'], $booking['end']]);
        self::assertSame([['room' => 'Saal', 'building' => 'Pfarreizentrum']], $booking['location']);
        self::assertSame([$this->area($this->jugend)], $booking['areas']);
        self::assertSame(['name' => 'Eva Muster', 'profession' => 'Katechetin'], $booking['organizer']);
        self::assertIsArray($booking['documents']);
        self::assertCount(1, $booking['documents']);
        self::assertSame(['label' => 'Programm', 'fileName' => 'Programm.pdf', 'mediaType' => 'application/pdf'], array_intersect_key($booking['documents'][0], array_flip(['label', 'fileName', 'mediaType'])));
        $body = (string) $this->read('bookings/'.$booking['id'])->assertOk()->getContent();
        self::assertStringNotContainsString('Sakristan', $body);
        self::assertStringNotContainsString('eva@example.ch', $body);
        self::assertStringNotContainsString('"'.$id.'"', $body);
        $this->get((string) parse_url($booking['documents'][0]['url'], PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // An organizer the tenant does not show, or a contact kept internal, is not named.
        $this->addBooking('Probe', ['organizer' => $this->max]);
        $this->addBooking('Sitzung', ['contactInternalOnly' => true]);
        $organizers = array_column($this->data($this->read('areas/'.$this->area($this->jugend).'/bookings')), 'organizer', 'title');
        self::assertNull($organizers['Probe']);
        self::assertNull($organizers['Sitzung']);
    }

    #[Requirement('INT-WEB-004')]
    #[Requirement('FR-PUB-043')]
    #[Requirement('FR-PUB-044')]
    #[Requirement('FR-PUB-045')]
    #[Requirement('FR-PUB-047')]
    #[Requirement('FR-PUB-049')]
    public function test_output_is_requested_per_area_with_its_sub_areas_and_holds_only_published_bookings(): void
    {
        $both = $this->addBooking('Pfarreifest', ['publicationAreas' => [$this->jugend, $this->chor]]);
        $this->addBooking('Ohne Flag', ['publishWebsite' => false]);
        $none = $this->addBooking('Ohne Bereich', ['publicationAreas' => []]);
        $this->addBooking('Später', ['start' => '2028-04-01 10:00', 'end' => '2028-04-01 11:00']);
        $this->addBooking('Vorbei', ['start' => '2027-02-20 10:00', 'end' => '2027-02-20 11:00']);

        $areas = $this->data($this->read('areas'));
        self::assertSame([
            ['id' => $this->area($this->pfarrei), 'name' => 'Pfarrei', 'layer' => 'website', 'parent' => null],
            ['id' => $this->area($this->jugend), 'name' => 'Jugend', 'layer' => 'website', 'parent' => $this->area($this->pfarrei)],
            ['id' => $this->area($this->chor), 'name' => 'Chor', 'layer' => 'newsletter', 'parent' => null],
        ], $areas);
        $titles = fn (string $path): array => array_column($this->data($this->read($path)), 'title');
        self::assertSame(['Pfarreifest'], $titles('areas/'.$this->area($this->pfarrei).'/bookings'));
        self::assertSame(['Pfarreifest'], $titles('areas/'.$this->area($this->chor).'/bookings'));
        self::assertSame(['Vorbei', 'Pfarreifest'], $titles('areas/'.$this->area($this->jugend).'/bookings?from=2027-02-01&until=2027-04-01'));
        self::assertSame(['Pfarreifest', 'Später'], $titles('areas/'.$this->area($this->jugend).'/bookings?until=2028-12-31'));
        $this->read('areas/'.$this->area($this->jugend).'/bookings?from=2027-02-30')->assertOk();
        $this->read('areas/'.$this->area($this->jugend).'/bookings?from=2027-03-01&until=2030-01-01')->assertStatus(400);
        $this->read('areas/'.$this->area($this->jugend).'/bookings?from=2027-03-01&until=2027-03-01')->assertStatus(400);
        $this->read('areas/'.$this->ids->of(PublishedFields::BOOKING, $both).'/bookings')->assertNotFound();
        $this->read('areas/AAAAAAAAAAAAAAAAAAAA/bookings')->assertNotFound();
        $this->read('bookings/'.$this->ids->of(PublishedFields::BOOKING, $none))->assertNotFound();
        $this->read('bookings/'.$this->ids->of(PublishedFields::BOOKING, $both))->assertOk();
    }

    #[Requirement('FR-PUB-009')]
    #[Requirement('FR-PUB-011')]
    #[Requirement('INT-WEB-015')]
    #[Requirement('INT-WEB-016')]
    #[Requirement('INT-WEB-020')]
    #[Requirement('NFR-SEC-028')]
    public function test_a_published_post_delivers_its_blocks_images_and_raw_html_apart_and_its_files_only_while_published(): void
    {
        $id = $this->newsPost('Pfarreifest', [$this->pfarrei], [
            new BlockDraft(BlockType::Paragraph, text: '<p><strong>Alle</strong></p>'),
            new BlockDraft(BlockType::RawHtml, text: '<div onclick="x()">Spende</div>'),
            new BlockDraft(BlockType::File, file: new FileUpload(SampleFiles::pdf(), 'Programm.pdf'), label: 'Programm'),
            new BlockDraft(BlockType::Image, image: new ImageUpload(SampleFiles::image('png', 600, 300), 'klein.png', CropRegion::whole()), credit: 'Foto: Max'),
        ], new ImageUpload(SampleFiles::image('png', 2000, 1000), 'fest.png', CropRegion::whole()));
        $this->newsPost('Entwurf', [$this->pfarrei]);
        $draft = $this->posts->add(new PostDraft('Entwurf', 'Lead', null, new PostMoment('2027-02-01', null), null, areas: [$this->pfarrei]), $this->account);
        self::assertIsInt($draft);
        $later = $this->newsPost('Später', [$this->pfarrei], start: '2027-04-01');
        $noArea = $this->newsPost('Ohne Bereich', []);

        $posts = $this->data($this->read('areas/'.$this->area($this->pfarrei).'/posts'));
        self::assertSame(['Entwurf', 'Pfarreifest'], array_column($posts, 'title'));
        self::assertSame($posts, $this->data($this->read('areas/'.$this->area($this->pfarrei).'/posts')));
        $post = $this->data($this->read('posts/'.$this->ids->of(PublishedFields::POST, $id)));
        self::assertSame(['id', 'title', 'lead', 'author', 'start', 'end', 'areas', 'image', 'blocks', 'untrustedHtml', 'event'], array_keys($post));
        self::assertSame(['2027-02-01T00:00:00+01:00', '2028-02-01T00:00:00+01:00', 'Eva', null], [$post['start'], $post['end'], $post['author'], $post['event']]);
        self::assertIsArray($post['image']);
        self::assertSame([480, 960, 1600, 2000], array_column($post['image']['sizes'], 'width'));
        self::assertSame('Foto: Pfarrei', $post['image']['credit']);
        self::assertIsArray($post['blocks']);
        self::assertSame([[1, 'paragraph'], [2, 'raw_html'], [3, 'file'], [4, 'image']], array_map(static fn (array $block): array => [$block['position'], $block['type']], $post['blocks']));
        self::assertSame('<p><strong>Alle</strong></p>', $post['blocks'][0]['html']);
        self::assertSame(['position' => 2, 'type' => 'raw_html'], $post['blocks'][1]);
        self::assertSame([['position' => 2, 'html' => '<div>Spende</div>']], $post['untrustedHtml']);
        self::assertSame(['Programm', 'Programm.pdf', 'application/pdf'], [$post['blocks'][2]['label'], $post['blocks'][2]['fileName'], $post['blocks'][2]['mediaType']]);
        self::assertSame([480, 600], array_column($post['blocks'][3]['image']['sizes'], 'width'));

        $path = static fn (string $url): string => (string) parse_url($url, PHP_URL_PATH);
        $scaled = $this->get($path($post['image']['sizes'][0]['url']))->assertOk()->assertHeader('Content-Type', 'image/png');
        $size = getimagesizefromstring((string) $scaled->getContent());
        self::assertIsArray($size);
        self::assertSame([480, 240], [$size[0], $size[1]]);
        $this->get($path($post['image']['sizes'][3]['url']))->assertOk();
        $this->get($path($post['blocks'][2]['url']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace('/480', '/500', $path($post['image']['sizes'][0]['url'])))->assertNotFound();

        foreach ([$draft, $later, $noArea] as $hidden) {
            $this->read('posts/'.$this->ids->of(PublishedFields::POST, $hidden))->assertNotFound();
        }
        // Withdrawn: the post and every address issued for it are gone.
        self::assertNull($this->posts->setStatus($id, PostStatus::Draft, $this->account));
        $this->read('posts/'.$post['id'])->assertNotFound();
        $this->get($path($post['image']['sizes'][0]['url']))->assertNotFound();
        $this->get($path($post['blocks'][2]['url']))->assertNotFound();
        self::assertSame(['Entwurf'], array_column($this->data($this->read('areas/'.$this->area($this->pfarrei).'/posts')), 'title'));
    }

    #[Requirement('FR-PUB-034')]
    #[Requirement('FR-PUB-033')]
    public function test_an_event_post_names_its_published_booking_and_the_home_page_holds_the_published_posts(): void
    {
        $booking = $this->addBooking('Chorkonzert');
        $event = $this->posts->addEventPost($booking, new PostDraft('', '', null, new PostMoment('2000-01-01', null), null, areas: [$this->pfarrei], timing: new EventTiming(EventStartMode::Immediate, EventEndMode::BookingStart)), $this->account);
        self::assertIsInt($event);
        self::assertNull($this->posts->setStatus($event, PostStatus::Finished, $this->account));
        $this->newsPost('Ohne Bereich', []);

        $post = $this->data($this->read('posts/'.$this->ids->of(PublishedFields::POST, $event)));
        self::assertSame(['booking' => $this->ids->of(PublishedFields::BOOKING, $booking)], $post['event']);
        self::assertSame('Chorkonzert', $post['title']);
        $home = $this->data($this->read('home'));
        self::assertIsArray($home['slots']);
        self::assertSame('Chorkonzert', $home['slots'][0]['post']['title']);
        self::assertSame([null], array_unique(array_column(array_slice($home['slots'], 1), 'post')));
        self::assertSame([], $home['more']);

        // A booking that is no longer published is no longer named.
        DB::table('bookings')->where('id', $booking)->update(['publish_website' => false]);
        $this->app->make(PublicationVersion::class)->raise();
        self::assertNull($this->data($this->read('posts/'.$post['id']))['event']);
    }

    #[Requirement('INT-WEB-005')]
    #[Requirement('NFR-PERF-016')]
    public function test_responses_carry_validators_and_a_change_shows_at_the_next_request(): void
    {
        $id = $this->newsPost('Pfarreifest', [$this->pfarrei]);
        $path = 'areas/'.$this->area($this->pfarrei).'/posts';
        $first = $this->read($path)->assertOk()->assertHeader('Cache-Control', 'max-age=30, public')->assertHeader('Vary', 'Origin');
        $tag = (string) $first->headers->get('ETag');
        self::assertMatchesRegularExpression('/^"[0-9a-f]{64}"$/', $tag);
        $unchanged = $this->read($path, ['If-None-Match' => $tag])->assertStatus(304);
        self::assertSame('', $unchanged->getContent());

        // The cached body stands until something changes; a change gives a new validator at once.
        DB::table('news_posts')->where('id', $id)->update(['title' => 'Unbemerkt']);
        $this->read($path, ['If-None-Match' => $tag])->assertStatus(304);
        self::assertNull($this->posts->setStatus($id, PostStatus::Draft, $this->account));
        $changed = $this->read($path, ['If-None-Match' => $tag])->assertOk();
        self::assertNotSame($tag, $changed->headers->get('ETag'));
        self::assertSame([], $changed->json('data'));
        $this->read('posts/AAAAAAAAAAAAAAAAAAAA')->assertNotFound()->assertExactJson(['error' => 'not_found']);
    }

    #[Requirement('INT-WEB-012')]
    #[Requirement('NFR-SEC-035')]
    #[Requirement('NFR-TEN-006')]
    public function test_a_client_over_the_tenant_limit_is_refused_with_the_time_to_wait(): void
    {
        $access = $this->app->make(PublicAccess::class);
        self::assertSame([PublicAccess::CLIENT_DEFAULT, PublicAccess::TENANT_DEFAULT], [$access->clientLimit(), $access->tenantLimit()]);
        self::assertNull($access->change([], 10, 2));
        self::assertSame([10, 10], [$access->clientLimit(), $access->tenantLimit()]);
        for ($request = 0; $request < 10; $request++) {
            $this->read('areas')->assertOk();
        }
        $refused = $this->read('areas')->assertStatus(429);
        self::assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        self::assertSame('too_many_requests', $refused->json('error'));
        // Signed-in work is not counted.
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create())->get(route('posts.index'))->assertOk();

        // The tenant's budget is shared by every client: ten requests were counted, a refused one is not.
        self::assertNull($access->change([], 100_000, 11));
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->get('/public/v1/areas')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->get('/public/v1/areas')->assertStatus(429);
        self::assertSame(PublicAccess::LIMIT_MAX, $access->clientLimit());
    }

    #[Requirement('INT-WEB-013')]
    #[Requirement('INT-WEB-014')]
    #[Requirement('INT-WEB-018')]
    public function test_only_configured_origins_are_answered_and_nothing_can_be_written(): void
    {
        $access = $this->app->make(PublicAccess::class);
        self::assertSame('https://www.pfarrei.ch/x', $access->change(['https://www.pfarrei.ch/x'], 120, 3000));
        self::assertNull($access->change([' HTTPS://www.Pfarrei.ch ', '', 'http://localhost:8080'], 120, 3000));
        self::assertSame(['https://www.pfarrei.ch', 'http://localhost:8080'], $access->origins());

        $this->read('areas')->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->read('areas', ['Origin' => 'https://www.pfarrei.ch'])->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://www.pfarrei.ch');
        $this->read('areas', ['Origin' => 'https://evil.example'])->assertForbidden()->assertJson(['error' => 'origin_not_allowed']);
        $this->withHeaders(['Origin' => 'http://localhost:8080', 'Access-Control-Request-Method' => 'GET'])->options('/public/v1/areas')
            ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8080')->assertHeader('Access-Control-Allow-Methods', PublicOutput::METHODS);
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}('/public/v1/areas')->assertStatus(405)->assertHeader('Allow', PublicOutput::METHODS);
        }
        $this->get('/public/v1/anything')->assertNotFound();
        self::assertNull(PublicAccess::origin('ftp://pfarrei.ch'));
        self::assertNull(PublicAccess::origin('https://user@pfarrei.ch'));
        self::assertSame('https://pfarrei.ch:8443', PublicAccess::origin('https://pfarrei.ch:8443'));
    }

    #[Requirement('INT-WEB-009')]
    public function test_public_identifiers_are_random_stable_and_never_internal(): void
    {
        $first = $this->ids->of(PublishedFields::POST, 1);
        self::assertSame($first, $this->ids->of(PublishedFields::POST, 1));
        self::assertNotSame($first, $this->ids->of(PublishedFields::BOOKING, 1));
        self::assertSame(1, $this->ids->record(PublishedFields::POST, $first));
        self::assertNull($this->ids->record(PublishedFields::BOOKING, $first));
        self::assertNull($this->ids->record(PublishedFields::POST, '1'));
        self::assertSame([], $this->ids->many(PublishedFields::POST, []));
        $values = array_map(static fn (): string => PublicIdentifiers::random(), range(1, 200));
        self::assertCount(200, array_unique($values));
        self::assertSame(1, preg_match('/^[A-Za-z0-9]{20}$/', $values[0]));
    }

    #[Requirement('INT-WEB-013')]
    #[Requirement('NFR-TEN-006')]
    public function test_an_administrator_names_the_allowed_websites_and_the_limits(): void
    {
        $news = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($news->id, [new Grant(Permission::ManageNews)]);
        $this->actingAs($news)->put(route('admin.settings.public-output'), ['origins' => '', 'limit_client' => 60, 'limit_tenant' => 600])->assertForbidden();

        $admin = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($admin->id, [new Grant(Permission::AdministerTenant)]);
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('publicOutput.origins', [])
            ->where('publicOutput.clientLimit', PublicAccess::CLIENT_DEFAULT)
            ->where('publicOutput.tenantLimit', PublicAccess::TENANT_DEFAULT)
            ->where('publicOutput.range', [PublicAccess::LIMIT_MIN, PublicAccess::LIMIT_MAX])
            ->where('publicOutput.address', url('/public/v1')));
        $form = ['origins' => "https://www.pfarrei.ch\r\n\r\nhttp://localhost:8080", 'limit_client' => 60, 'limit_tenant' => 600];
        $this->put(route('admin.settings.public-output'), ['limit_client' => 9] + $form)->assertSessionHasErrors('limit_client');
        $this->put(route('admin.settings.public-output'), ['limit_tenant' => 100_001] + $form)->assertSessionHasErrors('limit_tenant');
        $this->put(route('admin.settings.public-output'), ['origins' => "https://www.pfarrei.ch\nwww.pfarrei.ch"] + $form)
            ->assertSessionHasErrors(['origins' => __('admin.public_output.not_an_origin', ['origin' => 'www.pfarrei.ch'])]);
        $many = implode("\n", array_map(static fn (int $n): string => 'https://site'.$n.'.ch', range(1, PublicAccess::ORIGINS + 1)));
        $this->put(route('admin.settings.public-output'), ['origins' => $many] + $form)
            ->assertSessionHasErrors(['origins' => __('admin.public_output.too_many', ['count' => PublicAccess::ORIGINS])]);
        $this->put(route('admin.settings.public-output'), $form)->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('publicOutput.origins', ['https://www.pfarrei.ch', 'http://localhost:8080'])
            ->where('publicOutput.clientLimit', 60)
            ->where('publicOutput.tenantLimit', 600));
        $this->put(route('admin.settings.public-output'), ['origins' => null] + $form)->assertSessionHasNoErrors();
        self::assertSame([], $this->app->make(PublicAccess::class)->origins());
    }
}
