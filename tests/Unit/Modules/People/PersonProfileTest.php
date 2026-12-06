<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\People;

use App\Modules\People\Contracts\ContactData;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\PersonProfile;
use App\Platform\Localisation\PersonNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(PersonProfile::class)]
#[CoversClass(PersonName::class)]
#[CoversClass(ContactData::class)]
#[UsesClass(PersonNames::class)]
final class PersonProfileTest extends TestCase
{
    #[Requirement('NFR-I18N-005')]
    public function test_a_name_is_shown_given_name_first(): void
    {
        self::assertSame('Anna Zürcher', (new PersonName('Anna', 'Zürcher'))->display());
    }

    #[Requirement('NFR-SEC-016')]
    public function test_a_profile_without_contact_data_has_no_contact_field_at_all(): void
    {
        $fields = (new PersonProfile(3, new PersonName('Anna', 'Zürcher'), null))->toArray();

        self::assertSame(['id' => 3, 'name' => 'Anna Zürcher'], $fields);
        self::assertArrayNotHasKey('email', $fields);
    }

    #[Requirement('NFR-SEC-016')]
    public function test_a_profile_with_contact_data_carries_the_address_even_when_there_is_none(): void
    {
        self::assertSame(['id' => 3, 'name' => 'Anna Zürcher', 'email' => 'anna@example.ch'], (new PersonProfile(3, new PersonName('Anna', 'Zürcher'), new ContactData('anna@example.ch')))->toArray());
        self::assertSame(['id' => 3, 'name' => 'Anna Zürcher', 'email' => null], (new PersonProfile(3, new PersonName('Anna', 'Zürcher'), new ContactData(null)))->toArray());
    }
}
