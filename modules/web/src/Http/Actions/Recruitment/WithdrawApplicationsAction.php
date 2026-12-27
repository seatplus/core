<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Actions\Recruitment;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Web\Models\Recruitment\ApplicationGroupMember;
use Seatplus\Web\Services\Recruitment\ApplicationGroupService;

class WithdrawApplicationsAction
{
    public function __construct(private readonly ApplicationGroupService $groupService) {}

    /**
     * @param  Collection<int, Application>  $applications
     * @return bool false if a recruiter has already reacted; nothing is deleted then
     */
    public function execute(Collection $applications): bool
    {
        $applicationIds = $applications->map(fn (Application $application): string => (string) $application->id);
        $reviewedTogether = $applications
            ->flatMap(fn (Application $application) => $this->groupService->groupFor($application))
            ->map(fn (Application $application): string => (string) $application->id)
            ->unique();

        return DB::transaction(function () use ($applicationIds, $reviewedTogether): bool {
            // The lock comes before the check, so a comment written right now is either seen or has to wait.
            Application::query()->whereKey($reviewedTogether)->orderBy('id')->lockForUpdate()->get();

            if (ApplicationLogs::query()->whereIn('application_id', $reviewedTogether)->exists()) {
                return false;
            }

            ApplicationGroupMember::query()->whereIn('application_id', $applicationIds)->delete();
            Application::query()->whereKey($applicationIds)->delete();

            return true;
        });
    }
}
