<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Accounts\Contracts\StartPage;
use App\Modules\Accounts\Contracts\StartPages;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadLimits;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Platform\Http\SecurityHeaders;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Publication\PublicAccess;
use App\Platform\Publication\WebsiteEndpoint;
use App\Platform\Tenancy\TenantNames;
use App\Platform\Time\Zones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's settings page for holders of administer tenant: its name (ADR-0041 item 1, saved by
 * TenantNameController), languages and regional formats (NFR-I18N-003, NFR-I18N-006, NFR-I18N-014,
 * ADR-0038 item 1), and the limits of uploads (saved by UploadSettingsController, ADR-0053). Every change is audited by the settings.
 */
final readonly class RegionalSettingsController
{
    public function __construct(private RegionalSettings $regional, private TenantName $name, private BookingDocuments $documents, private BookingConflicts $conflicts, private NoticeSchedule $notices, private StartPages $startPages, private WebPublication $publication, private NewsPosts $posts, private PublicAccess $access, private WebsiteEndpoint $endpoint, private WebsiteStatus $website, private FeedSettingsController $feeds, private ExportSettingsController $exports, private ModuleSettingsController $modules) {}

    public function edit(): Response
    {
        $current = $this->regional->current();
        $limits = $this->documents->limits();

        return Inertia::render('admin/Settings', [
            'name' => $this->name->current(),
            'nameLength' => TenantNames::LENGTH,
            'externalOrigins' => SecurityHeaders::externalOrigins(),
            'settings' => [
                'enabled' => $current->enabled,
                'region' => $current->region,
                'timeZone' => $current->timeZone,
                'dateOrder' => $current->dateOrder,
                'weekStart' => $current->weekStart,
            ],
            'languages' => RegionalSettings::shipped(),
            'zones' => Zones::all(),
            'dateOrders' => RegionalPreferences::DATE_ORDERS,
            'uploads' => [
                'types' => array_map(static fn (DocumentType $type): string => $type->value, $limits->types),
                'fileMegabytes' => $limits->fileMegabytes,
                'tenantMegabytes' => $limits->tenantMegabytes,
                'usedMegabytes' => round($this->documents->usedBytes() / UploadLimits::MEGABYTE, 1),
            ],
            'uploadTypes' => array_map(static fn (DocumentType $type): array => ['value' => $type->value, 'label' => strtoupper($type->extension())], DocumentType::cases()),
            'uploadRanges' => [
                'file' => [BookingDocuments::FILE_MEGABYTES_MIN, BookingDocuments::FILE_MEGABYTES_MAX],
                'tenant' => [BookingDocuments::TENANT_MEGABYTES_MIN, BookingDocuments::TENANT_MEGABYTES_MAX],
            ],
            'conflicts' => [
                'periodDays' => $this->conflicts->period(),
                'range' => [BookingConflicts::PERIOD_MIN, BookingConflicts::PERIOD_MAX],
            ],
            'publishing' => ['roomApproval' => $this->publication->requiresRoomApproval(), 'homeSlots' => $this->posts->slotCount(), 'minSlots' => NewsPosts::MIN_SLOTS, 'maxSlots' => NewsPosts::MAX_SLOTS],
            'publicOutput' => [
                'origins' => $this->access->origins(),
                'clientLimit' => $this->access->clientLimit(),
                'tenantLimit' => $this->access->tenantLimit(),
                'range' => [PublicAccess::LIMIT_MIN, PublicAccess::LIMIT_MAX],
                'maxOrigins' => PublicAccess::ORIGINS,
                'address' => url('/public/v1'),
            ],
            'feeds' => $this->feeds->props(),
            'exports' => $this->exports->props(),
            'modules' => $this->modules->props(),
            'website' => [
                'address' => $this->endpoint->address(),
                'hasKey' => $this->endpoint->keyCreatedAt() !== null,
                'records' => $this->website->records(),
            ],
            'notices' => [
                'digestTime' => $this->notices->digestTime(),
                'maxAge' => $this->notices->maxAge(),
                'maxAgeLimit' => NoticeSchedule::MAX_AGE,
            ],
            'startPage' => [
                'default' => $this->startPages->tenantDefault()->value,
                'choices' => array_map(static fn (StartPage $page): string => $page->value, StartPage::cases()),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'enabled' => ['present', 'array'],
            'enabled.*' => ['string', Rule::in(RegionalSettings::shipped())],
            'region' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'time_zone' => ['required', 'string', Rule::in(Zones::all())],
            'date_order' => ['required', 'string', Rule::in(RegionalPreferences::DATE_ORDERS)],
            'week_start' => ['required', 'integer', 'between:1,7'],
        ])->validate();
        $enabled = RegionalPreferences::enabledOf(implode(',', array_filter((array) $input['enabled'], is_string(...))), RegionalSettings::shipped());
        $this->regional->save([
            RegionalPreferences::ENABLED => implode(',', $enabled),
            RegionalPreferences::REGION => strtoupper(self::text($input['region'])),
            RegionalPreferences::ZONE => self::text($input['time_zone']),
            RegionalPreferences::DATE_ORDER => self::text($input['date_order']),
            RegionalPreferences::WEEK_START => is_numeric($input['week_start']) ? (string) (int) $input['week_start'] : '1',
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
