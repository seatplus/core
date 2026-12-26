<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class EsiScopesChanged implements ShouldDispatchAfterCommit
{
    /** @param  list<string>  $gainedScopes */
    public function __construct(
        public readonly int $characterId,
        public readonly array $gainedScopes,
    ) {}
}
