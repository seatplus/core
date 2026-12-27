<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\ResolveLocation\Finders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\RefreshToken;

trait FindsStructureToken
{
    /**
     * @param  Collection<int, LocationRefreshToken>  $tracings
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  ...$characterIds
     */
    private function findStructureToken(Collection $tracings, Builder ...$characterIds): ?RefreshToken
    {
        return $this->untriedStructureTokens($tracings)
            ->where(function (Builder $query) use ($characterIds): void {
                foreach ($characterIds as $ids) {
                    $query->orWhereIn('character_id', $ids);
                }
            })
            ->first();
    }

    /**
     * @param  Collection<int, LocationRefreshToken>  $tracings
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $corporationIds
     */
    private function findDirectorToken(Collection $tracings, Builder $corporationIds): ?RefreshToken
    {
        return $this->untriedStructureTokens($tracings)
            ->whereHas('corporation', fn (Builder $query) => $query->whereIn('corporation_infos.corporation_id', $corporationIds))
            ->whereHas('character.roles', fn (Builder $query) => $query->withRole('roles', 'Director'))
            ->first();
    }

    /**
     * @param  Collection<int, LocationRefreshToken>  $tracings
     * @return Builder<RefreshToken>
     */
    private function untriedStructureTokens(Collection $tracings): Builder
    {
        return RefreshToken::query()
            // The resolver reads the name of the character.
            ->whereHas('character')
            ->whereNotIn('character_id', $tracings->pluck('character_id'))
            ->withScope('esi-universe.read_structures.v1')
            ->inRandomOrder();
    }
}
