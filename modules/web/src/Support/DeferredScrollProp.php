<?php

namespace Seatplus\Web\Support;

use Closure;
use Illuminate\Http\Request;
use Inertia\Rescuable;
use Inertia\ScrollProp;
use Inertia\Support\Header;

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

    // Only the next page of a list is added to it, otherwise two overlapping loads would double the rows.
    #[\Override]
    public function configureMergeIntent(?Request $request = null): static
    {
        $request ??= request();
        $this->merge = $request->hasHeader(Header::INFINITE_SCROLL_MERGE_INTENT);

        return parent::configureMergeIntent($request);
    }

    // Inertia rescues only plain deferred props, so one failing list would take down all others.
    public function shouldRescue(): bool
    {
        return true;
    }
}
