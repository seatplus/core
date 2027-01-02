<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalNoticesController
{
    public function __invoke(): Response
    {
        return Inertia::render('LegalNotices', [
            'libraries_url' => asset('build/licenses.txt'),
        ]);
    }
}
