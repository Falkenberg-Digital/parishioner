<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\TrafficLight;
use App\Modules\Lists\Contracts\TrafficLightColour;
use App\Modules\Lists\Contracts\TrafficLightCondition;
use App\Modules\Lists\Contracts\TrafficLights;
use Illuminate\Http\Request;

/**
 * The traffic lights of the signed-in account as its pages show them (FR-LST-071, ADR-0083 items
 * 4 to 10): the condition that applies to the hit count of the list, with its label and its range.
 */
final readonly class TrafficLightViews
{
    public function __construct(private ListReaders $readers, private TrafficLights $lights, private SavedLists $lists, private ListNames $names, private ListCounts $counts) {}

    /**
     * The bar of the header: every light of the account that is shown, in the order of the
     * catalogue, and after them the lights whose list the account may no longer see.
     *
     * @return list<array<string, mixed>>
     */
    public function bar(Request $request): array
    {
        if ($request->user() === null) {
            return [];
        }
        $reader = $this->readers->of($request);
        $lights = [];
        foreach ($this->lights->all($reader) as $light) {
            $lights[$light->list] = $light;
        }
        if ($lights === []) {
            // Every page asks for the bar: an account without a light costs one read.
            return [];
        }
        $shown = [];
        foreach ($this->lists->visible($reader) as $list) {
            $light = $lights[$list->id] ?? null;
            unset($lights[$list->id]);
            $state = $light === null ? null : $this->state($light, $this->counts->of($list, $reader));
            if ($state !== null && $state['shown'] && $state['colour'] !== TrafficLightColour::Hidden->value) {
                $shown[] = ['list' => $list->id, 'name' => $this->names->of($list), 'available' => true, ...$state];
            }
        }
        foreach (array_keys($lights) as $gone) {
            // The list is no longer seen: the light says so and leads to where it can be removed (FR-LST-072 criterion 3).
            $shown[] = ['list' => $gone, 'name' => null, 'available' => false];
        }

        return $shown;
    }

    /**
     * The light of the reader on a list with its configuration, for the catalogue and the page of the list.
     *
     * @return ?array<string, mixed>
     */
    public function of(ListReader $reader, SavedList $list, ?int $count): ?array
    {
        $light = $this->lights->of($reader, $list->id);

        return $light === null ? null : [
            'conditions' => array_map(self::condition(...), $light->conditions),
            'hideAtZero' => $light->hideAtZero,
            'state' => $this->state($light, $count),
        ];
    }

    /** Whether the reader has a light on the list, also on one they may no longer see. */
    public function kept(ListReader $reader, int $list): bool
    {
        return $this->lights->of($reader, $list) !== null;
    }

    /**
     * The conditions a new light is proposed with (FR-LST-073): none green, one to three amber, four or more red.
     *
     * @return list<array{from: int, colour: string, label: string}>
     */
    public static function defaults(): array
    {
        return [
            ['from' => 0, 'colour' => TrafficLightColour::Green->value, 'label' => self::text('lists.light.default.green')],
            ['from' => 1, 'colour' => TrafficLightColour::Amber->value, 'label' => self::text('lists.light.default.amber')],
            ['from' => 4, 'colour' => TrafficLightColour::Red->value, 'label' => self::text('lists.light.default.red')],
        ];
    }

    /**
     * Which condition applies to the count and why; null while the list has no count.
     *
     * @return ?array{count: int, colour: string, label: string, from: int, until: ?int, shown: bool}
     */
    private function state(TrafficLight $light, ?int $count): ?array
    {
        if ($count === null) {
            return null;
        }
        $position = $light->applying($count);
        $condition = $light->conditions[$position];

        return [
            'count' => $count,
            'colour' => $condition->colour->value,
            'label' => $condition->label,
            'from' => $condition->from,
            'until' => $light->until($position),
            // A light that hides at zero hits is shown nowhere but on the page of its list (ADR-0083 item 8).
            'shown' => ! ($light->hideAtZero && $count === 0),
        ];
    }

    /** @return array{from: int, colour: string, label: string} */
    private static function condition(TrafficLightCondition $condition): array
    {
        return ['from' => $condition->from, 'colour' => $condition->colour->value, 'label' => $condition->label];
    }

    private static function text(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
