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

namespace Seatplus\Web\Http\Controllers\Recruitment;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Response;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Web\Http\Actions\Character\Asset\GetAssetContentsAction;
use Seatplus\Web\Http\Actions\Character\Asset\GetLocationTopLevelAssetsAction;
use Seatplus\Web\Http\Actions\Character\Contract\GetContractDetailsAction;
use Seatplus\Web\Http\Actions\Corporation\Recruitment\WatchlistArrayAction;
use Seatplus\Web\Http\Actions\Recruitment\CreateApplicationLogEntryAction;
use Seatplus\Web\Http\Actions\Recruitment\DeleteCharacterApplicationAction;
use Seatplus\Web\Http\Actions\Recruitment\HandleApplicationAction;
use Seatplus\Web\Http\Actions\Recruitment\ReviewApplicationAction;
use Seatplus\Web\Http\Actions\Recruitment\WithdrawApplicationsAction;
use Seatplus\Web\Http\Controllers\Controller;
use Seatplus\Web\Http\Controllers\Request\ApplicationRequest;
use Seatplus\Web\Http\Resources\AssetResource;
use Seatplus\Web\Services\CharacterInspectionScrollProps;
use Seatplus\Web\Services\ImpersonateService;
use Seatplus\Web\Services\Recruitment\ApplicationGroupService;
use Seatplus\Web\Support\Translations;

class ApplicationsController extends Controller
{
    public function apply(ApplicationRequest $application_request, HandleApplicationAction $action): RedirectResponse
    {
        $action->execute($application_request->all());

        return back()->with('success', __('Application submitted'));
    }

    public function pullCharacterApplication(int $character_id, DeleteCharacterApplicationAction $action): RedirectResponse
    {
        return $this->withdrawalResponse($action->execute($character_id));
    }

    public function pullUserApplication(WithdrawApplicationsAction $action): RedirectResponse
    {
        return $this->withdrawalResponse($action->execute(auth()->user()->application()->get()));
    }

    private function withdrawalResponse(bool $isWithdrawn): RedirectResponse
    {
        return $isWithdrawn
            ? back()->with('success', __('Application deleted'))
            : back()->with('warning', trans('web::recruitment.withdraw_locked'));
    }

