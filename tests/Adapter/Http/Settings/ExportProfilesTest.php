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
            ->where('profiles', [['id' => $plan, 'name' => 'Saalplan', 'format' => 'occupancy_plan', 'isDefault' => true, 'file' => []]])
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

    #[Requirement('INT-EXP-025')]
    public function test_a_profile_keeps_the_options_of_a_file_export(): void
    {
        $anna = AccountFactory::new()->withTwoFactor()->create();
        $this->actingAs($anna);
        $file = ['format' => 'xlsx', 'columns' => 'all', 'rows' => '50', 'paper' => 'a3', 'landscape' => '1', 'long_names' => '1', 'buildings' => '0', 'end_columns' => '1'];

        $this->post(route('export-profiles.store'), ['name' => 'Tabelle', 'format' => 'ical_standard', 'default' => true, 'file' => $file])->assertSessionHasNoErrors();
        $this->post(route('export-profiles.store'), ['name' => 'Falsch', 'format' => 'ical_standard', 'file' => ['format' => 'docx']])->assertSessionHasErrors('file.format');
        $this->post(route('export-profiles.store'), ['name' => 'Falsch', 'format' => 'ical_standard', 'file' => ['format' => 'pdf', 'rows' => '0', 'paper' => 'b5']])->assertSessionHasErrors(['file.rows', 'file.paper']);

        $stored = ['format' => 'xlsx', 'columns' => 'all', 'containment' => 'rows', 'rows' => 50, 'paper' => 'a3', 'landscape' => true, 'long_names' => true, 'buildings' => false, 'end_columns' => true];
        $this->get(route('export-profiles.edit'))->assertOk()->assertInertia(static fn (Assert $page): Assert => $page
            ->where('profiles.0.file', $stored)
            ->where('fileFormats', ['pdf', 'csv', 'csv_spreadsheet', 'xlsx'])
            ->where('papers', ['a4', 'a3', 'a5', 'letter']));
        $profile = $this->app->make(ExportProfiles::class)->of($anna->id)[0];
        self::assertSame($stored, $profile->file);

        // Without file options the profile keeps none, and the form's own choices stand.
        $this->put(route('export-profiles.update', $profile->id), ['name' => 'Tabelle', 'format' => 'ical_standard', 'default' => true, 'file' => ['format' => 'pdf']])->assertSessionHasNoErrors();
        self::assertSame(['format' => 'pdf', 'columns' => 'shown', 'containment' => 'none', 'rows' => null, 'paper' => 'a4', 'landscape' => false, 'long_names' => false, 'buildings' => false, 'end_columns' => false], $this->app->make(ExportProfiles::class)->default($anna->id)?->file);
        $this->put(route('export-profiles.update', $profile->id), ['name' => 'Tabelle', 'format' => 'ical_standard', 'default' => false])->assertSessionHasNoErrors();
        self::assertSame([], $this->app->make(ExportProfiles::class)->of($anna->id)[0]->file);
        self::assertNull($this->app->make(ExportProfiles::class)->default($anna->id));
    }
}
