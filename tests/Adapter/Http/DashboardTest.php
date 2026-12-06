<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

// The starter kit shell has no Adapters layer yet (ADR-0016); these tests cover the HTTP routes end to end.
#[CoversNothing]
class DashboardTest extends TestCase
{
    use TenantDatabases;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = AccountFactory::new()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }
}
