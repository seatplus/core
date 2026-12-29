<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\RefreshToken;

interface FinderInterface
{
    /** @param Collection<int, LocationRefreshToken> $tracings */
    public function handle(int $locationId, Collection $tracings): ?RefreshToken;
}
