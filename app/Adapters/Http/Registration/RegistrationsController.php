<?php

declare(strict_types=1);

namespace App\Adapters\Http\Registration;

use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Registration\Contracts\RegistrationDraft;
use App\Modules\Registration\Contracts\RegistrationEntry;
use App\Modules\Registration\Contracts\RegistrationProblem;
use App\Modules\Registration\Contracts\Registrations;
use App\Modules\Registration\Contracts\RegistrationStatus;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use IntlDateFormatter;

/**
 * The registration requests of an event (FR-REG-007 to FR-REG-012, ADR-0104 items 5 to 7): listed
 * oldest first with a count per status, recorded and given a status by an account that may edit the
 * booking or by its registration contact. The contact details reach only the readers the module lets
 * read them.
 */
final readonly class RegistrationsController
{
    public function __construct(private Registrations $registrations, private Bookings $bookings, private People $people, private Regional $regional) {}

    public function index(Request $request, int $booking): Response
    {
        $list = $this->registrations->of($booking, self::account($request));
        $record = $this->bookings->find($booking);
        if ($list === null || $record === null) {
            abort(404);
        }
        $names = $this->people->names(array_values(array_unique(array_filter(array_map(static fn (RegistrationEntry $entry): ?int => $entry->person, $list->entries), is_int(...)))));

        return Inertia::render('bookings/Registrations', [
            'booking' => ['id' => $booking, 'title' => $record->title, 'start' => $record->startsAt->getTimestamp()],
            'deadline' => $list->deadline?->getTimestamp(),
            'contact' => $list->contact === null ? null : $this->people->displayName($list->contact),
            'entries' => array_map(static fn (RegistrationEntry $entry): array => [
                'id' => $entry->id,
                'name' => $entry->contactName,
                'person' => $entry->person === null ? null : ($names[$entry->person] ?? null)?->display(),
                'email' => $entry->contactEmail,
                'phone' => $entry->contactPhone,
                'status' => $entry->status->value,
                'recordedAt' => $entry->recordedAt->getTimestamp(),
            ], $list->entries),
            'counts' => $list->counts,
            'statuses' => array_map(static fn (RegistrationStatus $status): string => $status->value, RegistrationStatus::cases()),
            'mayRecord' => $list->mayRecord,
            'mayChange' => $list->mayChange,
            'readsContacts' => $list->readsContacts,
            'people' => $list->mayRecord ? $this->selectable() : [],
            'limits' => ['name' => Registrations::NAME_LENGTH, 'email' => Registrations::EMAIL_LENGTH, 'phone' => Registrations::PHONE_LENGTH],
        ]);
    }

    public function store(Request $request, int $booking): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'contact_name' => ['nullable', 'string'],
            'contact_email' => ['nullable', 'string'],
            'contact_phone' => ['nullable', 'string'],
            'person' => ['nullable', 'integer'],
        ])->validate();
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        $result = $this->registrations->record($booking, new RegistrationDraft(
            $text($input['contact_name'] ?? null),
            $text($input['contact_email'] ?? null),
            $text($input['contact_phone'] ?? null),
            is_numeric($input['person'] ?? null) ? (int) $input['person'] : null,
        ), self::account($request));
        if ($result === RegistrationProblem::DeadlinePassed) {
            // The refusal names the deadline (FR-REG-010 criterion 1).
            $deadline = $this->bookings->find($booking)?->registrationDeadline;
            $formatter = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, $this->regional->current()->timeZone);
            throw ValidationException::withMessages(['registration' => __('registrations.problem.deadline_passed', ['deadline' => $deadline === null ? '' : (string) $formatter->format($deadline)])]);
        }
        if ($result instanceof RegistrationProblem) {
            throw self::refused($result);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('registrations.recorded')]);

        return to_route('registrations.index', ['booking' => $booking]);
    }

    public function status(Request $request, int $entry): RedirectResponse
    {
        $input = Validator::make($request->all(), ['status' => ['required', Rule::enum(RegistrationStatus::class)]])->validate();
        $problem = $this->registrations->changeStatus($entry, RegistrationStatus::from(is_string($input['status']) ? $input['status'] : ''), self::account($request));
        if ($problem !== null) {
            throw self::refused($problem);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('registrations.status_changed')]);

        return back();
    }

    /** @return list<array{id: int, name: string}> the people a request may name */
    private function selectable(): array
    {
        $people = $this->people->selectable();

        return array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($people), array_values($people));
    }

    private static function refused(RegistrationProblem $problem): ValidationException
    {
        if ($problem === RegistrationProblem::Unavailable) {
            abort(404);
        }
        if ($problem === RegistrationProblem::NotPermitted) {
            abort(403);
        }

        return ValidationException::withMessages([$problem->field() => __('registrations.problem.'.$problem->value)]);
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }
}
