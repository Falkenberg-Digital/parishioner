<?php

declare(strict_types=1);

namespace Tests\Integration\Platform\Localisation;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Localisation\TranslationTable;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Localisation\TranslatableFields;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationProblem;
use App\Platform\Localisation\TranslationSource;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Optional translations of user-entered text (ADR-0060). */
#[CoversClass(TranslationTable::class)]
#[CoversClass(TranslatableFields::class)]
final class TranslationTableTest extends TestCase
{
    use TenantDatabases;

    private ContentTranslations $translations;

    private int $kantor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->app->make(TenantSettings::class)->put(RegionalPreferences::ENABLED, 'de,fr,it');
        $this->translations = $this->app->make(ContentTranslations::class);
        $kantor = $this->app->make(BookingCatalogs::class)->addRole('Kantor');
        self::assertIsInt($kantor);
        $this->kantor = $kantor;
    }

    private function save(string $locale, string $text, ?string $original = 'Kantor', TranslationSource $source = TranslationSource::Person): ?TranslationProblem
    {
        return $this->translations->save('role', $this->kantor, 'name', $locale, $text, $original, $source, null);
    }

    #[Requirement('NFR-I18N-003')]
    public function test_a_translation_is_stored_per_language_and_read_back_for_its_language_only(): void
    {
        self::assertNull($this->save('fr', ' Chantre '));
        self::assertNull($this->save('it', 'Cantore'));

        self::assertSame([$this->kantor => 'Chantre'], $this->translations->in('role', 'name', 'fr'));
        self::assertSame([], $this->translations->in('role', 'name', 'de'));
        self::assertEquals([$this->kantor => [
            'fr' => new Translation('fr', 'Chantre', TranslationSource::Person, true),
            'it' => new Translation('it', 'Cantore', TranslationSource::Person, true),
        ]], $this->translations->of('role', 'name', [$this->kantor => 'Kantor']));
        self::assertSame('2026-12-06 09:00:00', DB::table(TranslationTable::TABLE)->where('locale', 'fr')->value('saved_at'));
    }

    public function test_a_changed_original_leaves_the_translation_outdated_until_it_is_saved_again(): void
    {
        $this->save('fr', 'Chantre');

        self::assertFalse(($this->translations->of('role', 'name', [$this->kantor => 'Kantorin'])[$this->kantor]['fr'] ?? null)?->current);
        $this->save('fr', 'Chantre', 'Kantorin');
        self::assertTrue(($this->translations->of('role', 'name', [$this->kantor => 'Kantorin'])[$this->kantor]['fr'] ?? null)?->current);
    }

    public function test_an_empty_text_removes_the_translation_and_an_unchanged_one_records_nothing(): void
    {
        $this->save('fr', 'Chantre');
        $this->save('fr', 'Chantre');
        self::assertSame(1, DB::table(AuditTable::TABLE)->where('action', 'translations.saved')->count());

        self::assertNull($this->save('fr', ''));
        self::assertNull($this->save('it', ''));
        self::assertSame(0, DB::table(TranslationTable::TABLE)->count());
        self::assertSame(1, DB::table(AuditTable::TABLE)->where('action', 'translations.removed')->count());
    }

    public function test_a_machine_never_overwrites_a_person_but_a_person_overwrites_a_machine(): void
    {
        self::assertNull($this->save('it', 'Cantore automatico', source: TranslationSource::Machine));
        self::assertNull($this->save('it', 'Cantore'));
        self::assertSame(TranslationProblem::MadeByPerson, $this->save('it', 'Altro', source: TranslationSource::Machine));

        self::assertSame([$this->kantor => 'Cantore'], $this->translations->in('role', 'name', 'it'));
    }

    public function test_a_translation_is_refused_for_an_unregistered_field_a_language_not_enabled_or_too_long_a_text(): void
    {
        self::assertSame(TranslationProblem::UnknownField, $this->translations->save('role', $this->kantor, 'note', 'fr', 'x', 'Kantor', TranslationSource::Person, null));
        self::assertSame(TranslationProblem::NotEnabled, $this->save('es', 'Cantor'));
        self::assertSame(TranslationProblem::TooLong, $this->save('fr', str_repeat('é', 101)));
        self::assertNull($this->save('fr', str_repeat('é', 100)));
    }

    #[Requirement('NFR-I18N-003')]
    public function test_the_missing_list_names_entered_texts_without_a_current_translation(): void
    {
        $this->save('fr', 'Chantre', 'Früherer Name');
        $catalogs = $this->app->make(BookingCatalogs::class);
        $sakristan = $catalogs->entries(CatalogKind::Role)[1];

        $missing = $this->translations->missing('fr');

        self::assertContains(['type' => 'role', 'field' => 'name', 'id' => $this->kantor, 'original' => 'Kantor', 'outdated' => true], $missing);
        self::assertNotContains($sakristan->id, array_column(array_filter($missing, static fn (array $row): bool => $row['type'] === 'role'), 'id'), 'A shipped default has its own translations.');
        $this->save('fr', 'Chantre');
        self::assertNotContains($this->kantor, array_column(array_filter($this->translations->missing('fr'), static fn (array $row): bool => $row['type'] === 'role'), 'id'));
    }

    /** Guardrail U10: every registered field resolves through the translations and falls back to its original. */
    public function test_every_registered_field_takes_a_translation_of_each_of_its_entries(): void
    {
        // Publication areas have no shipped entries (ADR-0063 item 4).
        self::assertIsInt($this->app->make(BookingCatalogs::class)->addArea('Gottesdienste', AreaLayer::Website, null));
        // Nor have print channels and advertising channels (ADR-0098).
        self::assertIsInt($this->app->make(BookingCatalogs::class)->addEntry(CatalogKind::PrintChannel, 'Pfarreiblatt'));
        self::assertIsInt($this->app->make(BookingCatalogs::class)->addEntry(CatalogKind::AdvertisingChannel, 'Plakat'));
        // The resource catalog starts empty but for the equipment group, which has no name of its own.
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $resources = $this->app->make(ResourceCatalog::class);
        $building = $resources->addBuilding(new BuildingDetails($parish, 'Zentrum', 'Kirchplatz 1', null));
        $group = $resources->addGroup('Säle');
        self::assertIsInt($building);
        self::assertIsInt($group);
        self::assertIsInt($resources->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal')));
        self::assertIsInt($resources->addEquipment(new EquipmentDetails('Beamer')));
        // A saved list is made by a user; the built-in ones have no name of their own (ADR-0079 item 5).
        $owner = AccountFactory::new()->create();
        $definition = new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::Contains, ['Advent'])]);
        self::assertIsInt($this->app->make(SavedLists::class)->add(new ListReader($owner->id, $owner->person_id, false), new ListDetails('Advent', null, null, ListVisibility::AllUsers, $definition)));
        $fields = $this->app->make(TranslatableFields::class)->all();
        self::assertSame(['role.name', 'service.name', 'block_reason.name', 'rental_status.name', 'publication_area.name', 'print_channel.name', 'advertising_channel.name', 'building.name', 'room_group.name', 'room.name', 'equipment.name', 'criterion.label', 'saved_list.name', 'list_group.name'], array_map(static fn ($field): string => $field->type.'.'.$field->field, $fields));

        foreach ($fields as $field) {
            $originals = $field->originals();
            self::assertNotSame([], $originals, "{$field->type} has entries.");
            $id = array_key_first($originals);
            self::assertNull($this->translations->save($field->type, $id, $field->field, 'fr', 'Traduit', $originals[$id], TranslationSource::Person, null));
            self::assertSame('Traduit', $this->translations->in($field->type, $field->field, 'fr')[$id] ?? null);
        }
    }
}
