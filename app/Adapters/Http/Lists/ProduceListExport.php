<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedLists;
use App\Platform\Export\ExportFiles;
use App\Platform\Localisation\Regional;
use App\Platform\Outbox\MessageHandler;

/**
 * Makes a large list export in the background (INT-EXP-020, NFR-PERF-014, ADR-0103 item 6): as its
 * account would read the list now, in the account's language, into the tenant's export files. An
 * account that is no longer active, or a list it can no longer read, ends the request as failed.
 */
final readonly class ProduceListExport implements MessageHandler
{
    public const string KEY = 'exports.list';

    public function __construct(
        private ExportFiles $files,
        private Accounts $accounts,
        private Permissions $permissions,
        private SavedLists $lists,
        private ListExport $export,
        private ListExportWriter $writer,
        private Regional $regional,
    ) {}

    public function handle(string $key, array $payload): void
    {
        $id = is_int($payload['file'] ?? null) ? $payload['file'] : 0;
        $account = $this->accounts->find(is_int($payload['account'] ?? null) ? $payload['account'] : 0);
        $reader = $account === null || $account->status !== AccountStatus::Active ? null
            : new ListReader($account->id, $account->personId, $this->permissions->allows($account->id, Permission::AdministerTenant));
        $list = $reader === null ? null : $this->lists->find($reader, is_int($payload['list'] ?? null) ? $payload['list'] : 0);
        $query = is_array($payload['view'] ?? null) ? $payload['view'] : [];
        $form = is_array($payload['request'] ?? null) ? $payload['request'] : [];
        if ($reader === null || $list === null) {
            $this->files->fail($id);

            return;
        }
        $enabled = $this->regional->current()->enabled;
        $previous = app()->getLocale();
        app()->setLocale(is_string($account->language) && in_array($account->language, $enabled, true) ? $account->language : ($enabled[0] ?? 'en'));
        try {
            $request = ExportRequest::read($form);
            $plan = $this->export->plan($list, $reader, ViewState::read($query, false), $request);
            if ($plan === null) {
                $this->files->fail($id);

                return;
            }
            $written = $this->writer->write($list, $plan, $reader, $request);
            try {
                $this->files->complete($id, $written->path, $written->name, $written->contentType, $written->rows);
            } finally {
                @unlink($written->path);
            }
        } finally {
            app()->setLocale($previous);
        }
    }
}
