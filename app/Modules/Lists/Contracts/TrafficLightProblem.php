<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** One fault of a traffic light, with the conditions it is about by their position in the input. */
final readonly class TrafficLightProblem
{
    /**
     * @param  list<int>  $conditions  the positions of the conditions the fault names
     * @param  ?int  $until  for an uncovered range from 0: its highest hit count
     */
    public function __construct(public TrafficLightFault $fault, public array $conditions = [], public ?int $until = null) {}
}