    public function getApplication(string $application_id, WatchlistArrayAction $action, CharacterInspectionScrollProps $inspectionProps, ApplicationGroupService $groupService, ImpersonateService $impersonateService): Response
    {
        $application = Application::query()
            ->with([
                'corporation',
                'logEntries.causer' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([User::class => ['mainCharacter']]);
                },
                'applicationable' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        User::class => ['mainCharacter', 'characters', 'characters.batchUpdate'],
                        CharacterInfo::class => ['batchUpdate'],
                    ]);
                },
            ])
            ->findOrFail($application_id);

        $applicationable = $application->applicationable;
        $characters = $this->inspectedCharacters($application, $groupService);

        $recruit = match (true) {
            $applicationable instanceof User => $applicationable,
            // snake_case to match the User-model branch (and the Vue read `recruit.main_character`).
            $applicationable instanceof CharacterInfo => collect([
                'main_character' => $applicationable,
                'characters' => $characters,
            ]),
            default => collect([]),
        };

        $watchlist = $action->execute($application->corporation_id);

        return inertia('Recruitment/Review/Application', array_merge([
            'recruit' => $recruit->toArray(),
            'application' => $application,
            'can_impersonate' => $application->status === 'open' && $applicationable instanceof User && $impersonateService->mayBeImpersonatedByRecruiters($applicationable),
            'watchlist' => $watchlist,
            'activeSidebarElement' => 'recruitment.reviews',
            'pageTranslations' => Translations::gather(['web::recruitment', 'web::wallet_journal']),
        ], $inspectionProps->build($this->characterIds($characters), request(), $watchlist)));
    }

    public function location(string $application_id, int $location_id, Request $request, ApplicationGroupService $groupService, GetLocationTopLevelAssetsAction $action): JsonResponse
    {
        $characters = $this->inspectedCharacters(Application::findOrFail($application_id), $groupService);

        return AssetResource::collection($action->execute($location_id, [
            ...$request->only(['types', 'groups', 'categories']),
            'character_ids' => $this->characterIds($characters),
        ]))->response();
    }

    public function item(string $application_id, int $item_id, ApplicationGroupService $groupService, GetAssetContentsAction $action): JsonResponse
    {
        $characters = $this->inspectedCharacters(Application::findOrFail($application_id), $groupService);

        return response()->json(AssetResource::collection($action->execute($this->characterIds($characters), $item_id))->resolve());
    }

    public function contract(string $application_id, int $contract_id, ApplicationGroupService $groupService, GetContractDetailsAction $action): JsonResponse
    {
        $characters = $this->inspectedCharacters(Application::findOrFail($application_id), $groupService);

        return response()->json($action->execute($this->characterIds($characters), $contract_id));
    }

    /**
     * @return Collection<int, CharacterInfo>
     */
    private function inspectedCharacters(Application $application, ApplicationGroupService $groupService): Collection
    {
        $applicationable = $application->applicationable;

        return match (true) {
            $applicationable instanceof User => $applicationable->characters,
            // A single-character application may cover several characters as one group, reviewed together.
            $applicationable instanceof CharacterInfo => CharacterInfo::query()
                ->whereIn('character_id', $groupService->groupFor($application)->pluck('applicationable_id')->map(fn (mixed $id): int => (int) $id))
                ->with('batchUpdate')
                ->get(),
            default => collect(),
        };
    }

    private function abortUnlessInspected(string $application_id, int $character_id, ApplicationGroupService $groupService): void
    {
        $characters = $this->inspectedCharacters(Application::findOrFail($application_id), $groupService);

        abort_unless(in_array($character_id, $this->characterIds($characters), true), 404);
    }

    /**
     * @param  Collection<int, CharacterInfo>  $characters
     * @return array<int, int>
     */
    private function characterIds(Collection $characters): array
    {
        return $characters->pluck('character_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function reviewApplication(Request $request, string $application_id, ReviewApplicationAction $action, ApplicationGroupService $groupService): RedirectResponse
    {
        $request->validate([
            'decision' => ['required', Rule::in(['rejected', 'accepted'])],
            'explanation' => ['required_if:decision,rejected'],
        ], [
            'explanation.required_if' => __('The explanation field is required when decision is rejected.'),
        ]);

        $application = Application::findOrFail($application_id);

        // A multi-character application is decided as one: every covered character advances the same
        // round and, on final acceptance, is hired as its own Employment. Ungrouped applications are a
        // group of one. Each member gates on the round's control group and records its own decision log.
        $groupService->groupFor($application)->each(
            fn (Application $member) => $action->execute($member, $request->input('decision'), $request->input('explanation')),
        );

        return to_route('recruitment.reviews')
            ->with('success', $this->decisionMessage($application, $request->input('decision') === 'accepted'));
    }

    private function decisionMessage(Application $application, bool $isAccepted): string
    {
        return match ($application->applicationable_type) {
            User::class => $isAccepted ? __('User accepted') : __('User rejected'),
            CharacterInfo::class => $isAccepted ? __('Character accepted') : __('Character rejected'),
            default => $isAccepted ? __('Applicant accepted') : __('Applicant rejected'),
        };
    }

    public function addComment(string $application_id, Request $request, CreateApplicationLogEntryAction $action): RedirectResponse
    {
        $request->validate(['comment' => ['required', 'string']], ['comment.required' => __('The comment field is required.')]);

        $action->setApplicationId($application_id)
            ->setType('comment')
            ->setComment($request->input('comment'))
            ->execute();

        return back()->with('success', __('comment created'));
    }

    public function dispatchBatchUpdate(string $application_id, int $character_id, ApplicationGroupService $groupService): JsonResponse
    {
        $this->abortUnlessInspected($application_id, $character_id, $groupService);

        $refresh_token = RefreshToken::find($character_id);

        abort_if(is_null($refresh_token), 500, 'refresh_token could not be found');

        UpdateCharacter::dispatchAfterResponse($refresh_token)->onQueue('high');

        return response()->json();
    }

    public function getBatchUpdate(string $application_id, int $character_id, ApplicationGroupService $groupService): JsonResponse
    {
        $this->abortUnlessInspected($application_id, $character_id, $groupService);

        $batchUpdate = BatchUpdate::query()
            ->where('batchable_id', $character_id)
            ->first();

        // response()->json(null) would send {}.
        return JsonResponse::fromJsonString($batchUpdate?->toJson() ?? 'null');
    }
}
