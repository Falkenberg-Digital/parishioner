<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Laravel\Fortify\InteractsWithTwoFactorState;

/** Fortify's bookkeeping of a second factor that is being enrolled but not yet confirmed. */
final class TwoFactorAuthenticationRequest extends FormRequest
{
    use InteractsWithTwoFactorState;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
