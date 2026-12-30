<?php

namespace Seatplus\Web\Support;

use Closure;
use Inertia\Rescuable;
use Inertia\ScrollProp;

/**
 * @template T
 *
 * @extends ScrollProp<T>
 */
class DeferredScrollProp extends ScrollProp implements Rescuable
{
    /** @param Closure(): T $value */
    public function __construct(Closure $value)
    {
        parent::__construct($value);

        $this->defer();
    }

    // Inertia rescues only plain deferred props, so one failing list would take down all others.
    public function shouldRescue(): bool
    {
        return true;
    }
}
