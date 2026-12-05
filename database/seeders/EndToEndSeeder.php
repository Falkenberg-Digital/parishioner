<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One sign-in account per end-to-end journey, so parallel journeys do not share the sign-in rate
 * limit of one account. Seeding twice changes nothing.
 */
final class EndToEndSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['en', 'de_CH', 'fr', 'it', 'en_XA'] as $journey) {
            $email = "e2e-{$journey}@example.com";
            if (User::query()->where('email', $email)->first() === null) {
                User::factory()->create(['name' => "E2E {$journey}", 'email' => $email]);
            }
        }
    }
}
