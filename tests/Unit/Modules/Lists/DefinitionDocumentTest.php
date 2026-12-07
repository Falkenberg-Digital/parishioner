<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Domain\DefinitionDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The stored form of a list definition (FR-LST-081, ADR-0077 items 1 and 2, ADR-0080 item 1). */
#[CoversClass(DefinitionDocument::class)]
final class DefinitionDocumentTest extends TestCase
{
    private const array DEFINITION = [
        'kinds' => ['event', 'rental'],
        'criteria' => [
            ['attribute' => 'title', 'operator' => 'contains', 'values' => ['Chor/Orgel «ü»'], 'linkage' => 'and', 'role' => null],
            ['attribute' => 'role_assignment', 'operator' => 'contains_any_of', 'values' => [4, 7], 'linkage' => 'prioritised_or', 'role' => 3],
            ['attribute' => 'status', 'operator' => 'is_empty', 'values' => [], 'linkage' => 'or', 'role' => null],
        ],
    ];

    private const array PRESENTATION = [
        'columns' => [['attribute' => 'start', 'label' => null, 'width' => null], ['attribute' => 'title', 'label' => 'Anlass «ü»', 'width' => 'wide'], ['attribute' => 'rooms', 'label' => null, 'width' => 'narrow']],
        'sort' => [['attribute' => 'rooms', 'direction' => 'desc'], ['attribute' => 'start', 'direction' => 'asc']],
        'colour' => 'booking_kind',
    ];

    private const array PLAIN = ['columns' => [], 'sort' => [], 'colour' => ''];

    #[Requirement('FR-LST-081')]
    #[Requirement('FR-LST-012')]
    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-017')]
    public function test_a_definition_is_one_versioned_document_that_reads_back_equal(): void
    {
        $document = DefinitionDocument::encode(self::DEFINITION, self::PRESENTATION);

        self::assertSame(
            '{"version":1,"kinds":["event","rental"],"criteria":['
            .'{"attribute":"title","operator":"contains","values":["Chor/Orgel «ü»"],"linkage":"and"},'
            .'{"attribute":"role_assignment","operator":"contains_any_of","values":[4,7],"linkage":"prioritised_or","role":3},'
            .'{"attribute":"status","operator":"is_empty","values":[],"linkage":"or"}],'
            .'"columns":[{"attribute":"start"},{"attribute":"title","label":"Anlass «ü»","width":"wide"},{"attribute":"rooms","width":"narrow"}],'
            .'"sort":[{"attribute":"rooms","direction":"desc"},{"attribute":"start","direction":"asc"}],"colour":"booking_kind"}',
            $document,
        );
        self::assertSame([...self::DEFINITION, 'presentation' => self::PRESENTATION], DefinitionDocument::decode($document));
        self::assertSame(['kinds' => [], 'criteria' => [], 'presentation' => self::PLAIN], DefinitionDocument::decode(DefinitionDocument::encode(['kinds' => [], 'criteria' => []], self::PLAIN)));
        // A number and its text stay apart.
        $mixed = ['kinds' => ['event'], 'criteria' => [['attribute' => 'a', 'operator' => 'b', 'values' => ['7', 7], 'linkage' => 'and', 'role' => null]]];
        self::assertSame([...$mixed, 'presentation' => self::PLAIN], DefinitionDocument::decode(DefinitionDocument::encode($mixed, self::PLAIN)));
    }

