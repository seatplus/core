<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation;

class StructureAccess
{
    // Null means that the lookup did not answer the question, e.g. because of a rate limit.
    public ?bool $isGranted = null;
}
