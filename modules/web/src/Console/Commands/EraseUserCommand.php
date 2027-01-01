<?php

declare(strict_types=1);

namespace Seatplus\Web\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Http\Actions\EraseUserAction;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Enums\CharacterDataType;
use Seatplus\Eveapi\Services\Character\EraseCharacterDataAction;
use Seatplus\Web\Http\Actions\Erasure\EraseApplicationsAction;
use Seatplus\Web\Http\Actions\Erasure\EraseLocationSuggestionsAction;
use Seatplus\Web\Http\Actions\Erasure\KeepRecruitmentRecordsAction;
use Seatplus\Web\Models\ManualLocation;
use Seatplus\Web\Services\QueuePause;
use Seatplus\Web\Services\Recruitment\RecruitmentRecords;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\note;
use function Laravel\Prompts\search;
use function Laravel\Prompts\table;
use function Laravel\Prompts\warning;

class EraseUserCommand extends Command
{
    private const string ACCOUNT = 'account';

    private const string SUGGESTIONS = 'suggestions';

    private const string APPLICATIONS = 'applications';

    private const string EMPLOYMENTS = 'employments';

    protected $signature = 'seatplus:user:erase';

    protected $description = 'Erase data of a user. You choose what is erased';

    private bool $isInterrupted = false;

    public function __construct(
        private readonly EraseCharacterDataAction $eraseCharacterData,
        private readonly EraseUserAction $eraseUser,
        private readonly EraseApplicationsAction $eraseApplications,
        private readonly EraseLocationSuggestionsAction $eraseLocationSuggestions,
        private readonly KeepRecruitmentRecordsAction $keepRecruitmentRecords,
        private readonly RecruitmentRecords $recruitmentRecords,
        private readonly QueuePause $queuePause,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            error('This command asks what to erase, so it needs a terminal.');

            return self::FAILURE;
        }

        $user = $this->askForUser();
        $characterIds = $this->characterIds($user);

        note('Nothing is selected. Before you erase data, check if you still need it, for example for an investigation.');

        $characterOptions = $this->characterOptions($characterIds);
        $accountOptions = $this->accountOptions($user);
        $recordOptions = $this->recordOptions($user);

        $characterData = multiselect(
            label: 'Which data of the characters do you want to erase?',
            options: $characterOptions,
            scroll: 6,
            hint: 'Wallet and contracts can help to clear up a theft, mails and contacts to find a spy.',
        );
        $account = multiselect(
            label: 'Which data of the account do you want to erase?',
            options: $accountOptions,
            validate: fn (array $selected): ?string => $this->accountError($selected, $user),
            hint: 'Without the account nobody sees any more which characters belong together.',
        );
        $records = multiselect(
            label: 'Which records of the corporations do you want to erase?',
            options: $recordOptions,
            validate: fn (array $selected): ?string => $this->recordsError($selected, [...$characterData, ...$account], $user),
            hint: 'Without these records earlier decisions are missing if the user applies again.',
        );

        $options = $characterOptions + $accountOptions + $recordOptions;
        $selected = [...$characterData, ...$account, ...$records];

        $this->showSummary($options, $selected);

        if (! confirm(label: 'Erase this data? You cannot undo this.', default: false)) {
            info('Nothing was erased.');

            return self::SUCCESS;
        }

