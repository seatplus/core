<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

beforeEach(function () {
    // A second connection, because the parallel run has to commit while the tested one is still running.
    config()->set('database.connections.parallel', config('database.connections.'.config('database.default')));
    DB::connection('parallel')->statement("set lock_timeout = '5s'");

    $this->parallel_id = null;
    $this->create_parallel_row = fn (array $values = []) => BatchUpdate::creating(function () use ($values): void {
        $this->parallel_id ??= DB::connection('parallel')->table('batch_updates')->insertGetId([
            'batchable_id' => testCharacter()->character_id,
            'batchable_type' => CharacterInfo::class,
            'queue' => 'high',
            ...$values,
        ]);
    });

    Bus::fake();
});

afterEach(function () {
    // The tested run has locked the row until its transaction ends.
    DB::rollBack(0);
    DB::connection('parallel')->table('batch_updates')->where('id', $this->parallel_id)->delete();
    DB::purge('parallel');
});

it('uses the row that a run in the other queue creates first', function () {
    ($this->create_parallel_row)();

    new CharacterBatchJob(testCharacter()->character_id, batchJobs: [fn () => 'test'])->handle();

    Bus::assertBatchCount(1);
    expect($this->parallel_id)->not->toBeNull()
        ->and(BatchUpdate::sole())
        ->id->toBe($this->parallel_id)
        ->queue->toBe('default')
        ->batch_id->not->toBeNull()
        ->is_pending->toBeTrue();
});

it('is discarded when a run in the other queue has just started its batch', function () {
    DB::table('job_batches')->insert([
        'id' => 'parallel', 'name' => 'test', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0,
        'failed_job_ids' => '[]', 'created_at' => now()->timestamp,
    ]);
    ($this->create_parallel_row)(['batch_id' => 'parallel', 'started_at' => now()]);

    new CharacterBatchJob(testCharacter()->character_id, batchJobs: [fn () => 'test'])->handle();

    Bus::assertNothingBatched();
    expect(BatchUpdate::sole())->id->toBe($this->parallel_id)->batch_id->toBe('parallel');
});
