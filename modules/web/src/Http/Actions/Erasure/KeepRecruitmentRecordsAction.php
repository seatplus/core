<?php

declare(strict_types=1);

namespace Seatplus\Web\Http\Actions\Erasure;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Web\Http\Actions\Recruitment\WithdrawApplicationsAction;
use Seatplus\Web\Services\Recruitment\RecruitmentRecords;

class KeepRecruitmentRecordsAction
{
    public function __construct(
        private readonly RecruitmentRecords $records,
        private readonly WithdrawApplicationsAction $withdrawApplications,
    ) {}

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $openApplications = $this->records->applicationsOf($user)->where('status', 'open')->get();

            if (! $this->withdrawApplications->execute($openApplications)) {
                throw new RuntimeException('A recruiter has reacted to an open application of this user.');
            }

            // A new application of the same character then finds the records again.
            $characterId = $user->main_character_id ?? $user->characterUsers()->oldest()->value('character_id');

            $this->records->applicationsOf($user)
                ->where('applicationable_type', User::class)
                ->update(['applicationable_type' => CharacterInfo::class, 'applicationable_id' => $characterId]);

            $this->records->employmentsOf($user)
                ->where('subject_type', User::class)
                ->update(['subject_type' => CharacterInfo::class, 'subject_id' => $characterId]);
        });
    }
}
