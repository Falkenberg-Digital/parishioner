<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\TrafficLight;
use App\Modules\Lists\Contracts\TrafficLightColour;
use App\Modules\Lists\Contracts\TrafficLightCondition;
use App\Modules\Lists\Contracts\TrafficLightFault;
use App\Modules\Lists\Contracts\TrafficLightProblem;
use App\Modules\Lists\Contracts\TrafficLights;
use App\Modules\Lists\Domain\TrafficLightRules;

/** Keeps the traffic lights of the accounts beside their other marks of the lists (ADR-0083). */
final readonly class TrafficLightKeeping implements TrafficLights
{
    public function __construct(private SavedLists $lists, private SavedListStore $store) {}

    public function of(ListReader $reader, int $list): ?TrafficLight
    {
        foreach ($this->all($reader) as $light) {
            if ($light->list === $list) {
                return $light;
            }
        }

        return null;
    }

    public function all(ListReader $reader): array
    {
        $lights = [];
        foreach ($this->store->lights($reader->account) as $list => $light) {
            $conditions = [];
            foreach (TrafficLightRules::ordered($light['conditions']) as $condition) {
                $colour = TrafficLightColour::tryFrom($condition['colour']);
                if ($colour !== null) {
                    $conditions[] = new TrafficLightCondition($condition['from'], $colour, $condition['label']);
                }
            }
            if ($conditions !== []) {
                $lights[] = new TrafficLight($list, $conditions, $light['hideAtZero']);
            }
        }

        return $lights;
    }

    public function keep(ListReader $reader, int $list, array $conditions, bool $hideAtZero): ?array
    {
        if ($this->lists->find($reader, $list) === null) {
            return [];
        }
        $read = TrafficLightRules::read($conditions);
        if ($read === null) {
            return [new TrafficLightProblem(TrafficLightFault::NoCondition)];
        }
        $colours = array_map(static fn (TrafficLightColour $colour): string => $colour->value, TrafficLightColour::cases());
        $problems = TrafficLightRules::problems($read, $colours, self::MAX_CONDITIONS, self::LABEL_LENGTH, self::MAX_BOUNDARY);
        if ($problems !== []) {
            return array_map(
                static fn (array $problem): TrafficLightProblem => new TrafficLightProblem(TrafficLightFault::from($problem['fault']), $problem['conditions'], $problem['until']),
                $problems,
            );
        }
        $kept = $this->store->lights($reader->account);
        if (! isset($kept[$list]) && count($kept) >= self::MAX_LIGHTS) {
            return [new TrafficLightProblem(TrafficLightFault::TooManyLights)];
        }
        $this->store->setLight($reader->account, $list, ['conditions' => TrafficLightRules::ordered($read), 'hideAtZero' => $hideAtZero]);

        return null;
    }

    public function remove(ListReader $reader, int $list): void
    {
        $this->store->setLight($reader->account, $list, null);
    }
}
