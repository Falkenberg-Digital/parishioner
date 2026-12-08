<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Settings\ExportProfilesController;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** An account keeps its own export profiles in its settings (ADR-0102 item 1). */
#[CoversClass(ExportProfilesController::class)]
final class ExportProfilesTest extends TestCase
{
    use TenantDatabases;

    #[Requirement('FR-USR-018')]
    #[Requirement('FR-USR-019')]
    public function test_an_account_adds_changes_and_deletes_its_profiles(): void
    {
        $anna = AccountFactory::new()->withTwoFactor()->create();
        $profiles = $this->app->make(ExportProfiles::class);
        $ben = AccountFactory::new()->create()->id;
        $foreign = $profiles->add($ben, 'Fremd', FeedFormat::Internal, true);
        self::assertIsInt($foreign);
        $this->actingAs($anna);

        $this->post(route('export-profiles.store'), ['name' => 'Saalplan', 'format' => 'occupancy_plan', 'default' => true])
            ->assertRedirect(route('export-profiles.edit'))->assertSessionHasNoErrors();
        $this->post(route('export-profiles.store'), ['name' => 'Saalplan', 'format' => 'ical_standard'])->assertSessionHasErrors('name');
        $this->post(route('export-profiles.store'), ['name' => 'Anders', 'format' => 'ical_private'])->assertSessionHasErrors('format');
        $this->post(route('export-profiles.store'), ['name' => str_repeat('x', 101), 'format' => 'ical_standard'])->assertSessionHasErrors('name');
        $plan = $profiles->of($anna->id)[0]->id;

        $this->get(route('export-profiles.edit'))->assertOk()->assertInertia(static fn (Assert $page): Assert => $page
            ->component('settings/ExportProfiles')
            ->where('profiles', [['id' => $plan, 'name' => 'Saalplan', 'format' => 'occupancy_plan', 'isDefault' => true]])
            ->where('formats', array_map(static fn (FeedFormat $format): string => $format->value, FeedFormat::cases())));

        $this->put(route('export-profiles.update', $plan), ['name' => 'Belegung', 'format' => 'occupancy_plan_default_time', 'default' => false])
            ->assertRedirect(route('export-profiles.edit'))->assertSessionHasNoErrors();
        self::assertSame(['Belegung', FeedFormat::OccupancyPlanDefaultTime, false], [$profiles->of($anna->id)[0]->name, $profiles->of($anna->id)[0]->feedFormat, $profiles->of($anna->id)[0]->isDefault]);
        $this->put(route('export-profiles.update', $foreign), ['name' => 'Meins', 'format' => 'ical_standard'])->assertSessionHasErrors('name');

        $this->delete(route('export-profiles.destroy', $foreign))->assertRedirect(route('export-profiles.edit'));
        self::assertNotNull($profiles->find($ben, $foreign), 'A profile of another account stays.');
        $this->delete(route('export-profiles.destroy', $plan))->assertRedirect(route('export-profiles.edit'));
        self::assertSame([], $profiles->of($anna->id));
    }
}
