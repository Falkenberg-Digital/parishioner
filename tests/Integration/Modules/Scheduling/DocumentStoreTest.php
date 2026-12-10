<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadLimits;
use App\Modules\Scheduling\Contracts\UploadProblem;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\UploadCheck;
use App\Modules\Scheduling\Infrastructure\DocumentStore;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The documents of bookings on the tenant's disk (FR-EVT-022, NFR-SEC-029 to NFR-SEC-033, ADR-0053). */
#[CoversClass(DocumentStore::class)]
#[CoversClass(BookingDocument::class)]
#[CoversClass(UploadLimits::class)]
#[UsesClass(UploadCheck::class)]
#[UsesClass(BookingRules::class)]
#[UsesClass(BookingRights::class)]
final class DocumentStoreTest extends TestCase
{
    use TenantDatabases;

    private BookingDocuments $documents;

    private FrozenClock $clock;

    private int $editor;

    private int $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::disk('local')->deleteDirectory('documents');
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->documents = $this->app->make(BookingDocuments::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $this->editor = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->editor, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(BookingKind::Event, 'Konzert', '2026-12-20 17:00', '2026-12-20 19:00', organizer: $anna, parishes: [$parish]), $this->editor);
        self::assertIsInt($booking);
        $this->booking = $booking;
        $this->clock->advance(new DateInterval('PT23H'));
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        Storage::disk('local')->deleteDirectory('documents');
        parent::tearDown();
    }

    private function added(string $path, string $fileName = 'Programm.pdf', DocumentAudience $audience = DocumentAudience::Internal, string $label = ''): BookingDocument
    {
        $id = $this->documents->add($this->booking, $path, $fileName, $audience, $label, $this->editor);
        self::assertIsInt($id);

        return $this->documents->find($this->booking, $id) ?? self::fail('Not stored.');
    }

    private function storedName(int $document): string
    {
        $name = DB::table('booking_documents')->where('id', $document)->value('stored_name');
        self::assertIsString($name);

        return $name;
    }

    /** @return list<string> */
    private function auditActions(): array
    {
        return $this->app->make(AuditTrail::class)->actions();
    }

    #[Requirement('FR-EVT-022')]
    #[Requirement('NFR-SEC-031')]
    #[Requirement('NFR-SEC-032')]
    #[Requirement('NFR-SEC-033')]
    #[Requirement('FR-EVT-024')]
    public function test_a_checked_file_is_stored_under_a_random_name_with_its_data(): void
    {
        $path = SampleFiles::pdf();
        $document = $this->added($path, '../../etc/Programm.pdf', DocumentAudience::External, '  Programm  Adventskonzert ');

        self::assertSame([$this->booking, DocumentAudience::External, 'Programm Adventskonzert', 'Programm.pdf', DocumentType::Pdf], [$document->booking, $document->audience, $document->label, $document->fileName, $document->type]);
        self::assertSame('Programm Adventskonzert', $document->title());
        self::assertSame([filesize($path), hash_file('sha256', $path)], [$document->bytes, $document->checksum]);
        self::assertSame([UploadCheck::CHECKER, '2026-12-07 08:00', $this->editor, '2026-12-07 08:00'], [$document->checkedBy, $document->checkedAt->format('Y-m-d H:i'), $document->uploadedBy, $document->uploadedAt->format('Y-m-d H:i')]);
        $stored = $this->storedName($document->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $stored, 'The name given is data, never a path.');
        self::assertSame(file_get_contents($path), $this->documents->content($document));
        self::assertStringStartsWith(storage_path('app'), Storage::disk('local')->path("documents/{$stored}"), 'Stored outside the document root.');
        self::assertStringContainsString('tenant', Storage::disk('local')->path("documents/{$stored}"), "Under the tenant's own folder.");
        self::assertSame($document->bytes, $this->documents->usedBytes());
        self::assertEquals([$document], $this->documents->of($this->booking));
        self::assertEquals([$this->booking => [$document]], $this->documents->ofEach([$this->booking, $this->booking, $this->booking + 1]), 'Several bookings in one read; one without documents is left out.');
        $second = $this->added(SampleFiles::pdf(), 'Plan.pdf');
        self::assertEquals([$this->booking => [$document, $second]], $this->documents->ofEach([$this->booking]), 'In the order they were added.');
        self::assertSame([], $this->documents->ofEach([]));
        self::assertNull($this->documents->find($this->booking + 1, $document->id), 'A document is found only through its booking.');
        $booking = $this->app->make(Bookings::class)->find($this->booking);
        self::assertSame('2026-12-07 08:00', $booking?->lastChangedAt->format('Y-m-d H:i'));
        self::assertContains('bookings.document-added', $this->auditActions());
    }

    #[Requirement('FR-EVT-022')]
    public function test_a_document_without_label_shows_its_file_name_and_an_empty_name_gets_one(): void
    {
        $document = $this->added(SampleFiles::image('png'), " \x07 ");

        self::assertNull($document->label);
        self::assertSame('document.png', $document->title());
        self::assertSame('Bild.jpg', $this->added(SampleFiles::image('jpeg'), 'C:\\Users\\a\\Bild.jpg')->fileName);
        self::assertSame(str_repeat('a', BookingDocuments::FILE_NAME_LENGTH), $this->added(SampleFiles::pdf(), str_repeat('a', 300))->fileName);
        self::assertSame('document.jpg', $this->added(SampleFiles::image('jpeg'), '..')->fileName);
    }

    #[Requirement('NFR-SEC-029')]
    #[Requirement('NFR-SEC-030')]
    #[Requirement('NFR-SEC-031')]
    public function test_a_refused_file_stores_nothing(): void
    {
        self::assertSame(UploadProblem::TypeNotAllowed, $this->documents->add($this->booking, SampleFiles::text('<script>alert(1)</script>'), 'x.pdf', DocumentAudience::Internal, '', $this->editor), 'The name does not make a type.');
        self::assertSame(UploadProblem::ActiveContent, $this->documents->add($this->booking, SampleFiles::office('word', ['word/vbaProject.bin' => 'x']), 'x.docx', DocumentAudience::Internal, '', $this->editor));
        self::assertSame(UploadProblem::LabelTooLong, $this->documents->add($this->booking, SampleFiles::pdf(), 'x.pdf', DocumentAudience::Internal, str_repeat('a', BookingDocuments::LABEL_LENGTH + 1), $this->editor));

        self::assertSame([], $this->documents->of($this->booking));
        self::assertSame([], Storage::disk('local')->files('documents'));
        self::assertContains('bookings.document-refused', $this->auditActions());
        self::assertNotContains('bookings.document-added', $this->auditActions());
        self::assertSame(str_repeat('a', BookingDocuments::LABEL_LENGTH), $this->added(SampleFiles::pdf(), label: str_repeat('a', BookingDocuments::LABEL_LENGTH))->label);
    }

    #[Requirement('NFR-SEC-029')]
    #[Requirement('NFR-SEC-030')]
    public function test_the_tenants_limits_decide_type_size_and_total(): void
    {
        self::assertEquals(new UploadLimits(DocumentType::cases(), 10, 2048), $this->documents->limits(), 'Every known type, 10 MB and 2 GB by default.');
        self::assertTrue($this->documents->setLimits(new UploadLimits([DocumentType::Png, DocumentType::Pdf], 1, 100)));
        self::assertEquals(new UploadLimits([DocumentType::Pdf, DocumentType::Png], 1, 100), $this->documents->limits());
        self::assertSame(UploadProblem::TypeNotAllowed, $this->documents->add($this->booking, SampleFiles::image('jpeg'), 'a.jpg', DocumentAudience::Internal, '', $this->editor));

        $large = SampleFiles::pdf(str_repeat('a', UploadLimits::MEGABYTE));
        self::assertSame(UploadProblem::TooLarge, $this->documents->add($this->booking, $large, 'a.pdf', DocumentAudience::Internal, '', $this->editor));
        $exact = SampleFiles::pdf(str_repeat('a', UploadLimits::MEGABYTE - 16));
        self::assertSame(UploadLimits::MEGABYTE, filesize($exact));
        $this->added($exact);

        DB::table('booking_documents')->update(['bytes' => 100 * UploadLimits::MEGABYTE - filesize(SampleFiles::pdf())]);
        $this->added(SampleFiles::pdf());
        self::assertSame(100 * UploadLimits::MEGABYTE, $this->documents->usedBytes());
        self::assertSame(UploadProblem::QuotaReached, $this->documents->add($this->booking, SampleFiles::pdf(), 'a.pdf', DocumentAudience::Internal, '', $this->editor));
    }

    #[Requirement('NFR-SEC-030')]
    public function test_limits_outside_their_ranges_are_refused(): void
    {
        foreach ([
            new UploadLimits([], 10, 2048),
            new UploadLimits([DocumentType::Pdf], 0, 2048),
            new UploadLimits([DocumentType::Pdf], 21, 2048),
            new UploadLimits([DocumentType::Pdf], 10, 99),
            new UploadLimits([DocumentType::Pdf], 10, 51_201),
        ] as $limits) {
            self::assertFalse($this->documents->setLimits($limits));
        }
        self::assertTrue($this->documents->setLimits(new UploadLimits([DocumentType::Pdf], 20, 51_200)));
        self::assertTrue($this->documents->setLimits(new UploadLimits([DocumentType::Pdf], 1, 100)));
        self::assertEquals(new UploadLimits([DocumentType::Pdf], 1, 100), $this->documents->limits());
    }

    #[Requirement('FR-EVT-022')]
    #[Requirement('FR-EVT-024')]
    public function test_an_editor_changes_replaces_and_removes_a_document(): void
    {
        $document = $this->added(SampleFiles::pdf(), 'alt.pdf', DocumentAudience::Internal, 'Plan');
        $old = $this->storedName($document->id);
        $this->clock->advance(new DateInterval('P1D'));

        self::assertNull($this->documents->change($this->booking, $document->id, DocumentAudience::Internal, ' Plan ', $this->editor));
        self::assertSame('2026-12-07 08:00', $this->app->make(Bookings::class)->find($this->booking)?->lastChangedAt->format('Y-m-d H:i'), 'An unchanged save writes nothing.');
        self::assertNull($this->documents->change($this->booking, $document->id, DocumentAudience::External, '', $this->editor));
        $changed = $this->documents->find($this->booking, $document->id);
        self::assertSame([DocumentAudience::External, null, 'alt.pdf'], [$changed?->audience, $changed?->label, $changed?->title()]);
        self::assertSame(UploadProblem::LabelTooLong, $this->documents->change($this->booking, $document->id, DocumentAudience::External, str_repeat('a', BookingDocuments::LABEL_LENGTH + 1), $this->editor));

        $image = SampleFiles::image('png');
        self::assertNull($this->documents->replace($this->booking, $document->id, $image, 'neu.png', $this->editor));
        $replaced = $this->documents->find($this->booking, $document->id) ?? self::fail('Gone.');
        self::assertSame([DocumentAudience::External, 'neu.png', DocumentType::Png, filesize($image)], [$replaced->audience, $replaced->fileName, $replaced->type, $replaced->bytes]);
        self::assertSame('2026-12-08 08:00', $replaced->uploadedAt->format('Y-m-d H:i'));
        self::assertFalse(Storage::disk('local')->exists("documents/{$old}"), 'The replaced file is deleted.');
        self::assertSame(UploadProblem::ActiveContent, $this->documents->replace($this->booking, $document->id, SampleFiles::pdf('/JavaScript'), 'x.pdf', $this->editor));
        self::assertSame(DocumentType::Png, $this->documents->find($this->booking, $document->id)?->type, 'A refused replacement leaves the document as it was.');

        $stored = $this->storedName($document->id);
        self::assertNull($this->documents->remove($this->booking, $document->id, $this->editor));
        self::assertSame([], $this->documents->of($this->booking));
        self::assertFalse(Storage::disk('local')->exists("documents/{$stored}"));
        self::assertSame(0, $this->documents->usedBytes());
        self::assertSame('2026-12-08 08:00', $this->app->make(Bookings::class)->find($this->booking)?->lastChangedAt->format('Y-m-d H:i'));
        foreach (['bookings.document-changed', 'bookings.document-replaced', 'bookings.document-removed'] as $action) {
            self::assertContains($action, $this->auditActions());
        }
    }

    #[Requirement('NFR-SEC-030')]
    public function test_a_replacement_counts_the_file_it_replaces_against_the_total(): void
    {
        $this->documents->setLimits(new UploadLimits(DocumentType::cases(), 10, 100));
        $document = $this->added(SampleFiles::pdf());
        DB::table('booking_documents')->update(['bytes' => 100 * UploadLimits::MEGABYTE]);

        self::assertNull($this->documents->replace($this->booking, $document->id, SampleFiles::pdf(), 'a.pdf', $this->editor), 'The old file gives its bytes back.');
    }

    #[Requirement('FR-EVT-022')]
    #[Requirement('FR-EVT-032')]
    public function test_only_an_editor_of_the_booking_changes_its_documents(): void
    {
        $document = $this->added(SampleFiles::pdf());
        $reader = AccountFactory::new()->create()->id;

        self::assertSame(UploadProblem::NotPermitted, $this->documents->add($this->booking, SampleFiles::pdf(), 'a.pdf', DocumentAudience::Internal, '', $reader));
        self::assertSame(UploadProblem::NotPermitted, $this->documents->change($this->booking, $document->id, DocumentAudience::External, '', $reader));
        self::assertSame(UploadProblem::NotPermitted, $this->documents->replace($this->booking, $document->id, SampleFiles::pdf(), 'a.pdf', $reader));
        self::assertSame(UploadProblem::NotPermitted, $this->documents->remove($this->booking, $document->id, $reader));
        self::assertEquals([$document], $this->documents->of($this->booking));

        $this->expectException(InvalidArgumentException::class);
        $this->documents->remove($this->booking, $document->id + 1, $this->editor);
    }
}
