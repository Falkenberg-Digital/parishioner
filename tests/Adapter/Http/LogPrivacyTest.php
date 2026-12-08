<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Platform\Infrastructure\Logging\RecordContext;
use App\Platform\Infrastructure\Logging\StructuredLogs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The automated check of ADR-0040 item 7: the flows that handle credentials and personal data run
 * with known markers, and no marker may reach the log; every record carries the correlation
 * identifier and the tenant.
 */
#[CoversClass(RecordContext::class)]
#[CoversClass(StructuredLogs::class)]
#[Requirement('NFR-SEC-042')]
#[Requirement('NFR-PRIV-008')]
#[Requirement('NFR-OPS-013')]
final class LogPrivacyTest extends TestCase
{
    use TenantDatabases;

    private const array MARKERS = [
        'Marker-Pass-917',
        'Marker-New-Pass-42',
        'marker.username',
        'marker.mail@example.ch',
        'Markerfirst',
        'Markerlast',
        'Marker-Binding-55',
        'Markersearch',
    ];

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['app.debug' => false]);
        $this->file = tempnam(sys_get_temp_dir(), 'log');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $this->file, 'logging.channels.single.level' => 'debug']);
        Log::forgetChannel('single');
        Route::middleware('web')->get('/test/query-failure', static function (): never {
            DB::select('select * from no_such_table where name = ?', ['Marker-Binding-55']);

            throw new \LogicException('unreachable');
        });
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    private function records(): array
    {
        $records = [];
        foreach (file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            $records[] = $record;
        }

        return $records;
    }

    #[Requirement('FR-DIR-034')]
    public function test_no_credential_or_personal_data_reaches_the_log(): void
    {
        $person = PersonFactory::new()->create(['first_name' => 'Markerfirst', 'last_name' => 'Markerlast']);
        $account = AccountFactory::new()->withTwoFactor()->create(['person_id' => $person->id, 'username' => 'marker.username']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant), new Grant(Permission::MaintainDirectory)]);

        $this->post(route('login.store'), ['username' => 'marker.username', 'password' => 'Marker-Pass-917']);
        $this->post(route('login.store'), ['username' => 'nobody', 'password' => 'Marker-Pass-917']);
        $this->actingAs($account)->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Marker-New-Pass-42',
            'password_confirmation' => 'Marker-New-Pass-42',
        ]);
        $this->post(route('admin.invitations.store'), ['first_name' => 'Markerfirst', 'last_name' => 'Markerlast', 'email' => 'marker.mail@example.ch', 'language' => 'de']);
        // The directory: a typed name, a new person and their contact details (FR-DIR-034).
        $narrowed = $this->post(route('people.narrow'), ['name' => 'Markersearch']);
        $this->get((string) $narrowed->headers->get('Location'))->assertOk();
        self::assertStringNotContainsString('Markersearch', (string) $narrowed->headers->get('Location'));
        $this->post(route('people.store'), ['given' => 'Markerfirst', 'family' => 'Markerlast', 'emails' => ['marker.mail@example.ch'], 'listInternally' => '1']);
        $this->put(route('contact.update'), ['emails' => ['marker.mail@example.ch']]);
        Log::info('A record written while the account is signed in.');
        $failure = $this->get('/test/query-failure')->assertStatus(500);

        $records = $this->records();
        $text = (string) file_get_contents($this->file);
        foreach (self::MARKERS as $marker) {
            self::assertStringNotContainsString($marker, $text, "The log holds the marker {$marker}.");
        }
        self::assertNotSame([], $records);
        foreach ($records as $record) {
            self::assertIsArray($record['extra'] ?? null);
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) ($record['extra']['correlation'] ?? ''));
            self::assertSame('tenant-a', $record['extra']['tenant'] ?? null);
            self::assertStringEndsWith('+00:00', (string) $record['datetime']);
        }
        $error = $records[count($records) - 1];
        self::assertSame('ERROR', $error['level_name']);
        self::assertSame($failure->headers->get('X-Request-Id'), $error['extra']['correlation']);
        self::assertSame($account->id, $error['extra']['account']);
        self::assertStringContainsString('SQLSTATE[42S02]', json_encode($error, JSON_THROW_ON_ERROR));
        self::assertStringStartsWith('Illuminate\\Database\\QueryException: SQLSTATE[42S02] at ', $error['message']);
        self::assertStringEndsWith('(statement and values removed)', $error['message']);
    }

    public function test_a_record_without_a_request_or_account_gets_an_identifier_of_its_own(): void
    {
        Log::warning('Work without a request.');

        $record = $this->records()[0];
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $record['extra']['correlation']);
        self::assertNull($record['extra']['account']);
    }

    public function test_a_database_failure_inside_another_exception_loses_its_statement_too(): void
    {
        $plain = new \RuntimeException('Nothing from the database.');
        $wrapped = new \RuntimeException('Saving failed.', 0, new \PDOException('Duplicate entry Marker-Binding-55', 23000));

        self::assertSame($plain, RecordContext::withoutQuery($plain));
        self::assertMatchesRegularExpression('/^RuntimeException: SQLSTATE\[23000\] at .+:\d+ \(statement and values removed\)$/', RecordContext::withoutQuery($wrapped)->getMessage());
    }
}
