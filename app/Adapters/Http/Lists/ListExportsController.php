<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\SignedIn;
use App\Adapters\Http\TableFiles;
use App\Modules\Accounts\Contracts\ExportProfile;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Lists\Contracts\SavedLists;
use App\Platform\Export\ExportFile;
use App\Platform\Export\ExportFiles;
use App\Platform\Export\ExportSettings;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Outbox\Outbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * File exports of a saved list and the account's exports made in the background (INT-EXP-001 to
 * INT-EXP-005, INT-EXP-009 to INT-EXP-015, INT-EXP-019 to INT-EXP-022, FR-LST-061, ADR-0103): the
 * form, the file at once up to 2,000 rows, a background request above, the refusal above the cap,
 * and the list of files with their period.
 */
final readonly class ListExportsController
{
    public function __construct(
        private ListReaders $readers,
        private SavedLists $lists,
        private ListExport $export,
        private ListExportWriter $writer,
        private ExportSettings $settings,
        private ExportFiles $files,
        private Outbox $outbox,
        private ExportProfiles $profiles,
    ) {}

    public function create(Request $request, int $list): Response
    {
        $reader = $this->readers->of($request);
        $found = $this->lists->find($reader, $list);
        if ($found === null || $found->definition === null) {
            throw new NotFoundHttpException;
        }

        return Inertia::render('lists/Export', [
            'list' => ['id' => $found->id, 'name' => $found->name],
            'view' => $this->view($request),
            'formats' => ExportRequest::FORMATS,
            'papers' => array_keys(PdfDocument::FORMATS),
            'containments' => ExportRequest::CONTAINMENTS,
            'limits' => ['cap' => $this->settings->cap(), 'atOnce' => ExportSettings::AT_ONCE, 'days' => $this->settings->days(), 'title' => ExportRequest::TITLE_LENGTH, 'remark' => ExportRequest::REMARK_LENGTH],
            // The profiles with file options fill the form; the default one at first (ADR-0103 item 11).
            'profiles' => array_values(array_map(
                static fn (ExportProfile $profile): array => ['id' => $profile->id, 'name' => $profile->name, 'isDefault' => $profile->isDefault, 'file' => $profile->file],
                array_filter($this->profiles->of(SignedIn::account($request)), static fn (ExportProfile $profile): bool => $profile->file !== []),
            )),
        ]);
    }

    public function store(Request $request, int $list): RedirectResponse|BinaryFileResponse
    {
        $reader = $this->readers->of($request);
        $found = $this->lists->find($reader, $list);
        if ($found === null) {
            throw new NotFoundHttpException;
        }
        $view = $this->view($request);
        $form = ExportRequest::read($request->except('view'));
        $plan = $this->export->plan($found, $reader, ViewState::read($view, false), $form) ?? throw new NotFoundHttpException;
        if ($plan->limit === 0) {
            throw ValidationException::withMessages(['containment' => __('exports.empty')]);
        }
        $cap = $this->settings->cap();
        if ($plan->limit > $cap) {
            // The refusal names the cap and what the request needs (INT-EXP-021 criterion 1).
            throw ValidationException::withMessages(['containment' => __('exports.over_cap', ['cap' => $cap, 'rows' => $plan->limit])]);
        }
        if ($plan->limit > ExportSettings::AT_ONCE) {
            $file = $this->files->queue($reader->account, 'list', $found->name ?? '', $form->format);
            $this->outbox->add(ProduceListExport::KEY.':'.$file, ProduceListExport::class, [
                'file' => $file, 'account' => $reader->account, 'list' => $found->id, 'view' => $view, 'request' => $form->toArray(),
            ]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('exports.queued', ['days' => $this->settings->days()])]);

            return to_route('exports.index');
        }
        $written = $this->writer->write($found, $plan, $reader, $form);

        return TableFiles::download($written->path, $written->name, $written->contentType);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('exports/Exports', [
            'files' => array_map(static fn (ExportFile $file): array => [
                'id' => $file->id,
                'title' => $file->title,
                'format' => $file->format,
                'state' => $file->state,
                'name' => $file->fileName,
                'rows' => $file->rows,
                'bytes' => $file->bytes,
                'created' => $file->createdAt->getTimestamp(),
                'expires' => $file->expiresAt->getTimestamp(),
                'downloaded' => $file->downloadedAt?->getTimestamp(),
            ], $this->files->of(SignedIn::account($request))),
            'days' => $this->settings->days(),
        ]);
    }

    public function show(Request $request, int $file): StreamedResponse
    {
        $account = SignedIn::account($request);
        $found = $this->files->find($account, $file);
        $stream = $found === null ? null : $this->files->open($account, $file);
        if ($found === null || $stream === null) {
            throw new NotFoundHttpException;
        }

        return new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $found->contentType ?? 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $found->fileName ?? 'export'),
            'Content-Length' => (string) $found->bytes,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, int $file): RedirectResponse
    {
        if ($this->files->delete(SignedIn::account($request), $file)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('exports.deleted')]);
        }

        return to_route('exports.index');
    }

    /**
     * The state of the result view the export starts from, as its address wrote it.
     *
     * @return array<string, string>
     */
    private function view(Request $request): array
    {
        $given = $request->input('view', $request->query());
        if (! is_array($given)) {
            throw new BadRequestHttpException;
        }
        $view = [];
        foreach (ViewState::KEYS as $key) {
            if (is_string($given[$key] ?? null) && $given[$key] !== '') {
                $view[$key] = $given[$key];
            }
        }
        // Reading it refuses what an address could not hold.
        ViewState::read($view, false);

        return $view;
    }
}
