<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Models;

use Carbon\Carbon;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
#[Appends(['duration'])]
#[Unguarded]
class BatchStatistic extends Model
{
    use HasFactory;

    protected $table = 'batch_statistics';

    /** @return Attribute<int, never> */
    protected function duration(): Attribute
    {
        return Attribute::make(get: function () {
            /** @var Carbon $finishedAt */
            $finishedAt = $this->finished_at;

            return (int) $this->started_at->diffInSeconds($finishedAt);
        });
    }

    public static function createEntry(Batch $batch): self
    {
        $attributes = [
            'started_at' => now(),
            'batch_id' => $batch->id,
            'total_jobs' => $batch->totalJobs,
            'batch_name' => $batch->name,
        ];

        // get app env from config
        $env = config('app.env');

        // get horizon config
        $horizonConfig = config("horizon.environments.{$env}.seatplus-workers");

        // convert array to string
        $queueBalancingConfiguration = json_encode($horizonConfig);

        // add to attributes
        $attributes['queue_balancing_configuration'] = $queueBalancingConfiguration;

        return self::create($attributes);
    }

    #[\Override]
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
