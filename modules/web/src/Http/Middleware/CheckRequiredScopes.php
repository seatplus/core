<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

namespace Seatplus\Web\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Seatplus\Auth\Http\Middleware\CheckRequiredScopes as CheckRequiredScopesMiddleware;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Web\Support\Translations;
use Symfony\Component\HttpFoundation\Response;

class CheckRequiredScopes extends CheckRequiredScopesMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('production')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    /**
     * @param  array<int, array{character: CharacterInfo, required_scopes: array<int, string>, missing_scopes: array<int, string>}>  $missing_character_scopes
     */
    protected function redirectTo(array $missing_character_scopes): Response
    {
        $missing_character = collect($missing_character_scopes)->map(function (array $missing) {
            $character = $missing['character'];

            return [
                'character_id' => $character->character_id,
                'name' => $character->name,
                // The corporation comes eager-loaded with the character (BuildScopesArrayService's
                // CHARACTER_RELATIONS), so re-finding it here was a query per non-compliant character.
                'corporation' => $character->corporation->name ?? __('Unknown Corporation'),
                'upgrade_url' => route('auth.eve.step_up', [
                    'character_id' => $character->character_id,
                    'add_scopes' => implode(',', $missing['missing_scopes']),
                ]),
            ];
        });

        return Inertia::render('Auth/MissingRequiredScopes', [
            'characters' => $missing_character,
            'pageTranslations' => Translations::gather(['web::missing_required_scopes']),
        ])->toResponse(request());
    }
}
