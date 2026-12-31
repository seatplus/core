<?php

namespace Seatplus\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefuseSsoWhileImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('auth.eve', 'auth.eve.*') || ! $request->session()->has('impersonation_origin')) {
            return $next($request);
        }

        // The login would link the character to the impersonated user, which outlives the impersonation.
        return to_route('home')->with('error', trans('web::auth.sso_while_impersonating'));
    }
}
