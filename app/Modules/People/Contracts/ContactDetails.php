<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The contact details of a person (FR-DIR-002): four phone numbers, each on its own, and the e-mail
 * addresses in the order entered. Given only to an account that may read them (FR-DIR-029,
 * NFR-PRIV-004).
 */
final readonly class ContactDetails
{
    /** @param list<string> $emails */
    public function __construct(
        public ?string $businessPhone = null,
        public ?string $privatePhone = null,
        public ?string $businessMobile = null,
        public ?string $privateMobile = null,
        public array $emails = [],
    ) {}

    /** @return array{businessPhone: string|null, privatePhone: string|null, businessMobile: string|null, privateMobile: string|null, emails: list<string>} */
    public function toArray(): array
    {
        return [
            'businessPhone' => $this->businessPhone,
            'privatePhone' => $this->privatePhone,
            'businessMobile' => $this->businessMobile,
            'privateMobile' => $this->privateMobile,
            'emails' => $this->emails,
        ];
    }
}
