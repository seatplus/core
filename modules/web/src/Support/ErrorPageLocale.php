<?php

declare(strict_types=1);

namespace Seatplus\Web\Support;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Seatplus\Web\Http\Middleware\SetLocale;
use Symfony\Component\HttpFoundation\Response;

class ErrorPageLocale
{
    /** Errors can happen before SetLocale runs, and an unknown URL never gets to the web middleware. */
    public static function set(Request $request, int $status): void
    {
        // The error page must also open while the database is down.
        rescue(function () use ($request, $status): void {
            if ($status === 404 && ! $request->hasSession()) {
                self::readSession($request);
            }

            resolve(SetLocale::class)->apply($request);
        }, report: false);
    }

    /** The session is never saved, because a missing image would otherwise use up the flash messages of the next page. */
    private static function readSession(Request $request): void
    {
        $session = resolve('session')->driver();

        if (! $request->cookies->has($session->getName())) {
            return;
        }

        resolve(EncryptCookies::class)->handle($request, function (Request $request) use ($session): Response {
            $session->setId($request->cookies->get($session->getName()));
            $session->start();
            $request->setLaravelSession($session);

            return new Response;
        });
    }
}
