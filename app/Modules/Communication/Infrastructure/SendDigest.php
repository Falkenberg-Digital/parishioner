<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Communication\Contracts\DeliveryState;
use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\NoticeWording;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Localisation\Messages;
use App\Platform\Localisation\Regional;
use App\Platform\Outbox\MessageHandler;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Time\Clock;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Mail;

/**
 * Mails one account's digest (FR-NTF-008 to FR-NTF-011, ADR-0096 item 8): its notices neither read
 * nor mailed, grouped by booking, in its language, to its digest address. It runs in the consumer's
 * transaction: the notices are marked mailed and the digest recorded only when the mail went.
 */
final readonly class SendDigest implements MessageHandler
{
    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private NoticePreferences $preferences,
        private NoticeWording $wording,
        private Accounts $accounts,
        private Regional $regional,
        private CurrentTenant $tenant,
        private TenantRegistry $registry,
    ) {}

    public function handle(string $key, array $payload): void
    {
        $id = is_int($payload['account'] ?? null) ? $payload['account'] : 0;
        $account = $this->accounts->find($id);
        $address = $this->preferences->digestAddress($id);
        if ($account === null || $account->status !== AccountStatus::Active || ! $this->preferences->of($id)->digest || $address === null) {
            return;
        }
        $db = $this->databases->connection();
        $rows = $db->table(NoticeTable::TABLE)->where('account_id', $id)->where('digest_state', DeliveryState::Pending->value)->whereNull('read_at')
            ->orderByDesc('changed_at')->orderByDesc('id')->get()->all();
        if ($rows === []) {
            return;
        }
        $notices = array_values(array_map(NoticeTable::read(...), $rows));
        // The account's language among the tenant's, else the tenant's first (NFR-I18N-016).
        $enabled = $this->regional->current()->enabled;
        $locale = in_array($account->language, $enabled, true) ? $account->language : ($enabled[0] ?? 'en');
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            $groups = $this->wording->grouped($notices, $id);
            $host = $this->registry->hosts($this->tenant->get())[0] ?? '';
            $scheme = parse_url(config()->string('app.url'), PHP_URL_SCHEME);
            $db->table(NoticeTable::TABLE)->whereIn('id', array_map(static fn ($notice): int => $notice->id, $notices))->update(['digest_state' => DeliveryState::Sent->value]);
            $db->table(NoticePreferenceTable::TABLE)->where('account_id', $id)->update(['last_digest_at' => $this->clock->now()]);
            Mail::to($address)->locale(Messages::catalogueFor($locale))->send(new DigestMail($groups, $host, (is_string($scheme) ? $scheme : 'https')."://{$host}/inbox", count($notices)));
        } finally {
            app()->setLocale($previous);
        }
    }
}
