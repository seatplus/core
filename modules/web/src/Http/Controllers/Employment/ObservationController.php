<?php

namespace Seatplus\Web\Http\Controllers\Employment;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Web\Enums\WebPermission;
use Seatplus\Web\Http\Actions\Character\Asset\GetAssetContentsAction;
use Seatplus\Web\Http\Actions\Character\Asset\GetLocationTopLevelAssetsAction;
use Seatplus\Web\Http\Actions\Character\Contract\GetContractDetailsAction;
use Seatplus\Web\Http\Actions\Corporation\Recruitment\WatchlistArrayAction;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Http\Resources\AssetResource;
use Seatplus\Web\Http\Resources\EmploymentObservationResource;
use Seatplus\Web\Models\Employment\Employment;
use Seatplus\Web\Services\CharacterInspectionScrollProps;
use Seatplus\Web\Services\GetAffiliatedIds;
use Seatplus\Web\Support\Translations;

/**
 * Observation during employment: the evolution of Member Compliance. Lists a corporation's members
 * (registered users with a character in the corp) together with their SSO-scope compliance, their
 * last in-game activity (from corporation member tracking) and their employment lifecycle status.
 */
class ObservationController extends Controller
{
    public function index(): Response
    {
        /** @var User $user */
        $user = auth()->user();

        // Only corporations that (or whose alliance) have SSO scopes configured are observable — with no
        // scopes there is nothing to be compliant against, so an unconfigured corp (e.g. an old corp the
        // user merely has a character in) would just be noise.
        $corporations = CorporationInfo::query()
            // Group the has/orHas so the affiliation constraint below ANDs against the whole OR-pair,
            // not just the alliance arm (boolean precedence).
            ->where(fn (Builder $query) => $query->has('ssoScopes')->orHas('alliance.ssoScopes'))
            ->unless(
                $user->can(AuthPermission::Superuser->value),
                fn (Builder $query) => new GetAffiliatedIds($user)->constrainToAffiliated(
                    query: $query,
                    column: 'corporation_infos.corporation_id',
                    permissions: WebPermission::ViewMemberCompliance->value,
                    corporationRoles: 'director',
                ),
            )
            ->get(['name', 'corporation_id', 'ticker']);

        $corporationIds = $corporations->pluck('corporation_id')->map(fn (mixed $id): int => (int) $id);

        return Inertia::render('Employment/Index', [
            'corporations' => $corporations->map(fn (CorporationInfo $corporation) => [
                'corporation_id' => $corporation->corporation_id,
                'name' => $corporation->name,
                'ticker' => $corporation->ticker,
            ]),
            // Members keyed by corporation_id, deferred so the corporation cards render first. The
            // component filters them client-side — no per-corporation search endpoint needed.
            'members' => Inertia::defer(fn () => $corporationIds->mapWithKeys(fn (int $corporationId) => [
                $corporationId => $this->membersOf($corporationId),
            ])),
        ]);
    }

    /**
     * The corporation's members (registered users with a character in it) shaped for observation. The
     * index already restricts the corporation list to those the user may observe, so no re-check here.
     *
     * @return array<int, mixed>
     */
    private function membersOf(int $corporation_id): array
    {
        $users = User::query()
            ->whereHas('characters.corporation', fn (Builder $query) => $query->where('corporation_infos.corporation_id', $corporation_id))
            ->with([
                'mainCharacter',
                'characters' => fn (Relation $query) => $query->whereHas('corporation', fn (Builder $query) => $query->where('corporation_infos.corporation_id', $corporation_id)),
                'characters.corporation.ssoScopes',
                'characters.alliance.ssoScopes',
                'characters.refreshToken',
            ])
            ->get();

        $this->attachObservationData($users, $corporation_id);

        return EmploymentObservationResource::collection($users)->resolve();
    }

