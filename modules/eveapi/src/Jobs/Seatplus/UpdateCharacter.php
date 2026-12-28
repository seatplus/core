<?php

declare(strict_types=1);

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

namespace Seatplus\Eveapi\Jobs\Seatplus;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;

class UpdateCharacter implements ShouldQueue
{
    use Batchable;
    use Queueable;

    private const int MINUTES_BETWEEN_UPDATES = 60;

    public function __construct(
        public ?RefreshToken $refreshToken = null,
        public bool $force = false,
    ) {}

    public function middleware(): array
    {
        // Runs that pile up during an outage would otherwise start all characters at once.
        return $this->refreshToken
            ? []
            : [new RateLimitedWithRedis('planned_character_updates')->dontRelease()];
    }

    public function handle(): void
    {
        // if refresh_token is set, we only want to update this character
        $this->refreshToken
            ? $this->updateSingleCharacter()
            // otherwise update the characters that are due
            : $this->updateNextIncrementOfCharacters();
    }

    private function updateSingleCharacter(): void
    {
        CharacterBatchJob::dispatch($this->refreshToken->character_id, force: $this->force)->onQueue('high');
    }

    private function updateNextIncrementOfCharacters(): void
    {
        $limit = (int) ceil(RefreshToken::count() / self::MINUTES_BETWEEN_UPDATES);

        RefreshToken::query()
            ->leftJoin('batch_updates', fn (JoinClause $join) => $join
                ->on('batch_updates.batchable_id', '=', 'refresh_tokens.character_id')
                ->where('batch_updates.batchable_type', CharacterInfo::class))
            ->where(fn (Builder $query) => $query
                ->whereNull('batch_updates.id')
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotNull('batch_updates.finished_at')
                    ->where('batch_updates.started_at', '<=', now()->subMinutes(self::MINUTES_BETWEEN_UPDATES))))
            ->orderByRaw('batch_updates.started_at asc nulls first')
            ->orderBy('refresh_tokens.character_id')
            ->limit($limit)
            ->pluck('refresh_tokens.character_id')
            ->each(function (int $characterId, int $index): void {
                // Before the dispatch, so that a character whose job never starts goes to the end of the line.
                BatchUpdate::updateOrCreate(
                    ['batchable_id' => $characterId, 'batchable_type' => CharacterInfo::class],
                    ['started_at' => now()],
                );

                CharacterBatchJob::dispatch($characterId, 'default', scheduled: true)
                    ->delay(now()->addSeconds($index * 2));
            });
    }
}
