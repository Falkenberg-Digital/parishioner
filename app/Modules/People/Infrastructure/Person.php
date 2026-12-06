<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The minimal person of phase P1 (ADR-0032 item 2).
 *
 * @property int $id
 * @property int $number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('people')]
#[Fillable(['number', 'first_name', 'last_name', 'email'])]
final class Person extends Model
{
    public function displayName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
