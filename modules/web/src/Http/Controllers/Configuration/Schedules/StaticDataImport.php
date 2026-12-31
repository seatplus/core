<?php

namespace Seatplus\Web\Http\Controllers\Configuration\Schedules;

use Illuminate\Http\RedirectResponse;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Web\Http\Controllers\Controller;

class StaticDataImport extends Controller
{
    public function __invoke(): RedirectResponse
    {
        SdeImportJob::dispatch();

        return back()->with('success', __('Import of the static data queued'));
    }
}
