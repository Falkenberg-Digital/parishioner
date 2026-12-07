<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\ListGroups;
use App\Platform\Localisation\TranslatableField;
use App\Platform\Localisation\TranslatableFields;
use Illuminate\Support\ServiceProvider;

/** The Lists module (ADR-0014): the criteria catalog and the list groups (ADR-0076). */
final class ListsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CriteriaCatalog::class, CriteriaTable::class);
        $this->app->singleton(ListGroups::class, ListGroupTable::class);
    }

    public function boot(): void
    {
        // The labels of the criteria and the names of the groups may carry translations (ADR-0060 item 5).
        $this->app->afterResolving(TranslatableFields::class, function (TranslatableFields $fields): void {
            $fields->add(new TranslatableField('criterion', 'label', CriteriaCatalog::LABEL_LENGTH, function (): array {
                $labels = [];
                foreach ($this->app->make(CriteriaCatalog::class)->entries() as $entry) {
                    // A shipped label has no original of its own.
                    $labels[$entry->id] = null;
                }

                return $labels;
            }));
            $fields->add(new TranslatableField('list_group', 'name', ListGroups::NAME_LENGTH, function (): array {
                $names = [];
                foreach ($this->app->make(ListGroups::class)->groups() as $group) {
                    $names[$group->id] = $group->name;
                }

                return $names;
            }));
        });
    }
}
