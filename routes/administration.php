<?php

declare(strict_types=1);

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\CatalogsController;
use App\Adapters\Http\Administration\ColoursController;
use App\Adapters\Http\Administration\ConflictSettingsController;
use App\Adapters\Http\Administration\CriteriaController;
use App\Adapters\Http\Administration\DefaultStartPageController;
use App\Adapters\Http\Administration\ExportSettingsController;
use App\Adapters\Http\Administration\FeedSettingsController;
use App\Adapters\Http\Administration\HolidaysController;
use App\Adapters\Http\Administration\InvitationsController;
use App\Adapters\Http\Administration\ListGroupsController;
use App\Adapters\Http\Administration\ModuleSettingsController;
use App\Adapters\Http\Administration\NoticeScheduleController;
use App\Adapters\Http\Administration\ParishesController;
use App\Adapters\Http\Administration\PrintChannelsController;
use App\Adapters\Http\Administration\PublicationAreasController;
use App\Adapters\Http\Administration\PublishingSettingsController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Administration\TenantNameController;
use App\Adapters\Http\Administration\UploadSettingsController;
use Illuminate\Support\Facades\Route;

// Administration of the tenant: only for holders of administer tenant (ADR-0034 item 4).
Route::middleware(['auth', 'can:tenant.administer'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('accounts', [AccountsController::class, 'index'])->name('accounts.index');
    Route::get('accounts/{account}', [AccountsController::class, 'show'])->whereNumber('account')->name('accounts.show');
    Route::put('accounts/{account}/permissions', [AccountsController::class, 'updatePermissions'])->whereNumber('account')->name('accounts.permissions');
    Route::post('accounts/{account}/deactivate', [AccountsController::class, 'deactivate'])->whereNumber('account')->name('accounts.deactivate');
    Route::post('accounts/{account}/reactivate', [AccountsController::class, 'reactivate'])->whereNumber('account')->name('accounts.reactivate');
    Route::post('accounts/{account}/password', [AccountsController::class, 'resetPassword'])->whereNumber('account')->name('accounts.password');
    Route::delete('accounts/{account}', [AccountsController::class, 'destroy'])->whereNumber('account')->name('accounts.destroy');
    Route::get('invitations/create', [InvitationsController::class, 'create'])->name('invitations.create');
    Route::post('invitations', [InvitationsController::class, 'store'])->name('invitations.store');
    Route::delete('invitations/{invitation}', [InvitationsController::class, 'withdraw'])->whereNumber('invitation')->name('invitations.withdraw');
    Route::post('invitations/{invitation}/send', [InvitationsController::class, 'sendAgain'])->whereNumber('invitation')->name('invitations.send');
    Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
    // The tenant's audit trail as a file (NFR-SEC-039, ADR-0103 item 10).
    Route::get('audit/export', [AuditController::class, 'export'])->name('audit.download');
    Route::get('parishes', [ParishesController::class, 'index'])->name('parishes.index');
    Route::post('parishes', [ParishesController::class, 'store'])->name('parishes.store');
    Route::patch('parishes/{parish}', [ParishesController::class, 'update'])->whereNumber('parish')->name('parishes.update');
    Route::put('parishes/{parish}/active', [ParishesController::class, 'activate'])->whereNumber('parish')->name('parishes.activate');
    Route::post('parishes/{parish}/move', [ParishesController::class, 'move'])->whereNumber('parish')->name('parishes.move');
    Route::post('regions', [ParishesController::class, 'storeRegion'])->name('regions.store');
    Route::patch('regions/{region}', [ParishesController::class, 'updateRegion'])->whereNumber('region')->name('regions.update');
    Route::put('regions/{region}/active', [ParishesController::class, 'activateRegion'])->whereNumber('region')->name('regions.activate');
    Route::post('regions/{region}/move', [ParishesController::class, 'moveRegion'])->whereNumber('region')->name('regions.move');
    Route::get('catalogs', [CatalogsController::class, 'index'])->name('catalogs.index');
    Route::post('roles', [CatalogsController::class, 'storeRole'])->name('roles.store');
    Route::patch('roles/{role}', [CatalogsController::class, 'updateRole'])->whereNumber('role')->name('roles.update');
    Route::put('roles/{role}/active', [CatalogsController::class, 'activateRole'])->whereNumber('role')->name('roles.activate');
    Route::post('roles/{role}/move', [CatalogsController::class, 'moveRole'])->whereNumber('role')->name('roles.move');
    Route::post('services', [CatalogsController::class, 'storeService'])->name('services.store');
    Route::patch('services/{service}', [CatalogsController::class, 'updateService'])->whereNumber('service')->name('services.update');
    Route::put('services/{service}/active', [CatalogsController::class, 'activateService'])->whereNumber('service')->name('services.activate');
    Route::post('services/{service}/move', [CatalogsController::class, 'moveService'])->whereNumber('service')->name('services.move');
    // Block reasons and rental statuses (ADR-0057 items 3 and 4).
    Route::post('block-reasons', [CatalogsController::class, 'storeBlockReason'])->name('block-reasons.store');
    Route::patch('block-reasons/{blockReason}', [CatalogsController::class, 'updateBlockReason'])->whereNumber('blockReason')->name('block-reasons.update');
    Route::put('block-reasons/{blockReason}/active', [CatalogsController::class, 'activateBlockReason'])->whereNumber('blockReason')->name('block-reasons.activate');
    Route::post('block-reasons/{blockReason}/move', [CatalogsController::class, 'moveBlockReason'])->whereNumber('blockReason')->name('block-reasons.move');
    Route::post('rental-statuses', [CatalogsController::class, 'storeRentalStatus'])->name('rental-statuses.store');
    Route::patch('rental-statuses/{rentalStatus}', [CatalogsController::class, 'updateRentalStatus'])->whereNumber('rentalStatus')->name('rental-statuses.update');
    Route::put('rental-statuses/{rentalStatus}/active', [CatalogsController::class, 'activateRentalStatus'])->whereNumber('rentalStatus')->name('rental-statuses.activate');
    Route::post('rental-statuses/{rentalStatus}/move', [CatalogsController::class, 'moveRentalStatus'])->whereNumber('rentalStatus')->name('rental-statuses.move');
    // Advertising channels (ADR-0098 item 4).
    Route::post('advertising-channels', [CatalogsController::class, 'storeAdvertisingChannel'])->name('advertising-channels.store');
    Route::patch('advertising-channels/{advertisingChannel}', [CatalogsController::class, 'updateAdvertisingChannel'])->whereNumber('advertisingChannel')->name('advertising-channels.update');
    Route::put('advertising-channels/{advertisingChannel}/active', [CatalogsController::class, 'activateAdvertisingChannel'])->whereNumber('advertisingChannel')->name('advertising-channels.activate');
    Route::post('advertising-channels/{advertisingChannel}/move', [CatalogsController::class, 'moveAdvertisingChannel'])->whereNumber('advertisingChannel')->name('advertising-channels.move');
    // Publication areas (ADR-0063).
    Route::get('publication-areas', [PublicationAreasController::class, 'index'])->name('publication-areas.index');
    Route::post('publication-areas', [PublicationAreasController::class, 'store'])->name('publication-areas.store');
    Route::patch('publication-areas/{area}', [PublicationAreasController::class, 'update'])->whereNumber('area')->name('publication-areas.update');
    Route::put('publication-areas/{area}/active', [PublicationAreasController::class, 'activate'])->whereNumber('area')->name('publication-areas.activate');
    Route::post('publication-areas/{area}/move', [PublicationAreasController::class, 'move'])->whereNumber('area')->name('publication-areas.move');
    // Print channels with their columns and dates (ADR-0098 items 1, 4, 5 and 7).
    Route::get('print-channels', [PrintChannelsController::class, 'index'])->name('print-channels.index');
    Route::post('print-channels', [PrintChannelsController::class, 'store'])->name('print-channels.store');
    Route::patch('print-channels/{channel}', [PrintChannelsController::class, 'update'])->whereNumber('channel')->name('print-channels.update');
    Route::put('print-channels/{channel}/active', [PrintChannelsController::class, 'activate'])->whereNumber('channel')->name('print-channels.activate');
    Route::post('print-channels/{channel}/move', [PrintChannelsController::class, 'move'])->whereNumber('channel')->name('print-channels.move');
    Route::put('print-channels/{channel}/columns', [PrintChannelsController::class, 'columns'])->whereNumber('channel')->name('print-channels.columns');
    Route::post('print-channels/{channel}/dates', [PrintChannelsController::class, 'storeDate'])->whereNumber('channel')->name('print-channels.dates.store');
    Route::patch('print-channels/{channel}/dates/{date}', [PrintChannelsController::class, 'updateDate'])->whereNumber(['channel', 'date'])->name('print-channels.dates.update');
    Route::delete('print-channels/{channel}/dates/{date}', [PrintChannelsController::class, 'destroyDate'])->whereNumber(['channel', 'date'])->name('print-channels.dates.destroy');
    // The criteria catalog and the list groups (ADR-0076).
    Route::get('criteria', [CriteriaController::class, 'index'])->name('criteria.index');
    Route::patch('criteria/{criterion}', [CriteriaController::class, 'update'])->whereNumber('criterion')->name('criteria.update');
    Route::put('criteria/{criterion}/active', [CriteriaController::class, 'activate'])->whereNumber('criterion')->name('criteria.activate');
    // The value colours of booking kinds, calendar days and colour rules (ADR-0088 item 5).
    Route::get('colours', [ColoursController::class, 'index'])->name('colours.index');
    Route::put('colours', [ColoursController::class, 'update'])->name('colours.update');
    Route::get('list-groups', [ListGroupsController::class, 'index'])->name('list-groups.index');
    Route::post('list-groups', [ListGroupsController::class, 'store'])->name('list-groups.store');
    Route::patch('list-groups/{group}', [ListGroupsController::class, 'update'])->whereNumber('group')->name('list-groups.update');
    Route::put('list-groups/{group}/active', [ListGroupsController::class, 'activate'])->whereNumber('group')->name('list-groups.activate');
    Route::post('list-groups/{group}/move', [ListGroupsController::class, 'move'])->whereNumber('group')->name('list-groups.move');
    // Public holidays and school holidays (ADR-0067 item 2).
    Route::get('holidays', [HolidaysController::class, 'index'])->name('holidays.index');
    Route::post('holidays', [HolidaysController::class, 'store'])->name('holidays.store');
    Route::patch('holidays/{holiday}', [HolidaysController::class, 'update'])->whereNumber('holiday')->name('holidays.update');
    Route::delete('holidays/{holiday}', [HolidaysController::class, 'destroy'])->whereNumber('holiday')->name('holidays.destroy');
    Route::get('settings', [RegionalSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [RegionalSettingsController::class, 'update'])->name('settings.update');
    Route::put('settings/name', [TenantNameController::class, 'update'])->name('settings.name');
    Route::put('settings/uploads', [UploadSettingsController::class, 'update'])->name('settings.uploads');
    // The period in which a resolved conflict is found (ADR-0069 item 6).
    Route::put('settings/conflicts', [ConflictSettingsController::class, 'update'])->name('settings.conflicts');
    Route::put('settings/publishing', [PublishingSettingsController::class, 'update'])->name('settings.publishing');
    Route::put('settings/home-slots', [PublishingSettingsController::class, 'slots'])->name('settings.home-slots');
    Route::put('settings/public-output', [PublishingSettingsController::class, 'output'])->name('settings.public-output');
    Route::put('settings/feeds', [FeedSettingsController::class, 'update'])->name('settings.feeds');
    Route::put('settings/exports', [ExportSettingsController::class, 'update'])->name('settings.export_rules');
    Route::put('settings/website', [PublishingSettingsController::class, 'website'])->name('settings.website');
    Route::post('settings/website/key', [PublishingSettingsController::class, 'key'])->name('settings.website-key');
    Route::put('settings/notices', [NoticeScheduleController::class, 'update'])->name('settings.notices');
    Route::put('settings/modules', [ModuleSettingsController::class, 'update'])->name('settings.modules');
    Route::put('settings/start-page', [DefaultStartPageController::class, 'update'])->name('settings.start-page');
    Route::delete('accounts/{account}/sessions', [AccountsController::class, 'endSessions'])->whereNumber('account')->name('accounts.sessions');
    Route::delete('accounts/{account}/tokens', [AccountsController::class, 'revokeTokens'])->whereNumber('account')->name('accounts.tokens');
});