        return $this->eraseWhileQueuesArePaused($user, $characterIds, $selected);
    }

    private function askForUser(): User
    {
        $userId = search(
            label: 'Whose data do you want to erase?',
            options: fn (string $name): array => $name === '' ? [] : User::query()
                ->search($name)
                ->with('characters')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (User $user): array => [$user->id => "#{$user->id}: {$user->characters->implode('name', ', ')}"])
                ->all(),
            placeholder: 'Name of a character',
            hint: 'The list shows all characters of each user.',
        );

        return User::query()->findOrFail($userId);
    }

    /** @return list<int> */
    private function characterIds(User $user): array
    {
        return array_values($user->characterUsers()->pluck('character_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  list<int>  $characterIds
     * @return array<string, string>
     */
    private function characterOptions(array $characterIds): array
    {
        return collect(CharacterDataType::cases())
            ->mapWithKeys(fn (CharacterDataType $type): array => [
                $type->value => $this->label(ucfirst($type->value), $this->eraseCharacterData->count($type, $characterIds)),
            ])
            ->all();
    }

    /** @return array<string, string> */
    private function accountOptions(User $user): array
    {
        return [
            self::ACCOUNT => 'Account with its linked characters and roles',
            self::SUGGESTIONS => $this->label('Suggested names of locations', $this->suggestionCount($user)),
        ];
    }

    /** @return array<string, string> */
    private function recordOptions(User $user): array
    {
        return [
            self::APPLICATIONS => $this->label('Applications with comments and decisions', $this->recruitmentRecords->applicationsOf($user)->count()),
            self::EMPLOYMENTS => $this->label('Membership history', $this->recruitmentRecords->employmentsOf($user)->count()),
        ];
    }

    private function label(string $name, int $count): string
    {
        return "{$name} ({$count})";
    }

    private function suggestionCount(User $user): int
    {
        return ManualLocation::query()->where('user_id', $user->id)->count();
    }

    /** @param  array<int|string>  $selected */
    private function accountError(array $selected, User $user): ?string
    {
        if (! in_array(self::ACCOUNT, $selected, true) || in_array(self::SUGGESTIONS, $selected, true)) {
            return null;
        }

        return $this->suggestionCount($user) > 0
            ? 'The suggested names belong to the account. Select them too.'
            : null;
    }

    /**
     * @param  array<int|string>  $selected
     * @param  array<int|string>  $selectedBefore
     */
    private function recordsError(array $selected, array $selectedBefore, User $user): ?string
    {
        if ($selected === [] && $selectedBefore === []) {
            return 'You have not selected anything to erase. Press Ctrl+C to leave.';
        }

        if (! in_array(self::ACCOUNT, $selectedBefore, true) || in_array(self::APPLICATIONS, $selected, true)) {
            return null;
        }

        return $this->recruitmentRecords->hasReviewInProgress($user)
            ? 'A recruiter has reacted to an open application. Select the applications too, or press Ctrl+C and decide it first.'
            : null;
    }

    /**
     * @param  array<string, string>  $options
     * @param  array<int|string>  $selected
     */
    private function showSummary(array $options, array $selected): void
    {
        $erasesAccess = $this->erasesAccess($selected);

        table(['Data', 'Result'], [
            ...collect($options)->map(fn (string $label, string $key): array => [$label, in_array($key, $selected, true) ? 'is erased' : 'stays'])->values()->all(),
            ['EVE tokens and in-game roles', $erasesAccess ? 'is erased' : 'stays'],
            ['Mails and contracts that others also have', 'stays'],
            ['Public data of the characters, killmails', 'stays'],
            ['Wallets and member tracking of corporations', 'stays'],
            ['Server logs and backups', 'stays'],
        ]);

        if (in_array(self::ACCOUNT, $selected, true) && ! in_array(self::APPLICATIONS, $selected, true)) {
            note('Open applications are withdrawn. Decided applications stay with the main character.');
        }

        warning('Backups still contain the data. If you restore one, erase the data again.');
    }

    /**
     * @param  list<int>  $characterIds
     * @param  array<int|string>  $selected
     */
    private function eraseWhileQueuesArePaused(User $user, array $characterIds, array $selected): int
    {
        // A signal only sets a flag, so a running deletion is completed and the queues always resume.
        $this->trap([SIGINT, SIGTERM], function (): void {
            $this->isInterrupted = true;
        });

        try {
            $this->queuePause->start();

            info('The queues are paused. Waiting for running jobs, this can take up to 16 minutes ...');

            if (! $this->queuePause->waitForRunningJobs(fn (): bool => $this->isInterrupted)) {
                error($this->isInterrupted ? 'Cancelled. Nothing was erased.' : 'Jobs are still running. Nothing was erased, please try again later.');

                return self::FAILURE;
            }

            DB::transaction(fn () => $this->erase($user, $characterIds, $selected));

            // The file cache holds private answers of ESI, and a later login would not import what is cached.
            Cache::store('file')->flush();
        } finally {
            $this->queuePause->end();
        }

        info('The selected data was erased.');

        if ($this->erasesAccess($selected)) {
            note('The player can revoke the access at https://developers.eveonline.com/authorized-apps. A new login imports the data again.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<int>  $characterIds
     * @param  array<int|string>  $selected
     */
    private function erase(User $user, array $characterIds, array $selected): void
    {
        $types = array_values(array_filter(
            CharacterDataType::cases(),
            fn (CharacterDataType $type): bool => in_array($type->value, $selected, true),
        ));

        if ($this->erasesAccess($selected)) {
            foreach ($characterIds as $characterId) {
                $this->eraseCharacterData->execute($characterId, $types);
            }
        }

        if (in_array(self::APPLICATIONS, $selected, true)) {
            $this->eraseApplications->execute($user);
        }

        if (in_array(self::EMPLOYMENTS, $selected, true)) {
            $this->recruitmentRecords->employmentsOf($user)->delete();
        }

        if (in_array(self::SUGGESTIONS, $selected, true)) {
            $this->eraseLocationSuggestions->execute($user);
        }

        if (in_array(self::ACCOUNT, $selected, true)) {
            $this->keepRecruitmentRecords->execute($user);
            $this->eraseUser->execute($user);
        }
    }

    /** @param  array<int|string>  $selected */
    private function erasesAccess(array $selected): bool
    {
        // With the token the next update would import the erased data again.
        return array_diff($selected, [self::SUGGESTIONS, self::APPLICATIONS, self::EMPLOYMENTS]) !== [];
    }
}
