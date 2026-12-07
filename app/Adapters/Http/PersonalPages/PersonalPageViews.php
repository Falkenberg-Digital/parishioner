<?php

declare(strict_types=1);

namespace App\Adapters\Http\PersonalPages;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Lists\Contracts\PersonalPageAddress;
use App\Modules\People\Contracts\People;

/**
 * The address of a personal page as the pages that look after it show it (ADR-0084 items 2 to 6):
 * who it is for, who issued it, until when it works; the address itself only when it was just issued.
 */
final readonly class PersonalPageViews
{
    public function __construct(private People $people, private Accounts $accounts, private AccessTokens $tokens) {}

    /**
     * @param  list<PersonalPageAddress>  $addresses
     * @return list<array<string, mixed>>
     */
    public function addresses(array $addresses): array
    {
        $issuers = [];
        foreach ($addresses as $address) {
            $issuers[$address->issuer] ??= $this->accounts->find($address->issuer)?->personId;
        }
        $names = $this->people->names(array_values(array_unique([
            ...array_map(static fn (PersonalPageAddress $address): int => $address->person, $addresses),
            ...array_values(array_filter($issuers, is_int(...))),
        ])));

        return array_map(static fn (PersonalPageAddress $address): array => [
            'person' => $address->person,
            'name' => ($names[$address->person] ?? null)?->display(),
            'issuer' => ($names[$issuers[$address->issuer] ?? 0] ?? null)?->display(),
            'issuedAt' => $address->issuedAt,
            'expiresAt' => $address->expiresAt,
            'lastUsedAt' => $address->lastUsedAt,
            'works' => $address->works,
        ], $addresses);
    }

    /** @return ?array<string, mixed> */
    public function address(?PersonalPageAddress $address): ?array
    {
        return $address === null ? null : $this->addresses([$address])[0];
    }

    /**
     * The address that was just issued, to be shown this once.
     *
     * @return array{url: string, expiresAt: int}
     */
    public static function issued(IssuedToken $issued): array
    {
        return ['url' => route('personal.show', ['token' => $issued->value]), 'expiresAt' => $issued->expiresAt];
    }

    /** The days an address issued now works (ADR-0084 item 5). */
    public function days(): int
    {
        return $this->tokens->personalPageDays();
    }
}
