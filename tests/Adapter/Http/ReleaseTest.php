<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use App\Adapters\Http\Release\HealthController;
use App\Adapters\Http\Release\ResetController;
use App\Platform\Infrastructure\Database\DatabaseHealth;
use App\Platform\Release\ReleaseName;
use Illuminate\Database\DatabaseManager;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Requirement;
use Tests\TestCase;

/** ADR-0021 items 5.2 and 5.6: the health and reset addresses a deploy relies on. */
#[CoversClass(HealthController::class)]
#[CoversClass(ResetController::class)]
#[CoversClass(DatabaseHealth::class)]
#[Requirement('NFR-OPS-011')]
final class ReleaseTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/release-'.bin2hex(random_bytes(4));
        mkdir($this->root);
        file_put_contents($this->root.'/RELEASE', '20261205T160102Z-1a2b3c4');
        $this->app->instance(ReleaseName::class, new ReleaseName($this->root));
        config(['deploy.token' => 'correct-token']);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->root.'/*') ?: []);
        rmdir($this->root);
        @unlink(base_path('PLATFORM.json'));
        parent::tearDown();
    }

    public function test_health_names_the_release_and_the_database(): void
    {
        $this->get('/healthz')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText("release 20261205T160102Z-1a2b3c4\nversion development\ndatabase ok\n", false);
    }

    public function test_health_fails_while_the_database_does_not_answer(): void
    {
        config(['database.connections.central.host' => 'no-such-host.invalid']);
        $this->app->make(DatabaseManager::class)->purge('central');

        $this->get('/healthz')
            ->assertStatus(503)
            ->assertSeeText('database unreachable');
    }

    public function test_health_needs_no_session_and_sets_no_cookie(): void
    {
        $this->get('/healthz')->assertCookieMissing(config()->string('session.cookie'));
    }

    public function test_reset_refuses_a_request_without_the_token(): void
    {
        $this->post('/_deploy/reset')->assertForbidden()->assertSeeText('refused');
        $this->post('/_deploy/reset', [], ['X-Deploy-Token' => 'wrong-token'])->assertForbidden();
    }

    public function test_reset_refuses_everything_while_no_token_is_set(): void
    {
        config(['deploy.token' => '']);

        $this->post('/_deploy/reset', [], ['X-Deploy-Token' => ''])->assertForbidden();
    }

    public function test_reset_with_the_token_names_the_release(): void
    {
        $this->post('/_deploy/reset', [], ['X-Deploy-Token' => 'correct-token'])
            ->assertOk()
            ->assertSeeText("release 20261205T160102Z-1a2b3c4\nplatform ok\n", false);
    }

    public function test_reset_reports_what_the_web_server_php_lacks(): void
    {
        file_put_contents(base_path('PLATFORM.json'), '{"php": "'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'", "extensions": ["json", "no_such_extension"]}');

        $this->post('/_deploy/reset', [], ['X-Deploy-Token' => 'correct-token'])
            ->assertStatus(503)
            ->assertSeeText('platform missing no_such_extension');
    }
}
