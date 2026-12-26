<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

// Not reported, because a health check that polls every few seconds would flood the log.
class NotReady extends RuntimeException implements ShouldntReport {}
