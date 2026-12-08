<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * Where change notices go and what signs them (FR-PUB-060, INT-WEB-002, ADR-0100 item 12): an HTTPS
 * address of the tenant's website, kept with the settings, and a signing key made by the system and
 * shown once. The key is stored encrypted with the application key, apart from the audited settings,
 * so that no audit record holds it.
 */
final readonly class WebsiteEndpoint
{
    public const int ADDRESS_LENGTH = 500;

    private const string ADDRESS_KEY = 'public.website_address';

    private const string TABLE = 'website_keys';

    public function __construct(
        private TenantSettings $settings,
        private DatabaseManager $databases,
        private StringEncrypter $encrypter,
        private Clock $clock,
        private AuditTrail $audit,
    ) {}

    public function address(): ?string
    {
        $value = $this->settings->get(self::ADDRESS_KEY);

        return $value === null || $value === '' ? null : $value;
    }

    /** Saves the address, or empties it with null; false when it is not an HTTPS address. */
    public function setAddress(?string $address): bool
    {
        $address = $address === null ? '' : trim($address);
        if ($address !== '' && ! self::valid($address)) {
            return false;
        }
        $this->settings->put(self::ADDRESS_KEY, $address);

        return true;
    }

    /** Makes a new signing key, which replaces the previous one, and returns it for showing once. */
    public function newKey(?int $account): string
    {
        $key = bin2hex(random_bytes(32));
        $this->db()->transaction(function () use ($key, $account): void {
            $this->db()->table(self::TABLE)->delete();
            $this->db()->table(self::TABLE)->insert(['sealed' => $this->encrypter->encryptString($key), 'created_by' => $account, 'created_at' => $this->clock->now()]);
            $this->audit->record('website.key_created', 'website_key', null);
        });

        return $key;
    }

    public function key(): ?string
    {
        $sealed = $this->db()->table(self::TABLE)->value('sealed');

        return is_string($sealed) ? $this->encrypter->decryptString($sealed) : null;
    }

    /** When the current key was made, if there is one. */
    public function keyCreatedAt(): ?string
    {
        $at = $this->db()->table(self::TABLE)->value('created_at');

        return is_string($at) ? $at : null;
    }

    /** Notices go out only with both an address and a key. */
    public function ready(): bool
    {
        return $this->address() !== null && $this->db()->table(self::TABLE)->exists();
    }

    public static function valid(string $address): bool
    {
        $parts = parse_url($address);

        return strlen($address) <= self::ADDRESS_LENGTH && is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment']);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
