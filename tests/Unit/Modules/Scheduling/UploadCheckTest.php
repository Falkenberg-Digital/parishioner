<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Domain\UploadCheck;
use Closure;
use finfo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;

/** The check every upload passes before it is stored (NFR-SEC-029, NFR-SEC-031, ADR-0053). */
#[CoversClass(UploadCheck::class)]
#[CoversClass(DocumentType::class)]
final class UploadCheckTest extends TestCase
{
    protected function tearDown(): void
    {
        SampleFiles::clean();
        parent::tearDown();
    }

    /** @return iterable<string, array{Closure(): string, string}> */
    public static function known(): iterable
    {
        yield 'PDF' => [static fn (): string => SampleFiles::pdf(), 'pdf'];
        yield 'JPEG' => [static fn (): string => SampleFiles::image('jpeg'), 'jpeg'];
        yield 'PNG' => [static fn (): string => SampleFiles::image('png'), 'png'];
        yield 'WebP' => [static fn (): string => SampleFiles::image('webp'), 'webp'];
        yield 'Word' => [static fn (): string => SampleFiles::office('word'), 'docx'];
        yield 'Excel' => [static fn (): string => SampleFiles::office('xl'), 'xlsx'];
        yield 'PowerPoint' => [static fn (): string => SampleFiles::office('ppt'), 'pptx'];
        yield 'OpenDocument text' => [static fn (): string => SampleFiles::openDocument('text'), 'odt'];
        yield 'OpenDocument spreadsheet' => [static fn (): string => SampleFiles::openDocument('spreadsheet'), 'ods'];
        yield 'OpenDocument presentation' => [static fn (): string => SampleFiles::openDocument('presentation'), 'odp'];
    }

    /** @param Closure(): string $file */
    #[DataProvider('known')]
    #[Requirement('NFR-SEC-029')]
    #[Requirement('FR-EVT-022')]
    public function test_a_known_type_is_recognised_from_its_content_and_passes(Closure $file, string $type): void
    {
        $path = $file();
        $mediaType = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        self::assertSame($type, UploadCheck::type((string) $mediaType));
        self::assertNull(UploadCheck::refusal($type, $path));
    }

    /** @return iterable<string, array{string}> */
    public static function unknown(): iterable
    {
        yield 'plain text' => ['text/plain'];
        yield 'HTML' => ['text/html'];
        yield 'SVG' => ['image/svg+xml'];
        yield 'a bare archive' => ['application/zip'];
        yield 'a macro-enabled Word file' => ['application/vnd.ms-word.document.macroEnabled.12'];
        yield 'nothing' => [''];
    }

    #[DataProvider('unknown')]
    #[Requirement('NFR-SEC-029')]
    public function test_other_types_are_not_known(string $mediaType): void
    {
        self::assertNull(UploadCheck::type($mediaType));
    }

