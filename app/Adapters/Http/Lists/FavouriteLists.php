<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\SavedLists;
use Illuminate\Http\Request;

/**
 * The favourite lists of the signed-in account as its navigation shows them (FR-LST-021): only
 * lists the account may still see, each by the name it reads.
 */
final readonly class FavouriteLists
{
    public function __construct(private ListReaders $readers, private ListMarks $marks, private SavedLists $lists, private ListNames $names) {}

    /** @return list<array{id: int, name: string}> */
    public function of(Request $request): array
    {
        if ($request->user() === null) {
            return [];
        }
        $reader = $this->readers->of($request);
        $shown = [];
        foreach ($this->marks->favourites($reader) as $id) {
            $list = $this->lists->find($reader, $id);
            if ($list !== null && ! $list->archived) {
                $shown[] = ['id' => $list->id, 'name' => $this->names->of($list)];
            }
        }

        return $shown;
    }
}
