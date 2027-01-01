<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Actions\Erasure;

use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Web\Models\Employment\Employment;
use Seatplus\Web\Models\Recruitment\ApplicationGroupMember;
use Seatplus\Web\Models\Recruitment\ApplicationRoundReview;
use Seatplus\Web\Services\Recruitment\RecruitmentRecords;

class EraseApplicationsAction
{
    public function __construct(private readonly RecruitmentRecords $records) {}

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // The lock keeps a recruiter from adding a comment while its application disappears.
            $applicationIds = $this->records->applicationsOf($user)->lockForUpdate()->pluck('id');

            ApplicationLogs::query()->whereIn('application_id', $applicationIds)->delete();
            ApplicationRoundReview::query()->whereIn('application_id', $applicationIds)->delete();
            ApplicationGroupMember::query()->whereIn('application_id', $applicationIds)->delete();
            Employment::query()->whereIn('application_id', $applicationIds)->update(['application_id' => null]);
            Application::query()->whereKey($applicationIds)->delete();
        });
    }
}