    #[Requirement('FR-LST-081')]
    public function test_a_document_written_before_columns_existed_still_reads(): void
    {
        self::assertSame(
            ['kinds' => ['event'], 'criteria' => [['attribute' => 'title', 'operator' => 'is_empty', 'values' => [], 'linkage' => 'and', 'role' => null]], 'presentation' => null],
            DefinitionDocument::decode('{"version":1,"kinds":["event"],"criteria":[{"attribute":"title","operator":"is_empty","values":[],"linkage":"and"}]}'),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        $row = '{"attribute":"title","operator":"contains","values":["a"],"linkage":"and"}';
        yield 'not JSON' => ['{'];
        yield 'not an object' => ['[1]'];
        yield 'a text' => ['"version"'];
        yield 'no version' => ['{"kinds":[],"criteria":[]}'];
        yield 'a later version' => ['{"version":2,"kinds":[],"criteria":[]}'];
        yield 'the version as text' => ['{"version":"1","kinds":[],"criteria":[]}'];
        yield 'a key more' => ['{"version":1,"kinds":[],"criteria":[],"note":1}'];
        yield 'columns without order and colour' => ['{"version":1,"kinds":[],"criteria":[],"columns":[]}'];
        yield 'a key after the colour' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[],"colour":"default","note":1}'];
        yield 'columns not a list' => ['{"version":1,"kinds":[],"criteria":[],"columns":{"a":{"attribute":"start"}},"sort":[],"colour":"default"}'];
        yield 'a column that is no object' => ['{"version":1,"kinds":[],"criteria":[],"columns":["start"],"sort":[],"colour":"default"}'];
        yield 'a column without attribute' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"label":"a"}],"sort":[],"colour":"default"}'];
        yield 'a column attribute that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":1}],"sort":[],"colour":"default"}'];
        yield 'a column with a key more' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":"start","note":1}],"sort":[],"colour":"default"}'];
        yield 'a label that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":"start","label":1}],"sort":[],"colour":"default"}'];
        yield 'a label that is null' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":"start","label":null}],"sort":[],"colour":"default"}'];
        yield 'a width that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":"start","width":3}],"sort":[],"colour":"default"}'];
        yield 'a width that is null' => ['{"version":1,"kinds":[],"criteria":[],"columns":[{"attribute":"start","width":null}],"sort":[],"colour":"default"}'];
        yield 'sort not a list' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":"start","colour":"default"}'];
        yield 'a sort criterion that is no object' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":["start"],"colour":"default"}'];
        yield 'a sort criterion without direction' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[{"attribute":"start"}],"colour":"default"}'];
        yield 'a sort criterion with a key more' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[{"attribute":"start","direction":"asc","note":1}],"colour":"default"}'];
        yield 'a sort attribute that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[{"attribute":1,"direction":"asc"}],"colour":"default"}'];
        yield 'a direction that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[{"attribute":"start","direction":true}],"colour":"default"}'];
        yield 'a colour that is no text' => ['{"version":1,"kinds":[],"criteria":[],"columns":[],"sort":[],"colour":null}'];
        yield 'another order of the keys' => ['{"kinds":[],"version":1,"criteria":[]}'];
        yield 'kinds not a list' => ['{"version":1,"kinds":{"a":"event"},"criteria":[]}'];
        yield 'kinds as text' => ['{"version":1,"kinds":"event","criteria":[]}'];
        yield 'a kind that is no text' => ['{"version":1,"kinds":[1],"criteria":[]}'];
        yield 'criteria not a list' => ['{"version":1,"kinds":[],"criteria":{"a":'.$row.'}}'];
        yield 'a row that is no object' => ['{"version":1,"kinds":[],"criteria":["title"]}'];
        yield 'a row without linkage' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":["a"]}]}'];
        yield 'a row with a key more' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":["a"],"linkage":"and","note":1}]}'];
        yield 'an attribute that is no text' => ['{"version":1,"kinds":[],"criteria":[{"attribute":1,"operator":"contains","values":["a"],"linkage":"and"}]}'];
        yield 'an operator that is no text' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":null,"values":["a"],"linkage":"and"}]}'];
        yield 'a linkage that is no text' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":["a"],"linkage":1}]}'];
        yield 'values not a list' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":"a","linkage":"and"}]}'];
        yield 'values as an object' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":{"x":"a"},"linkage":"and"}]}'];
        yield 'a value that is true' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":[true],"linkage":"and"}]}'];
        yield 'a value with a fraction' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":[1.5],"linkage":"and"}]}'];
        yield 'a role that is no number' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":["a"],"linkage":"and","role":"3"}]}'];
        yield 'a role that is null' => ['{"version":1,"kinds":[],"criteria":[{"attribute":"title","operator":"contains","values":["a"],"linkage":"and","role":null}]}'];
    }

    #[DataProvider('refused')]
    #[Requirement('FR-LST-081')]
    public function test_a_document_of_another_version_or_shape_is_refused(string $document): void
    {
        self::assertNull(DefinitionDocument::decode($document));
    }
}
