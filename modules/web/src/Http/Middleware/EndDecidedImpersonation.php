<?php

namespace Seatplus\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Web\Services\ImpersonateService;
use Symfony\Component\HttpFoundation\Response;

class EndDecidedImpersonation
{
    public function __construct(
        private readonly ImpersonateService $impersonateService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $applicationId = $request->session()->get('impersonation_application');

        if ($applicationId === null || Application::query()->whereKey($applicationId)->where('status', 'open')->exists()) {
            return $next($request);
        }

        $this->impersonateService->stop();

        // The page the impersonation started from is the decided application, which is closed now.
        return to_route('recruitment.reviews')->with('warning', trans('web::recruitment.impersonation_ended'));
    }
}
