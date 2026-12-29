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

namespace Seatplus\Web\Services\Sidebar;

use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Collection;
use Seatplus\Auth\Models\User;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class SidebarEntries
{
    private const string ROUTE_CONTROL_GROUPS = 'acl.hub';

    private readonly SidebarPermissionChecker $permissionChecker;

    public function __construct(
        private ?User $user = null
    ) {
        $this->user ??= auth()->user();
        $this->permissionChecker = new SidebarPermissionChecker($this->user);
    }

    /** @return Collection<int, covariant array<string, mixed>> */
    public function getFilteredEntries(): Collection
    {
        return collect(resolve(Sidebar::class)->categories())->map(function (array $entries, string $category) {
            $availableEntries = $this->getAvailableEntries($entries);

            if (empty($availableEntries)) {
                return null;
            }

            return [
                'name' => ucfirst($category),
                'entries' => $availableEntries,
            ];
        })->filter()->values();
    }

    /**
     * @param  array<int, array<string, string>>  $entries
     * @return array<int, array<string, string>>
     */
    private function getAvailableEntries(array $entries): array
    {
        return collect($entries)
            ->filter($this->isAvailable(...))
            ->map($this->withUri(...))
            ->filter()
            ->toArray();
    }

    /** @param array<string, string> $entry */
    private function isAvailable(array $entry): bool
    {
        $permission = $entry['permission'] ?? null;
        $characterRole = $entry['character_role'] ?? null;

        if ($permission === null && $characterRole === null) {
            return true;
        }

        if ($this->permissionChecker->hasPermissionOrCorporationRole($permission ?? '', $characterRole ?? '')) {
            return true;
        }

        return $entry['route'] === self::ROUTE_CONTROL_GROUPS && $this->permissionChecker->isRoleModerator();
    }

    /**
     * @param  array<string, string>  $entry
     * @return array<string, string>|null
     */
    private function withUri(array $entry): ?array
    {
        try {
            return [...$entry, 'uri' => route($entry['route'])];
        } catch (RouteNotFoundException|UrlGenerationException $exception) {
            // One broken plugin must not take down every page.
            throw_unless(app()->isProduction(), $exception);
            report($exception);

            return null;
        }
    }
}
