<?php

declare(strict_types=1);

namespace App\Adapters\Http\Notices;

use App\Modules\Communication\Contracts\ReleaseNote;
use App\Modules\Communication\Contracts\ReleaseNotes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The release notes of the product (FR-NTF-026 to FR-NTF-029, ADR-0096 item 14): newest first,
 * the new ones marked as text; opening the list counts as having seen them all. Their words are
 * translation keys, so they read in the user's language.
 */
final readonly class ReleaseNotesController
{
    public function __construct(private ReleaseNotes $notes) {}

    public function index(Request $request): Response
    {
        $account = self::account($request);
        $notes = array_map(self::shown(...), $this->notes->all($account));
        $this->notes->seen($account);

        return Inertia::render('release-notes/ReleaseNotes', ['notes' => $notes]);
    }

    public function show(Request $request, string $key): Response
    {
        $note = $this->notes->find($key, self::account($request)) ?? throw new NotFoundHttpException;

        return Inertia::render('release-notes/ReleaseNote', ['note' => [...self::shown($note), 'details' => __('release_notes.'.$note->key.'.details')]]);
    }

    /** @return array{key: string, date: string, title: string, summary: string, new: bool} */
    private static function shown(ReleaseNote $note): array
    {
        return [
            'key' => $note->key,
            'date' => $note->date,
            'title' => (string) __('release_notes.'.$note->key.'.title'),
            'summary' => (string) __('release_notes.'.$note->key.'.summary'),
            'new' => $note->new,
        ];
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : throw new NotFoundHttpException;
    }
}
