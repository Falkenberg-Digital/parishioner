<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\TrafficLightFault;
use App\Modules\Lists\Contracts\TrafficLightProblem;
use App\Modules\Lists\Contracts\TrafficLights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The traffic light of the signed-in account on a list: kept from one dialog, and removed (FR-LST-038, ADR-0083 item 11). */
final readonly class TrafficLightsController
{
    public function __construct(private ListReaders $readers, private TrafficLights $lights) {}

    public function update(Request $request, int $list): RedirectResponse
    {
        $conditions = $request->input('conditions', []);
        if (! is_array($conditions)) {
            throw new BadRequestHttpException;
        }
        $problems = $this->lights->keep($this->readers->of($request), $list, $conditions, $request->boolean('hide_at_zero'));
        if ($problems === []) {
            // A list the account may not see is answered as one that does not exist (ADR-0079 item 2).
            throw new NotFoundHttpException;
        }
        if ($problems !== null) {
            throw ValidationException::withMessages(self::messages($problems));
        }

        return back();
    }

    /** Removes the light, also the one on a list the account may no longer see (FR-LST-072 criterion 3). */
    public function destroy(Request $request, int $list): RedirectResponse
    {
        $this->lights->remove($this->readers->of($request), $list);

        return back();
    }

    /**
     * The faults in words: one about a single condition under that condition, the others under the light.
     *
     * @param  list<TrafficLightProblem>  $problems
     * @return array<string, list<string>>
     */
    private static function messages(array $problems): array
    {
        $messages = [];
        foreach ($problems as $problem) {
            $numbers = implode(', ', array_map(static fn (int $position): string => (string) ($position + 1), $problem->conditions));
            $text = __('lists.light.fault.'.$problem->fault->value, [
                'max' => (string) match ($problem->fault) {
                    TrafficLightFault::Boundary => TrafficLights::MAX_BOUNDARY,
                    TrafficLightFault::Label => TrafficLights::LABEL_LENGTH,
                    TrafficLightFault::TooManyLights => TrafficLights::MAX_LIGHTS,
                    default => TrafficLights::MAX_CONDITIONS,
                },
                'conditions' => $numbers,
                'until' => (string) $problem->until,
            ]);
            $single = in_array($problem->fault, [TrafficLightFault::Boundary, TrafficLightFault::Colour, TrafficLightFault::Label], true);
            $messages[$single ? 'conditions.'.$problem->conditions[0] : 'conditions'][] = is_string($text) ? $text : $problem->fault->value;
        }

        return $messages;
    }
}
