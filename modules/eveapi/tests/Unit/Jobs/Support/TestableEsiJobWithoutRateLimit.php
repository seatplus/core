<?php

namespace Seatplus\Eveapi\Tests\Unit\Jobs\Support;

class TestableEsiJobWithoutRateLimit extends TestableEsiJob
{
    protected const string OPERATION_CLASS = OperationWithoutRateLimit::class;
}
