<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\MapLookup;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Modules\Communication\Contracts\ReleaseNotes;
use App\Modules\Communication\Contracts\VideoLookup;
use App\Modules\Scheduling\Contracts\BookingChangeListener;
use App\Platform\Infrastructure\Schedule\ScheduledTasks;
use Illuminate\Support\ServiceProvider;

/**
 * The Communication module (ADR-0096): change notices written from the booking change events, the
 * inbox, the delivery settings, the daily digest, the retention of notices and the release notes;
 * the news posts and their archiving (ADR-0099).
 */
final class CommunicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NoticePreferenceTable::class);
        $this->app->alias(NoticePreferenceTable::class, NoticePreferences::class);
        $this->app->singleton(NoticeScheduleSettings::class);
        $this->app->alias(NoticeScheduleSettings::class, NoticeSchedule::class);
        $this->app->singleton(NoticeTable::class);
        $this->app->alias(NoticeTable::class, Notices::class);
        $this->app->singleton(PostImages::class);
        $this->app->singleton(PostHtml::class);
        $this->app->singleton(PostBlocks::class);
        $this->app->singleton(EventPosts::class);
        $this->app->singleton(VideoLookup::class, OEmbedVideos::class);
        $this->app->singleton(MapLookup::class, GeoAdminMaps::class);
        $this->app->singleton(PostTable::class);
        $this->app->alias(PostTable::class, NewsPosts::class);
        $this->app->singleton(ReleaseNoteTable::class);
        $this->app->alias(ReleaseNoteTable::class, ReleaseNotes::class);
        // Every booking change writes the notices of its recipients (ADR-0059 item 5).
        $this->app->tag([NoticeTable::class, EventPostFollower::class], BookingChangeListener::TAG);
        $this->app->tag([DigestTask::class, NoticeRetention::class, PostArchiving::class], ScheduledTasks::TAG);
    }
}
