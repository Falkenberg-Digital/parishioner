<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Modules\Scheduling\Domain\PublicationRules;
use App\Platform\Infrastructure\Settings\TenantSettings;

/** The tenant's room-approval rule as a setting (audited by the settings) and the state it gives a booking (ADR-0098 items 9 and 10). */
final readonly class WebPublicationRule implements WebPublication
{
    private const string SETTING = 'publishing.room_approval_required';

    public function __construct(private TenantSettings $settings) {}

    public function requiresRoomApproval(): bool
    {
        return PublicationRules::required($this->settings->get(self::SETTING));
    }

    public function setRequiresRoomApproval(bool $required): void
    {
        $this->settings->put(self::SETTING, $required ? '1' : '0');
    }

    public function state(Booking $booking): WebPublicationState
    {
        return $this->states([$booking])[$booking->id];
    }

    public function states(array $bookings): array
    {
        $required = $this->requiresRoomApproval();
        $states = [];
        foreach ($bookings as $booking) {
            $states[$booking->id] = WebPublicationState::from(PublicationRules::state($booking->kind->value, $booking->status?->value, $booking->deletedAt !== null, $booking->publishWebsite, $booking->publicationAreas !== [], $booking->roomApproval->value, $required));
        }

        return $states;
    }
}
