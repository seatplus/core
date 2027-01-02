<?php

declare(strict_types=1);

namespace Seatplus\Web\Services\Recruitment;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Web\Models\Employment\Employment;

class RecruitmentRecords
{
    /** @return Builder<Application> */
    public function applicationsOf(User $user): Builder
    {
        return Application::query()->whereMorphedTo('applicationable', $this->subjects($user));
    }

    /** @return Builder<Employment> */
    public function employmentsOf(User $user): Builder
    {
        return Employment::query()->whereMorphedTo('subject', $this->subjects($user));
    }

    public function hasReviewInProgress(User $user): bool
    {
        return ApplicationLogs::query()
            ->whereIn('application_id', $this->applicationsOf($user)->where('status', 'open')->select('id'))
            ->exists();
    }

    /** @return Collection<int, User|CharacterInfo> */
    private function subjects(User $user): Collection
    {
        return collect([$user, ...$user->characters()->get()]);
    }
}
