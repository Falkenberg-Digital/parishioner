<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Adapters\Http\Notices\NoticeText;
use App\Adapters\Http\Search\BookingSource;
use App\Adapters\Http\Search\ListSource;
use App\Adapters\Http\Search\ParishSource;
use App\Adapters\Http\Search\PeopleSource;
use App\Adapters\Http\Search\QuickSearchController;
use App\Adapters\Http\Search\ResourceSource;
use App\Modules\Communication\Contracts\NoticeWording;
use App\Platform\Search\SearchSource;
use Illuminate\Support\ServiceProvider;

/** What the HTTP adapter registers for itself: the sources of the quick search, in their order (ADR-0082 item 4). */
final class HttpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BookingSource::class, PeopleSource::class, ResourceSource::class, ListSource::class, ParishSource::class], SearchSource::TAG);
        $this->app->when(QuickSearchController::class)->needs('$sources')->giveTagged(SearchSource::TAG);
        // Notices are worded where names and values are known (ADR-0096 item 4).
        $this->app->bind(NoticeWording::class, NoticeText::class);
    }
}
