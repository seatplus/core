<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Exceptions;

use Exception;
use Throwable;

class InvalidRefreshTokenException extends Exception
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public readonly ?string $rejectedCiphertext = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
