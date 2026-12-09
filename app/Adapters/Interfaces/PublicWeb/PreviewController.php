<?php

declare(strict_types=1);

namespace App\Adapters\Interfaces\PublicWeb;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Platform\Publication\PublicIdentifiers;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The preview of a record's public representation for its editors (FR-PUB-050, INT-WEB-007,
 * ADR-0105 item 6). It writes the record through `PublishedFields`, the serializer of public output,
 * whatever its publication state, and changes nothing: no flag, no status, no notice. It lives behind
 * the sign-in, so public output never links to it.
 */
final readonly class PreviewController
{
    public function __construct(
        private Bookings $bookings,
        private NewsPosts $posts,
        private Permissions $permissions,
        private PublishedFields $fields,
        private PublishedRecords $records,
        private PublicIdentifiers $ids,
    ) {}

    /** A booking as public output would write it, for an account that may edit it (FR-PUB-050). */
    public function booking(Request $request, int $booking): Response
    {
        $record = $this->bookings->find($booking);
        if ($record === null || $record->deletedAt !== null) {
            throw new NotFoundHttpException;
        }
        if (! $this->bookings->access($record, self::account($request))->edit) {
            throw new AccessDeniedHttpException;
        }

        return Inertia::render('preview/Preview', [
            'kind' => 'booking',
            'record' => ['id' => $record->id, 'title' => $record->title],
            'fields' => $this->fields->booking($record),
        ]);
    }

    /** A post as public output would write it, for an account that manages news (INT-WEB-007). */
    public function post(Request $request, int $post): Response
    {
        $record = $this->posts->find($post) ?? throw new NotFoundHttpException;
        if (! $this->permissions->allows(self::account($request), Permission::ManageNews)) {
            throw new AccessDeniedHttpException;
        }
        $booking = $this->records->eventBooking($record);

        return Inertia::render('preview/Preview', [
            'kind' => 'post',
            'record' => ['id' => $record->id, 'title' => $record->title],
            'fields' => $this->fields->post($record, $booking === null ? null : $this->ids->of(PublishedFields::BOOKING, $booking->id)),
        ]);
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_int($id) ? $id : throw new AuthenticationException;
    }
}
