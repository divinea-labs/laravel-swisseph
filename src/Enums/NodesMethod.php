<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

/** How swe_nod_aps computes the nodes and apsides of a body (Section::NODES); values are the SE_NODBIT_* bits. */
enum NodesMethod: int
{
    /** Mean elements (for the Moon and the planets Mercury to Neptune; osculating beyond). */
    case MEAN = 1;

    /** Osculating elements: the orbit through the body's position and velocity at the instant. */
    case OSCULATING = 2;

    /** Osculating elements of the motion about the solar system barycentre (outer planets). */
    case OSCULATING_BARYCENTRIC = 4;
}
