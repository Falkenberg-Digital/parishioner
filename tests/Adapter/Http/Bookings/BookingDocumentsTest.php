<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Administration\UploadSettingsController;
use App\Adapters\Http\Bookings\BookingDocumentsController;
use App\Adapters\Http\Bookings\BookingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadLimits;
use App\Platform\Http\LimitRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The documents of a booking on its pages, and the upload settings (FR-EVT-022, NFR-SEC-029 to NFR-SEC-033, ADR-0053). */
#[CoversClass(BookingDocumentsController::class)]
#[CoversClass(UploadSettingsController::class)]
#[CoversClass(BookingsController::class)]
#[CoversClass(RegionalSettingsController::class)]
#[CoversClass(LimitRequests::class)]
final class BookingDocumentsTest extends TestCase
{
    use TenantDatabases;

    private int $booking;

    private Account $organizer;

    protected function setUp(): void
    {
        parent::setUp();
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $this->organizer = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)], $anna);
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(BookingKind::Event, 'Konzert', '2026-12-20 17:00', '2026-12-20 19:00', organizer: $anna, parishes: [$parish]), $this->organizer->id);
        self::assertIsInt($booking);
        $this->booking = $booking;
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        parent::tearDown();
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, ?int $person = null): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create($person === null ? [] : ['person_id' => $person]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private static function upload(string $path, string $name): UploadedFile
    {
        return new UploadedFile($path, $name, null, null, true);
    }

    private function onlyDocument(): int
    {
        $documents = $this->app->make(BookingDocuments::class)->of($this->booking);
        self::assertCount(1, $documents);

        return $documents[0]->id;
    }

    #[Requirement('FR-EVT-022')]
    #[Requirement('NFR-SEC-032')]
    public function test_an_editor_attaches_a_document_and_everyone_who_sees_the_booking_downloads_it(): void
    {
        $this->actingAs($this->organizer)->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
            ->where('documents', [])
            ->where('uploads.types', ['PDF', 'JPG', 'PNG', 'WEBP', 'DOCX', 'XLSX', 'PPTX', 'ODT', 'ODS', 'ODP'])
            ->where('uploads.fileMegabytes', 10)
            ->where('uploads.audiences', ['internal', 'external']));

        $path = SampleFiles::pdf();
        $this->post(route('bookings.documents.store', $this->booking), ['file' => self::upload($path, 'Programm "Advent".pdf'), 'audience' => 'external', 'label' => ''])
            ->assertRedirect(route('bookings.show', $this->booking))
            ->assertInertiaFlash('toast.message', __('documents.added'));
        $document = $this->onlyDocument();
        $this->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
            ->where('documents.0.title', 'Programm "Advent".pdf')
            ->where('documents.0.audience', 'external')
            ->where('documents.0.type', 'PDF')
            ->where('documents.0.bytes', filesize($path))
            ->where('documents.0.uploadedBy', 'Anna Muster'));

        $this->actingAs($this->account([]));
        $this->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page->where('uploads', null)->where('documents.0.id', $document));
        $response = $this->get(route('bookings.documents.download', [$this->booking, $document]))->assertOk();
        self::assertSame(file_get_contents($path), $response->getContent());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename="Programm _Advent_.pdf"; filename*=utf-8\'\'Programm%20%22Advent%22.pdf', $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->get(route('bookings.documents.download', [$this->booking, $document + 1]))->assertNotFound();
        $this->get(route('bookings.documents.download', [$this->booking + 1, $document]))->assertNotFound();

        $this->post(route('bookings.documents.store', $this->booking), ['file' => self::upload(SampleFiles::pdf(), 'a.pdf'), 'audience' => 'internal'])->assertForbidden();
        $this->put(route('bookings.documents.update', [$this->booking, $document]), ['audience' => 'internal'])->assertForbidden();
        $this->post(route('bookings.documents.replace', [$this->booking, $document]), ['file' => self::upload(SampleFiles::pdf(), 'a.pdf')])->assertForbidden();
        $this->delete(route('bookings.documents.destroy', [$this->booking, $document]))->assertForbidden();
    }

    #[Requirement('FR-EVT-022')]
    #[Requirement('FR-EVT-036')]
    public function test_an_editor_changes_replaces_and_removes_a_document(): void
    {
        $this->actingAs($this->organizer)->post(route('bookings.documents.store', $this->booking), ['file' => self::upload(SampleFiles::pdf(), 'plan.pdf'), 'audience' => 'internal', 'label' => 'Plan']);
        $document = $this->onlyDocument();

        $this->put(route('bookings.documents.update', [$this->booking, $document]), ['audience' => 'external', 'label' => 'Saalplan'])
            ->assertRedirect(route('bookings.show', $this->booking))
            ->assertInertiaFlash('toast.message', __('documents.changed'));
        $this->put(route('bookings.documents.update', [$this->booking, $document]), ['audience' => 'external', 'label' => str_repeat('a', BookingDocuments::LABEL_LENGTH + 1)])
            ->assertSessionHasErrors(['label' => __('documents.problem.label_too_long', ['max' => BookingDocuments::LABEL_LENGTH])]);
        $this->post(route('bookings.documents.replace', [$this->booking, $document]), ['file' => self::upload(SampleFiles::image('png'), 'plan.png')])
            ->assertInertiaFlash('toast.message', __('documents.replaced'));
        $this->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
            ->where('documents.0.title', 'Saalplan')
            ->where('documents.0.fileName', 'plan.png')
            ->where('documents.0.type', 'PNG'));
        self::assertSame('image/png', $this->get(route('bookings.documents.download', [$this->booking, $document]))->headers->get('Content-Type'));

        $this->delete(route('bookings.documents.destroy', [$this->booking, $document]))
            ->assertInertiaFlash('toast.message', __('documents.removed'));
        self::assertSame([], $this->app->make(BookingDocuments::class)->of($this->booking));
        $this->delete(route('bookings.documents.destroy', [$this->booking, $document]))->assertNotFound();
    }

    #[Requirement('NFR-SEC-029')]
    #[Requirement('NFR-SEC-030')]
    #[Requirement('NFR-SEC-031')]
    public function test_a_refusal_names_the_permitted_types_or_the_limit(): void
    {
        $documents = $this->app->make(BookingDocuments::class);
        $documents->setLimits(new UploadLimits([DocumentType::Pdf, DocumentType::Word], 1, 100));
        $this->actingAs($this->organizer);
        $store = fn (string $path, string $name) => $this->post(route('bookings.documents.store', $this->booking), ['file' => self::upload($path, $name), 'audience' => 'internal']);

        $store(SampleFiles::image('png'), 'bild.pdf')->assertSessionHasErrors(['file' => __('documents.problem.type_not_allowed', ['types' => 'PDF, DOCX'])]);
        $store(SampleFiles::pdf(str_repeat('a', UploadLimits::MEGABYTE)), 'gross.pdf')->assertSessionHasErrors(['file' => __('documents.problem.too_large', ['file' => '1'])]);
        $store(SampleFiles::office('word', ['word/vbaProject.bin' => 'x']), 'makro.docx')->assertSessionHasErrors(['file' => __('documents.problem.active_content')]);
        $store(SampleFiles::pdf(), 'a.pdf')->assertSessionHasNoErrors();
        DB::table('booking_documents')->update(['bytes' => 100 * UploadLimits::MEGABYTE]);
        $store(SampleFiles::pdf(), 'b.pdf')->assertSessionHasErrors(['file' => __('documents.problem.quota_reached', ['tenant' => '100'])]);
        $this->post(route('bookings.documents.store', $this->booking), ['audience' => 'internal'])->assertSessionHasErrors(['file']);
        $this->post(route('bookings.documents.store', $this->booking), ['file' => self::upload(SampleFiles::pdf(), 'a.pdf'), 'audience' => 'public'])->assertSessionHasErrors(['audience']);
        $this->post(route('bookings.documents.store', 999), ['file' => self::upload(SampleFiles::pdf(), 'a.pdf'), 'audience' => 'internal'])->assertNotFound();
    }

    #[Requirement('NFR-SEC-030')]
    #[Requirement('NFR-SEC-036')]
    public function test_only_the_upload_routes_take_a_body_over_one_megabyte(): void
    {
        $this->actingAs($this->organizer);
        $body = static fn (int $bytes): array => ['CONTENT_TYPE' => 'text/plain', 'CONTENT_LENGTH' => (string) $bytes];

        $this->call('POST', route('bookings.documents.store', $this->booking), [], [], [], $body(LimitRequests::UPLOAD_BYTES))->assertSessionHasErrors(['file']);
        $this->call('POST', route('bookings.documents.store', $this->booking), [], [], [], $body(LimitRequests::UPLOAD_BYTES + 1))->assertStatus(413);
        $this->call('POST', route('bookings.documents.replace', [$this->booking, 1]), [], [], [], $body(LimitRequests::UPLOAD_BYTES))->assertNotFound();
        $this->call('PUT', route('bookings.documents.update', [$this->booking, 1]), [], [], [], $body(LimitRequests::BODY_BYTES + 1))->assertStatus(413);
        $this->call('POST', route('bookings.store'), [], [], [], $body(LimitRequests::BODY_BYTES + 1))->assertStatus(413);
    }

    #[Requirement('NFR-SEC-029')]
    #[Requirement('NFR-SEC-030')]
    #[Requirement('FR-ADM-029')]
    public function test_an_administrator_sets_the_upload_limits(): void
    {
        $administrator = $this->account([new Grant(Permission::AdministerTenant)]);
        $this->actingAs($administrator)->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('uploads', ['types' => array_map(static fn (DocumentType $type): string => $type->value, DocumentType::cases()), 'fileMegabytes' => 10, 'tenantMegabytes' => 2048, 'usedMegabytes' => 0])
            ->where('uploadTypes.0', ['value' => 'pdf', 'label' => 'PDF'])
            ->where('uploadRanges', ['file' => [1, 20], 'tenant' => [100, 51_200]]));

        $this->put(route('admin.settings.uploads'), ['types' => ['png', 'pdf'], 'file_megabytes' => 5, 'tenant_megabytes' => 500])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertInertiaFlash('toast.message', __('admin.settings.saved'));
        self::assertEquals(new UploadLimits([DocumentType::Pdf, DocumentType::Png], 5, 500), $this->app->make(BookingDocuments::class)->limits());

        $this->put(route('admin.settings.uploads'), ['types' => [], 'file_megabytes' => 5, 'tenant_megabytes' => 500])->assertSessionHasErrors(['types' => __('admin.uploads.types_required')]);
        $this->put(route('admin.settings.uploads'), ['types' => ['exe'], 'file_megabytes' => 21, 'tenant_megabytes' => 99])->assertSessionHasErrors(['types.0', 'file_megabytes', 'tenant_megabytes']);

        $this->actingAs($this->organizer)->put(route('admin.settings.uploads'), ['types' => ['pdf'], 'file_megabytes' => 5, 'tenant_megabytes' => 500])->assertForbidden();
    }
}
