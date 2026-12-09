<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A row of `people` (ADR-0032 item 2, ADR-0092 item 1). The e-mail addresses are rows of
 * `person_emails`; `email` reads and writes the first of them, so that the code that knows one
 * address, the invitation among it, keeps working.
 *
 * @property int $id
 * @property int $number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $abbreviation
 * @property string|null $email
 * @property bool $archived
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('people')]
#[Fillable(['number', 'first_name', 'last_name', 'email', 'abbreviation', 'colour_tag', 'function_label', 'published_profession', 'archived', 'list_internally', 'list_publicly', 'show_on_website', 'created_by', 'updated_by'])]
final class Person extends Model
{
    private bool $emailGiven = false;

    private ?string $givenEmail = null;

    /** @var array<string, string> */
    protected $casts = ['archived' => 'bool'];

    protected static function booted(): void
    {
        self::saved(static function (Person $person): void {
            if ($person->emailGiven) {
                $person->emailGiven = false;
                DB::table('person_emails')->where('person_id', $person->id)->where('position', 1)->delete();
                if ($person->givenEmail !== null && $person->givenEmail !== '') {
                    DB::table('person_emails')->insert(['person_id' => $person->id, 'position' => 1, 'address' => $person->givenEmail]);
                }
            }
        });
    }

    /** @return Attribute<string|null, string|null> */
    protected function email(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if ($this->emailGiven) {
                    return $this->givenEmail;
                }
                $address = $this->exists ? DB::table('person_emails')->where('person_id', $this->id)->orderBy('position')->value('address') : null;

                return is_string($address) ? $address : null;
            },
            set: function (?string $value): array {
                $this->emailGiven = true;
                $this->givenEmail = $value;

                return [];
            },
        );
    }

    public function displayName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
