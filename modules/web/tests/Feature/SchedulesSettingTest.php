<?php

use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Schedules;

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
