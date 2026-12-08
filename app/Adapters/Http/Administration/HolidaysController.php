<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDayProblem;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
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
 * The tenant's public holidays and school holidays for holders of administer tenant (FR-ADM-025,
 * ADR-0067 item 2): add one date or a span, change label, colour and parish, and remove. Every
 * change is audited by the Accounts module.
 */
final readonly class HolidaysController
{
    public function __construct(private CalendarDays $days, private Parishes $parishes) {}

    public function index(): Response
    {
        $parishes = [];
        foreach ($this->parishes->all() as $parish) {
            $parishes[$parish->id] = $parish;
        }

        return Inertia::render('admin/Holidays', [
            'holidays' => array_map(static fn (CalendarDay $day): array => [
                'id' => $day->id,
                'kind' => $day->kind->value,
                'day' => $day->day,
                'label' => $day->label,
                'colour' => $day->colour,
                'parish' => $day->parish,
                'parishName' => $day->parish === null ? null : ($parishes[$day->parish] ?? null)?->name,
            ], array_values(array_filter($this->days->all(), static fn (CalendarDay $day): bool => ! $day->kind->isPrintDate()))),
            'parishes' => array_values(array_map(static fn (ParishSummary $parish): array => ['id' => $parish->id, 'name' => $parish->name], $parishes)),
            'kinds' => array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::holidays()),
            'limits' => ['label' => CalendarDays::LABEL_LENGTH, 'days' => CalendarDays::SPAN_DAYS],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validate($request, [
            'kind' => ['required', 'string', Rule::enum(CalendarDayKind::class)],
            'from' => ['required', 'string'],
            'until' => ['nullable', 'string'],
        ] + self::VALUES);
        $kind = CalendarDayKind::from(self::text($input['kind']));
        // A print channel date is added on the page of its channel (ADR-0098 item 5).
        self::refuse($kind->isPrintDate() ? CalendarDayProblem::InvalidKind : null);
        $from = self::text($input['from']);
        $until = self::text($input['until'] ?? null);
        $added = $this->days->add(
            $kind,
            $from,
            $until === '' ? $from : $until,
            self::text($input['label']),
            self::optional($input['colour'] ?? null),
            self::parish($input['parish'] ?? null),
            SignedIn::account($request),
        );
        self::refuse($added instanceof CalendarDayProblem ? $added : null);

        $count = is_int($added) ? $added : 0;

        return $this->done(trans_choice('admin.holidays.added', $count, ['count' => $count]));
    }

    public function update(Request $request, int $holiday): RedirectResponse
    {
        $input = $this->validate($request, self::VALUES);
        $this->holiday($holiday);
        try {
            self::refuse($this->days->change($holiday, self::text($input['label']), self::optional($input['colour'] ?? null), self::parish($input['parish'] ?? null), SignedIn::account($request)));
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }

        return $this->done(self::shown('admin.holidays.saved'));
    }

    public function destroy(int $holiday): RedirectResponse
    {
        $this->holiday($holiday);
        try {
            $this->days->remove($holiday);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }

        return $this->done(self::shown('admin.holidays.removed'));
    }

    /** A print channel date is not reached here: it is maintained on its channel's page. */
    private function holiday(int $holiday): void
    {
        foreach ($this->days->all() as $day) {
            if ($day->id === $holiday && $day->kind->isPrintDate()) {
                throw new NotFoundHttpException;
            }
        }
    }

    private const array VALUES = [
        'label' => ['required', 'string'],
        'colour' => ['nullable', 'string'],
        'parish' => ['nullable', 'integer'],
    ];

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /** Turns a refusal into a validation error on its field (NFR-SEC-026 criterion 3). */
    private static function refuse(?CalendarDayProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem->field() => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.holidays.index');
    }

    private static function shown(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private static function parish(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
