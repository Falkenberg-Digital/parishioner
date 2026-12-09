<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Export;

use App\Platform\Export\ExportFile;
use App\Platform\Export\ExportFiles;
use App\Platform\Export\ExportRetention;
use App\Platform\Export\ExportSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The exports made in the background, their files and how long they are kept (ADR-0103 items 5 to 7). It is 10 March 2027, 08:00 UTC. */
#[CoversClass(ExportFiles::class)]
#[CoversClass(ExportFile::class)]
#[CoversClass(ExportSettings::class)]
#[CoversClass(ExportRetention::class)]
final class ExportFilesTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private ExportFiles $files;

    private int $anna;

    private int $ben;

    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-03-10 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->files = $this->app->make(ExportFiles::class);
        $this->anna = AccountFactory::new()->create()->id;
        $this->ben = AccountFactory::new()->create()->id;
    }

    protected function tearDown(): void
    {
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $this->disk()->deleteDirectory('exports');
        parent::tearDown();
    }

    private function disk(): Filesystem
    {
        return $this->app->make(Factory::class)->disk('local');
    }

    private function written(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, $content);
        $this->temporary[] = $path;

        return $path;
    }

    /** @return list<string> the stored files */
    private function stored(): array
    {
        return array_values($this->disk()->files('exports'));
    }

    #[Requirement('INT-EXP-021')]
    #[Requirement('NFR-OPS-015')]
    public function test_the_settings_fall_back_to_their_defaults_and_stay_within_their_bounds(): void
    {
        $settings = $this->app->make(ExportSettings::class);
        self::assertSame([20_000, 7], [$settings->cap(), $settings->days()]);

        $settings->change(50, 0);
        self::assertSame([100, 1], [$settings->cap(), $settings->days()]);
        $settings->change(1_000_000, 90);
        self::assertSame([100_000, 30], [$settings->cap(), $settings->days()]);
        $settings->change(5000, 14);
        self::assertSame([5000, 14], [$settings->cap(), $settings->days()]);
    }

    #[Requirement('INT-EXP-020')]
    #[Requirement('NFR-OPS-015')]
    public function test_a_queued_export_becomes_a_file_only_its_account_reads_and_counts_until_downloaded(): void
    {
        $id = $this->files->queue($this->anna, 'list', 'Anlässe', 'pdf');
        $other = $this->files->queue($this->ben, 'list', 'Taufen', 'csv');

        $queued = $this->files->find($this->anna, $id);
        self::assertNotNull($queued);
        self::assertSame([ExportFile::QUEUED, 'Anlässe', 'pdf', null], [$queued->state, $queued->title, $queued->format, $queued->fileName]);
        self::assertSame('2027-03-17 08:00', $queued->expiresAt->format('Y-m-d H:i'), 'Kept for the tenant\'s seven days from the request.');
        self::assertSame(0, $this->files->waiting($this->anna));
        self::assertNull($this->files->open($this->anna, $id), 'A queued export has no file yet.');

        self::assertTrue($this->files->complete($id, $this->written('%PDF-1.7 content'), 'Anlasse_Liste.pdf', 'application/pdf', 42));
        self::assertFalse($this->files->complete($id, $this->written('again'), 'Anlasse_Liste.pdf', 'application/pdf', 42), 'A request is answered once.');
        self::assertCount(1, $this->stored(), 'The second answer leaves no file behind.');

        $ready = $this->files->find($this->anna, $id);
        self::assertNotNull($ready);
        self::assertSame([ExportFile::READY, 'Anlasse_Liste.pdf', 'application/pdf', 42, 16, null], [$ready->state, $ready->fileName, $ready->contentType, $ready->rows, $ready->bytes, $ready->downloadedAt]);
        self::assertSame(1, $this->files->waiting($this->anna));
        self::assertSame(0, $this->files->waiting($this->ben));
        self::assertNull($this->files->find($this->ben, $id), 'Another account does not see it.');
        self::assertNull($this->files->open($this->ben, $id));
        self::assertSame([$id], array_map(static fn (ExportFile $file): int => $file->id, $this->files->of($this->anna)));

        $stream = $this->files->open($this->anna, $id);
        self::assertIsResource($stream);
        self::assertSame('%PDF-1.7 content', stream_get_contents($stream));
        fclose($stream);
        self::assertSame(0, $this->files->waiting($this->anna), 'A downloaded file no longer waits.');
        self::assertNotNull($this->files->find($this->anna, $id)?->downloadedAt);
        self::assertSame(16, $this->files->bytes());

        $this->files->fail($other);
        self::assertSame(ExportFile::FAILED, $this->files->find($this->ben, $other)?->state);
        self::assertFalse($this->files->complete($other, $this->written('late'), 'Taufen.csv', 'text/csv', 1), 'A failed request is not answered later.');
    }

    #[Requirement('INT-EXP-020')]
    public function test_an_account_lists_its_exports_newest_first_and_deletes_its_own_only(): void
    {
        $first = $this->files->queue($this->anna, 'list', 'Erste', 'csv');
        $this->clock->advance(new DateInterval('PT1M'));
        $second = $this->files->queue($this->anna, 'list', 'Zweite', 'xlsx');
        $this->files->complete($second, $this->written('xlsx'), 'Zweite.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 3);

        self::assertSame([$second, $first], array_map(static fn (ExportFile $file): int => $file->id, $this->files->of($this->anna)));
        self::assertSame([], $this->files->of($this->ben));

        self::assertFalse($this->files->delete($this->ben, $second));
        self::assertCount(1, $this->stored());
        self::assertTrue($this->files->delete($this->anna, $second));
        self::assertSame([], $this->stored(), 'Deleting an export removes its file.');
        self::assertFalse($this->files->delete($this->anna, $second));
        self::assertTrue($this->files->delete($this->anna, $first), 'An export without a file can be deleted too.');
    }

    #[Requirement('NFR-OPS-015')]
    public function test_the_daily_run_removes_the_exports_whose_period_ended_with_their_files(): void
    {
        $this->app->make(ExportSettings::class)->change(20_000, 2);
        $old = $this->files->queue($this->anna, 'list', 'Alt', 'csv');
        $this->files->complete($old, $this->written('old'), 'Alt.csv', 'text/csv', 1);
        $this->clock->advance(new DateInterval('P1D'));
        $new = $this->files->queue($this->anna, 'list', 'Neu', 'csv');
        $this->files->complete($new, $this->written('new'), 'Neu.csv', 'text/csv', 1);
        $this->clock->advance(new DateInterval('P1DT1M'));

        self::assertNull($this->files->find($this->anna, $old), 'An expired export is no longer offered, even before the run.');
        self::assertSame(0, $this->files->open($this->anna, $old) === null ? 0 : 1);
        $retention = $this->app->make(ExportRetention::class);
        self::assertSame(['exports.retention', 1440, 360], [$retention->name(), $retention->intervalMinutes(), $retention->windowMinutes()]);
        $retention->run();

        self::assertSame([$new], array_map(static fn (ExportFile $file): int => $file->id, $this->files->of($this->anna)));
        self::assertCount(1, $this->stored());
        self::assertSame(3, $this->files->bytes());
        self::assertSame(0, $this->files->removeExpired(), 'Nothing is left to remove.');
    }
}
