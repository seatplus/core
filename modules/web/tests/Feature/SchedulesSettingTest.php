<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;

class CalculateMoonYield implements ShouldQueue
{
    use Queueable;

    public function handle(): void {}
}

class PluginWithJobs extends SeatplusPlugin
{
    /** @param list<class-string<ShouldQueue>> $jobs */
    public function __construct(private readonly array $jobs) {}

    public function package(): string
    {
        return 'acme/jobs';
    }

    public function scheduledJobs(): array
    {
        return $this->jobs;
    }
}

class PluginWithoutJobs extends SeatplusPlugin
{
    public function package(): string
    {
        return 'acme/no-jobs';
    }
}

beforeEach(function () {
    $permission = Permission::findOrCreate('superuser');

    $this->test_user->givePermissionTo($permission);

    // now re-register all the roles and permissions
});

it('has scope settings', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('schedules.index'));

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Schedules/SchedulesIndex'));
});

test('one can create a schedule', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('schedules.create'));

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Schedules/SchedulesCreate'));

    \Pest\Laravel\assertDatabaseMissing('schedules', ['job' => 'test-job']);

    $response = $this->actingAs($this->test_user)
        ->followingRedirects()
        ->postJson(route('schedules.updateOrCreate'), [
            'job' => 'test-job',
            'expression' => 'test-expression',
        ]);

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Schedules/SchedulesIndex'));

    \Pest\Laravel\assertDatabaseHas('schedules', ['job' => 'test-job']);
});

test('one can view schedule details', function () {
    $schedule = Schedules::create([
        'job' => 'test-job',
        'expression' => 'test-expression',
    ]);

    \Pest\Laravel\assertDatabaseHas('schedules', ['job' => 'test-job']);

    $response = $this->actingAs($this->test_user)
        ->get(route('schedules.details', $schedule->id));

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Schedules/SchedulesDetails'));
});

test('one can delete schedule', function () {
    $schedule = Schedules::create([
        'job' => 'test-job',
        'expression' => 'test-expression',
    ]);

    \Pest\Laravel\assertDatabaseHas('schedules', ['job' => 'test-job']);

    $response = $this->actingAs($this->test_user)
        ->followingRedirects()
        ->delete(route('schedules.delete', $schedule->id));

    \Pest\Laravel\assertDatabaseMissing('schedules', ['job' => 'test-job']);

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Schedules/SchedulesIndex'));
});

it('answers with not found when the schedule is already deleted', function () {
    $schedule = Schedules::create(['job' => 'test-job', 'expression' => 'test-expression']);
    $schedule->delete();

    $this->actingAs($this->test_user)
        ->delete(route('schedules.delete', $schedule->id))
        ->assertNotFound();
});

it('offers the jobs of plugins after the core jobs, each once', function () {
    $coreJobs = config('seatplus.updateJobs');
    resolve(PluginRegistry::class)->register(new PluginWithJobs([UpdateCharacter::class, CalculateMoonYield::class]));
    resolve(PluginRegistry::class)->register(new PluginWithJobs([CalculateMoonYield::class]));

    $this->actingAs($this->test_user)
        ->get(route('schedules.create'))
        ->assertInertia(fn (Assert $page) => $page->where('jobs', [...$coreJobs, CalculateMoonYield::class]));
});

it('offers only the core jobs when a plugin has none', function () {
    resolve(PluginRegistry::class)->register(new PluginWithoutJobs);

    $this->actingAs($this->test_user)
        ->get(route('schedules.create'))
        ->assertInertia(fn (Assert $page) => $page->where('jobs', config('seatplus.updateJobs')));
});

it('runs the job of a plugin at the time the administrator picked', function () {
    resolve(PluginRegistry::class)->register(new PluginWithJobs([CalculateMoonYield::class]));

    $this->actingAs($this->test_user)
        ->post(route('schedules.updateOrCreate'), ['job' => CalculateMoonYield::class, 'expression' => '0 3 * * *'])
        ->assertRedirect(route('schedules.index'));

    // The schedules are read when the scheduler is resolved, which the test setup may already have done.
    app()->forgetInstance(Schedule::class);

    $events = collect(resolve(Schedule::class)->events())->where('description', CalculateMoonYield::class);

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 3 * * *');

    Queue::assertNotPushed(CalculateMoonYield::class);
    $events->first()->run(app());
    Queue::assertPushed(CalculateMoonYield::class, 1);
});
