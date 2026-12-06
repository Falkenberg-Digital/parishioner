<?php

declare(strict_types=1);

namespace Tests\Support\Factories;

use App\Modules\People\Infrastructure\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Person> */
final class PersonFactory extends Factory
{
    /** @var class-string<Person> */
    protected $model = Person::class;

    private static int $number = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => ++self::$number + 1000 * random_int(1, 999),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
