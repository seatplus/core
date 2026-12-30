<?php

namespace Seatplus\Eveapi\Tests\Unit\Jobs\Support;

use Seatplus\EsiSchema\Resources\Mail\GetCharactersCharacterIdMail;

/**
 * Concrete job whose OPERATION_CLASS carries a RATE_LIMIT_GROUP constant.
 * Used to verify rateLimitGroup() resolves the group from the operation class.
 */
class TestableEsiJobWithOperation extends TestableEsiJob
{
    protected const string OPERATION_CLASS = GetCharactersCharacterIdMail::class;
}
