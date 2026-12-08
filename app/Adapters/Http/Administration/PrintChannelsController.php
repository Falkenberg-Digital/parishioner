<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\Lists\CriteriaForm;
use App\Adapters\Http\Lists\ListPresentation;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDayProblem;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tenant's print channels for holders of administer tenant (FR-ADM-026, FR-PUB-052 to
 * FR-PUB-055, ADR-0098 items 1, 4, 5 and 7): add, rename, reorder, deactivate and reactivate a
 * channel, choose the columns its lists show, and maintain its dates. Scheduling audits the channels,
 * Accounts the dates and Lists the columns.
 */
final readonly class PrintChannelsController
{
    public function __construct(
        private BookingCatalogs $catalogs,
        private CatalogForms $forms,
        private CalendarDays $days,
        private PrintChannelColumns $columns,
        private CriteriaForm $criteria,
        private ListPresentation $presentation,
        private Regional $regional,
    ) {}

    public function index(): Response
    {
        $dates = [];
        foreach ($this->days->all() as $day) {
            if ($day->printChannel !== null) {
                $dates[$day->printChannel][] = self::date($day);
            }
        }
        $channels = [];
        foreach ($this->forms->entries(CatalogKind::PrintChannel) as $row) {
            $id = is_int($row['id']) ? $row['id'] : 0;
            $channels[] = $row + ['columns' => $this->columns->of($id), 'dates' => $dates[$id] ?? []];
        }

        return Inertia::render('admin/PrintChannels', [
            'channels' => $channels,
            'columnChoices' => array_map(static fn (array $column): array => ['name' => $column['name'], 'label' => $column['label']], $this->presentation->offered($this->criteria->entries())),
            'kinds' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::printDates()),
            'limits' => ['name' => BookingCatalogs::NAME_LENGTH, 'label' => CalendarDays::LABEL_LENGTH, 'days' => CalendarDays::SPAN_DAYS],
            'locales' => $this->regional->current()->enabled,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $added = $this->catalogs->addEntry(CatalogKind::PrintChannel, self::text($input['name']));
        self::refuse($added instanceof CatalogProblem ? $added : null);
        if (is_int($added)) {
            $this->forms->translate($request, CatalogKind::PrintChannel, $added, []);
        }

        return $this->done('catalogs.added');
    }

    public function update(Request $request, int $channel): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $before = $this->forms->stored(CatalogKind::PrintChannel, $channel);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->forms->rename($request, CatalogKind::PrintChannel, $channel, self::text($input['name']))));
        $this->forms->translate($request, CatalogKind::PrintChannel, $channel, $before);

        return $this->done('catalogs.saved');
    }

    public function activate(Request $request, int $channel): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        self::refuse($this->found(fn (): ?CatalogProblem => $this->catalogs->setActive(CatalogKind::PrintChannel, $channel, (bool) $active)));

        return $this->done('catalogs.saved');
    }

    public function move(Request $request, int $channel): RedirectResponse
    {
        $step = $this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step'];
        $this->found(function () use ($channel, $step): null {
            $this->catalogs->move(CatalogKind::PrintChannel, $channel, is_numeric($step) && (int) $step === -1 ? -1 : 1);

            return null;
        });

        return to_route('admin.print-channels.index');
    }

    /** The column set of the channel's lists (FR-PUB-053); none sent takes it back. */
    public function columns(Request $request, int $channel): RedirectResponse
    {
        $this->channel($channel);
        $input = $this->validate($request, ['columns' => ['nullable', 'array'], 'columns.*' => ['string']]);
        $chosen = is_array($input['columns'] ?? null) ? array_values(array_filter($input['columns'], is_string(...))) : [];
        if (! $this->columns->set($channel, $chosen === [] ? null : $chosen)) {
            throw ValidationException::withMessages(['columns' => __('admin.print_channels.columns_invalid')]);
        }

        return $this->done('catalogs.saved');
    }

    /** Adds dates of a kind to the channel, one date or a span (FR-PUB-055). */
    public function storeDate(Request $request, int $channel): RedirectResponse
    {
        $this->channel($channel);
        $input = $this->validate($request, [
            'kind' => ['required', 'string', Rule::in(array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::printDates()))],
            'from' => ['required', 'string'],
            'until' => ['nullable', 'string'],
        ] + self::DATE_VALUES);
        $from = self::text($input['from']);
        $until = self::text($input['until'] ?? null);
        $added = $this->days->add(
            CalendarDayKind::from(self::text($input['kind'])),
            $from,
            $until === '' ? $from : $until,
            self::text($input['label']),
            self::optional($input['colour'] ?? null),
            null,
            SignedIn::account($request),
            $channel,
        );
        self::refuseDate($added instanceof CalendarDayProblem ? $added : null);
        $count = is_int($added) ? $added : 0;
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('admin.print_channels.dates_added', $count, ['count' => $count])]);

        return to_route('admin.print-channels.index');
    }

    public function updateDate(Request $request, int $channel, int $date): RedirectResponse
    {
        $this->dateOf($channel, $date);
        $input = $this->validate($request, self::DATE_VALUES);
        self::refuseDate($this->days->change($date, self::text($input['label']), self::optional($input['colour'] ?? null), null, SignedIn::account($request)));

        return $this->done('catalogs.saved');
    }

    public function destroyDate(int $channel, int $date): RedirectResponse
    {
        $this->dateOf($channel, $date);
        $this->days->remove($date);

        return $this->done('admin.print_channels.date_removed');
    }

    private const array DATE_VALUES = [
        'label' => ['required', 'string'],
        'colour' => ['nullable', 'string'],
    ];

    /** @return array{id: int, kind: string, day: string, label: string, colour: ?string} */
    private static function date(CalendarDay $day): array
    {
        return ['id' => $day->id, 'kind' => $day->kind->value, 'day' => $day->day, 'label' => $day->label, 'colour' => $day->colour];
    }

    /** The channel, or not found. */
    private function channel(int $channel): CatalogEntry
    {
        foreach ($this->catalogs->entries(CatalogKind::PrintChannel) as $entry) {
            if ($entry->id === $channel) {
                return $entry;
            }
        }

        throw new NotFoundHttpException;
    }

    /** A date of the channel, or not found: a date of another channel or a holiday is not reached here. */
    private function dateOf(int $channel, int $date): void
    {
        $this->channel($channel);
        foreach ($this->days->all() as $day) {
            if ($day->id === $date && $day->printChannel === $channel) {
                return;
            }
        }

        throw new NotFoundHttpException;
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs a change of a channel; one that does not exist is not found.
     *
     * @param  callable(): ?CatalogProblem  $change
     */
    private function found(callable $change): ?CatalogProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    /** Turns a refusal into a validation error on the name (NFR-SEC-026 criterion 3). */
    private static function refuse(?CatalogProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages(['name' => __($problem->message())]);
        }
    }

    private static function refuseDate(?CalendarDayProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem->field() => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.print-channels.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
