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
        // A logout ends the impersonation together with the session.
        if (! $request->hasSession() || $request->routeIs('logout')) {
            return $next($request);
        }

        $applicationId = $request->session()->get('impersonation_application');

        if ($applicationId === null || Application::query()->whereKey($applicationId)->where('status', 'open')->exists()) {
            return $next($request);
        }

        // A background request can't show that the user has changed, so the next page ends the impersonation.
        abort_if($request->wantsJson() && ! $request->header('X-Inertia'), 403, trans('web::recruitment.impersonation_ended'));

        $this->impersonateService->stop();

        // The page the impersonation started from is the decided application, which is closed now.
        return to_route('recruitment.reviews')->with('warning', trans('web::recruitment.impersonation_ended'));
    }
}
