<?php

declare(strict_types=1);

namespace App\Adapters\Http\Notices;

use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\NoticeWording;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The message inbox of the signed-in account (FR-NTF-012 to FR-NTF-016, FR-NTF-020, FR-NTF-023,
 * ADR-0096 items 7 and 10): its notices grouped by booking, one notice read, deleted alone or with
 * the others of its booking, and the notices of the last days written again. Every action reaches
 * the account's own notices only; another account's notice is not found.
 */
final readonly class InboxController
{
    /** How many days back a user may have their notices written again (ADR-0096 item 10). */
    public const int REBUILD_DAYS = 30;

    public function __construct(private Notices $notices, private NoticeWording $wording) {}

    public function index(Request $request): Response
    {
        $account = self::account($request);

        return Inertia::render('inbox/Inbox', [
            'groups' => $this->wording->grouped($this->notices->inbox($account), $account),
            'unread' => $this->notices->unread($account),
            'rebuildDays' => self::REBUILD_DAYS,
        ]);
    }

    public function show(Request $request, int $notice): Response
    {
        $account = self::account($request);
        $found = $this->notices->find($notice, $account) ?? throw new NotFoundHttpException;
        $this->notices->markRead($notice, $account);
        $group = $this->wording->grouped([$found], $account)[0];

        return Inertia::render('inbox/Notice', [
            'booking' => $group['booking'],
            'title' => $group['title'],
            'notice' => [...$group['notices'][0], 'read' => true],
        ]);
    }

    public function destroy(Request $request, int $notice): RedirectResponse
    {
        if (! $this->notices->delete($notice, self::account($request))) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notices.deleted')]);

        return to_route('inbox.index');
    }

    public function destroyBooking(Request $request, int $booking): RedirectResponse
    {
        if ($this->notices->deleteBooking($booking, self::account($request)) === 0) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('notices.booking_deleted')]);

        return to_route('inbox.index');
    }

    public function rebuild(Request $request): RedirectResponse
    {
        $written = $this->notices->rebuild(self::account($request), self::REBUILD_DAYS);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('notices.rebuilt', $written, ['count' => $written])]);

        return to_route('inbox.index');
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : throw new NotFoundHttpException;
    }
}
