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

namespace Seatplus\Web\Services;

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Cache;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;

class SearchService
{
    private const string SEARCH_SCOPE = 'esi-search.search_structures.v1';

    public function execute(EsiClient $esi, RefreshToken $token, array $categories, string $term): object
    {
        $response = $esi
            ->withToken(resolve(AccessTokenProvider::class)->get($token))
            ->invoke(
                method: 'get',
                path: '/characters/{character_id}/search/',
                pathValues: ['character_id' => $token->character_id],
                queryParams: [
                    'categories' => implode(',', $categories),
                    'search' => $term,
                ],
            );

        return $response->data;
    }

    public static function getTokenFromCurrentUser(): ?RefreshToken
    {
        $user_id = auth()->user()->getAuthIdentifier();
        $cache_key = "esi-search-character:{$user_id}";

        $tokens = RefreshToken::query()
            ->withScope(self::SEARCH_SCOPE)
            ->whereIn('character_id', CharacterUser::query()->where('user_id', $user_id)->select('character_id'));

        $token = $tokens->clone()->find(Cache::get($cache_key));

        if ($token !== null) {
            return $token;
        }

        $token = $tokens->first();

        if ($token !== null) {
            Cache::put($cache_key, $token->character_id, (int) CarbonInterval::hour()->totalSeconds);
        }

        return $token;
    }
}
