<?php

namespace Seatplus\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Seatplus\Auth\Models\User;
use Seatplus\Web\Models\Onboarding;
use Symfony\Component\HttpFoundation\Response;

class OnboardingMiddleware
{
    private ?User $user = null;

    public function handle(Request $request, Closure $next): Response
    {
        // if onboarding is disabled, skip middleware
        if (! config('web.config.ONBOARDING')) {
            return $next($request);
        }

        // The onboarding page itself applies, resolves names and completes the onboarding.
        if ($request->routeIs('onboarding') || ! $request->isMethod('GET') || $request->wantsJson()) {
            return $next($request);
        }

        $this->setUser($request);

        // if user has been created longer then an hour ago don't bother with onboarding
        if ($this->getUser()->created_at->diffInMinutes(now()) >= 60) {
            return $next($request);
        }

        // if user has completed onboarding don't bother with onboarding
        if (Onboarding::firstWhere('user_id', $this->getUser()->getAuthIdentifier())) {
            return $next($request);
        }

        $step = $request->session()->get('onboarding_step', 1);

        return to_route('onboarding', $step > 1 ? ['step' => $step] : []);
    }

    private function setUser(Request $request): void
    {
        $this->user = $request->user();
    }

    private function getUser(): User
    {
        return $this->user;
    }
}