    /** @return iterable<string, array{Closure(): string, string, string}> */
    public static function refused(): iterable
    {
        yield 'PDF with JavaScript' => [static fn (): string => SampleFiles::pdf('<< /S /JavaScript /JS (app.alert(1)) >>'), 'pdf', 'active_content'];
        yield 'PDF with a script stream only' => [static fn (): string => SampleFiles::pdf('<< /JS 5 0 R >>'), 'pdf', 'active_content'];
        yield 'PDF with a spelled-out name' => [static fn (): string => SampleFiles::pdf('<< /S /Java#53cript >>'), 'pdf', 'active_content'];
        yield 'PDF that launches a program' => [static fn (): string => SampleFiles::pdf('<< /S /Launch /F (cmd.exe) >>'), 'pdf', 'active_content'];
        yield 'PDF with an attachment' => [static fn (): string => SampleFiles::pdf('<< /Type /EmbeddedFile >>'), 'pdf', 'active_content'];
        yield 'PDF with rich media' => [static fn (): string => SampleFiles::pdf('<< /RichMedia 3 0 R >>'), 'pdf', 'active_content'];
        yield 'PDF with an XFA form' => [static fn (): string => SampleFiles::pdf('<< /XFA 4 0 R >>'), 'pdf', 'active_content'];
        yield 'not a PDF at all' => [static fn (): string => SampleFiles::text('hello'), 'pdf', 'unreadable'];
        yield 'Word with macros' => [static fn (): string => SampleFiles::office('word', ['word/vbaProject.bin' => 'x']), 'docx', 'active_content'];
        yield 'Excel with an ActiveX control' => [static fn (): string => SampleFiles::office('xl', ['xl/activeX/activeX1.xml' => '<x/>']), 'xlsx', 'active_content'];
        yield 'PowerPoint with an embedded object' => [static fn (): string => SampleFiles::office('ppt', ['ppt/embeddings/oleObject1.bin' => 'x']), 'pptx', 'active_content'];
        yield 'OpenDocument with Basic macros' => [static fn (): string => SampleFiles::openDocument('text', ['Basic/Standard/Module1.xml' => '<x/>']), 'odt', 'active_content'];
        yield 'OpenDocument with scripts' => [static fn (): string => SampleFiles::openDocument('spreadsheet', ['Scripts/python/run.py' => 'x']), 'ods', 'active_content'];
        yield 'OpenDocument with an embedded object' => [static fn (): string => SampleFiles::openDocument('presentation', ['Object 1/content.xml' => '<x/>']), 'odp', 'active_content'];
        yield 'an archive whose first entry is a macro' => [static fn (): string => SampleFiles::zip(['Basic/Standard/Module1.xml' => '<x/>', 'mimetype' => 'application/vnd.oasis.opendocument.text']), 'odt', 'active_content'];
        yield 'a file that is not there' => [static fn (): string => '/nonexistent/file.pdf', 'pdf', 'unreadable'];
        yield 'a broken archive' => [static fn (): string => SampleFiles::text('PK not a zip'), 'docx', 'unreadable'];
        yield 'a PNG that is a JPEG' => [static fn (): string => SampleFiles::image('jpeg'), 'png', 'unreadable'];
        yield 'an image that is text' => [static fn (): string => SampleFiles::text('GIF89a'), 'webp', 'unreadable'];
        yield 'an image with too many pixels' => [static fn (): string => SampleFiles::image('png', 5001, 5000), 'png', 'unreadable'];
    }

    /** @param Closure(): string $file */
    #[DataProvider('refused')]
    #[Requirement('NFR-SEC-031')]
    public function test_active_or_unreadable_content_is_refused(Closure $file, string $type, string $reason): void
    {
        self::assertSame($reason, UploadCheck::refusal($type, $file()));
    }

    /** @return iterable<string, array{Closure(): string, string}> */
    public static function harmless(): iterable
    {
        yield 'PDF that only names JSON' => [static fn (): string => SampleFiles::pdf('<< /JSON (x) /Launcher 1 >>'), 'pdf'];
        yield 'Word with a folder named like macros deeper down' => [static fn (): string => SampleFiles::office('word', ['word/media/Basic/image.xml' => '<x/>']), 'docx'];
        yield 'an image at the pixel limit' => [static fn (): string => SampleFiles::image('png', 5000, 5000), 'png'];
        yield 'a wide image under the pixel limit' => [static fn (): string => SampleFiles::image('png', 10000, 2400), 'png'];
    }

    /** @param Closure(): string $file */
    #[DataProvider('harmless')]
    #[Requirement('NFR-SEC-031')]
    public function test_names_that_only_look_active_pass(Closure $file, string $type): void
    {
        self::assertNull(UploadCheck::refusal($type, $file()));
    }

    #[Requirement('NFR-SEC-031')]
    public function test_an_archive_may_unpack_to_the_limit_and_not_a_byte_more(): void
    {
        // The other entries take 28 bytes: <Types/>, <Relationships/> and <x/>.
        $at = SampleFiles::office('word', ['word/big.xml' => str_repeat('a', UploadCheck::UNPACKED_BYTES - 28)]);
        self::assertNull(UploadCheck::refusal('docx', $at));
        SampleFiles::clean();

        $over = SampleFiles::office('word', ['word/big.xml' => str_repeat('a', UploadCheck::UNPACKED_BYTES - 27)]);
        self::assertSame('unreadable', UploadCheck::refusal('docx', $over));
    }

    public function test_the_type_keys_are_the_contracts(): void
    {
        self::assertSame(
            array_map(static fn (DocumentType $type): string => $type->value, DocumentType::cases()),
            array_values(UploadCheck::TYPES),
        );
        self::assertSame(
            array_map(static fn (DocumentType $type): string => $type->mediaType(), DocumentType::cases()),
            array_keys(UploadCheck::TYPES),
        );
        self::assertSame(['pdf', 'jpg', 'png', 'webp', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], array_map(static fn (DocumentType $type): string => $type->extension(), DocumentType::cases()));
        self::assertSame([DocumentType::Jpeg, DocumentType::Png, DocumentType::Webp], array_values(array_filter(DocumentType::cases(), static fn (DocumentType $type): bool => $type->isImage())));
    }
}
