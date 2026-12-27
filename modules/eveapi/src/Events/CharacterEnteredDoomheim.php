<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class CharacterEnteredDoomheim implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly int $characterId,
    ) {}
}
