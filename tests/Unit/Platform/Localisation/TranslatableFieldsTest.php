<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Localisation;

use App\Platform\Localisation\TranslatableField;
use App\Platform\Localisation\TranslatableFields;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationProblem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The register of translatable fields and the pure parts of translations (ADR-0060). */
#[CoversClass(TranslatableFields::class)]
#[CoversClass(TranslatableField::class)]
#[CoversClass(TranslationProblem::class)]
#[CoversClass(Translation::class)]
final class TranslatableFieldsTest extends TestCase
{
    private static function field(string $type, string $field = 'name', int $length = 100): TranslatableField
    {
        return new TranslatableField($type, $field, $length, static fn (): array => [1 => 'Saal', 2 => null]);
    }

    public function test_a_field_is_found_by_its_type_and_name(): void
    {
        $fields = new TranslatableFields;
        $fields->add(self::field('room'));

        self::assertSame('room', $fields->find('room', 'name')?->type);
        self::assertNull($fields->find('room', 'note'));
        self::assertNull($fields->find('building', 'name'));
    }

    public function test_the_fields_are_listed_in_the_order_they_were_added(): void
    {
        $fields = new TranslatableFields;
        $fields->add(self::field('role'));
        $fields->add(self::field('service'));
        $fields->add(self::field('role', 'note'));

        self::assertSame(['role.name', 'service.name', 'role.note'], array_map(static fn (TranslatableField $field): string => $field->type.'.'.$field->field, $fields->all()));
    }

    public function test_adding_a_field_again_replaces_it(): void
    {
        $fields = new TranslatableFields;
        $fields->add(self::field('role'));
        $fields->add(self::field('role', length: 40));

        self::assertCount(1, $fields->all());
        self::assertSame(40, $fields->find('role', 'name')?->length);
    }

    public function test_a_field_reads_its_originals_by_id(): void
    {
        self::assertSame([1 => 'Saal', 2 => null], self::field('room')->originals());
    }

    public function test_an_empty_register_lists_nothing(): void
    {
        self::assertSame([], (new TranslatableFields)->all());
    }

    /** @return iterable<string, array{TranslationProblem, string}> */
    public static function problems(): iterable
    {
        yield 'unknown field' => [TranslationProblem::UnknownField, 'translations.problem.unknown_field'];
        yield 'not enabled' => [TranslationProblem::NotEnabled, 'translations.problem.not_enabled'];
        yield 'too long' => [TranslationProblem::TooLong, 'translations.problem.too_long'];
        yield 'made by a person' => [TranslationProblem::MadeByPerson, 'translations.problem.made_by_person'];
    }

    #[DataProvider('problems')]
    public function test_each_refusal_has_its_message(TranslationProblem $problem, string $message): void
    {
        self::assertSame($message, $problem->message());
    }

    public function test_the_hash_of_an_original_changes_with_its_text_and_a_missing_one_hashes_as_empty(): void
    {
        self::assertSame(Translation::hashOf(''), Translation::hashOf(null));
        self::assertNotSame(Translation::hashOf('Kantor'), Translation::hashOf('Kantorin'));
        self::assertSame(64, strlen(Translation::hashOf('Kantor')));
    }
}
