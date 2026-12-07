<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Application\ListFilter;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingChangeListener;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingListing;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BuildingSummary;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Modules\Scheduling\Contracts\Series;
use App\Platform\Localisation\TranslatableField;
use App\Platform\Localisation\TranslatableFields;
use Illuminate\Support\ServiceProvider;

/** The Scheduling module (ADR-0014): the resource catalog (ADR-0047) the role and service catalogs (ADR-0049) and the booking record (ADR-0050) and its approvals (ADR-0056). */
final class SchedulingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ResourceCatalog::class, ResourceTable::class);
        $this->app->singleton(BookingCatalogs::class, CatalogTable::class);
        $this->app->singleton(BookingListing::class, ListFilter::class);
        $this->app->singleton(Bookings::class, BookingTable::class);
        $this->app->singleton(Availability::class, AvailabilityTable::class);
        $this->app->singleton(Approvals::class, ApprovalTable::class);
        $this->app->singleton(BookingDocuments::class, DocumentStore::class);
        $this->app->singleton(Series::class, SeriesTable::class);
        $this->app->singleton(ConflictTrace::class);
        $this->app->singleton(BookingConflicts::class, ConflictTrace::class);
        $this->app->singleton(BookingSearch::class, BookingSearchTable::class);
        // Other modules listen to booking changes by tag, so Scheduling names none of them (ADR-0059 item 5).
        $this->app->when(DeliverBookingChange::class)->needs('$listeners')->giveTagged(BookingChangeListener::TAG);
    }

    public function boot(): void
    {
        // The names of the catalogs may carry translations (ADR-0060 item 5), registered when the register is first used.
        $this->app->afterResolving(TranslatableFields::class, fn (TranslatableFields $fields) => $this->translatable($fields));
    }

    private function translatable(TranslatableFields $fields): void
    {
        foreach (CatalogKind::cases() as $kind) {
            $fields->add(new TranslatableField($kind->value, 'name', BookingCatalogs::NAME_LENGTH, function () use ($kind): array {
                $names = [];
                foreach ($this->app->make(BookingCatalogs::class)->entries($kind) as $entry) {
                    $names[$entry->id] = $entry->name;
                }

                return $names;
            }));
        }
        // So may the names of the resource catalog; the equipment group has no name of its own.
        $catalog = fn (): ResourceCatalog => $this->app->make(ResourceCatalog::class);
        $fields->add(new TranslatableField('building', 'name', ResourceCatalog::NAME_LENGTH, static fn (): array => self::named($catalog()->buildings())));
        $fields->add(new TranslatableField('room_group', 'name', ResourceCatalog::NAME_LENGTH, static fn (): array => self::named($catalog()->groups())));
        $fields->add(new TranslatableField('room', 'name', ResourceCatalog::NAME_LENGTH, static fn (): array => self::named($catalog()->rooms())));
        $fields->add(new TranslatableField('equipment', 'name', ResourceCatalog::NAME_LENGTH, static fn (): array => self::named($catalog()->equipment())));
    }

    /**
     * The entered names by id; a resource without a name of its own is left out.
     *
     * @param  list<BuildingSummary|RoomGroupSummary|RoomSummary|EquipmentSummary>  $resources
     * @return array<int, ?string>
     */
    private static function named(array $resources): array
    {
        $names = [];
        foreach ($resources as $resource) {
            if ($resource->name !== null) {
                $names[$resource->id] = $resource->name;
            }
        }

        return $names;
    }
}
