<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Audit;

use App\Platform\Audit\AuditChannel;

/**
 * Who acts and from where, for the records of this process (ADR-0035 item 1). A web request sets
 * its address, an operator command names its operator, the drain marks its work; anything else in
 * the console acts as `system`.
 */
final class AuditContext
{
    public const string SYSTEM = 'system';

    private AuditChannel $channel = AuditChannel::Console;

    private ?string $label = self::SYSTEM;

    private ?string $address = null;

    public function web(?string $address): void
    {
        [$this->channel, $this->label, $this->address] = [AuditChannel::Web, null, $address];
    }

    public function operator(string $name): void
    {
        [$this->channel, $this->label, $this->address] = [AuditChannel::Console, $name, null];
    }

    public function drain(): void
    {
        [$this->channel, $this->label, $this->address] = [AuditChannel::Drain, self::SYSTEM, null];
    }

    public function channel(): AuditChannel
    {
        return $this->channel;
    }

    /** The operator's name or `system`; null on the web, where the signed-in account acts. */
    public function label(): ?string
    {
        return $this->label;
    }

    public function address(): ?string
    {
        return $this->address;
    }
}
