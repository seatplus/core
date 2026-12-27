<?php

namespace Seatplus\Web\Http\Actions\Shared;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Web\Http\Resources\CharacterInfoRessource;
use Seatplus\Web\Http\Resources\CorporationInfoRessource;
use Seatplus\Web\Services\GetAffiliatedIds;
use Seatplus\Web\Services\GetRecruitIdsService;

/**
 * Single source of truth for the entity-picker's affiliated character/corporation lists. Both the
 * standalone GetAffiliated{Characters,Corporations} JSON endpoints (still used by the recruitment
 * corporation list, the enlistment config and the character filter modal) and the lazily-resolved
 * `affiliatedEntities` Inertia shared prop (the slide-over picker, loaded via WhenVisible) delegate
 * here so the affiliation query + Resource shaping live in exactly one place.
 */
class GetAffiliatedEntitiesAction
{
    private const array RELATIONS = [
        Asset::class => 'assets',
        Contact::class => 'contacts',
        Contract::class => 'contracts',
        Mail::class => 'mails',
        Skill::class => 'skills',
        WalletJournal::class => 'walletJournals',
    ];

    public function __construct(
        private readonly GetAffiliatedIds $getAffiliatedIds,
    ) {}

    public function characters(string $permission, ?string $search = null): AnonymousResourceCollection
    {
        $relation = $this->relationOf($permission);

        if ($relation === null) {
            return CharacterInfoRessource::collection([]);
        }

        $ownedCharacterIds = auth()->user()->characters->pluck('character_id')->toArray();
        $recruitIds = GetRecruitIdsService::get();

        // The affiliated branch is composed as a subquery (never materialising the affiliated set);
        // the recruit + owned branches are already small bounded arrays.
        $affiliatedQuery = CharacterInfo::query()
            ->when($search, fn (Builder $query) => $query->where('character_infos.name', 'like', "%{$search}%"))
            ->orderBy('character_infos.name');
        $this->getAffiliatedIds->constrainToAffiliated($affiliatedQuery, 'character_id', $permission);

        $query = $affiliatedQuery
            ->union($this->characterInfoQuery($recruitIds, $search))
            ->union($this->characterInfoQuery($ownedCharacterIds, $search))
            ->distinct()
            ->with(['corporation', 'alliance'])
            ->has($relation)
            ->get();

        return CharacterInfoRessource::collection($query);
    }

    /**
     * @param  array<int, string>  $corporationRoles
     */
    public function corporations(string $permission, array $corporationRoles = [], ?string $search = null): AnonymousResourceCollection
    {
        $query = CorporationInfo::query()
            ->select('corporation_infos.*')
            ->when($search, fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
            ->with('alliance');
        $this->getAffiliatedIds->constrainToAffiliated($query, 'corporation_id', $permission, $corporationRoles);

        return CorporationInfoRessource::collection($query->get());
    }

    private function relationOf(string $permission): ?string
    {
        return array_find(
            self::RELATIONS,
            fn (string $relation, string $model): bool => config("eveapi.permissions.{$model}") === $permission,
        );
    }

    private function characterInfoQuery(array $ids, ?string $search = null): Builder
    {
        return CharacterInfo::query()
            ->whereIn('character_id', $ids)
            ->when($search, fn (Builder $query) => $query->where('character_infos.name', 'like', "%{$search}%"))
            ->orderBy('character_infos.name');
    }
}
