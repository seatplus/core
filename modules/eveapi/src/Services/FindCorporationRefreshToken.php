<?php

declare(strict_types=1);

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

namespace Seatplus\Eveapi\Services;

use Illuminate\Database\Eloquent\Builder;
use Seatplus\Eveapi\Models\RefreshToken;

class FindCorporationRefreshToken
{
    public function __invoke(int $corporationId, string|array $scope, string|array $role): ?RefreshToken
    {
        $roles = is_string($role) ? [$role] : $role;

        return RefreshToken::with('corporation', 'character.roles')
            ->whereHas('corporation', fn (Builder $query) => $query->where('corporation_infos.corporation_id', $corporationId))
            ->withScope($scope)
            ->get()
            ->shuffle()
            ->first(fn (RefreshToken $token) => $this->tokenHasRoles($token, $roles));
    }

    private function tokenHasRoles(RefreshToken $token, array $roles): bool
    {
        if (empty($roles)) {
            return true;
        }

        return array_any($roles, fn (string $role) => $token->character?->roles?->hasRole('roles', $role));
    }
}
