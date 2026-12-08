<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\HolderIdentity;
use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\NoticeProblem;
use App\Modules\Communication\Contracts\NoticeSettings;
use App\Modules\Communication\Domain\NoticeRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The delivery settings of each account (FR-USR-013 to FR-USR-015, ADR-0096 item 6): in-app
 * notices on and the digest off until the account says otherwise.
 */
final readonly class NoticePreferenceTable implements NoticePreferences
{
    public const string TABLE = 'notice_preferences';

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private Accounts $accounts,
        private HolderIdentity $holders,
    ) {}

    public function of(int $account): NoticeSettings
    {
        $row = $this->db()->table(self::TABLE)->where('account_id', $account)->first(['in_app', 'digest', 'alternative_email']);
        if ($row === null) {
            return new NoticeSettings;
        }
        $fields = get_object_vars($row);

        return new NoticeSettings((bool) ($fields['in_app'] ?? true), (bool) ($fields['digest'] ?? false), is_string($fields['alternative_email'] ?? null) ? $fields['alternative_email'] : null);
    }

    public function save(int $account, NoticeSettings $settings): ?NoticeProblem
    {
        $address = $settings->alternativeEmail === null ? null : trim($settings->alternativeEmail);
        $address = $address === '' ? null : $address;
        if ($address !== null && ! NoticeRules::email($address)) {
            return NoticeProblem::InvalidEmail;
        }
        $before = $this->of($account);
        $values = ['in_app' => $settings->inApp, 'digest' => $settings->digest, 'alternative_email' => $address, 'updated_by' => $account, 'updated_at' => $this->clock->now()];
        $this->db()->transaction(function () use ($account, $values, $before, $settings, $address): void {
            $this->db()->table(self::TABLE)->upsert([['account_id' => $account, ...$values]], ['account_id'], array_keys($values));
            // The address is personal data: the trail says only whether one is set.
            $this->audit->record('notices.settings_saved', 'account', $account,
                ['in_app' => $before->inApp, 'digest' => $before->digest, 'alternative' => $before->alternativeEmail !== null],
                ['in_app' => $settings->inApp, 'digest' => $settings->digest, 'alternative' => $address !== null],
            );
        });

        return null;
    }

    public function digestAddress(int $account): ?string
    {
        $alternative = $this->of($account)->alternativeEmail;
        if ($alternative !== null) {
            return NoticeRules::email($alternative) ? $alternative : null;
        }
        $person = $this->accounts->find($account)?->personId;
        $primary = $person === null ? null : $this->holders->emailOf($person);

        return $primary !== null && NoticeRules::email($primary) ? $primary : null;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
