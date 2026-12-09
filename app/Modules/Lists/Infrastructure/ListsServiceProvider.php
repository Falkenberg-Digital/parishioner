<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Application\BuiltInNames;
use App\Modules\Lists\Application\Definitions;
use App\Modules\Lists\Application\Evaluation;
use App\Modules\Lists\Application\FeedKeeping;
use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\Lists\Application\InfoMonitorKeeping;
use App\Modules\Lists\Application\ListKeeping;
use App\Modules\Lists\Application\PersonalPageKeeping;
use App\Modules\Lists\Application\SavedListStore;
use App\Modules\Lists\Application\TrafficLightKeeping;
use App\Modules\Lists\Contracts\CalendarFeeds;
use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\FullText;
use App\Modules\Lists\Contracts\InfoMonitors;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\PersonalPages;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\TrafficLights;
use App\Platform\Localisation\TranslatableField;
use App\Platform\Localisation\TranslatableFields;
use Illuminate\Support\ServiceProvider;

/** The Lists module (ADR-0014): the criteria catalog and the list groups (ADR-0076), list definitions and their one evaluation (ADR-0077), saved lists (ADR-0079), traffic lights (ADR-0083) and personal pages (ADR-0084). */
final class ListsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CriteriaCatalog::class, CriteriaTable::class);
        $this->app->singleton(ListGroups::class, ListGroupTable::class);
        $this->app->singleton(ColourAssignments::class, ColourAssignmentTable::class);
        $this->app->singleton(ListDefinitions::class, Definitions::class);
        $this->app->singleton(ListEvaluation::class, Evaluation::class);
        $this->app->singleton(FullText::class, FullTextCondition::class);
        $this->app->singleton(SavedListStore::class, SavedListTable::class);
        $this->app->singleton(PrintChannelColumns::class, PrintChannelColumnTable::class);
        $this->app->singleton(BuiltInNames::class, ShippedListNames::class);
        $this->app->singleton(ListKeeping::class);
        $this->app->alias(ListKeeping::class, SavedLists::class);
        $this->app->alias(ListKeeping::class, ListMarks::class);
        $this->app->singleton(TrafficLights::class, TrafficLightKeeping::class);
        $this->app->singleton(PersonalPages::class, PersonalPageKeeping::class);
        $this->app->singleton(InfoMonitors::class, InfoMonitorKeeping::class);
        $this->app->singleton(CalendarFeeds::class, FeedKeeping::class);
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
            // The name of a list a user saved may be given per language (ADR-0060, ADR-0079 item 1).
            $fields->add(new TranslatableField('saved_list', 'name', SavedLists::NAME_LENGTH, function (): array {
                $names = [];
                foreach ($this->app->make(SavedListStore::class)->all() as $list) {
                    if ($list->builtInKey === null) {
                        $names[$list->id] = $list->name;
                    }
                }

                return $names;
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
