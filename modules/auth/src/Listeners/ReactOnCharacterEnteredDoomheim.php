<?php

declare(strict_types=1);

namespace Seatplus\Auth\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Events\CharacterEnteredDoomheim;

// Queued, because the event is sent only once: a failure has to be retried and must stay visible.
class ReactOnCharacterEnteredDoomheim implements ShouldQueue
{
    public string $queue = 'high';

    public int $tries = 3;

    public function shouldQueue(CharacterEnteredDoomheim $event): bool
    {
        return CharacterUser::whereKey($event->characterId)->exists();
    }

    public function handle(CharacterEnteredDoomheim $event): void
    {
        DB::transaction(function () use ($event): void {
            // Two affiliation jobs can report the same character at the same time.
            $character_user = CharacterUser::query()->lockForUpdate()->find($event->characterId);

            if ($character_user === null) {
                return;
            }

            $user = $character_user->user;

            if ($user->characterUsers()->count() === 1) {
                $user->update(['active' => false]);

                return;
            }

            $user->releaseCharacter($event->characterId);

            $new_user = User::create([
                'main_character_id' => $event->characterId,
                'active' => false,
            ]);

            $character_user->update(['user_id' => $new_user->id]);
        });
    }
}