    /**
     * Inspect a single member: their characters (in this corporation) with the shared Asset / Wallet /
     * Contract tabs, fed the same scroll props as the character pages via CharacterInspectionScrollProps.
     */
    public function member(int $corporation_id, User $user, WatchlistArrayAction $watchlist, CharacterInspectionScrollProps $inspection): Response
    {
        $characterIds = $this->authorizedCharacterIds($corporation_id, $user);
        $user->loadMissing('mainCharacter');

        $watchlistArray = $watchlist->execute($corporation_id);

        return Inertia::render('Employment/Inspect', array_merge([
            'recruit' => $user,
            'watchlist' => $watchlistArray,
            'targetCorporation' => CorporationInfo::find($corporation_id),
            'pageTranslations' => Translations::gather(['web::wallet_journal']),
        ], $inspection->build($characterIds, request(), $watchlistArray)));
    }

    public function location(int $corporation_id, User $user, int $location_id, Request $request, GetLocationTopLevelAssetsAction $action): JsonResponse
    {
        return AssetResource::collection($action->execute($location_id, [
            ...$request->only(['types', 'groups', 'categories']),
            'character_ids' => $this->authorizedCharacterIds($corporation_id, $user),
        ]))->response();
    }

    public function item(int $corporation_id, User $user, int $item_id, GetAssetContentsAction $action): JsonResponse
    {
        return response()->json(AssetResource::collection($action->execute($this->authorizedCharacterIds($corporation_id, $user), $item_id))->resolve());
    }

    public function contract(int $corporation_id, User $user, int $contract_id, GetContractDetailsAction $action): JsonResponse
    {
        return response()->json($action->execute($this->authorizedCharacterIds($corporation_id, $user), $contract_id));
    }

    /**
     * Loads only the member's characters in this corporation onto the user.
     *
     * @return array<int, int>
     */
    private function authorizedCharacterIds(int $corporation_id, User $user): array
    {
        $this->authorizeCorporation($corporation_id);

        $user->loadMissing([
            'characters' => fn (Relation $query) => $query->whereHas('corporation', fn (Builder $query) => $query->where('corporation_infos.corporation_id', $corporation_id)),
        ]);

        $characterIds = $user->characters->pluck('character_id')->map(fn (mixed $id): int => (int) $id)->all();

        abort_if($characterIds === [] && ! auth()->user()?->can(AuthPermission::Superuser->value), 404);

        return $characterIds;
    }

    private function authorizeCorporation(int $corporation_id): void
    {
        /** @var User $user */
        $user = auth()->user();

        if ($user->can(AuthPermission::Superuser->value)) {
            return;
        }

        $mayObserve = new GetAffiliatedIds($user)->coversCorporation(
            corporationId: $corporation_id,
            permissions: WebPermission::ViewMemberCompliance->value,
            corporationRoles: 'director',
        );

        abort_unless($mayObserve, 403, 'You may not observe this corporation.');
    }

    /**
     * Pre-loads the corporation-scoped signals (last logon per character, employment status per user)
     * onto the models so the resource can read them without an N+1 per row.
     *
     * @param  Collection<int, User>  $users
     */
    private function attachObservationData(Collection $users, int $corporation_id): void
    {
        $characterIds = $users->flatMap(fn (User $user) => $user->characters->pluck('character_id'))->all();

        $lastLogonByCharacter = CorporationMemberTracking::query()
            ->where('corporation_id', $corporation_id)
            ->whereIn('character_id', $characterIds)
            ->pluck('logon_date', 'character_id');

        $statusByUser = Employment::query()
            ->where('corporation_id', $corporation_id)
            ->where('subject_type', User::class)
            ->whereIn('subject_id', $users->pluck('id'))
            ->pluck('status', 'subject_id');

        $users->each(function (User $user) use ($lastLogonByCharacter, $statusByUser, $corporation_id) {
            $user->setAttribute('observation_last_logon', $lastLogonByCharacter);
            $user->setAttribute('observation_status', $statusByUser->get($user->getKey()));
            $user->setAttribute('observation_corporation_id', $corporation_id);
        });
    }
}
