<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use Carbon\Carbon;
use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\OccultationScope;
use DivineaLabs\Swisseph\Enums\OccultationType;
use DivineaLabs\Swisseph\Enums\OccultationVisibility;
use Spatie\LaravelData\Data;

/**
 * One occultation event (a star/planet occulted by the Moon).
 *
 * `centrality`, `coreShadowKm` and `location` (the place of maximum) are global-only (null for local).
 * `duration` (seconds): locally how long the body stays covered (0 when it is only grazed);
 * globally the same at the place of maximum for a central occultation, null otherwise.
 * `visibility` is local-only: the daylight remark, null when the event is at night.
 */
class OccultationEventData extends Data
{
    public function __construct(
        public readonly OccultationType $type,
        public readonly ?Centrality $centrality,
        public readonly OccultationScope $scope,
        public readonly Carbon $maxAt,
        public readonly float $julianDay,
        public readonly float $deltaT,
        public readonly float $magnitude,
        public readonly ?float $coreShadowKm,
        public readonly OccultationContacts $contacts,
        public readonly ?OccultationLocation $location,
        public readonly ?float $duration,
        /** Local only, not for the Sun: when daylight hides part of the occultation; null = at night, and for global events. */
        public readonly ?OccultationVisibility $visibility = null,
    ) {}

    public function isLocal(): bool
    {
        return $this->scope === OccultationScope::LOCAL;
    }

    public function isTotal(): bool
    {
        return $this->type === OccultationType::TOTAL;
    }
}
