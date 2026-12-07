<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\CriteriaController;
use App\Adapters\Http\CriterionLabels;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\RegionalPreferences;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The administration page of the criteria catalog (FR-SRC-012, FR-ADM-019, ADR-0076). */
#[CoversClass(CriteriaController::class)]
#[CoversClass(CriterionLabels::class)]
final class CriteriaTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Grant> $grants */
    private function account(array $grants, string $username = 'admin'): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => $username]);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    private function entry(string $name): Criterion
    {
        foreach ($this->app->make(CriteriaCatalog::class)->entries() as $entry) {
            if ($entry->name === $name) {
                return $entry;
            }
        }
        self::fail("No {$name}.");
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-ADM-019')]
    #[Requirement('NFR-SEC-011')]
    public function test_only_an_administrator_of_the_tenant_maintains_the_catalog(): void
    {
        $this->get(route('admin.criteria.index'))->assertRedirect(route('login'));
        $status = $this->entry('status');

        $this->actingAs($this->account([new Grant(Permission::MaintainResources), new Grant(Permission::CreateBookings)], 'facilities'));
        $this->get(route('admin.criteria.index'))->assertForbidden();
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => ['is_one_of'], 'kinds' => ['event']])->assertForbidden();
        $this->put(route('admin.criteria.activate', $status->id), ['active' => false])->assertForbidden();
        self::assertEquals($status, $this->entry('status'));

        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $this->get(route('admin.criteria.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Criteria')
            ->has('criteria', 55)
            ->where('criteria.1', [
                'id' => $status->id,
                'name' => 'status',
                'label' => 'Status',
                'shipped' => 'Status',
                'translations' => [],
                'section' => 'time_and_kind',
                'type' => 'enum',
                'operators' => ['is_one_of', 'is_none_of', 'is_empty', 'is_not_empty'],
                'allOperators' => ['is_one_of', 'is_none_of', 'is_empty', 'is_not_empty'],
                'kinds' => ['event'],
                'shippedKinds' => ['event'],
                'active' => true,
            ])
            ->where('sections', ['time_and_kind', 'texts', 'people', 'registration', 'service', 'places', 'rentals_and_blocks', 'publication', 'series', 'record'])
            ->where('limits', ['label' => 100])
            ->where('locales', ['en', 'de', 'fr', 'it']));
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-ADM-019')]
    public function test_an_administrator_narrows_an_entry_and_deactivates_it(): void
    {
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $rooms = $this->entry('rooms');

        $this->patch(route('admin.criteria.update', $rooms->id), ['operators' => ['contains_any_of', 'is_empty'], 'kinds' => ['event', 'rental']])
            ->assertRedirect(route('admin.criteria.index'))
            ->assertInertiaFlash('toast.message', __('criteria.saved'));
        self::assertSame([Operator::ContainsAnyOf, Operator::IsEmpty], $this->entry('rooms')->operators);
        self::assertSame([BookingKind::Event, BookingKind::Rental], $this->entry('rooms')->kinds);

        $this->put(route('admin.criteria.activate', $rooms->id), ['active' => false])->assertRedirect(route('admin.criteria.index'));
        self::assertFalse($this->entry('rooms')->active);
        $this->get(route('admin.criteria.index'))->assertInertia(fn (Assert $page) => $page
            ->where('criteria.30.name', 'rooms')
            ->where('criteria.30.active', false)
            ->where('criteria.30.operators', ['contains_any_of', 'is_empty'])
            ->where('criteria.30.allOperators', ['contains_any_of', 'contains_all_of', 'contains_none_of', 'is_empty', 'is_not_empty'])
            ->where('criteria.30.kinds', ['event', 'rental'])
            ->where('criteria.30.shippedKinds', ['event', 'rental', 'blocked_period']));
        $this->put(route('admin.criteria.activate', $rooms->id), ['active' => true])->assertSessionHasNoErrors();
        self::assertTrue($this->entry('rooms')->active);
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('NFR-I18N-003')]
    public function test_an_entry_takes_a_label_per_language_and_keeps_its_name(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr');
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $topic = $this->entry('topic');
        $unchanged = ['operators' => ['contains', 'does_not_contain', 'equals', 'does_not_equal', 'starts_with', 'is_empty', 'is_not_empty'], 'kinds' => ['event']];

        $this->patch(route('admin.criteria.update', $topic->id), $unchanged + ['translations' => ['de' => 'Leitgedanke', 'fr' => '']])->assertSessionHasNoErrors();

        $this->get(route('admin.criteria.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page
            ->where('criteria.9.name', 'topic')
            ->where('criteria.9.label', 'Leitgedanke')
            ->where('criteria.9.shipped', 'Thema')
            ->where('criteria.9.translations.de', ['text' => 'Leitgedanke', 'current' => true, 'source' => 'person']));
        // Readers of another language keep the shipped name in their language.
        $this->get(route('admin.criteria.index'), ['Accept-Language' => 'fr'])->assertInertia(fn (Assert $page) => $page
            ->where('criteria.9.label', 'Thème'));
        $this->get(route('admin.criteria.index'))->assertInertia(fn (Assert $page) => $page
            ->where('criteria.9.label', 'Topic'));

        $this->patch(route('admin.criteria.update', $topic->id), $unchanged + ['translations' => ['de' => '']])->assertSessionHasNoErrors();
        $this->get(route('admin.criteria.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page
            ->where('criteria.9.label', 'Thema')
            ->where('criteria.9.translations', []));
        $this->patch(route('admin.criteria.update', $topic->id), $unchanged + ['translations' => ['de' => str_repeat('a', 101)]])->assertSessionHasErrors('translations.de');
    }

    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-012')]
    #[Requirement('NFR-SEC-026')]
    public function test_a_refused_change_names_its_field_and_an_unknown_entry_is_not_found(): void
    {
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de');
        $this->actingAs($this->account([new Grant(Permission::AdministerTenant)]));
        $status = $this->entry('status');

        $this->patch(route('admin.criteria.update', $status->id), ['kinds' => ['event']])->assertSessionHasErrors(['operators' => __('criteria.problem.no_operator')]);
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => ['contains'], 'kinds' => ['event']])->assertSessionHasErrors(['operators' => __('criteria.problem.unknown_operator')]);
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => ['is_one_of']])->assertSessionHasErrors(['kinds' => __('criteria.problem.no_kind')]);
        // A refused choice saves no label either.
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => ['is_one_of'], 'kinds' => ['rental'], 'translations' => ['de' => 'Zustand']])->assertSessionHasErrors(['kinds' => __('criteria.problem.unknown_kind')]);
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => 'is_one_of', 'kinds' => ['event']])->assertSessionHasErrors('operators');
        $this->patch(route('admin.criteria.update', $status->id), ['operators' => [['is_one_of']], 'kinds' => ['event']])->assertSessionHasErrors('operators.0');
        $this->put(route('admin.criteria.activate', $status->id), ['active' => 'perhaps'])->assertSessionHasErrors('active');

        $this->patch(route('admin.criteria.update', 9999), ['operators' => ['is_one_of'], 'kinds' => ['event']])->assertNotFound();
        $this->put(route('admin.criteria.activate', 9999), ['active' => false])->assertNotFound();
        self::assertEquals($status, $this->entry('status'));
        $this->get(route('admin.criteria.index'), ['Accept-Language' => 'de'])->assertInertia(fn (Assert $page) => $page->where('criteria.1.label', 'Status'));
    }
}
