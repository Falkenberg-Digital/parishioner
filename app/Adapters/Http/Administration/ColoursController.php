<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\Lists\ColourSettings;
use App\Modules\Lists\Contracts\ColourPalette;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The colours of the tenant for holders of administer tenant (FR-CAL-011, ADR-0088 item 5): one
 * attribute at a time with its values and their colours; saving replaces the colours of that
 * attribute. The Lists module refuses two values in one colour and audits every change.
 */
final readonly class ColoursController
{
    public function __construct(private ColourSettings $settings) {}

    public function index(Request $request): Response
    {
        $attributes = $this->settings->attributes();
        $asked = $request->query('attribute');
        $attribute = is_string($asked) && $asked !== '' ? $asked : ColourPalette::BOOKING_KIND;
        $values = $this->settings->values($attribute) ?? throw new NotFoundHttpException;

        return Inertia::render('admin/Colours', [
            'attributes' => $attributes,
            'attribute' => $attribute,
            'values' => $values,
            'tokens' => ColourPalette::TOKENS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $asked = $request->input('attribute');
        $attribute = is_string($asked) ? $asked : '';
        $values = $this->settings->values($attribute) ?? throw new NotFoundHttpException;
        $given = $request->input('tokens', []);
        if (! is_array($given)) {
            throw ValidationException::withMessages(['tokens' => __('admin.colours.problem.unknown')]);
        }
        $known = array_flip(array_map(static fn (array $value): string => (string) $value['value'], $values));
        $tokens = [];
        foreach ($given as $value => $token) {
            if (! isset($known[(string) $value]) || ! is_int($token) && ! (is_string($token) && ctype_digit($token))) {
                throw ValidationException::withMessages(['tokens' => __('admin.colours.problem.unknown')]);
            }
            // 0 leaves the value automatic.
            if ((int) $token !== 0) {
                $tokens[$value] = (int) $token;
            }
        }
        $problem = $this->settings->assign($attribute, $tokens);
        if ($problem !== null) {
            throw ValidationException::withMessages(['tokens' => __("admin.colours.problem.{$problem->value}")]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.colours.saved')]);

        return to_route('admin.colours.index', ['attribute' => $attribute]);
    }
}
